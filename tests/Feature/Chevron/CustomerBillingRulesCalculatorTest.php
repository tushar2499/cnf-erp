<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Services\Chevron\CustomerBillingRules;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The calculator of the customer billing rules (context/plans/025 and 026): which commission and which fixed head
 * amounts match a bill, for the case the user picked and the values on the bill.
 */
class CustomerBillingRulesCalculatorTest extends TestCase
{
    private const TABLES = [
        'chevron_customer_head_amounts', 'chevron_customer_commission_rules', 'chevron_expense_heads', 'chevron_customers',
    ];

    private const LAC = 100000;

    private const CRORE = 10000000;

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

    public function test_slices_add_up_each_slice_at_its_own_rate(): void
    {
        $customer = $this->beximco();

        $this->assertCommission($customer, 25 * self::LAC, 'SLAB', 0, 15000);
        $this->assertCommission($customer, 10 * self::LAC, 'SLAB', 0, 7500, 'the upper limit of a band belongs to that band');
        $this->assertCommission($customer, 10 * self::LAC + 200, 'SLAB', 0, 7501, '200 into the next slice adds 0.50% of 200');
        $this->assertCommission($customer, 15 * self::CRORE / 10, 'SLAB', 0, 40000, '1.5 Crore: 7,500 + 10,000 + 17,500 + 5,000');
        $this->assertCommission($customer, 5 * self::LAC, 'SLAB', 0, 3750);
    }

    public function test_the_same_rows_without_each_band_give_one_rate_for_the_whole_value(): void
    {
        $customer = $this->beximco(sliced: false);

        $this->assertCommission($customer, 25 * self::LAC, 'INVOICE VALUE', 0.5, 12500, 'the band that holds 25 Lac gives 0.50% of all of it');
        $this->assertCommission($customer, 5 * self::LAC, 'INVOICE VALUE', 0.75, 3750);
        $this->assertCommission($customer, 2 * self::CRORE, 'INVOICE VALUE', 0.1, 20000);
    }

    public function test_a_value_beyond_the_last_limited_band_has_no_band(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[10 * self::LAC, 0.75], [30 * self::LAC, 0.5]], sliced: true);

        $answer = $this->suggest($customer, null, 31 * self::LAC)['commission'];

        $this->assertSame('no_band', $answer['status']);
        $this->assertNull($answer['commission_amount']);
        $this->assertNotNull($answer['text'], 'The page still names the rule when no band covers the value.');

        $customer = $this->makeCustomer('Whole');
        $this->makeRule($customer, null, 'INVOICE VALUE', [[10 * self::LAC, 0.75], [30 * self::LAC, 0.5]]);

        $this->assertSame('no_band', $this->suggest($customer, null, 31 * self::LAC)['commission']['status']);
    }

    public function test_bands_are_read_by_up_to_and_not_by_the_order_they_were_typed(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[null, 0.1], [30 * self::LAC, 0.5], [10 * self::LAC, 0.75]]);

        $this->assertCommission($customer, 5 * self::LAC, 'INVOICE VALUE', 0.75, 3750);
        $this->assertCommission($customer, 20 * self::LAC, 'INVOICE VALUE', 0.5, 10000);
        $this->assertCommission($customer, 40 * self::LAC, 'INVOICE VALUE', 0.1, 4000);
    }

    public function test_a_rate_with_a_minimum_gives_the_minimum_when_the_rate_is_below_it(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[null, 0.18, null, 2500]]);

        $this->assertCommission($customer, 10 * self::LAC, 'MINIMUM', 0, 2500, '0.18% of 10 Lac is 1,800, below the minimum');
        $this->assertCommission($customer, 20 * self::LAC, 'INVOICE VALUE', 0.18, 3600, 'above the minimum the rate and the amount stay live');
    }

    public function test_the_minimum_is_the_one_of_the_band_that_holds_the_value(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[10 * self::LAC, 0.5, null, 3000], [null, 0.3]]);

        $this->assertCommission($customer, 4 * self::LAC, 'MINIMUM', 0, 3000, '0.50% of 4 Lac is 2,000');
        $this->assertCommission($customer, 8 * self::LAC, 'INVOICE VALUE', 0.5, 4000);
        $this->assertCommission($customer, 20 * self::LAC, 'INVOICE VALUE', 0.3, 6000, 'the next band has no minimum');
    }

    public function test_a_rate_on_assessable_value_uses_the_assessable_value_and_not_the_invoice_value(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'ASSESSABLE', [[null, 0.25, null, 5000]]);

        $answer = $this->suggest($customer, null, 1 * self::LAC, 40 * self::LAC)['commission'];

        $this->assertSame('ready', $answer['status']);
        $this->assertSame('ASSESSABLE', $answer['commission_on']);
        $this->assertEquals(0.25, $answer['commission_rate']);
        $this->assertEquals(10000, $answer['commission_amount']);
        $this->assertEquals(40 * self::LAC, $answer['base_value']);
    }

    public function test_a_fixed_amount_for_a_case_is_given_without_a_value(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, 'Diagnostics', 'INVOICE VALUE', [[null, null, 5000]]);

        $answer = $this->suggest($customer, 'Diagnostics', null)['commission'];

        $this->assertSame('ready', $answer['status']);
        $this->assertSame('FIXED', $answer['commission_on']);
        $this->assertEquals(0, $answer['commission_rate']);
        $this->assertEquals(5000, $answer['commission_amount']);
        $this->assertSame('Diagnostics', $answer['case']);
    }

    public function test_whole_value_bands_give_the_band_that_holds_the_value_for_all_of_it(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[10 * self::LAC, null, 3000], [null, 0.3]]);

        $this->assertCommission($customer, 8 * self::LAC, 'FIXED', 0, 3000);
        $this->assertCommission($customer, 10 * self::LAC, 'FIXED', 0, 3000, 'up to and including the limit');
        $this->assertCommission($customer, 10 * self::LAC + 1, 'INVOICE VALUE', 0.3, 3000.00, 'one unit above the limit is in the next band, so it is a rate now (0.30% of 10,00,001 is 3,000.003)');
        $this->assertCommission($customer, 20 * self::LAC, 'INVOICE VALUE', 0.3, 6000);
    }

    public function test_the_answer_names_the_line_that_gave_the_amount(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[10 * self::LAC, null, 3000], [null, 0.3]]);
        [$fixedLine, $rateLine] = $customer->commissionRules()->get()->all();

        $this->assertSame($fixedLine->id, $this->suggest($customer, null, 8 * self::LAC)['commission']['rule_id']);
        $this->assertSame($rateLine->id, $this->suggest($customer, null, 20 * self::LAC)['commission']['rule_id']);
        $this->assertSame($fixedLine->id, $this->suggest($customer, null, null)['commission']['rule_id'], 'with no value yet it is the first line');
    }

    public function test_a_rule_that_depends_on_the_value_waits_for_a_value_above_zero(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[null, 0.25]]);

        foreach ([null, 0.0, -5.0] as $value) {
            $answer = $this->suggest($customer, null, $value)['commission'];

            $this->assertSame('needs_value', $answer['status']);
            $this->assertSame('0.25% of invoice value', $answer['text']);
            $this->assertNull($answer['commission_amount']);
        }
    }

    public function test_a_customer_without_a_commission_rule_gets_none(): void
    {
        $answer = $this->suggest($this->makeCustomer(), null, 10 * self::LAC)['commission'];

        $this->assertSame('none', $answer['status']);
        $this->assertNull($answer['rule_id']);
        $this->assertNull($answer['commission_on']);
    }

    public function test_the_rule_of_the_chosen_case_beats_the_general_rule_and_a_case_without_a_rule_uses_general(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[null, 0.25]]);
        $this->makeRule($customer, 'Raw', 'INVOICE VALUE', [[null, 0.4]]);
        $this->makeHeadAmount($customer, 1, 100, 'LCL');

        $this->assertEquals(0.4, $this->suggest($customer, 'Raw', 10 * self::LAC)['commission']['commission_rate']);
        $this->assertEquals(0.4, $this->suggest($customer, ' raw ', 10 * self::LAC)['commission']['commission_rate'], 'capital letters and end spaces do not matter');
        $this->assertEquals(0.25, $this->suggest($customer, null, 10 * self::LAC)['commission']['commission_rate']);
        $this->assertEquals(0.25, $this->suggest($customer, 'LCL', 10 * self::LAC)['commission']['commission_rate'], 'a case with no commission rule falls back to General');
        $this->assertEquals(0.25, $this->suggest($customer, 'Unknown', 10 * self::LAC)['commission']['commission_rate']);
        $this->assertNull($this->suggest($customer, 'Unknown', 1)['case'], 'a case the customer does not use is General');
        $this->assertSame('Raw', $this->suggest($customer, 'RAW', 1)['case'], 'the case comes back as the customer spells it');
    }

    public function test_a_case_rule_without_a_general_rule_gives_none_for_other_cases(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, 'Diagnostics', 'INVOICE VALUE', [[null, null, 5000]]);

        $this->assertSame('none', $this->suggest($customer, null, 10 * self::LAC)['commission']['status']);
        $this->assertSame('none', $this->suggest($customer, 'Raw', 10 * self::LAC)['commission']['status']);
    }

    public function test_rules_of_another_customer_are_never_used(): void
    {
        $other = $this->makeCustomer('Other');
        $this->makeRule($other, null, 'INVOICE VALUE', [[null, 9]]);
        $this->makeHeadAmount($other, 1, 999);

        $answer = $this->suggest($this->makeCustomer(), null, 10 * self::LAC);

        $this->assertSame('none', $answer['commission']['status']);
        $this->assertSame([], $answer['heads']);
        $this->assertSame([], $answer['cases']);
    }

    public function test_cases_are_listed_once_in_the_order_of_first_use_from_rules_and_head_amounts(): void
    {
        $customer = $this->makeCustomer();
        $this->makeRule($customer, null, 'INVOICE VALUE', [[null, 0.25]]);
        $this->makeRule($customer, 'Machine', 'INVOICE VALUE', [[null, 0.25]]);
        $this->makeRule($customer, 'Raw', 'INVOICE VALUE', [[null, 0.4]]);
        $this->makeHeadAmount($customer, 1, 500, 'raw ');
        $this->makeHeadAmount($customer, 2, 700, 'LCL');
        $this->makeHeadAmount($customer, 3, 900);

        $this->assertSame(['Machine', 'Raw', 'LCL'], $this->suggest($customer, null, null)['cases']);
    }

    public function test_a_head_amount_of_the_case_beats_the_general_amount_of_the_same_head(): void
    {
        $customer = $this->makeCustomer();
        $this->makeHeadAmount($customer, 1, 1500, null, 'per container');
        $this->makeHeadAmount($customer, 2, 3000);
        $this->makeHeadAmount($customer, 1, 500, 'LCL');
        $this->makeHeadAmount($customer, 4, 800, 'FCL');

        $general = $this->suggest($customer, null, null)['heads'];
        $lcl = $this->suggest($customer, 'lcl', null)['heads'];

        $this->assertSame([1, 2], array_column($general, 'expense_head_id'));
        $this->assertEquals([1500, 3000], array_column($general, 'amount'));
        $this->assertSame([false, false], array_column($general, 'from_case'));
        $this->assertSame('per container', $general[0]['note']);

        $this->assertSame([1, 2], array_column($lcl, 'expense_head_id'), 'the other case (head 4) is left out');
        $this->assertEquals([500, 3000], array_column($lcl, 'amount'));
        $this->assertSame([true, false], array_column($lcl, 'from_case'));
    }

    public function test_a_head_that_has_only_a_case_amount_is_left_out_of_general(): void
    {
        $customer = $this->makeCustomer();
        $this->makeHeadAmount($customer, 4, 800, 'FCL');

        $this->assertSame([], $this->suggest($customer, null, null)['heads']);
        $this->assertSame([], $this->suggest($customer, 'LCL', null)['heads']);
        $this->assertEquals([800], array_column($this->suggest($customer, 'FCL', null)['heads'], 'amount'));
    }

    public function test_a_general_amount_saved_after_the_case_amount_does_not_replace_it(): void
    {
        $customer = $this->makeCustomer();
        $this->makeHeadAmount($customer, 1, 500, 'LCL');
        $this->makeHeadAmount($customer, 1, 1500);

        $heads = $this->suggest($customer, 'LCL', null)['heads'];

        $this->assertCount(1, $heads);
        $this->assertEquals(500, $heads[0]['amount']);
        $this->assertTrue($heads[0]['from_case']);
    }

    public function test_the_rule_is_described_in_the_words_the_accountants_use(): void
    {
        $service = new CustomerBillingRules;
        $customer = $this->beximco();
        $smc = $this->makeCustomer('SMC');
        $this->makeRule($smc, null, 'INVOICE VALUE', [[null, 0.18, null, 2500]]);
        $diagnostics = $this->makeCustomer('Diag');
        $this->makeRule($diagnostics, 'Diagnostics', 'INVOICE VALUE', [[null, null, 5000]]);
        $mixed = $this->makeCustomer('Mixed');
        $this->makeRule($mixed, null, 'ASSESSABLE', [[10 * self::LAC, null, 3000], [null, 0.3]]);
        $floor = $this->makeCustomer('Floor');
        $this->makeRule($floor, null, 'INVOICE VALUE', [[10 * self::LAC, 0.5, null, 3000], [null, 0.3]]);
        $describe = fn (ChevronCustomer $customer): string => $service->describe($service->groups($customer->commissionRules()->get())->first());

        $this->assertSame(
            'Invoice value, each slice: up to 10 Lac 0.75%; 10 Lac to 30 Lac 0.50%; 30 Lac to 1 Crore 0.25%; above 1 Crore 0.10%',
            $describe($customer),
        );
        $this->assertSame('0.18% of invoice value, minimum 2,500', $describe($smc));
        $this->assertSame('Fixed 5,000', $describe($diagnostics));
        $this->assertSame('Up to 10 Lac: fixed 3,000. Above 10 Lac: 0.30% of assessable value', $describe($mixed));
        $this->assertSame('Up to 10 Lac: 0.50% of invoice value, minimum 3,000. Above 10 Lac: 0.30% of invoice value', $describe($floor));
    }

    public function test_the_lines_are_grouped_by_case_in_the_order_of_first_use_and_sorted_by_up_to(): void
    {
        $service = new CustomerBillingRules;
        $customer = $this->makeCustomer();
        $this->makeRule($customer, 'Machine', 'INVOICE VALUE', [[20 * self::LAC, 0.25], [10 * self::LAC, 0.3]]);
        $this->makeRule($customer, null, 'INVOICE VALUE', [[null, 0.4], [5 * self::LAC, 0.5]]);
        $this->makeRule($customer, ' machine ', 'INVOICE VALUE', [[null, 0.2]]);

        $groups = $service->groups($customer->commissionRules()->get());

        $this->assertCount(2, $groups, 'machine and Machine are one case');
        $this->assertEquals([10 * self::LAC, 20 * self::LAC, null], $groups[0]->pluck('up_to')->map(fn ($limit) => $limit === null ? null : (float) $limit)->all());
        $this->assertEquals([5 * self::LAC, null], $groups[1]->pluck('up_to')->map(fn ($limit) => $limit === null ? null : (float) $limit)->all());
    }

    private function assertCommission(ChevronCustomer $customer, float|int $invoiceValue, string $on, float|int $rate, float|int $amount, string $message = ''): void
    {
        $answer = $this->suggest($customer, null, (float) $invoiceValue)['commission'];

        $this->assertSame('ready', $answer['status'], $message);
        $this->assertSame($on, $answer['commission_on'], $message);
        $this->assertEquals($rate, $answer['commission_rate'], $message);
        $this->assertEqualsWithDelta($amount, $answer['commission_amount'], 0.0001, $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function suggest(ChevronCustomer $customer, ?string $case, ?float $invoiceValue, ?float $assessableValue = null): array
    {
        return (new CustomerBillingRules)->suggest($customer, $case, $invoiceValue, $assessableValue);
    }

    /**
     * Beximco and Nuvista: bands of invoice value that are added up as slices (the Bill sheet of the Beximco workbook,
     * cells J11 to J14). With `sliced: false` the same rows are read as one rate for the whole value.
     */
    private function beximco(bool $sliced = true): ChevronCustomer
    {
        $customer = $this->makeCustomer('Beximco');
        $this->makeRule($customer, null, 'INVOICE VALUE', [
            [10 * self::LAC, 0.75],
            [30 * self::LAC, 0.5],
            [self::CRORE, 0.25],
            [null, 0.1],
        ], sliced: $sliced);

        return $customer;
    }

    private function makeCustomer(string $name = 'Acme'): ChevronCustomer
    {
        return ChevronCustomer::create(['name' => $name, 'customer_id' => 'C'.(ChevronCustomer::count() + 1)]);
    }

    /**
     * One line for each band, in the order given.
     *
     * @param  list<array{0: float|int|null, 1?: float|int|null, 2?: float|int|null, 3?: float|int|null}>  $bands  up to, rate, fixed amount, minimum
     */
    private function makeRule(ChevronCustomer $customer, ?string $case, string $base, array $bands, bool $sliced = false): void
    {
        foreach ($bands as $band) {
            ChevronCustomerCommissionRule::create([
                'customer_id'  => $customer->id, 'sort_order' => $customer->commissionRules()->count(), 'case_label' => $case,
                'base'         => $base, 'up_to' => $band[0], 'rate' => $band[1] ?? null, 'fixed_amount' => $band[2] ?? null,
                'min_amount'   => $band[3] ?? null, 'is_sliced' => $sliced,
            ]);
        }
    }

    private function makeHeadAmount(ChevronCustomer $customer, int $headId, float $amount, ?string $case = null, ?string $note = null): ChevronCustomerHeadAmount
    {
        return ChevronCustomerHeadAmount::create([
            'customer_id' => $customer->id, 'sort_order' => $customer->headAmounts()->count(), 'expense_head_id' => $headId,
            'case_label'  => $case, 'amount' => $amount, 'note' => $note,
        ]);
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

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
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
    }
}
