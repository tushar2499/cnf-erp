<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Models\Chevron\ChevronJob;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The bill page asks what the selected job's customer rule gives (context/plans/025 phase 3). Only the commission is
 * filled in by itself on the page. The endpoint also names the cases and the fixed charges of the chosen case, for the
 * case list and the "Add customer charges" button.
 */
class BillBillingSuggestionTest extends TestCase
{
    private const TABLES = [
        'chevron_customer_head_amounts', 'chevron_customer_commission_rules', 'chevron_jobs', 'chevron_expense_heads',
        'chevron_customers',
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

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function suggest(array $query): array
    {
        return app(BillController::class)->billingSuggestion(IndexBillRequest::create('/', 'GET', $query))->getData(true);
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

    private function charge(ChevronCustomer $customer, int $headId, float $amount, ?string $case = null, ?string $note = null): void
    {
        ChevronCustomerHeadAmount::create([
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
            $table->timestamps();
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
