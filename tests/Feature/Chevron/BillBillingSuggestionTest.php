<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Models\Chevron\ChevronJob;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesChevronCargoTables;
use Tests\TestCase;

/**
 * The bill page asks what the selected job's customer rule gives (context/plans/025 phase 3). Only the commission is
 * filled in by itself on the page. The endpoint also names the cases and the fixed charges of the chosen case, for the
 * case list and the "Add customer charges" button.
 */
class BillBillingSuggestionTest extends TestCase
{
    use CreatesChevronCargoTables;

    private const TABLES = [
        'chevron_job_cargo_lines', 'chevron_cargo_types', 'chevron_customer_head_amounts', 'chevron_customer_commission_rules',
        'chevron_jobs', 'chevron_expense_heads', 'chevron_customers', 'chevron_branches', 'users',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_the_route_is_registered_next_to_the_other_fixed_bill_routes_and_needs_the_bill_list_permission(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/chevron/cnf/bills/billing-suggestion'));
        $this->assertSame('chevron.cnf.bills.billing-suggestion', $route->getName());

        $request = IndexBillRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWith([]));
        $this->assertFalse($request->authorize());

        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.list']));
        $this->assertTrue($request->authorize());
    }

    public function test_the_general_rule_gives_a_rate_when_it_is_above_the_minimum_and_the_minimum_when_it_is_not(): void
    {
        $job = $this->job($this->acme());

        $above = $this->suggest(['job_id' => $job->id, 'invoice_value' => 2000000])['commission'];
        $this->assertSame('ready', $above['status']);
        $this->assertSame('INVOICE VALUE', $above['commission_on']);
        $this->assertEquals(0.25, $above['commission_rate']);
        $this->assertEquals(5000, $above['commission_amount']);
        $this->assertNull($above['case']);
        $this->assertSame('0.25% of invoice value, minimum 3,000', $above['text']);

        $below = $this->suggest(['job_id' => $job->id, 'invoice_value' => 800000])['commission'];
        $this->assertSame('ready', $below['status']);
        $this->assertSame('MINIMUM', $below['commission_on']);
        $this->assertEquals(0, $below['commission_rate']);
        $this->assertEquals(3000, $below['commission_amount']);
    }

    public function test_the_chosen_case_beats_the_general_rule_whatever_its_capitals_and_spaces(): void
    {
        $job = $this->job($this->acme());

        $data = $this->suggest(['job_id' => $job->id, 'case' => '  raw ', 'invoice_value' => 1000000]);

        $this->assertSame('Raw', $data['case']);
        $this->assertSame('Raw', $data['commission']['case']);
        $this->assertEquals(0.4, $data['commission']['commission_rate']);
        $this->assertEquals(4000, $data['commission']['commission_amount']);
    }

    public function test_a_case_the_customer_does_not_have_falls_back_to_the_general_rule(): void
    {
        $job = $this->job($this->acme());

        $data = $this->suggest(['job_id' => $job->id, 'case' => 'Nonsense', 'invoice_value' => 2000000]);

        $this->assertNull($data['case']);
        $this->assertNull($data['commission']['case']);
        $this->assertEquals(5000, $data['commission']['commission_amount']);
    }

    public function test_a_fixed_amount_rule_does_not_wait_for_a_value(): void
    {
        $job = $this->job($this->acme());

        $commission = $this->suggest(['job_id' => $job->id, 'case' => 'Diagnostics'])['commission'];

        $this->assertSame('ready', $commission['status']);
        $this->assertSame('FIXED', $commission['commission_on']);
        $this->assertEquals(5000, $commission['commission_amount']);
        $this->assertSame('Fixed 5,000', $commission['text']);
    }

    public function test_a_rate_rule_needs_a_value_and_an_empty_zero_negative_or_non_numeric_value_is_none(): void
    {
        $job = $this->job($this->acme());

        foreach ([[], ['invoice_value' => ''], ['invoice_value' => 0], ['invoice_value' => -5], ['invoice_value' => 'abc']] as $values) {
            $commission = $this->suggest(['job_id' => $job->id] + $values)['commission'];

            $this->assertSame('needs_value', $commission['status'], json_encode($values));
            $this->assertNull($commission['commission_amount']);
            $this->assertSame('0.25% of invoice value, minimum 3,000', $commission['text'], 'The rule is still named so the page can show it.');
        }
    }

    public function test_the_base_value_is_the_invoice_value_or_the_assessable_value_as_the_rule_says(): void
    {
        $customer = $this->makeCustomer('Radiant');
        $this->rule($customer, null, 'ASSESSABLE', [[null, 0.25, null, 5000]]);
        $job = $this->job($customer);

        $withInvoiceOnly = $this->suggest(['job_id' => $job->id, 'invoice_value' => 4000000])['commission'];
        $this->assertSame('needs_value', $withInvoiceOnly['status']);

        $commission = $this->suggest(['job_id' => $job->id, 'invoice_value' => 1, 'assessable_value' => 4000000])['commission'];
        $this->assertSame('ASSESSABLE', $commission['commission_on']);
        $this->assertEquals(10000, $commission['commission_amount']);
    }

    public function test_a_value_above_the_last_limited_band_has_no_band(): void
    {
        $customer = $this->makeCustomer('Limited');
        $this->rule($customer, null, 'INVOICE VALUE', [[1000000, 0.5]]);

        $commission = $this->suggest(['job_id' => $this->job($customer)->id, 'invoice_value' => 2000000])['commission'];

        $this->assertSame('no_band', $commission['status']);
        $this->assertNull($commission['commission_amount']);
    }

    public function test_the_only_commission_case_is_used_when_no_case_is_chosen_and_the_page_asks_for_it(): void
    {
        $customer = $this->makeCustomer('Tobacco');
        $this->rule($customer, 'commission', 'ASSESSABLE', [[10000, 0.12, null, 5000]]);
        $job = $this->job($customer);

        $inBand = $this->suggest(['job_id' => $job->id, 'assessable_value' => 8000, 'auto_case' => 1]);
        $this->assertSame('commission', $inBand['case']);
        $this->assertSame(['commission'], $inBand['commission_cases']);
        $this->assertSame('ready', $inBand['commission']['status']);
        $this->assertSame('MINIMUM', $inBand['commission']['commission_on']);
        $this->assertEquals(5000, $inBand['commission']['commission_amount']);

        $above = $this->suggest(['job_id' => $job->id, 'assessable_value' => 100000, 'auto_case' => 1]);
        $this->assertSame('commission', $above['case']);
        $this->assertSame('no_band', $above['commission']['status']);
        $this->assertEquals(100000, $above['commission']['base_value']);
    }

    public function test_without_the_ask_the_case_stays_general_and_the_answer_names_the_cases_that_have_a_rule(): void
    {
        $customer = $this->makeCustomer('Tobacco');
        $this->rule($customer, 'commission', 'ASSESSABLE', [[10000, 0.12, null, 5000]]);
        $job = $this->job($customer);

        foreach ([[], ['auto_case' => 0], ['auto_case' => 1, 'case' => 'Nonsense']] as $extra) {
            $data = $this->suggest(['job_id' => $job->id, 'assessable_value' => 8000] + $extra);

            $this->assertNull($data['case'], json_encode($extra));
            $this->assertSame('none', $data['commission']['status'], json_encode($extra));
            $this->assertSame(['commission'], $data['commission_cases']);
        }
    }

    public function test_no_case_is_picked_when_there_is_a_general_line_or_more_than_one_case(): void
    {
        $withGeneral = $this->makeCustomer('With General');
        $this->rule($withGeneral, null, 'ASSESSABLE', [[null, 0.5]]);
        $this->rule($withGeneral, 'Raw', 'ASSESSABLE', [[null, 0.4]]);

        $general = $this->suggest(['job_id' => $this->job($withGeneral)->id, 'assessable_value' => 1000000, 'auto_case' => 1]);
        $this->assertNull($general['case']);
        $this->assertNull($general['commission']['case']);
        $this->assertEquals(5000, $general['commission']['commission_amount']);

        $two = $this->makeCustomer('Two Cases');
        $this->rule($two, 'Raw', 'ASSESSABLE', [[null, 0.4]]);
        $this->rule($two, 'Machine', 'ASSESSABLE', [[null, 0.3]]);

        $data = $this->suggest(['job_id' => $this->job($two)->id, 'assessable_value' => 1000000, 'auto_case' => 1]);
        $this->assertNull($data['case']);
        $this->assertSame('none', $data['commission']['status']);
        $this->assertSame(['Raw', 'Machine'], $data['commission_cases']);
    }

    public function test_a_charge_only_case_does_not_count_as_a_commission_case(): void
    {
        $customer = $this->makeCustomer('Charges');
        $this->rule($customer, 'Raw', 'ASSESSABLE', [[null, 0.4]]);
        $this->charge($customer, 1, 500, 'LCL');

        $data = $this->suggest(['job_id' => $this->job($customer)->id, 'assessable_value' => 1000000, 'auto_case' => 1]);

        $this->assertSame(['Raw', 'LCL'], $data['cases']);
        $this->assertSame(['Raw'], $data['commission_cases']);
        $this->assertSame('Raw', $data['case']);
        $this->assertSame('ready', $data['commission']['status']);
    }

    public function test_the_cases_are_the_ones_the_customer_uses_in_a_rule_or_a_charge(): void
    {
        $data = $this->suggest(['job_id' => $this->job($this->acme())->id, 'invoice_value' => 1000000]);

        $this->assertSame(['Raw', 'Diagnostics', 'LCL', 'FCL'], $data['cases']);
    }

    public function test_the_charges_of_the_case_beat_the_general_ones_and_a_head_turned_off_is_left_out(): void
    {
        $job = $this->job($this->acme());

        $general = $this->suggest(['job_id' => $job->id])['heads'];
        $this->assertSame([
            ['expense_head_id' => 1, 'amount' => 5000, 'note' => null, 'from_case' => false],
            ['expense_head_id' => 2, 'amount' => 300, 'note' => null, 'from_case' => false],
        ], $this->plainHeads($general));

        $lcl = $this->suggest(['job_id' => $job->id, 'case' => 'lcl'])['heads'];
        $this->assertSame([
            ['expense_head_id' => 1, 'amount' => 5000, 'note' => null, 'from_case' => false],
            ['expense_head_id' => 2, 'amount' => 500, 'note' => 'per container', 'from_case' => true],
        ], $this->plainHeads($lcl));
    }

    public function test_a_customer_with_only_charges_has_no_commission_but_still_has_them(): void
    {
        $customer = $this->makeCustomer('Charges only');
        $this->charge($customer, 1, 5000);

        $data = $this->suggest(['job_id' => $this->job($customer)->id, 'invoice_value' => 1000000]);

        $this->assertSame('none', $data['commission']['status']);
        $this->assertCount(1, $data['heads']);
    }

    public function test_a_customer_without_rules_gets_none(): void
    {
        $data = $this->suggest(['job_id' => $this->job($this->makeCustomer('Plain'))->id, 'invoice_value' => 1000000]);

        $this->assertNotNull($data['customer_id']);
        $this->assertSame('none', $data['commission']['status']);
        $this->assertSame([], $data['cases']);
        $this->assertSame([], $data['heads']);
    }

    public function test_another_customers_rules_are_never_used(): void
    {
        $acme = $this->acme();
        $other = $this->makeCustomer('Other');
        $this->rule($other, null, 'INVOICE VALUE', [[null, 9]]);
        $this->charge($other, 1, 99999);

        $data = $this->suggest(['job_id' => $this->job($acme)->id, 'invoice_value' => 2000000]);

        $this->assertEquals(5000, $data['commission']['commission_amount']);
        $this->assertNotContains(99999.0, array_column($data['heads'], 'amount'));
    }

    public function test_a_job_without_a_link_finds_its_customer_by_one_exact_party_name(): void
    {
        $this->acme();
        $job = ChevronJob::create(['job_no' => 'JOB-9', 'party_name' => 'Acme', 'customer_id' => null, 'branch_id' => 5]);

        $data = $this->suggest(['job_id' => $job->id, 'invoice_value' => 2000000]);

        $this->assertSame('ready', $data['commission']['status']);
    }

    public function test_no_job_an_unknown_job_or_an_unknown_customer_gives_an_empty_answer(): void
    {
        $this->acme();
        $unknown = ChevronJob::create(['job_no' => 'JOB-8', 'party_name' => 'Nobody', 'customer_id' => null, 'branch_id' => 5]);

        foreach ([[], ['job_id' => 999], ['job_id' => $unknown->id]] as $query) {
            $data = $this->suggest($query + ['invoice_value' => 2000000]);

            $this->assertNull($data['customer_id']);
            $this->assertSame([], $data['cases']);
            $this->assertNull($data['case']);
            $this->assertSame('none', $data['commission']['status']);
            $this->assertSame([], $data['heads']);
        }
    }

    public function test_the_values_are_the_jobs_and_never_the_ones_sent_with_the_request(): void
    {
        $customer = $this->acme();
        $main = $this->job($customer);
        $main->forceFill(['invoice_value_2' => 2000000])->save();
        $partial = $this->job($customer);
        $partial->forceFill(['parent_job_id' => $main->id])->save();

        foreach (['the job' => $main, 'a partial job reads its main job' => $partial] as $case => $job) {
            $this->assertEquals(5000, $this->ask(['job_id' => $job->id, 'invoice_value' => 99000000])['commission']['commission_amount'], $case);
        }
    }

    /**
     * The commission is worked out from the job (context/plans/131), so `invoice_value` (BDT) and `assessable_value` are
     * set on the job first.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function suggest(array $query): array
    {
        if (isset($query['job_id'])) {
            DB::table('chevron_jobs')->where('id', $query['job_id'])->update([
                'invoice_value_2'  => $query['invoice_value'] ?? null,
                'assessable_value' => $query['assessable_value'] ?? null,
            ]);
        }

        return $this->ask(Arr::except($query, ['invoice_value', 'assessable_value']));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function ask(array $query): array
    {
        return app(BillController::class)->billingSuggestion(IndexBillRequest::create('/', 'GET', $query))->getData(true);
    }

    public function test_a_charge_per_container_counts_the_containers_after_the_free_ones(): void
    {
        $customer = $this->containerCustomer();
        $job = $this->loadedJob($customer, [['container', '40HC', 3], ['container', '40GP', 2], ['lcl', 'Carton', 9]]);

        $answer = $this->suggest(['job_id' => $job->id, 'case' => 'FCL']);

        $this->assertTrue($answer['container_pricing']);
        $this->assertSame(5, $answer['containers']);
        $this->assertSame('5 x 40 Feet DRY', $answer['container_text']);
        $this->assertNull($answer['job_url'], 'No user, no link.');

        $heads = collect($answer['heads'])->keyBy('expense_head_id');
        // The amounts of the customer's sheet for 5 containers, without VAT
        $this->assertEquals([10000, 13217.4, 5956.52, 6956.52, 5700, 880], array_column($answer['heads'], 'amount'));
        $this->assertSame([1, 4, 1, 2, 1, 1], array_column($answer['heads'], 'quantity'));
        $this->assertEquals(42710.44, round(array_sum(array_column($answer['heads'], 'amount')), 2));
        $this->assertEquals(array_fill(0, 6, 15), array_column($answer['heads'], 'vat_rate'));
        $this->assertSame('x 4', $heads[12]['note']);
        $this->assertSame('per container after 1', $heads[12]['basis_text']);
        $this->assertEquals(3304.35, $heads[12]['rate']);
        $this->assertSame('110 x 8', $heads[16]['note'], 'A charge of the consignment keeps its note.');
        $this->assertNull($heads[11]['basis_text']);
    }

    public function test_a_charge_with_nothing_left_after_the_free_containers_is_not_listed(): void
    {
        $customer = $this->containerCustomer();

        $three = $this->suggest(['job_id' => $this->loadedJob($customer, [['container', '20GP', 3]])->id, 'case' => 'FCL']);
        $this->assertSame([11, 12, 13, 15, 16], array_column($three['heads'], 'expense_head_id'), 'The charge after 3 containers is gone.');
        $this->assertEquals(6608.7, $three['heads'][1]['amount']);

        $one = $this->suggest(['job_id' => $this->loadedJob($customer, [['container', '20GP', 1]])->id, 'case' => 'FCL']);
        $this->assertSame([11, 13, 15, 16], array_column($one['heads'], 'expense_head_id'));
    }

    public function test_a_transport_case_charges_each_container_and_names_the_count_after_the_place(): void
    {
        $customer = $this->containerCustomer();
        $job = $this->loadedJob($customer, [['container', '40HC', 5]]);

        $heads = $this->suggest(['job_id' => $job->id, 'case' => '40 ft: gazipur'])['heads'];

        $this->assertCount(1, $heads);
        $this->assertSame(5, $heads[0]['quantity']);
        $this->assertEquals(203043.5, $heads[0]['amount']);
        $this->assertSame('GAZIPUR, TRAILER x 5', $heads[0]['note']);
    }

    public function test_without_a_container_count_the_per_container_charges_have_no_amount(): void
    {
        $customer = $this->containerCustomer();
        $lclOnly = $this->loadedJob($customer, [['lcl', 'Carton', 40]]);
        $untyped = $this->loadedJob($customer, []);

        foreach ([$lclOnly, $untyped] as $job) {
            $answer = $this->suggest(['job_id' => $job->id, 'case' => 'FCL']);

            $this->assertNull($answer['containers']);
            $this->assertNull($answer['container_text']);
            $this->assertSame([11, 12, 13, 14, 15, 16], array_column($answer['heads'], 'expense_head_id'));
            $perContainer = collect($answer['heads'])->firstWhere('expense_head_id', 12);
            $this->assertNull($perContainer['quantity']);
            $this->assertNull($perContainer['amount']);
            $this->assertNull($perContainer['note'], 'No count, so none in the note.');
        }
    }

    public function test_the_container_count_column_is_used_when_the_job_has_no_lines(): void
    {
        $customer = $this->containerCustomer();
        $job = $this->job($customer);
        $job->forceFill(['no_of_container' => '2'])->save();

        $answer = $this->suggest(['job_id' => $job->id, 'case' => 'FCL']);

        $this->assertSame(2, $answer['containers']);
        $this->assertSame('2 containers', $answer['container_text']);
    }

    public function test_reefers_and_two_sizes_are_named_from_the_cargo_types(): void
    {
        $customer = $this->containerCustomer();
        $job = $this->loadedJob($customer, [['container', "20'RF", 2], ['container', '40\'HQ', 1], ['container', '40\'HR', 3], ['container', '20HC', null]]);

        $answer = $this->suggest(['job_id' => $job->id]);

        $this->assertSame('2 x 20 Feet REEFER + 1 x 40 Feet DRY + 3 x 40 Feet REEFER', $answer['container_text']);
        $this->assertSame(6, $answer['containers']);
    }

    public function test_a_new_cnf_bill_of_a_container_priced_customer_opens_on_the_jobs_load(): void
    {
        $customer = $this->containerCustomer();
        $fcl = $this->loadedJob($customer, [['container', '20GP', 2]]);
        $lcl = $this->loadedJob($customer, [['lcl', 'Carton', 10]]);
        $blank = $this->loadedJob($customer, []);
        $new = ['auto_case' => 1, 'bill_type' => 'C&F'];

        $this->assertSame('FCL', $this->suggest($new + ['job_id' => $fcl->id])['case']);
        $this->assertSame('LCL', $this->suggest($new + ['job_id' => $lcl->id])['case']);
        $this->assertNull($this->suggest($new + ['job_id' => $blank->id])['case']);
        // A Transport bill's case is a place, and a saved bill or a case the user chose is left alone
        $this->assertNull($this->suggest(['auto_case' => 1, 'bill_type' => 'Transport', 'job_id' => $fcl->id])['case']);
        $this->assertNull($this->suggest(['bill_type' => 'C&F', 'job_id' => $fcl->id])['case']);
        $this->assertSame('LCL', $this->suggest($new + ['job_id' => $fcl->id, 'case' => 'LCL'])['case']);

        $plain = $this->makeCustomer('Plain');
        $this->charge($plain, 11, 100, 'FCL');
        $this->charge($plain, 11, 80, 'LCL');
        $answer = $this->suggest($new + ['job_id' => $this->loadedJob($plain, [['container', '20GP', 2]])->id]);
        $this->assertFalse($answer['container_pricing']);
        $this->assertNull($answer['case'], 'A customer not priced by container picks the case, as before.');
    }

    public function test_the_job_edit_link_is_for_a_user_who_may_open_the_job(): void
    {
        $customer = $this->containerCustomer();
        $job = $this->loadedJob($customer, [['container', '20GP', 2]]);
        session(['active_branch_id' => 5]);

        $link = function (array $permissions, ?ChevronJob $of = null) use ($job) {
            $request = IndexBillRequest::create('/', 'GET', ['job_id' => ($of ?? $job)->id]);
            $request->setUserResolver(fn () => $this->userWith($permissions));
            $answer = app(BillController::class)->billingSuggestion($request)->getData(true);

            return [$answer['job_url'], $answer['job_locked']];
        };

        $this->assertSame([route('chevron.cnf.jobs.edit', $job->id), null], $link(['cnf.job.edit']));
        $this->assertSame([null, 'You have no permission to edit jobs.'], $link(['cnf.bill.list']));

        // A job whose customer is not known can still be opened
        $nameless = ChevronJob::create(['job_no' => 'JOB-NAMELESS', 'branch_id' => 5]);
        $this->assertSame([route('chevron.cnf.jobs.edit', $nameless->id), null], $link(['cnf.job.edit'], $nameless));

        session(['active_branch_id' => 99]);
        $this->assertSame([null, 'This job belongs to another branch.'], $link(['cnf.job.edit']));
    }

    /**
     * A customer priced like the British American Tobacco sheet (context/plans/093), with rates without VAT.
     */
    private function containerCustomer(): ChevronCustomer
    {
        if (! DB::table('chevron_expense_heads')->where('id', 11)->exists()) {
            DB::table('chevron_expense_heads')->insert(array_map(
                fn (int $id) => ['id' => $id, 'name' => "Charge $id", 'is_active' => true],
                range(11, 17),
            ));
        }

        $customer = $this->makeCustomer('Tobacco '.(ChevronCustomer::count() + 1));
        $this->charge($customer, 11, 10000, 'FCL', null, ['vat_rate' => 15]);
        $this->charge($customer, 12, 3304.35, 'FCL', null, ['charge_basis' => 'container', 'free_containers' => 1, 'vat_rate' => 15]);
        $this->charge($customer, 13, 5956.52, 'FCL', null, ['vat_rate' => 15]);
        $this->charge($customer, 14, 3478.26, 'FCL', null, ['charge_basis' => 'container', 'free_containers' => 3, 'vat_rate' => 15]);
        $this->charge($customer, 11, 8695.65, 'LCL', null, ['vat_rate' => 15]);
        $this->charge($customer, 15, 5700, 'FCL', null, ['vat_rate' => 15]);
        $this->charge($customer, 16, 880, 'FCL', '110 x 8', ['vat_rate' => 15]);
        $this->charge($customer, 17, 40608.7, '40 ft: Gazipur', 'GAZIPUR, TRAILER', ['charge_basis' => 'container', 'vat_rate' => 15]);

        return $customer;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: ?int}>  $lines  load type, cargo type name, quantity
     */
    private function loadedJob(ChevronCustomer $customer, array $lines): ChevronJob
    {
        $job = $this->job($customer);

        foreach ($lines as [$load, $type, $quantity]) {
            $job->cargoLines()->create([
                'load_type'     => $load,
                'cargo_type_id' => ChevronCargoType::firstOrCreate(['load_type' => $load, 'name' => $type])->id,
                'quantity'      => $quantity,
            ]);
        }

        return $job;
    }

    /**
     * The head, amount, note and case flag of each charge, as plain values.
     *
     * @param  list<array<string, mixed>>  $heads
     * @return list<array<string, mixed>>
     */
    private function plainHeads(array $heads): array
    {
        return array_map(fn (array $head) => [
            'expense_head_id' => $head['expense_head_id'],
            'amount'          => (int) $head['amount'],
            'note'            => $head['note'],
            'from_case'       => $head['from_case'],
        ], $heads);
    }

    /**
     * General: 0.25% of invoice value, minimum 3,000. Raw: 0.40%. Diagnostics: a fixed 5,000.
     * Charges: Customs Bill 5,000; Labour 300, LCL 500 (per container), FCL 1,500; and one for a head turned off.
     */
    private function acme(): ChevronCustomer
    {
        $customer = $this->makeCustomer('Acme');
        $this->rule($customer, null, 'INVOICE VALUE', [[null, 0.25, null, 3000]]);
        $this->rule($customer, 'Raw', 'INVOICE VALUE', [[null, 0.4]]);
        $this->rule($customer, 'Diagnostics', 'INVOICE VALUE', [[null, null, 5000]]);
        $this->charge($customer, 1, 5000);
        $this->charge($customer, 2, 500, 'LCL', 'per container');
        $this->charge($customer, 2, 1500, 'FCL');
        $this->charge($customer, 2, 300);
        $this->charge($customer, 3, 100);

        return $customer;
    }

    private function job(ChevronCustomer $customer): ChevronJob
    {
        return ChevronJob::create(['job_no' => 'JOB-'.(ChevronJob::count() + 1), 'party_name' => $customer->name, 'customer_id' => $customer->id, 'branch_id' => 5]);
    }

    private function makeCustomer(string $name): ChevronCustomer
    {
        return ChevronCustomer::create(['name' => $name, 'customer_id' => 'C'.(ChevronCustomer::count() + 1)]);
    }

    /**
     * One line for each band, in the order given.
     *
     * @param  list<array{0: float|int|null, 1?: float|int|null, 2?: float|int|null, 3?: float|int|null}>  $bands  up to, rate, fixed amount, minimum
     */
    private function rule(ChevronCustomer $customer, ?string $case, string $base, array $bands): void
    {
        foreach ($bands as $band) {
            ChevronCustomerCommissionRule::create([
                'customer_id' => $customer->id, 'sort_order' => $customer->commissionRules()->count(), 'case_label' => $case,
                'base'        => $base, 'up_to' => $band[0], 'rate' => $band[1] ?? null, 'fixed_amount' => $band[2] ?? null,
                'min_amount'  => $band[3] ?? null, 'is_sliced' => false,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $pricing  charge_basis, free_containers, vat_rate
     */
    private function charge(ChevronCustomer $customer, int $headId, float $amount, ?string $case = null, ?string $note = null, array $pricing = []): void
    {
        ChevronCustomerHeadAmount::create($pricing + [
            'customer_id' => $customer->id, 'sort_order' => $customer->headAmounts()->count(), 'expense_head_id' => $headId,
            'case_label'  => $case, 'amount' => $amount, 'note' => $note,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = new class extends User
        {
            /** @var list<string> */
            public array $granted = [];

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->granted, true);
            }
        };
        $user->granted = $permissions;

        return $user;
    }

    private function createSchema(): void
    {
        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('name');
            $table->string('customer_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('parent_job_id')->nullable();
            $table->string('no_of_container')->nullable();
            $table->decimal('assessable_value', 15, 2)->nullable();
            $table->decimal('invoice_value_2', 15, 2)->nullable();
            $table->timestamps();
        });

        $this->createCargoTables();

        // A job of another branch asks whether the active branch is the main one
        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_main')->default(false);
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(true);
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('chevron_customer_commission_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('case_label', 100)->nullable();
            $table->string('base', 20);
            $table->decimal('up_to', 15, 2)->nullable();
            $table->decimal('rate', 8, 2)->nullable();
            $table->decimal('fixed_amount', 15, 2)->nullable();
            $table->boolean('is_sliced')->default(false);
            $table->decimal('min_amount', 15, 2)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_customer_head_amounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedBigInteger('expense_head_id');
            $table->string('case_label', 100)->nullable();
            $table->decimal('amount', 15, 2);
            $table->string('charge_basis', 12)->default('consignment');
            $table->unsignedSmallInteger('free_containers')->default(0);
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        DB::table('chevron_expense_heads')->insert([
            ['id' => 1, 'name' => 'Customs Bill', 'is_active' => true],
            ['id' => 2, 'name' => 'Labour charge', 'is_active' => true],
            ['id' => 3, 'name' => 'Old head', 'is_active' => false],
        ]);
    }
}
