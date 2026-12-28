<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\CustomerController;
use App\Http\Requests\Chevron\Customer\DestroyCustomerRequest;
use App\Http\Requests\Chevron\Customer\IndexCustomerRequest;
use App\Http\Requests\Chevron\Customer\ShowCustomerRequest;
use App\Http\Requests\Chevron\Customer\StoreCustomerRequest;
use App\Http\Requests\Chevron\Customer\UpdateCustomerRequest;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerBillRule;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Models\User;
use App\Services\Chevron\CustomerPrefix;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * The bill rules typed in the customer form (context/plans/024): Charge, When, Then notes kept per customer.
 */
class CustomerBillRulesTest extends TestCase
{
    private const TABLES = [
        'chevron_customer_head_amounts', 'chevron_customer_commission_rules',
        'chevron_customer_bill_rules', 'chevron_customers', 'chevron_expense_heads', 'chevron_expense_categories', 'chevron_branches',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createSchema();
        $this->signIn(1);
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_a_new_customer_is_saved_with_its_rules_in_the_order_given(): void
    {
        $this->storeCustomer('Acme', [
            ['charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1500 per M/T'],
            ['charge' => 'Agency commission', 'applies_when' => 'Machine', 'instruction' => '0.40%'],
            ['charge' => '', 'applies_when' => '', 'instruction' => 'Send the bill with the delivery challan'],
        ]);

        $rules = ChevronCustomer::firstOrFail()->billRules;

        $this->assertSame(
            ['1500 per M/T', '0.40%', 'Send the bill with the delivery challan'],
            $rules->pluck('instruction')->all()
        );
        $this->assertSame([0, 1, 2], $rules->pluck('sort_order')->all());
        $this->assertSame('Transport', $rules[0]->charge);
        $this->assertSame('LCL', $rules[0]->applies_when);
        $this->assertNull($rules[2]->charge, 'A blank charge is stored as null.');
        $this->assertNull($rules[2]->applies_when);
        $this->assertSame([1], $rules->pluck('created_by')->unique()->all());
        $this->assertSame([1], $rules->pluck('updated_by')->unique()->all());
    }

    public function test_a_form_that_sends_no_rule_information_leaves_the_rules_alone(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->makeRule($customer, 'Transport', 'LCL', '1500');

        $this->updateCustomer($customer, ['name' => 'Acme Ltd'], withRules: false);

        $this->assertSame('Acme Ltd', $customer->fresh()->name);
        $this->assertSame(1, $customer->billRules()->count());
        $this->assertSame(0, Activity::where('event', 'BILL_RULES')->count());
    }

    public function test_a_customer_saved_without_rule_rows_has_no_rules(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->makeRule($customer, 'Transport', 'LCL', '1500');
        $this->makeRule($customer, 'Commission', 'Machine', '0.40%');

        $this->updateCustomer($customer, ['name' => 'Acme'], []);

        $this->assertSame(0, $customer->billRules()->count());
        $this->assertSame(1, Activity::where('event', 'BILL_RULES')->count());
    }

    public function test_rules_can_be_changed_added_removed_and_reordered_in_one_save(): void
    {
        $customer = $this->makeCustomer('Acme');
        $transport = $this->makeRule($customer, 'Transport', 'LCL', '1500');
        $commission = $this->makeRule($customer, 'Commission', 'Machine', '0.40%');
        $labour = $this->makeRule($customer, 'Labour', '', '300');

        $this->updateCustomer($customer, ['name' => 'Acme'], [
            ['id' => $labour->id, 'charge' => 'Labour', 'applies_when' => '', 'instruction' => '350'],
            ['charge' => 'Examination', 'applies_when' => 'FCL', 'instruction' => '2000'],
            ['id'     => $transport->id, 'charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1500'],
        ]);

        $rules = $customer->billRules()->get();

        $this->assertSame(['Labour', 'Examination', 'Transport'], $rules->pluck('charge')->all());
        $this->assertSame('350', $rules[0]->instruction);
        $this->assertSame($labour->id, $rules[0]->id, 'A rule with its id stays the same row.');
        $this->assertSame($transport->id, $rules[2]->id);
        $this->assertNull(ChevronCustomerBillRule::find($commission->id), 'A rule that is not posted is deleted.');
    }

    public function test_an_unchanged_rule_keeps_its_last_editor_and_only_real_changes_name_the_user(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->signIn(1);
        $kept = $this->makeRule($customer, 'Transport', 'LCL', '1500', userId: 1);
        $edited = $this->makeRule($customer, 'Labour', '', '300', userId: 1);

        $this->signIn(2);
        $this->updateCustomer($customer, ['name' => 'Acme'], [
            ['id' => $kept->id, 'charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1500'],
            ['id'     => $edited->id, 'charge' => 'Labour', 'applies_when' => '', 'instruction' => '350'],
            ['charge' => 'Examination', 'applies_when' => '', 'instruction' => '2000'],
        ]);

        $this->assertSame(1, (int) $kept->fresh()->updated_by, 'Nothing changed in this rule.');
        $this->assertSame(2, (int) $edited->fresh()->updated_by);
        $this->assertSame(1, (int) $edited->fresh()->created_by);
        $added = $customer->billRules()->where('charge', 'Examination')->firstOrFail();
        $this->assertSame([2, 2], [(int) $added->created_by, (int) $added->updated_by]);
    }

    public function test_a_save_that_changes_no_rule_writes_no_rules_log(): void
    {
        $customer = $this->makeCustomer('Acme');
        $rule = $this->makeRule($customer, 'Transport', 'LCL', '1500');

        $this->updateCustomer($customer, ['name' => 'Acme'], [
            ['id' => $rule->id, 'charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1500'],
        ]);

        $this->assertSame(0, Activity::where('event', 'BILL_RULES')->count());
    }

    public function test_the_rules_log_names_the_old_and_new_rule_text(): void
    {
        $customer = $this->makeCustomer('Acme');
        $rule = $this->makeRule($customer, 'Transport', 'LCL', '1500');

        $this->updateCustomer($customer, ['name' => 'Acme'], [
            ['id' => $rule->id, 'charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1800'],
            ['charge' => 'Labour', 'applies_when' => '', 'instruction' => '300'],
        ]);

        $activity = Activity::where('event', 'BILL_RULES')->firstOrFail();

        $this->assertSame('chevron_customer', $activity->log_name);
        $this->assertSame('Updated bill rules: Acme', $activity->description);
        $this->assertSame('Charge Transport, When LCL, Then 1500', $activity->properties['old']['bill_rules']);
        $this->assertSame(
            'Charge Transport, When LCL, Then 1800; Charge Labour, Then 300',
            $activity->properties['attributes']['bill_rules']
        );
    }

    public function test_a_new_customer_with_rules_writes_a_rules_log(): void
    {
        $this->storeCustomer('Acme', [['charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1500']]);

        $activity = Activity::where('event', 'BILL_RULES')->firstOrFail();

        $this->assertSame('', $activity->properties['old']['bill_rules']);
        $this->assertSame('Charge Transport, When LCL, Then 1500', $activity->properties['attributes']['bill_rules']);
    }

    public function test_rows_with_nothing_in_them_are_dropped_and_text_is_trimmed(): void
    {
        $customer = $this->makeCustomer('Acme');

        $this->updateCustomer($customer, ['name' => 'Acme'], [
            ['charge' => '  ', 'applies_when' => '', 'instruction' => ''],
            ['charge' => '  Transport  ', 'applies_when' => ' LCL ', 'instruction' => '  1500 '],
            ['charge' => null, 'applies_when' => null, 'instruction' => null],
        ]);

        $rules = $customer->billRules()->get();

        $this->assertCount(1, $rules);
        $this->assertSame(['Transport', 'LCL', '1500'], [$rules[0]->charge, $rules[0]->applies_when, $rules[0]->instruction]);
        $this->assertSame(0, $rules[0]->sort_order, 'Dropped rows do not leave a gap.');
    }

    public function test_the_then_text_is_required_when_a_row_has_anything_else(): void
    {
        $customer = $this->makeCustomer('Acme');

        $errors = $this->updateCustomerExpectingErrors($customer, [
            ['charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => ''],
        ]);

        $this->assertSame('Fill the "Then" text of the rule, or remove the row.', $errors['bill_rules.0.instruction'][0]);
        $this->assertSame(0, $customer->billRules()->count());
    }

    public function test_each_rule_text_has_a_length_limit(): void
    {
        $customer = $this->makeCustomer('Acme');

        $errors = $this->updateCustomerExpectingErrors($customer, [
            ['charge' => str_repeat('c', 151), 'applies_when' => str_repeat('w', 256), 'instruction' => str_repeat('t', 501)],
        ]);

        $this->assertSame(
            ['bill_rules.0.charge', 'bill_rules.0.applies_when', 'bill_rules.0.instruction'],
            array_keys($errors)
        );

        $this->updateCustomer($customer, ['name' => 'Acme'], [
            ['charge' => str_repeat('c', 150), 'applies_when' => str_repeat('w', 255), 'instruction' => str_repeat('t', 500)],
        ]);
        $this->assertSame(1, $customer->billRules()->count(), 'The limits themselves are allowed.');
    }

    public function test_a_customer_can_have_one_hundred_rules_but_not_more(): void
    {
        $customer = $this->makeCustomer('Acme');
        $row = fn (int $n) => ['charge' => 'Charge '.$n, 'applies_when' => '', 'instruction' => 'Do '.$n];

        $errors = $this->updateCustomerExpectingErrors($customer, array_map($row, range(1, 101)));
        $this->assertSame('A customer can have at most 100 bill rules.', $errors['bill_rules'][0]);
        $this->assertSame(0, $customer->billRules()->count());

        $this->updateCustomer($customer, ['name' => 'Acme'], array_map($row, range(1, 100)));
        $this->assertSame(100, $customer->billRules()->count());
    }

    public function test_the_id_of_another_customers_rule_never_changes_that_rule(): void
    {
        $acme = $this->makeCustomer('Acme');
        $other = $this->makeCustomer('Other');
        $foreign = $this->makeRule($other, 'Transport', 'LCL', '1500');

        $this->updateCustomer($acme, ['name' => 'Acme'], [
            ['id' => $foreign->id, 'charge' => 'Hacked', 'applies_when' => '', 'instruction' => 'Changed'],
        ]);

        $this->assertSame('1500', $foreign->fresh()->instruction);
        $this->assertSame($other->id, (int) $foreign->fresh()->customer_id);
        $this->assertSame(['Changed'], $acme->billRules()->pluck('instruction')->all(), 'It is a new rule of this customer.');
        $this->assertSame(1, $other->billRules()->count());
    }

    public function test_a_failed_rules_save_rolls_the_whole_customer_update_back(): void
    {
        $customer = $this->makeCustomer('Acme');
        Schema::drop('chevron_customer_bill_rules');

        try {
            $this->updateCustomer($customer, ['name' => 'Renamed'], [['charge' => 'Transport', 'applies_when' => '', 'instruction' => '1500']]);
            $this->fail('The rules save should have failed.');
        } catch (QueryException) {
            // expected: the rules table is gone
        }

        $this->assertSame('Acme', $customer->fresh()->name);
        $this->assertSame(0, Activity::where('description', 'like', 'Updated customer%')->count());
    }

    public function test_the_customer_form_data_carries_the_rules_in_order(): void
    {
        $customer = $this->makeCustomer('Acme');
        $first = $this->makeRule($customer, 'Transport', 'LCL', '1500');
        $this->makeRule($customer, 'Labour', '', '300');
        $other = $this->makeCustomer('Other');
        $this->makeRule($other, 'Not mine', '', 'x');

        $data = app(CustomerController::class)
            ->show($this->resolved(ShowCustomerRequest::class, 'GET', []), $customer)
            ->getData(true);

        $this->assertSame(['Transport', 'Labour'], array_column($data['bill_rules'], 'charge'));
        $this->assertSame(
            ['id', 'charge', 'applies_when', 'instruction'],
            array_keys($data['bill_rules'][0]),
            'Only what the form needs: no customer id, order or audit columns.'
        );
        $this->assertSame($first->id, $data['bill_rules'][0]['id']);
    }

    public function test_rules_are_deleted_with_their_customer(): void
    {
        $customer = $this->makeCustomer('Acme');
        $other = $this->makeCustomer('Other');
        $this->makeRule($customer, 'Transport', 'LCL', '1500');
        $this->makeRule($other, 'Labour', '', '300');

        app(CustomerController::class)->destroy($this->resolved(DestroyCustomerRequest::class, 'DELETE', []), $customer);

        $this->assertSame(['Labour'], ChevronCustomerBillRule::pluck('charge')->all());
    }

    public function test_copy_from_lists_only_customers_that_have_rules_and_leaves_out_the_one_being_edited(): void
    {
        $acme = $this->makeCustomer('Acme Traders');
        $beta = $this->makeCustomer('Beta Foods');
        $this->makeCustomer('No Rules Ltd');
        $this->makeRule($acme, 'Transport', 'LCL', '1500');
        $this->makeRule($acme, 'Labour', '', '300');
        $this->makeRule($beta, 'Transport', '', '900');

        $names = fn (array $query) => array_column($this->sources($query), 'text');

        $this->assertSame(['Acme Traders (2)', 'Beta Foods (1)'], $names([]));
        $this->assertSame(['Beta Foods (1)'], $names(['exclude' => $acme->id]));
        $this->assertSame(['Beta Foods (1)'], $names(['q' => 'foods']));
        $this->assertSame([], $names(['q' => 'rules']), 'A customer without rules is never offered.');
        $this->assertSame([], $names(['q' => '%']), 'A percent sign is text, not a wildcard.');
    }

    public function test_copy_from_gives_the_rules_without_their_ids(): void
    {
        $acme = $this->makeCustomer('Acme');
        $this->makeRule($acme, 'Transport', 'LCL', '1500');
        $this->makeRule($acme, 'Labour', '', '300');

        $data = app(CustomerController::class)
            ->billRulesOf($this->resolved(IndexCustomerRequest::class, 'GET', []), $acme)
            ->getData(true);

        $this->assertSame([
            ['charge' => 'Transport', 'applies_when' => 'LCL', 'instruction' => '1500'],
            ['charge' => 'Labour', 'applies_when' => null, 'instruction' => '300'],
        ], $data['rules']);
    }

    public function test_copy_from_also_gives_the_commission_rows_and_the_fixed_charges_without_their_ids(): void
    {
        $acme = $this->makeCustomer('Acme');
        $this->makeRule($acme, 'Labour', '', '300');
        $this->makeCommission($acme, 'Machine', 'INVOICE VALUE', 1000000, 0.5, null, 3000);
        $this->makeCommission($acme, 'Machine', 'INVOICE VALUE', null, 0.25);
        $this->makeCommission($acme, 'Diagnostics', 'INVOICE VALUE', null, null, 5000);
        $head = $this->makeHead('LABOUR CHARGE');
        $this->makeCharge($acme, $head, 500, 'LCL', 'per consignment');
        $this->makeCharge($acme, $head, 1500, 'FCL');

        $data = app(CustomerController::class)
            ->billRulesOf($this->resolved(IndexCustomerRequest::class, 'GET', []), $acme)
            ->getData(true);

        $this->assertSame([['charge' => 'Labour', 'applies_when' => null, 'instruction' => '300']], $data['rules']);
        $this->assertEquals([
            ['case_label' => 'Machine', 'base' => 'INVOICE VALUE', 'up_to' => 1000000, 'rate' => 0.5, 'fixed_amount' => null, 'min_amount' => 3000, 'is_sliced' => false],
            ['case_label' => 'Machine', 'base' => 'INVOICE VALUE', 'up_to' => null, 'rate' => 0.25, 'fixed_amount' => null, 'min_amount' => null, 'is_sliced' => false],
            ['case_label' => 'Diagnostics', 'base' => 'INVOICE VALUE', 'up_to' => null, 'rate' => null, 'fixed_amount' => 5000, 'min_amount' => null, 'is_sliced' => false],
        ], $data['commission_rules']);
        $expenseHead = ['id' => $head, 'name' => 'LABOUR CHARGE', 'expense_category_id' => 1, 'expense_category' => ['id' => 1, 'name' => 'Labour']];
        $this->assertEquals([
            ['expense_head_id' => $head, 'expense_head' => $expenseHead, 'case_label' => 'LCL', 'amount' => 500, 'charge_basis' => 'consignment', 'free_containers' => 0, 'vat_rate' => null, 'note' => 'per consignment'],
            ['expense_head_id' => $head, 'expense_head' => $expenseHead, 'case_label' => 'FCL', 'amount' => 1500, 'charge_basis' => 'consignment', 'free_containers' => 0, 'vat_rate' => null, 'note' => null],
        ], $data['head_amounts']);
    }

    public function test_copy_from_offers_a_customer_that_has_only_commission_rows_or_only_fixed_charges_and_counts_all_kinds(): void
    {
        $notes = $this->makeCustomer('Notes Only');
        $commission = $this->makeCustomer('Commission Only');
        $charges = $this->makeCustomer('Charges Only');
        $all = $this->makeCustomer('All Three');
        $this->makeCustomer('Nothing');
        $head = $this->makeHead('LABOUR CHARGE');
        $this->makeRule($notes, 'Labour', '', '300');
        $this->makeCommission($commission, null, 'ASSESSABLE', null, 0.25, null, 5000);
        $this->makeCharge($charges, $head, 500);
        $this->makeRule($all, 'Labour', '', '300');
        $this->makeCommission($all, null, 'ASSESSABLE', null, 0.25);
        $this->makeCharge($all, $head, 500);
        $this->makeCharge($all, $head, 1500, 'FCL');

        $this->assertSame(['All Three (4)', 'Charges Only (1)', 'Commission Only (1)', 'Notes Only (1)'], array_column($this->sources([]), 'text'));
        $this->assertSame(['Charges Only (1)', 'Commission Only (1)', 'Notes Only (1)'], array_column($this->sources(['exclude' => $all->id]), 'text'));
    }

    public function test_the_customer_list_counts_every_kind_of_rule_and_sorts_by_that_total(): void
    {
        $notes = $this->makeCustomer('Notes');
        $mixed = $this->makeCustomer('Mixed');
        $this->makeCustomer('None');
        $head = $this->makeHead('LABOUR CHARGE');
        $this->makeRule($notes, 'Labour', '', '300');
        $this->makeRule($mixed, 'Labour', '', '300');
        $this->makeCommission($mixed, null, 'ASSESSABLE', null, 0.25, null, 5000);
        $this->makeCharge($mixed, $head, 500);

        $rows = collect($this->customerList()['data'])->keyBy('name');

        $this->assertStringContainsString('title="3 bill rules">3</span>', $rows['Mixed']['bill_rules']);
        $this->assertStringContainsString('title="1 bill rule">1</span>', $rows['Notes']['bill_rules']);
        $this->assertSame('<span class="text-muted">0</span>', $rows['None']['bill_rules']);
        $this->assertSame(['Mixed', 'Notes', 'None'], array_column($this->customerList(['order' => [['column' => 8, 'dir' => 'desc']]])['data'], 'name'));
        $this->assertSame(['None', 'Notes', 'Mixed'], array_column($this->customerList(['order' => [['column' => 8, 'dir' => 'asc']]])['data'], 'name'));
    }

    public function test_the_customer_list_shows_how_many_bill_rules_each_customer_has(): void
    {
        $acme = $this->makeCustomer('Acme');
        $other = $this->makeCustomer('Other');
        $this->makeCustomer('None');
        $this->makeRule($acme, 'Transport', 'LCL', '1500');
        $this->makeRule($acme, 'Labour', '', '300');
        $this->makeRule($other, 'Labour', '', '300');

        $rows = collect($this->customerList()['data'])->keyBy('name');

        $this->assertStringContainsString('title="2 bill rules">2</span>', $rows['Acme']['bill_rules']);
        $this->assertStringContainsString('title="1 bill rule">1</span>', $rows['Other']['bill_rules'], 'One rule reads singular.');
        $this->assertSame('<span class="text-muted">0</span>', $rows['None']['bill_rules']);
    }

    public function test_the_customer_list_can_be_sorted_by_the_number_of_bill_rules(): void
    {
        $acme = $this->makeCustomer('Acme');
        $other = $this->makeCustomer('Other');
        $this->makeCustomer('None');
        $this->makeRule($acme, 'Transport', 'LCL', '1500');
        $this->makeRule($acme, 'Labour', '', '300');
        $this->makeRule($other, 'Labour', '', '300');

        $most = $this->customerList(['order' => [['column' => 8, 'dir' => 'desc']]]);
        $fewest = $this->customerList(['order' => [['column' => 8, 'dir' => 'asc']]]);

        $this->assertSame(['Acme', 'Other', 'None'], array_column($most['data'], 'name'));
        $this->assertSame(['None', 'Other', 'Acme'], array_column($fewest['data'], 'name'));
        $this->assertSame(3, $most['recordsTotal'], 'The count column does not change how many customers there are.');
    }

    /**
     * The list the page's DataTable asks for, as the browser sends it.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function customerList(array $extra = []): array
    {
        $names = ['DT_RowIndex', 'action', 'customer_id', 'name', 'mobile', 'branch_name', 'pay_type', 'advance_balance', 'bill_rules', 'status_badge'];
        $sortable = ['name', 'bill_rules'];
        $columns = array_map(fn (string $column) => [
            'data'       => $column,
            'name'       => ['branch_name' => 'branch.name', 'status_badge' => 'status'][$column] ?? $column,
            'searchable' => 'false',
            'orderable'  => in_array($column, $sortable, true) ? 'true' : 'false',
            'search'     => ['value' => '', 'regex' => 'false'],
        ], $names);

        $request = IndexCustomerRequest::create('/', 'GET', $extra + [
            'draw'   => 1, 'start' => 0, 'length' => 50, 'columns' => $columns,
            'search' => ['value' => '', 'regex' => 'false'],
        ]);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->setUserResolver(fn () => auth()->user());
        app()->instance('request', $request);
        app()->forgetInstance('datatables.request');

        return app(CustomerController::class)->index($request)->getData(true);
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     */
    private function storeCustomer(string $name, array $rules): void
    {
        $request = $this->resolved(StoreCustomerRequest::class, 'POST', [
            'id_prefix'          => 'CUS-',
            'name'               => $name,
            'prefix'             => CustomerPrefix::unique($name),
            'bill_rules'         => $rules,
            'bill_rules_present' => 1,
        ]);

        app(CustomerController::class)->store($request);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<array<string, mixed>>  $rules  Rule rows to send. An empty list means "no rules". With $withRules false the form sends no rule information at all.
     */
    private function updateCustomer(ChevronCustomer $customer, array $fields, array $rules = [], bool $withRules = true): void
    {
        $payload = $fields + ['prefix' => $customer->prefix] + ($withRules ? ['bill_rules' => $rules, 'bill_rules_present' => 1] : []);

        app(CustomerController::class)->update($this->resolved(UpdateCustomerRequest::class, 'PUT', $payload, $customer), $customer);
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return array<string, list<string>>
     */
    private function updateCustomerExpectingErrors(ChevronCustomer $customer, array $rules): array
    {
        try {
            $this->updateCustomer($customer, ['name' => $customer->name], $rules);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('Expected a validation error.');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array{id: int, text: string}>
     */
    private function sources(array $query): array
    {
        return app(CustomerController::class)
            ->billRuleSources($this->resolved(IndexCustomerRequest::class, 'GET', $query))
            ->getData(true)['results'];
    }

    /**
     * Builds a request the way the container does: authorised, then validated.
     *
     * @template T of FormRequest
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $payload
     * @return T
     */
    private function resolved(string $class, string $method, array $payload, ?ChevronCustomer $routeCustomer = null): FormRequest
    {
        $request = $class::create('/', $method, $payload);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => auth()->user());

        if ($routeCustomer !== null) {
            $request->setRouteResolver(fn () => new class($routeCustomer)
            {
                public function __construct(private ChevronCustomer $customer) {}

                public function parameter(string $name, mixed $default = null): mixed
                {
                    return $name === 'customer' ? $this->customer : $default;
                }
            });
        }

        $request->validateResolved();

        return $request;
    }

    private function signIn(int $id): void
    {
        $user = new class extends User
        {
            public function hasPermission(string $permission): bool
            {
                return true;
            }
        };

        $this->actingAs($user->forceFill(['id' => $id, 'name' => 'User '.$id]));
    }

    private function makeCustomer(string $name): ChevronCustomer
    {
        return ChevronCustomer::create(['id_prefix' => 'CUS-', 'customer_id' => 'CUS-'.str_pad((string) (ChevronCustomer::count() + 1), 6, '0', STR_PAD_LEFT), 'name' => $name]);
    }

    private function makeRule(ChevronCustomer $customer, string $charge, string $when, string $then, int $userId = 1): ChevronCustomerBillRule
    {
        return ChevronCustomerBillRule::create([
            'customer_id'  => $customer->id,
            'sort_order'   => $customer->billRules()->count(),
            'charge'       => $charge === '' ? null : $charge,
            'applies_when' => $when === '' ? null : $when,
            'instruction'  => $then,
            'created_by'   => $userId,
            'updated_by'   => $userId,
        ]);
    }

    private function makeCommission(ChevronCustomer $customer, ?string $case, string $base, int|float|null $upTo, int|float|null $rate, int|float|null $fixed = null, int|float|null $minimum = null): void
    {
        ChevronCustomerCommissionRule::create([
            'customer_id' => $customer->id, 'sort_order' => $customer->commissionRules()->count(), 'case_label' => $case,
            'base'        => $base, 'up_to' => $upTo, 'rate' => $rate, 'fixed_amount' => $fixed, 'min_amount' => $minimum, 'is_sliced' => false,
        ]);
    }

    private function makeHead(string $name): int
    {
        $categoryId = DB::table('chevron_expense_categories')->insertGetId(['name' => 'Labour']);

        return DB::table('chevron_expense_heads')->insertGetId(['name' => $name, 'expense_category_id' => $categoryId, 'is_bill' => true, 'is_active' => true]);
    }

    private function makeCharge(ChevronCustomer $customer, int $headId, int|float $amount, ?string $case = null, ?string $note = null): void
    {
        ChevronCustomerHeadAmount::create([
            'customer_id' => $customer->id, 'sort_order' => $customer->headAmounts()->count(), 'expense_head_id' => $headId,
            'case_label'  => $case, 'amount' => $amount, 'note' => $note,
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable();

            foreach ([
                'id_prefix', 'customer_id', 'name', 'owner_name', 'address', 'phone', 'fax', 'mobile', 'email',
                'sales_person', 'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid', 'contact_person_details',
                'country', 'division', 'district', 'city', 'region', 'customer_id_reference', 'postal_code', 'pay_type',
                'portal_password', 'status', 'taxscope', 'prefix', 'bill_format',
            ] as $column) {
                $table->string($column)->nullable();
            }

            $table->unsignedBigInteger('branch_id')->nullable();

            foreach (['discount', 'commission', 'credit_limit', 'security_deposit', 'advance_balance'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }

            $table->integer('limit_days')->default(0);
            $table->integer('maturity_days')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_customer_bill_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('chevron_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('charge', 150)->nullable();
            $table->string('applies_when', 255)->nullable();
            $table->string('instruction', 500);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // The edit form data (show) also loads the commission rows and the fixed charges of the customer (context/plans/025 and 026).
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
            $table->foreignId('expense_head_id')->constrained('chevron_expense_heads')->cascadeOnDelete();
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
    }
}
