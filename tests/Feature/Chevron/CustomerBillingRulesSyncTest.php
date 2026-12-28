<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Saving the commission lines and the fixed head amounts of a customer (context/plans/025 and 026):
 * the posted list becomes the saved list, in order, and an unchanged row is not rewritten.
 */
class CustomerBillingRulesSyncTest extends TestCase
{
    private const TABLES = [
        'chevron_customer_head_amounts', 'chevron_customer_commission_rules', 'chevron_expense_heads', 'chevron_customers',
    ];

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_lines_are_saved_in_the_order_given(): void
    {
        $customer = $this->makeCustomer();

        $changed = $customer->syncCommissionRules([
            $this->ruleRow(['case_label' => 'Machine', 'rate' => 0.25, 'min_amount' => 3000]),
            $this->ruleRow(['case_label' => ' Raw ', 'is_sliced' => '1', 'up_to' => '1000000', 'rate' => '0.75']),
            $this->ruleRow(['case_label' => 'Raw', 'is_sliced' => '1', 'up_to' => '', 'rate' => '0.5']),
            $this->ruleRow(['case_label' => '', 'fixed_amount' => 5000, 'min_amount' => '']),
        ]);

        $this->assertTrue($changed);
        $rules = $customer->commissionRules()->get();
        $this->assertSame(['Machine', 'Raw', 'Raw', null], $rules->pluck('case_label')->all());
        $this->assertSame([0, 1, 2, 3], $rules->pluck('sort_order')->all());
        $this->assertSame([false, true, true, false], $rules->pluck('is_sliced')->all());
        $this->assertEquals(3000, $rules[0]->min_amount);
        $this->assertNull($rules[3]->min_amount, 'A blank minimum is stored as null.');
        $this->assertEquals([0.25, 0.75, 0.5, null], $rules->pluck('rate')->map(fn ($rate) => $rate === null ? null : (float) $rate)->all());
        $this->assertEquals(1000000, $rules[1]->up_to);
        $this->assertNull($rules[2]->up_to, 'A blank limit is stored as null.');
        $this->assertNull($rules[0]->fixed_amount);
        $this->assertEquals(5000, $rules[3]->fixed_amount);
        $this->assertSame([1], $rules->pluck('created_by')->unique()->all());
        $this->assertSame([1], $rules->pluck('updated_by')->unique()->all());
    }

    public function test_saving_the_same_lines_again_changes_nothing_and_keeps_the_last_editor(): void
    {
        $customer = $this->makeCustomer();
        $customer->syncCommissionRules([$this->ruleRow(['case_label' => 'Machine', 'up_to' => 1000000, 'rate' => 0.25, 'min_amount' => 3000])]);

        $this->signIn(2);
        $changed = $customer->syncCommissionRules($customer->commissionRules()->get()->map(fn ($rule) => $this->postedRule($rule))->all());

        $this->assertFalse($changed, 'The amounts come back from the form as "1000000.00".');
        $this->assertSame(1, $customer->commissionRules()->count());
        $this->assertSame(1, $customer->commissionRules()->firstOrFail()->updated_by);
    }

    public function test_changing_one_line_names_the_editor_on_that_line_only(): void
    {
        $customer = $this->makeCustomer();
        $customer->syncCommissionRules([
            $this->ruleRow(['up_to' => 1000000, 'rate' => 0.75]),
            $this->ruleRow(['rate' => 0.5]),
        ]);
        $posted = $customer->commissionRules()->get()->map(fn ($rule) => $this->postedRule($rule))->all();
        $posted[1]['rate'] = '0.40';

        $this->signIn(2);
        $changed = $customer->syncCommissionRules($posted);

        $this->assertTrue($changed);
        $lines = $customer->commissionRules()->orderBy('id')->get();
        $this->assertSame([1, 2], $lines->pluck('updated_by')->all());
        $this->assertEquals(0.4, $lines[1]->rate);
    }

    public function test_a_line_that_is_not_posted_is_deleted_and_the_order_follows_the_list(): void
    {
        $customer = $this->makeCustomer();
        $customer->syncCommissionRules([
            $this->ruleRow(['case_label' => 'A', 'rate' => 1]),
            $this->ruleRow(['case_label' => 'B', 'rate' => 2]),
            $this->ruleRow(['case_label' => 'C', 'rate' => 3]),
        ]);
        [$a, $b, $c] = $customer->commissionRules()->get()->all();

        $changed = $customer->syncCommissionRules([$this->postedRule($c), $this->postedRule($a)]);

        $this->assertTrue($changed);
        $rules = $customer->commissionRules()->get();
        $this->assertSame(['C', 'A'], $rules->pluck('case_label')->all());
        $this->assertSame([$c->id, $a->id], $rules->pluck('id')->all(), 'Moving a line keeps it.');
        $this->assertNull(ChevronCustomerCommissionRule::find($b->id), 'The line left out of the list is deleted.');

        $this->assertTrue($customer->syncCommissionRules([]));
        $this->assertSame(0, ChevronCustomerCommissionRule::count());
    }

    public function test_an_id_of_another_customers_line_is_a_new_row_and_leaves_that_line_alone(): void
    {
        $other = $this->makeCustomer('Other');
        $other->syncCommissionRules([$this->ruleRow(['case_label' => 'Theirs', 'rate' => 9])]);
        $theirs = $other->commissionRules()->firstOrFail();

        $customer = $this->makeCustomer();
        $customer->syncCommissionRules([$this->ruleRow(['id' => $theirs->id, 'case_label' => 'Mine', 'rate' => 1])]);

        $this->assertSame('Theirs', $theirs->fresh()->case_label);
        $this->assertEquals(9, $theirs->fresh()->rate);
        $mine = $customer->commissionRules()->firstOrFail();
        $this->assertNotSame($theirs->id, $mine->id);
        $this->assertSame('Mine', $mine->case_label);
        $this->assertEquals(1, $mine->rate);
    }

    public function test_head_amounts_are_saved_in_order_changed_and_removed_by_id(): void
    {
        $customer = $this->makeCustomer();

        $this->assertTrue($customer->syncHeadAmounts([
            ['expense_head_id' => 3, 'case_label' => 'LCL', 'amount' => '500', 'note' => ' per consignment '],
            ['expense_head_id' => 4, 'case_label' => '', 'amount' => 1500.5, 'note' => ''],
        ]));

        $rows = $customer->headAmounts()->get();
        $this->assertSame([3, 4], $rows->pluck('expense_head_id')->all());
        $this->assertSame(['LCL', null], $rows->pluck('case_label')->all());
        $this->assertSame(['per consignment', null], $rows->pluck('note')->all());
        $this->assertEquals([500, 1500.5], $rows->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
        $this->assertSame([1, 1], $rows->pluck('updated_by')->all());

        $this->signIn(2);
        $same = $rows->map(fn ($row) => ['id' => $row->id, 'expense_head_id' => $row->expense_head_id, 'case_label' => $row->case_label, 'amount' => $row->amount, 'note' => $row->note])->all();
        $this->assertFalse($customer->syncHeadAmounts($same), 'The amounts come back from the form as "500.00".');
        $this->assertSame([1, 1], $customer->headAmounts()->pluck('updated_by')->all());

        $same[1]['amount'] = 1600;
        $this->assertTrue($customer->syncHeadAmounts([$same[1], $same[0]]));
        $changed = $customer->headAmounts()->get();
        $this->assertSame([4, 3], $changed->pluck('expense_head_id')->all());
        $this->assertSame([2, 2], $changed->pluck('updated_by')->all(), 'Both rows were changed: one amount, one position.');

        $this->assertTrue($customer->syncHeadAmounts([$same[1]]));
        $this->assertSame(1, ChevronCustomerHeadAmount::count());
    }

    public function test_an_id_of_another_customers_head_amount_is_a_new_row(): void
    {
        $other = $this->makeCustomer('Other');
        $other->syncHeadAmounts([['expense_head_id' => 3, 'amount' => 100]]);
        $theirs = $other->headAmounts()->firstOrFail();

        $customer = $this->makeCustomer();
        $customer->syncHeadAmounts([['id' => $theirs->id, 'expense_head_id' => 3, 'amount' => 999]]);

        $this->assertEquals(100, $theirs->fresh()->amount);
        $this->assertEquals(999, $customer->headAmounts()->firstOrFail()->amount);
    }

    public function test_deleting_the_customer_deletes_its_commission_lines_and_head_amounts(): void
    {
        $customer = $this->makeCustomer();
        $customer->syncCommissionRules([$this->ruleRow(['rate' => 1])]);
        $customer->syncHeadAmounts([['expense_head_id' => 3, 'amount' => 100]]);

        $customer->delete();

        $this->assertSame(0, ChevronCustomerCommissionRule::count());
        $this->assertSame(0, ChevronCustomerHeadAmount::count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function ruleRow(array $overrides = []): array
    {
        return array_merge([
            'case_label'   => null, 'base' => 'INVOICE VALUE', 'up_to' => null, 'rate' => null,
            'fixed_amount' => null, 'min_amount' => null, 'is_sliced' => false,
        ], $overrides);
    }

    /**
     * A saved line as the customer form posts it back: the same values, as strings, with the id.
     *
     * @return array<string, mixed>
     */
    private function postedRule(ChevronCustomerCommissionRule $rule): array
    {
        return [
            'id'         => $rule->id, 'case_label' => $rule->case_label, 'base' => $rule->base, 'up_to' => $rule->up_to,
            'rate'       => $rule->rate, 'fixed_amount' => $rule->fixed_amount, 'min_amount' => $rule->min_amount,
            'is_sliced'  => $rule->is_sliced ? '1' : '0',
        ];
    }

    private function makeCustomer(string $name = 'Acme'): ChevronCustomer
    {
        return ChevronCustomer::create(['name' => $name, 'customer_id' => 'C'.(ChevronCustomer::count() + 1)]);
    }

    private function signIn(int $id): void
    {
        $this->actingAs((new User)->forceFill(['id' => $id, 'name' => 'User '.$id]));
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
