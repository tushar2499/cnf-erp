<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/**
 * A Beximco bill with Income Tax C&F carries one Less E-Payment row of -(Customs Duty + Income Tax C&F) under the
 * Customs Duty row (context/plans/052). The amounts are those of the paper bill 3102/BPL/CTG/2026.
 */
class LessEPaymentBillTest extends AuditTestCase
{
    private const BRANCH = 6;

    private const DUTY = 5913692.79;

    private const TAX = 5250.66;

    private const OTHER = 405836.01;

    private const E_PAYMENT = -5918943.45;

    private ChevronExpenseHead $duty;

    private ChevronExpenseHead $ePayment;

    private ChevronExpenseHead $port;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');
        $this->addAuditColumns();
        Schema::table('chevron_customers', fn (Blueprint $table) => $table->decimal('advance_balance', 15, 2)->default(0));

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'type' => 'cnf']);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);

        $category = ChevronExpenseCategory::create(['name' => 'General', 'is_bill' => true, 'is_active' => true]);
        $head = fn (string $name, array $marks = []) => ChevronExpenseHead::create($marks + [
            'name' => $name, 'expense_category_id' => $category->id, 'is_bill' => true, 'is_job' => false, 'is_active' => true,
        ]);
        $this->duty = $head('CUSTOMS DUTY', ['is_customs_duty' => true]);
        $this->ePayment = $head('LESS E PAYMENT', ['is_less_e_payment' => true]);
        $this->port = $head('PORT CHARGE');
    }

    public function test_the_row_goes_under_the_duty_and_comes_off_the_bill_once(): void
    {
        $bill = $this->store($this->job('beximco'));

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, self::E_PAYMENT], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 400585.35, incomeTax: 0, due: 400585.35);
    }

    public function test_the_edit_form_gives_back_the_income_tax_and_saving_it_again_changes_nothing(): void
    {
        $job = $this->job('beximco');
        $bill = $this->store($job);
        $bill->items()->where('expense_head_id', $this->ePayment->id)->update(['note' => 'Less E-Payment']);

        $html = $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="incomeTax"[^>]*value="5250\.66"/', $html);
        $this->assertStringContainsString('var openedIncomeTax = 5250.66;', $html);
        $this->assertStringContainsString('var savedEPaymentAmount = -5918943.45;', $html);
        $this->assertStringContainsString('var billFormat = "beximco";', $html);

        $this->update($bill, $job);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, self::E_PAYMENT], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 400585.35, incomeTax: 0, due: 400585.35);
        $this->assertSame('Less E-Payment', $bill->items()->where('expense_head_id', $this->ePayment->id)->value('note'));
    }

    public function test_taking_the_income_tax_away_removes_the_row(): void
    {
        $job = $this->job('beximco');
        $bill = $this->store($job);

        $this->update($bill, $job, ['income_tax_cnf_com' => 0]);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 6319528.80, incomeTax: 0, due: 6319528.80);
    }

    public function test_a_row_of_the_head_sent_with_the_form_is_replaced(): void
    {
        $bill = $this->store($this->job('beximco'), ['rows' => [
            $this->row($this->ePayment, 10),
            $this->row($this->duty, self::DUTY),
            $this->row($this->port, self::OTHER),
        ]]);

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, self::E_PAYMENT], [$this->port, self::OTHER]]);
    }

    public function test_a_bill_of_only_the_duty_row_saves_with_the_negative_sub_total_the_form_sends(): void
    {
        $job = $this->job('beximco');
        $job->update(['assessable_value' => 10000000]);

        $bill = $this->store($job, [
            'rows'            => [$this->row($this->duty, self::DUTY)],
            'sub_total'       => -self::TAX,
            'commission_rate' => 0.1,
        ]);

        $this->assertTotals($bill, subTotal: -self::TAX, incomeTax: 0, due: 4749.34);
    }

    public function test_only_the_marked_head_is_customs_duty(): void
    {
        $head = ChevronExpenseHead::create([
            'name' => 'CUSTOMS DUTY & TAX LTD TK', 'expense_category_id' => $this->duty->expense_category_id, 'is_bill' => true, 'is_active' => true,
        ]);

        $bill = $this->store($this->job('beximco'), ['rows' => [$this->row($head, self::DUTY), $this->row($this->port, self::OTHER)]]);

        $this->assertRows($bill, [[$head, self::DUTY], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 6319528.80, incomeTax: self::TAX, due: 6314278.14);
    }

    public function test_a_head_that_only_mentions_customs_duty_does_not_count(): void
    {
        $this->port->update(['name' => 'EXAMINE ASSESSMENT CUSTOMS DUTY FINE PENALTY']);

        $bill = $this->store($this->job('beximco'), ['rows' => [$this->row($this->port, self::OTHER)]]);

        $this->assertRows($bill, [[$this->port, self::OTHER]]);
    }

    public function test_a_saved_bill_whose_duty_head_is_not_marked_is_shown_and_saved_as_it_is(): void
    {
        $job = $this->job('beximco');
        $bill = $this->store($job);
        $this->duty->update(['is_customs_duty' => false]);
        $rows = [$this->row($this->duty, self::DUTY), $this->row($this->ePayment, self::E_PAYMENT), $this->row($this->port, self::OTHER)];

        $html = $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()->getContent();

        $this->assertStringContainsString('-5918943.45', $html);

        $this->update($bill, $job, ['rows' => $rows, 'income_tax_cnf_com' => 0]);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, self::E_PAYMENT], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 400585.35, incomeTax: 0, due: 400585.35);
    }

    public function test_less_e_payment_can_be_entered_by_hand_as_a_minus_amount_at_create_and_edit(): void
    {
        $job = $this->job('nuvista');
        $rows = [$this->row($this->duty, self::DUTY), $this->row($this->ePayment, self::E_PAYMENT), $this->row($this->port, self::OTHER)];
        $bill = $this->store($job, ['rows' => $rows, 'income_tax_cnf_com' => 0]);

        $this->assertTotals($bill, subTotal: 400585.35, incomeTax: 0, due: 400585.35);

        $rows[1]['amount'] = -100;
        $this->update($bill, $job, ['rows' => $rows, 'income_tax_cnf_com' => 0]);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, -100], [$this->port, self::OTHER]]);
    }

    public function test_a_minus_amount_on_another_head_lowers_the_bill(): void
    {
        $rows = [$this->row($this->duty, self::DUTY), $this->row($this->port, -5000)];
        $bill = $this->store($this->job('nuvista'), ['rows' => $rows, 'income_tax_cnf_com' => 0]);

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->port, -5000]]);
        $this->assertTotals($bill, subTotal: self::DUTY - 5000, incomeTax: 0, due: self::DUTY - 5000);
    }

    public function test_another_bill_format_keeps_the_income_tax_as_a_deduction(): void
    {
        $bill = $this->store($this->job('nuvista'));

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 6319528.80, incomeTax: self::TAX, due: 6314278.14);
    }

    public function test_without_a_duty_row_the_income_tax_stays_a_deduction(): void
    {
        $bill = $this->store($this->job('beximco'), ['rows' => [$this->row($this->port, self::OTHER)]]);

        $this->assertRows($bill, [[$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: self::OTHER, incomeTax: self::TAX, due: 400585.35);
    }

    public function test_without_a_marked_head_nothing_changes(): void
    {
        $this->ePayment->update(['is_less_e_payment' => false]);

        $bill = $this->store($this->job('beximco'));

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 6319528.80, incomeTax: self::TAX, due: 6314278.14);
    }

    public function test_the_bill_form_gets_what_it_needs_to_show_the_row(): void
    {
        $job = $this->job('beximco');

        $html = $this->get(route('chevron.cnf.bills.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<template id="ePaymentRowTemplate">', $html);
        $this->assertStringContainsString('var customsDutyHeadId = '.$this->duty->id.';', $html);
        $this->assertStringContainsString('var lessEPaymentHeadId = '.$this->ePayment->id.';', $html);
        // Offered too, for a minus entry by hand on a bill the rule does not work out
        $this->assertMatchesRegularExpression('/<option value="'.$this->ePayment->id.'" data-cat=/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$this->duty->id.'" data-cat=/', $html);

        $this->getJson(route('chevron.cnf.bills.advance-info', ['job_id' => $job->id]))
            ->assertOk()
            ->assertJsonPath('bill_format', 'beximco');
    }

    public function test_the_beximco_print_shows_the_duty_of_the_bill_and_the_row_under_it(): void
    {
        $bill = $this->store($this->job('beximco'));

        $html = $this->printed($bill);

        $this->assertMatchesRegularExpression('/Customs Duty BDT\.<\/td>\s*<td class="v1 right">5,913,692\.79<\/td>/', $html);
        $this->assertStringContainsString('-5,918,943.45', $html);
        $this->assertStringContainsString('400,585.35', $html);
        $this->assertStringNotContainsString('LESS INCOME TAX', $html);
        $particulars = substr($html, strpos($html, 'PARTICULAR'));
        $this->assertLessThan(strpos($particulars, 'LESS E PAYMENT'), strpos($particulars, 'CUSTOMS DUTY'));
        $this->assertLessThan(strpos($particulars, 'PORT CHARGE'), strpos($particulars, 'LESS E PAYMENT'));
    }

    public function test_a_print_without_a_duty_row_shows_the_duty_of_the_job(): void
    {
        $bill = $this->store($this->job('beximco'), ['rows' => [$this->row($this->port, self::OTHER)]]);

        $this->assertMatchesRegularExpression('/Customs Duty BDT\.<\/td>\s*<td class="v1 right">777\.00<\/td>/', $this->printed($bill));
    }

    public function test_less_duty_and_tax_alone_does_not_add_the_row(): void
    {
        $bill = $this->store($this->job('beximco'), ['income_tax_cnf_com' => 0, 'less_customs_duty_tax' => 100]);

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 6319528.80, incomeTax: 0, due: 6319428.80);
    }

    public function test_less_duty_and_tax_is_still_taken_off_beside_the_row(): void
    {
        $bill = $this->store($this->job('beximco'), ['less_customs_duty_tax' => 100]);

        $this->assertTotals($bill, subTotal: 400585.35, incomeTax: 0, due: 400485.35);
        $this->assertEqualsWithDelta(100, (float) $bill->less_customs_duty_tax, 0.001);
    }

    public function test_a_saved_bill_that_deducts_income_tax_beside_its_rows_is_not_rewritten(): void
    {
        $job = $this->job('beximco');
        $rows = [$this->row($this->duty, self::DUTY), $this->row($this->ePayment, self::E_PAYMENT), $this->row($this->port, self::OTHER)];
        $bill = $this->store($job, ['rows' => $rows, 'income_tax_cnf_com' => 0]);
        DB::table('chevron_bills')->where('id', $bill->id)->update(['income_tax_cnf_com' => 12062]);

        $html = $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()->getContent();

        $this->assertStringContainsString('var openedIncomeTax = 12062;', $html);
        $this->assertStringContainsString('var savedEPaymentAmount = null;', $html);
        $this->assertMatchesRegularExpression('/id="incomeTax"[^>]*value="12062(\.00)?"/', $html);
        $this->assertStringContainsString('-5918943.45', $html);

        $this->update($bill, $job, ['rows' => $rows, 'income_tax_cnf_com' => 12062]);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, self::E_PAYMENT], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 400585.35, incomeTax: 12062, due: 388523.35);
    }

    public function test_changing_the_income_tax_of_such_a_bill_brings_the_rule_in(): void
    {
        $job = $this->job('beximco');
        $rows = [$this->row($this->duty, self::DUTY), $this->row($this->ePayment, self::E_PAYMENT), $this->row($this->port, self::OTHER)];
        $bill = $this->store($job, ['rows' => $rows, 'income_tax_cnf_com' => 0]);
        DB::table('chevron_bills')->where('id', $bill->id)->update(['income_tax_cnf_com' => 12062]);

        $this->update($bill, $job, ['rows' => $rows, 'income_tax_cnf_com' => self::TAX]);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, self::E_PAYMENT], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 400585.35, incomeTax: 0, due: 400585.35);
    }

    public function test_a_saved_bill_gets_no_row_until_its_income_tax_is_changed(): void
    {
        $job = $this->job('beximco');
        $this->duty->update(['is_customs_duty' => false]);
        $bill = $this->store($job);
        $this->duty->update(['is_customs_duty' => true]);

        $html = $this->get(route('chevron.cnf.bills.edit', $bill->id))->assertOk()->getContent();

        $this->assertStringContainsString('var savedEPaymentAmount = null;', $html);

        $this->update($bill, $job);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->port, self::OTHER]]);
        $this->assertTotals($bill, subTotal: 6319528.80, incomeTax: self::TAX, due: 6314278.14);

        $this->update($bill, $job, ['income_tax_cnf_com' => 1020]);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, self::DUTY], [$this->ePayment, -round(self::DUTY + 1020, 2)], [$this->port, self::OTHER]]);
        $this->assertEqualsWithDelta(0, (float) $bill->income_tax_cnf_com, 0.001);
    }

    public function test_changing_only_the_duty_of_a_saved_bill_leaves_its_row_as_saved(): void
    {
        $job = $this->job('beximco');
        $bill = $this->store($job);

        $this->update($bill, $job, ['rows' => [$this->row($this->duty, 6000000), $this->row($this->port, self::OTHER)]]);
        $bill->refresh();

        $this->assertRows($bill, [[$this->duty, 6000000], [$this->ePayment, self::E_PAYMENT], [$this->port, self::OTHER]]);
        $this->assertEqualsWithDelta(0, (float) $bill->income_tax_cnf_com, 0.001);
    }

    private function job(string $billFormat): ChevronJob
    {
        $customer = ChevronCustomer::create(['customer_id' => 'C1', 'name' => 'Beximco Pharma', 'bill_format' => $billFormat]);

        return ChevronJob::create([
            'job_no'     => 'JOB-1', 'branch_id' => self::BRANCH, 'customer_id' => $customer->id,
            'party_name' => 'Beximco Pharma', 'duty_amount' => 777,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ChevronExpenseHead $head, float $amount): array
    {
        return ['expense_category_id' => $head->expense_category_id, 'expense_head_id' => $head->id, 'amount' => $amount];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(ChevronJob $job, array $overrides = []): array
    {
        return $overrides + [
            'bill_type'             => 'C&F', 'bill_date' => '2026-12-20', 'job_id' => $job->id,
            'income_tax_cnf_com'    => self::TAX,
            'rows'                  => [$this->row($this->duty, self::DUTY), $this->row($this->port, self::OTHER)],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function store(ChevronJob $job, array $overrides = []): ChevronBill
    {
        $this->post(route('chevron.cnf.bills.store'), $this->payload($job, $overrides))
            ->assertSessionHasNoErrors()->assertRedirect(route('chevron.cnf.bills.index'));

        return ChevronBill::firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function update(ChevronBill $bill, ChevronJob $job, array $overrides = []): void
    {
        $this->put(route('chevron.cnf.bills.update', $bill->id), $this->payload($job, $overrides))
            ->assertSessionHasNoErrors()->assertRedirect(route('chevron.cnf.bills.index'));
    }

    private function printed(ChevronBill $bill): string
    {
        return $this->get(route('chevron.cnf.bills.print', $bill->id))->assertOk()->getContent();
    }

    /**
     * @param  list<array{0: ChevronExpenseHead, 1: float}>  $expected
     */
    private function assertRows(ChevronBill $bill, array $expected): void
    {
        $this->assertSame(
            array_map(fn (array $row) => [$row[0]->name, round($row[1], 2)], $expected),
            $bill->items()->orderBy('id')->get()->map(fn ($item) => [$item->expenseHead->name, round((float) $item->amount, 2)])->all(),
        );
    }

    private function assertTotals(ChevronBill $bill, float $subTotal, float $incomeTax, float $due): void
    {
        $this->assertEqualsWithDelta($subTotal, (float) $bill->sub_total, 0.001, 'sub total');
        $this->assertEqualsWithDelta($incomeTax, (float) $bill->income_tax_cnf_com, 0.001, 'income tax C&F');
        $this->assertEqualsWithDelta($due, (float) $bill->due_amount, 0.001, 'due');
    }
}
