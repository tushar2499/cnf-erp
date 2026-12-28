<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\CustomerController;
use App\Http\Requests\Chevron\Customer\IndexCustomerRequest;
use App\Http\Requests\Chevron\Customer\ShowCustomerRequest;
use App\Http\Requests\Chevron\Customer\StoreCustomerRequest;
use App\Http\Requests\Chevron\Customer\UpdateCustomerRequest;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Models\User;
use App\Services\Chevron\CustomerPrefix;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * The commission rows and fixed charges typed in the customer form (context/plans/025 and 026): what the requests
 * accept, what the controller saves and logs, and what the edit form gets back.
 */
class CustomerBillingRulesFormTest extends TestCase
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

        foreach (['Clearing', 'Labour', 'Storage'] as $name) {
            DB::table('chevron_expense_categories')->insert(['name' => $name]);
        }

        // 1 and 2 are active bill heads (categories 1 and 2), 3 is not a bill head, 4 is turned off (both in category 3).
        foreach ([['Customs Bill', 1, 1, 1], ['Labour charge', 1, 1, 2], ['Wharf rent', 0, 1, 3], ['Old head', 1, 0, 3]] as [$name, $isBill, $isActive, $categoryId]) {
            DB::table('chevron_expense_heads')->insert(['name' => $name, 'expense_category_id' => $categoryId, 'is_bill' => $isBill, 'is_active' => $isActive]);
        }
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_a_new_customer_is_saved_with_its_commission_rows_and_fixed_charges_in_order(): void
    {
        $this->storeCustomer('Acme', [
            'commission_rules' => [
                $this->rule(['case_label' => 'Machine', 'rate' => '0.25', 'min_amount' => '3000']),
                $this->rule(['case_label' => '', 'base' => 'ASSESSABLE', 'fixed_amount' => '5000']),
            ],
            'head_amounts' => [
                ['expense_head_id' => 2, 'case_label' => 'LCL', 'amount' => '500', 'note' => 'per consignment'],
                ['expense_head_id' => 1, 'case_label' => '', 'amount' => '1500.50', 'note' => ''],
            ],
        ]);

        $customer = ChevronCustomer::firstOrFail();
        $rules = $customer->commissionRules()->get();
        $this->assertSame(['Machine', null], $rules->pluck('case_label')->all());
        $this->assertSame(['INVOICE VALUE', 'ASSESSABLE'], $rules->pluck('base')->all());
        $this->assertEquals(3000, $rules[0]->min_amount);
        $this->assertEquals(0.25, $rules[0]->rate);
        $this->assertNull($rules[0]->fixed_amount);
        $this->assertEquals(5000, $rules[1]->fixed_amount);
        $this->assertNull($rules[1]->rate);
        $this->assertSame([1, 1], $rules->pluck('created_by')->all());

        $heads = $customer->headAmounts()->get();
        $this->assertSame([2, 1], $heads->pluck('expense_head_id')->all());
        $this->assertSame(['LCL', null], $heads->pluck('case_label')->all());
        $this->assertEquals([500, 1500.5], $heads->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
        $this->assertSame(['per consignment', null], $heads->pluck('note')->all());
    }

    public function test_a_form_that_sends_no_rule_flags_leaves_both_kinds_alone(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [$this->rule(['rate' => '0.25'])], [['expense_head_id' => 1, 'amount' => '100']]);

        $this->updateCustomer($customer, ['name' => 'Acme Ltd']);

        $this->assertSame('Acme Ltd', $customer->fresh()->name);
        $this->assertSame(1, $customer->commissionRules()->count());
        $this->assertSame(1, $customer->headAmounts()->count());
    }

    public function test_a_flag_with_no_rows_clears_that_kind_only(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [$this->rule(['rate' => '0.25'])], [['expense_head_id' => 1, 'amount' => '100']]);

        $this->updateCustomer($customer, ['name' => 'Acme', 'commission_rules_present' => 1]);

        $this->assertSame(0, $customer->commissionRules()->count());
        $this->assertSame(1, $customer->headAmounts()->count(), 'The fixed charges were not mentioned.');

        $this->updateCustomer($customer, ['name' => 'Acme', 'head_amounts_present' => 1]);

        $this->assertSame(0, $customer->headAmounts()->count());
    }

    public function test_rows_with_nothing_in_them_are_dropped_and_text_is_trimmed(): void
    {
        $customer = $this->makeCustomer('Acme');

        $this->saveRules($customer, [
            $this->rule(['case_label' => '  ']),
            $this->rule(['case_label' => '  Machine  ', 'rate' => '0.25']),
        ], [
            ['expense_head_id' => '', 'case_label' => '', 'amount' => '', 'note' => ''],
            ['expense_head_id' => 1, 'case_label' => ' LCL ', 'amount' => '100', 'note' => ' x '],
        ]);

        $rules = $customer->commissionRules()->get();
        $this->assertCount(1, $rules);
        $this->assertSame('Machine', $rules[0]->case_label);
        $this->assertSame(0, $rules[0]->sort_order, 'Dropped rows leave no gap.');

        $head = $customer->headAmounts()->get();
        $this->assertCount(1, $head);
        $this->assertSame(['LCL', 'x'], [$head[0]->case_label, $head[0]->note]);
    }

    public function test_a_fixed_charge_can_be_saved_without_an_amount(): void
    {
        $customer = $this->makeCustomer('Acme');

        $this->saveRules($customer, [], [
            ['expense_head_id' => 1, 'case_label' => '', 'amount' => '', 'note' => 'amount decided per job'],
            ['expense_head_id' => 2, 'case_label' => 'LCL', 'amount' => '500', 'note' => ''],
        ]);

        $charges = $customer->headAmounts()->get();
        $this->assertSame([1, 2], $charges->pluck('expense_head_id')->all());
        $this->assertEquals([0, 500], $charges->pluck('amount')->map(fn ($amount) => (float) $amount)->all(), 'No amount is saved as 0.00.');
        $this->assertSame('amount decided per job', $charges[0]->note);
    }

    public function test_the_commission_log_names_the_old_and_new_rule_in_words(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [$this->rule(['case_label' => 'Machine', 'rate' => '0.25'])]);
        $log = fn () => Activity::where('event', 'COMMISSION_RULES')->orderBy('id')->get();

        $this->assertCount(1, $log(), 'A new customer rule is logged once.');
        $this->assertSame('', $log()[0]->properties['old']['commission_rules']);
        $this->assertSame('Machine: 0.25% of invoice value', $log()[0]->properties['attributes']['commission_rules']);
        $this->assertSame('Updated commission rules: Acme', $log()[0]->description);

        $saved = $customer->commissionRules()->firstOrFail();
        $this->updateCustomer($customer, ['name' => 'Acme', 'commission_rules_present' => 1, 'commission_rules' => [
            $this->rule(['id' => $saved->id, 'case_label' => 'Machine', 'rate' => '0.25', 'min_amount' => '3000']),
        ]]);

        $this->assertCount(2, $log());
        $this->assertSame('Machine: 0.25% of invoice value', $log()[1]->properties['old']['commission_rules']);
        $this->assertSame('Machine: 0.25% of invoice value, minimum 3,000', $log()[1]->properties['attributes']['commission_rules']);
    }

    public function test_the_commission_log_reads_the_rows_of_one_condition_as_bands(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [
            $this->rule(['case_label' => 'Machine', 'rate' => '0.5']),
            $this->rule(['case_label' => 'Machine', 'up_to' => '1000000', 'rate' => '0.75']),
            $this->rule(['case_label' => 'Raw', 'fixed_amount' => '5000']),
        ]);

        $activity = Activity::where('event', 'COMMISSION_RULES')->firstOrFail();

        $this->assertSame(
            'Machine: Up to 10 Lac: 0.75% of invoice value. Above 10 Lac: 0.50% of invoice value; Raw: Fixed 5,000',
            $activity->properties['attributes']['commission_rules'],
        );
    }

    public function test_the_fixed_charges_log_names_the_old_and_new_rows(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [], [['expense_head_id' => 1, 'case_label' => 'LCL', 'amount' => '500']]);

        $activity = Activity::where('event', 'HEAD_AMOUNTS')->firstOrFail();

        $this->assertSame('Updated fixed charge amounts: Acme', $activity->description);
        $this->assertSame('', $activity->properties['old']['head_amounts']);
        $this->assertSame('Customs Bill, case LCL, amount 500.00', $activity->properties['attributes']['head_amounts']);
    }

    public function test_saving_the_same_rules_again_writes_no_log(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [$this->rule(['rate' => '0.25'])], [['expense_head_id' => 1, 'amount' => '500']]);
        $rule = $customer->commissionRules()->firstOrFail();
        $head = $customer->headAmounts()->firstOrFail();

        Activity::query()->delete();
        $this->saveRules($customer, [
            $this->rule(['id' => $rule->id, 'rate' => '0.25']),
        ], [['id' => $head->id, 'expense_head_id' => 1, 'amount' => '500.00']]);

        $this->assertSame(0, Activity::whereIn('event', ['COMMISSION_RULES', 'HEAD_AMOUNTS'])->count());
    }

    public function test_a_failed_rules_save_rolls_the_whole_customer_update_back(): void
    {
        $customer = $this->makeCustomer('Acme');
        Schema::drop('chevron_customer_head_amounts');

        try {
            $this->updateCustomer($customer, ['name' => 'Renamed', 'head_amounts_present' => 1, 'head_amounts' => [['expense_head_id' => 1, 'amount' => '500']]]);
            $this->fail('The charges save should have failed.');
        } catch (QueryException) {
            // expected: the table is gone
        }

        $this->assertSame('Acme', $customer->fresh()->name);
    }

    public function test_the_customer_form_data_carries_commission_rows_and_charges_with_the_head_name(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [
            $this->rule(['case_label' => 'Raw', 'is_sliced' => '1', 'up_to' => '1000000', 'rate' => '0.75']),
            $this->rule(['case_label' => 'Raw', 'is_sliced' => '1', 'rate' => '0.5']),
        ], [['expense_head_id' => 2, 'amount' => '300', 'note' => 'n']]);
        $other = $this->makeCustomer('Other');
        $this->saveRules($other, [$this->rule(['case_label' => 'Not mine', 'rate' => '9'])], [['expense_head_id' => 1, 'amount' => '9']]);

        $data = app(CustomerController::class)->show($this->resolved(ShowCustomerRequest::class, 'GET', []), $customer)->getData(true);

        $this->assertCount(2, $data['commission_rules']);
        $row = $data['commission_rules'][0];
        $this->assertSame(['id', 'case_label', 'base', 'up_to', 'rate', 'fixed_amount', 'is_sliced', 'min_amount'], array_keys($row), 'No customer id, order or audit columns.');
        $this->assertTrue($row['is_sliced']);
        $this->assertEquals([0.75, 0.5], array_map('floatval', array_column($data['commission_rules'], 'rate')));
        $this->assertCount(1, $data['head_amounts']);
        $this->assertSame('Labour charge', $data['head_amounts'][0]['expense_head']['name']);
        $this->assertSame(2, $data['head_amounts'][0]['expense_head']['expense_category_id']);
        $this->assertSame(['id' => 2, 'name' => 'Labour'], $data['head_amounts'][0]['expense_head']['expense_category']);
        $this->assertSame(['id', 'expense_head_id', 'case_label', 'amount', 'charge_basis', 'free_containers', 'vat_rate', 'note', 'expense_head'], array_keys($data['head_amounts'][0]));
    }

    public function test_an_id_of_another_customers_row_never_changes_that_row(): void
    {
        $other = $this->makeCustomer('Other');
        $this->saveRules($other, [$this->rule(['case_label' => 'Theirs', 'rate' => '9'])], [['expense_head_id' => 1, 'amount' => '9']]);
        $theirs = $other->commissionRules()->firstOrFail();
        $theirHead = $other->headAmounts()->firstOrFail();

        $customer = $this->makeCustomer('Acme');
        $this->saveRules($customer, [$this->rule(['id' => $theirs->id, 'case_label' => 'Mine', 'rate' => '1'])], [['id' => $theirHead->id, 'expense_head_id' => 1, 'amount' => '1']]);

        $this->assertSame('Theirs', $theirs->fresh()->case_label);
        $this->assertEquals(9, $theirHead->fresh()->amount);
        $this->assertSame(['Mine'], $customer->commissionRules()->pluck('case_label')->all());
        $this->assertEquals([1], $customer->headAmounts()->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
    }

    /**
     * @return array<string, array{0: list<array<string, mixed>>, 1: string}>
     */
    public static function invalidCommissionRows(): array
    {
        $row = fn (array $overrides = []) => array_merge(['case_label' => '', 'base' => 'INVOICE VALUE', 'up_to' => '', 'rate' => '0.25', 'fixed_amount' => '', 'min_amount' => '', 'is_sliced' => '0'], $overrides);

        return [
            'two general rows with no limit'      => [[$row(), $row(['rate' => '0.3'])], 'commission_rules.1.up_to'],
            'the same condition and limit twice'  => [[$row(['case_label' => 'Raw', 'up_to' => '100']), $row(['case_label' => ' raw ', 'up_to' => '100.00'])], 'commission_rules.1.up_to'],
            'no base'                             => [[$row(['base' => ''])], 'commission_rules.0.base'],
            'an unknown base'                     => [[$row(['base' => 'NET'])], 'commission_rules.0.base'],
            'a rate and a fixed amount'           => [[$row(['fixed_amount' => '500'])], 'commission_rules.0.fixed_amount'],
            'neither a rate nor a fixed amount'   => [[$row(['rate' => '', 'up_to' => '5'])], 'commission_rules.0.rate'],
            'a rate with three decimals'          => [[$row(['rate' => '0.125'])], 'commission_rules.0.rate'],
            'a rate above 100'                    => [[$row(['rate' => '100.5'])], 'commission_rules.0.rate'],
            'a negative rate'                     => [[$row(['rate' => '-1'])], 'commission_rules.0.rate'],
            'a negative up to'                    => [[$row(['up_to' => '-5'])], 'commission_rules.0.up_to'],
            'a negative fixed amount'             => [[$row(['rate' => '', 'fixed_amount' => '-5'])], 'commission_rules.0.fixed_amount'],
            'a negative minimum'                  => [[$row(['min_amount' => '-5'])], 'commission_rules.0.min_amount'],
            'a minimum with a fixed amount'       => [[$row(['rate' => '', 'fixed_amount' => '500', 'min_amount' => '100'])], 'commission_rules.0.min_amount'],
            'two bases for one condition'         => [[$row(['up_to' => '100']), $row(['base' => 'ASSESSABLE'])], 'commission_rules.1.base'],
            'each band for one row only'          => [[$row(['is_sliced' => '1'])], 'commission_rules.0.is_sliced'],
            'each band mixed in one condition'    => [[$row(['up_to' => '100', 'is_sliced' => '1']), $row()], 'commission_rules.1.is_sliced'],
            'each band with a fixed amount'       => [[$row(['up_to' => '100', 'is_sliced' => '1']), $row(['rate' => '', 'fixed_amount' => '50', 'is_sliced' => '1'])], 'commission_rules.1.fixed_amount'],
            'each band with a minimum'            => [[$row(['up_to' => '100', 'is_sliced' => '1', 'min_amount' => '10']), $row(['is_sliced' => '1'])], 'commission_rules.0.min_amount'],
            'more than 50 rows'                   => [array_map(fn ($i) => $row(['case_label' => "Case $i"]), range(0, 50)), 'commission_rules'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    #[DataProvider('invalidCommissionRows')]
    public function test_commission_rows_that_make_no_sense_are_refused(array $rows, string $errorKey): void
    {
        $errors = $this->saveExpectingErrors(['name' => 'Acme', 'commission_rules_present' => 1, 'commission_rules' => $rows]);

        $this->assertArrayHasKey($errorKey, $errors);
        $this->assertSame(0, ChevronCustomerCommissionRule::count());
    }

    public function test_good_bands_are_accepted_in_any_order_and_the_same_limit_may_be_used_by_two_conditions(): void
    {
        $customer = $this->makeCustomer('Acme');

        $this->saveRules($customer, [
            $this->rule(['case_label' => 'Slices', 'is_sliced' => '1', 'up_to' => '3000000', 'rate' => '0.5']),
            $this->rule(['case_label' => 'Slices', 'is_sliced' => '1', 'rate' => '0.25']),
            $this->rule(['case_label' => 'Slices', 'is_sliced' => '1', 'up_to' => '1000000', 'rate' => '0.75']),
            $this->rule(['case_label' => 'Bands', 'up_to' => '1000000', 'fixed_amount' => '3000']),
            $this->rule(['case_label' => 'Bands', 'rate' => '0.3', 'min_amount' => '4000']),
            $this->rule(['case_label' => 'Other', 'up_to' => '1000000', 'rate' => '0.4']),
        ]);

        $this->assertSame(6, $customer->commissionRules()->count());
    }

    /**
     * @return array<string, array{0: list<array<string, mixed>>, 1: string}>
     */
    public static function invalidHeadAmounts(): array
    {
        $row = fn (array $overrides = []) => array_merge(['expense_head_id' => 1, 'case_label' => '', 'amount' => '500', 'note' => ''], $overrides);

        return [
            'no head'                        => [[$row(['expense_head_id' => ''])], 'head_amounts.0.expense_head_id'],
            'a head that is not a bill head' => [[$row(['expense_head_id' => 3])], 'head_amounts.0.expense_head_id'],
            'a head that is turned off'      => [[$row(['expense_head_id' => 4])], 'head_amounts.0.expense_head_id'],
            'a head that does not exist'     => [[$row(['expense_head_id' => 99])], 'head_amounts.0.expense_head_id'],
            'a negative amount'              => [[$row(['amount' => '-1'])], 'head_amounts.0.amount'],
            'three decimals'                 => [[$row(['amount' => '1.005'])], 'head_amounts.0.amount'],
            'the same head twice'            => [[$row(), $row()], 'head_amounts.1.expense_head_id'],
            'the same head and case twice'   => [[$row(['case_label' => 'LCL']), $row(['case_label' => ' lcl '])], 'head_amounts.1.expense_head_id'],
            'a long note'                    => [[$row(['note' => str_repeat('x', 256)])], 'head_amounts.0.note'],
            'an unknown basis'               => [[$row(['charge_basis' => 'truck'])], 'head_amounts.0.charge_basis'],
            'half a free container'          => [[$row(['charge_basis' => 'container', 'free_containers' => '1.5'])], 'head_amounts.0.free_containers'],
            'negative free containers'       => [[$row(['charge_basis' => 'container', 'free_containers' => '-1'])], 'head_amounts.0.free_containers'],
            'VAT above 100'                  => [[$row(['vat_rate' => '101'])], 'head_amounts.0.vat_rate'],
            'negative VAT'                   => [[$row(['vat_rate' => '-5'])], 'head_amounts.0.vat_rate'],
            'VAT with three decimals'        => [[$row(['vat_rate' => '15.005'])], 'head_amounts.0.vat_rate'],
            'only a VAT on a row'            => [[$row(['expense_head_id' => '', 'amount' => '', 'vat_rate' => '15'])], 'head_amounts.0.expense_head_id'],
            'more than 100 rows'             => [array_map(fn ($i) => $row(['case_label' => "Case $i"]), range(0, 100)), 'head_amounts'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    #[DataProvider('invalidHeadAmounts')]
    public function test_fixed_charges_that_make_no_sense_are_refused(array $rows, string $errorKey): void
    {
        $errors = $this->saveExpectingErrors(['name' => 'Acme', 'head_amounts_present' => 1, 'head_amounts' => $rows]);

        $this->assertArrayHasKey($errorKey, $errors);
        $this->assertSame(0, ChevronCustomerHeadAmount::count());
    }

    public function test_a_charge_keeps_its_basis_free_containers_and_vat(): void
    {
        $customer = $this->makeCustomer('Acme');

        $this->saveRules($customer, [], [
            ['expense_head_id' => 1, 'case_label' => 'FCL', 'amount' => '3304.35', 'charge_basis' => 'container', 'free_containers' => '1', 'vat_rate' => '15'],
            // Free containers mean nothing for the whole consignment, and a VAT of 0 is no VAT
            ['expense_head_id' => 2, 'case_label' => 'FCL', 'amount' => '5700', 'charge_basis' => 'consignment', 'free_containers' => '3', 'vat_rate' => '0'],
            // A row saved without the three fields is for the whole consignment
            ['expense_head_id' => 1, 'case_label' => 'LCL', 'amount' => '100'],
        ]);

        $charges = $customer->headAmounts()->get();
        $this->assertSame(['container', 'consignment', 'consignment'], $charges->pluck('charge_basis')->all());
        $this->assertSame([1, 0, 0], $charges->pluck('free_containers')->all());
        $this->assertSame(['15.00', null, null], $charges->pluck('vat_rate')->all());
        $this->assertSame(['per container after 1', null, null], $charges->map->basisText()->all());

        $this->assertStringContainsString(
            'Customs Bill, case FCL, amount 3,304.35, per container after 1, VAT 15%',
            Activity::where('event', 'HEAD_AMOUNTS')->firstOrFail()->properties['attributes']['head_amounts'],
        );
    }

    public function test_the_same_head_may_have_an_amount_for_each_case(): void
    {
        $customer = $this->makeCustomer('Acme');

        $this->saveRules($customer, [], [
            ['expense_head_id' => 1, 'case_label' => '', 'amount' => '1500'],
            ['expense_head_id' => 1, 'case_label' => 'LCL', 'amount' => '500'],
        ]);

        $this->assertSame(2, $customer->headAmounts()->count());
    }

    public function test_a_head_turned_off_later_does_not_block_saving_a_customer_that_already_has_it(): void
    {
        $customer = $this->makeCustomer('Acme');
        ChevronCustomerHeadAmount::create(['customer_id' => $customer->id, 'sort_order' => 0, 'expense_head_id' => 4, 'amount' => 700]);
        $saved = $customer->headAmounts()->firstOrFail();

        $this->updateCustomer($customer, ['name' => 'Acme', 'head_amounts_present' => 1, 'head_amounts' => [
            ['id' => $saved->id, 'expense_head_id' => 4, 'amount' => '800'],
        ]], routeCustomer: $customer);

        $this->assertEquals(800, $saved->fresh()->amount);

        $errors = $this->saveExpectingErrors(['name' => 'Acme', 'head_amounts_present' => 1, 'head_amounts' => [
            ['expense_head_id' => 4, 'amount' => '800'],
        ]]);
        $this->assertArrayHasKey('head_amounts.0.expense_head_id', $errors, 'A new customer cannot pick a head that is turned off.');
    }

    public function test_the_customer_form_has_commission_fixed_charge_and_note_panes_and_posts_the_new_rows(): void
    {
        // Heads 1 and 2 are active bill heads; 3 is not a bill head and 4 is turned off.
        $view = app(CustomerController::class)->index($this->resolved(IndexCustomerRequest::class, 'GET', []));
        $this->assertSame(['Customs Bill', 'Labour charge'], $view->getData()['billHeads']->pluck('name')->all());
        $this->assertSame([1, 2], $view->getData()['billHeads']->pluck('expense_category_id')->all());
        $this->assertSame(['Clearing', 'Labour'], $view->getData()['billCategories']->pluck('name')->all(), 'Only the categories of the active bill heads.');

        view()->share('errors', new ViewErrorBag);
        $html = $view->render();

        foreach (['pillCommission', 'pillCharges', 'pillNotes', 'paneCommission', 'paneCharges', 'paneNotes', 'commissionTable', 'btnAddCommissionRow', 'commissionSliced', 'commissionRowTemplate', 'btnAddHeadAmount', 'headAmountRowTemplate', 'billingCaseList', 'billRulesBody'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html, "The customer form has no #{$id}.");
        }

        // Only the active bill heads are offered for a fixed charge.
        $template = substr($html, strpos($html, 'id="headAmountRowTemplate"'));
        $template = substr($template, 0, strpos($template, '</template>'));
        $this->assertStringContainsString('>Customs Bill</option>', $template);
        $this->assertStringContainsString('>Labour charge</option>', $template);
        $this->assertStringNotContainsString('Wharf rent', $template);
        $this->assertStringNotContainsString('Old head', $template);

        // The category comes before the head. Each head knows its category, and the category box lists only the categories of those heads.
        $this->assertStringContainsString('<option value="1" data-category="1">Customs Bill</option>', $template);
        $this->assertStringContainsString('<option value="2" data-category="2">Labour charge</option>', $template);
        $this->assertStringContainsString('<option value="1">Clearing</option>', $template);
        $this->assertStringContainsString('<option value="2">Labour</option>', $template);
        $this->assertStringNotContainsString('Storage', $template);
        $this->assertLessThan(strpos($template, 'ha-head'), strpos($template, 'ha-category'));
        $this->assertLessThan(strpos($html, '>Expense head</th>'), strpos($html, '>Expense category</th>'));

        // Both boxes are select2, and the head box is narrowed by the category.
        foreach (['.ha-category\').select2(', '.ha-head\').select2(', 'placeholder: \'Choose expense category\'', 'placeholder: \'Choose expense head\'', 'matcher: matchHead', '.head-amount-row .ha-category\', function', '.head-amount-row .ha-head\', function'] as $part) {
            $this->assertStringContainsString($part, $html);
        }

        // Every typed field of the Bill Rules tab shows an example, in the commission, fixed charge and note rows.
        foreach ([
            'class="form-control cm-value" step="any" inputmode="decimal" placeholder="e.g. 0.25"',
            'class="form-control form-control-sm cm-min" step="any" inputmode="decimal" placeholder="e.g. 3000"',
            'placeholder="No limit"',
            'class="form-control form-control-sm ha-case" list="billingCaseList" maxlength="100" autocomplete="off" placeholder="All bills"',
            'placeholder="e.g. 1500.00"',
            'placeholder="e.g. 1" disabled',
            'placeholder="e.g. 15"',
            '<option value="container">Container</option>',
            'placeholder="e.g. Per consignment"',
            'placeholder="e.g. Labour charge"',
            'placeholder="e.g. 300 per consignment"',
            "attr('placeholder', isRate(\$row) ? 'e.g. 0.25' : 'e.g. 5000')",
        ] as $placeholder) {
            $this->assertStringContainsString($placeholder, $html);
        }

        // The rules script is defined before the form script that calls it, and the form sends, fills and clears it.
        $this->assertLessThan(strpos($html, 'var table;'), strpos($html, 'window.billingRulesForm = (function'));
        foreach (['billingRulesForm.collect()', 'billingRulesForm.fill(r)', 'billingRulesForm.reset()', 'billingRulesForm.showErrors(errors)', 'billingRulesForm.setNotesCount('] as $call) {
            $this->assertStringContainsString($call, $html);
        }

        // The commission pane is one table of rows: no cards, tiers or "Reads as" line.
        foreach (['commissionRuleTemplate', 'commissionTierTemplate', 'Reads as', 'Tiers apply to'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }

        // A number field that is not valid would stop the form from sending from a pane that is hidden.
        $this->assertStringNotContainsString('class="form-control cm-value" min', $html);
        $this->assertStringContainsString('step="any"', $html);

        // A row picks Rate % or Fixed amount in a dropdown and has one value box. Only a rate has a minimum amount.
        $row = substr($html, strpos($html, 'id="commissionRowTemplate"'));
        $row = substr($row, 0, strpos($row, '</template>'));
        $this->assertStringContainsString('<option value="rate">Rate %</option>', $row);
        $this->assertStringContainsString('<option value="fixed">Fixed</option>', $row);
        $this->assertSame(1, substr_count($row, 'cm-value'));
        $this->assertStringContainsString('Minimum amount</th>', $html);
        $this->assertStringNotContainsString('cm-rate', $html);
        $this->assertStringNotContainsString('cm-fixed', $html);

        // The fixed charges pane is one table with no intro, empty-state text, header hint, example or amount hint.
        $this->assertMatchesRegularExpression('/<table class="[^"]*"\s+id="headAmountsTable">/', $html);
        foreach (['headAmountsEmpty', 'No fixed charges yet', 'The amount this customer is always billed', 'blank = always', 'For example: per container', 'ha-amount-hint', 'num-hint'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }

        // The notes pane is one table too: no intro, empty-state text or "blank means always" hint.
        $this->assertMatchesRegularExpression('/<table class="[^"]*"\s+id="billRulesTable">/', $html);
        foreach (['billRulesEmpty', 'No rules yet', 'Notes for the person who bills', 'Blank means always', 'billRulesTable\').toggleClass'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }

        // One copy box above the three panes brings over commission rows, fixed charges and notes (plan 025, phase 4).
        $this->assertStringContainsString('id="billRulesCopyFrom"', $html);
        $this->assertSame(1, substr_count($html, 'id="billRulesCopyFrom"'));
        $this->assertLessThan(strpos($html, 'id="billRulePills"'), strpos($html, 'id="billRulesCopyFrom"'), 'The copy box sits above the pills.');
        $this->assertGreaterThan(strpos($html, 'id="billRulesCopyFrom"'), strpos($html, 'id="paneNotes"'), 'The copy box is not inside the Notes pane any more.');
        $this->assertStringContainsString('window.billingRulesForm.copyFrom(r, replace)', $html);
        $this->assertStringContainsString('window.billingRulesForm.hasRows()', $html);
        $this->assertStringContainsString('has no rules to copy.', $html);
        $this->assertMatchesRegularExpression('/return \{\s+reset: reset,\s+fill: fill,\s+hasRows: hasRows,\s+copyFrom: copyFrom,/', $html);
    }

    public function test_the_customer_popup_keeps_the_standard_extra_large_width(): void
    {
        $html = app(CustomerController::class)->index($this->resolved(IndexCustomerRequest::class, 'GET', []))->render();

        $this->assertMatchesRegularExpression('/id="customerModal"[^>]*>\s*<div class="modal-dialog modal-xl">/', $html);
        $this->assertStringNotContainsString('--bs-modal-width: min(', $html);
    }

    public function test_the_dropdown_lists_of_the_customer_form_hang_on_the_dialog_and_take_clicks(): void
    {
        $html = app(CustomerController::class)->index($this->resolved(IndexCustomerRequest::class, 'GET', []))->render();

        // Branch, bill print format, copy from and the fixed charge boxes. On the scrolling modal a list is drawn too high.
        $this->assertSame(4, substr_count($html, "dropdownParent: \$('#customerModal .modal-dialog')"));
        $this->assertStringNotContainsString("dropdownParent: \$('#customerModal')", $html);
        $this->assertMatchesRegularExpression('/#customerModal \.modal-dialog > \.select2-container \{\s+pointer-events: auto;/', $html);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, list<string>>
     */
    private function saveExpectingErrors(array $payload): array
    {
        try {
            $this->resolved(StoreCustomerRequest::class, 'POST', ['id_prefix' => 'CUS-', 'prefix' => 'NEW'] + $payload);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('Expected a validation error.');
    }

    /**
     * @param  list<array<string, mixed>>  $commissionRules
     * @param  list<array<string, mixed>>  $headAmounts
     */
    private function saveRules(ChevronCustomer $customer, array $commissionRules, array $headAmounts = []): void
    {
        $this->updateCustomer($customer, [
            'name'                     => $customer->name,
            'commission_rules_present' => 1, 'commission_rules' => $commissionRules,
            'head_amounts_present'     => 1, 'head_amounts' => $headAmounts,
        ], routeCustomer: $customer);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storeCustomer(string $name, array $payload): void
    {
        $request = $this->resolved(StoreCustomerRequest::class, 'POST', [
            'id_prefix'                => 'CUS-', 'name' => $name, 'prefix' => CustomerPrefix::unique($name),
            'commission_rules_present' => 1, 'commission_rules' => $payload['commission_rules'] ?? [],
            'head_amounts_present'     => 1, 'head_amounts' => $payload['head_amounts'] ?? [],
        ]);

        app(CustomerController::class)->store($request);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function updateCustomer(ChevronCustomer $customer, array $payload, ?ChevronCustomer $routeCustomer = null): void
    {
        $request = $this->resolved(UpdateCustomerRequest::class, 'PUT', $payload + ['prefix' => $customer->prefix], $routeCustomer ?? $customer);

        app(CustomerController::class)->update($request, $customer);
    }

    /**
     * One commission row as the form posts it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rule(array $overrides = []): array
    {
        return array_merge(['case_label' => '', 'base' => 'INVOICE VALUE', 'up_to' => '', 'rate' => '', 'fixed_amount' => '', 'min_amount' => '', 'is_sliced' => '0'], $overrides);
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

    private function makeCustomer(string $name): ChevronCustomer
    {
        return ChevronCustomer::create(['id_prefix' => 'CUS-', 'customer_id' => 'CUS-'.str_pad((string) (ChevronCustomer::count() + 1), 6, '0', STR_PAD_LEFT), 'name' => $name]);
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
