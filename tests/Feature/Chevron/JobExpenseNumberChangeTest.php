<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronJobExpense;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\CreatesChevronNumberChangeSchema;
use Tests\TestCase;

/**
 * Changing a wrong expense number (context/plans/072).
 */
class JobExpenseNumberChangeTest extends TestCase
{
    use CreatesChevronNumberChangeSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createNumberChangeSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_number_changes_with_its_voucher_text(): void
    {
        $expense = $this->expense('EXP000009');
        $this->expense('EXP000001');
        $voucher = $this->voucher(ChevronJobExpense::WIP_SOURCE, $expense->id, 'EXP000009', 'Job expense EXP000009', 'cancelled');

        $this->patchNumber($this->url($expense), 'exp000002')->assertOk()->assertJsonPath('number', 'EXP000002');

        $this->assertSame('EXP000002', $expense->fresh()->expense_no);
        $this->assertSame('EXP000002', DB::table('acc_vouchers')->where('id', $voucher)->value('source_doc_no'));
        $this->assertSame('Job expense EXP000002', DB::table('acc_voucher_lines')->value('narration'));
    }

    public function test_a_duplicate_and_a_wrong_form_are_refused(): void
    {
        $this->expense('EXP000001');
        $expense = $this->expense('EXP000002');

        foreach (['EXP000001', 'EXP2', 'EXP000000'] as $wrong) {
            $this->patchNumber($this->url($expense), $wrong)->assertJsonValidationErrors('number');
        }
        $this->patchNumber($this->url($expense), 'EXP000002', allowed: false)->assertForbidden();

        $this->assertSame('EXP000002', $expense->fresh()->expense_no);
    }

    public function test_an_unused_number_above_the_series_is_allowed(): void
    {
        $expense = $this->expense('EXP000001');

        $this->patchNumber($this->url($expense), 'EXP000050')->assertOk();

        $this->assertSame('EXP000051', ChevronJobExpense::generateExpenseNo());
    }

    public function test_a_posted_expense_and_another_branchs_expense_are_refused(): void
    {
        $expense = $this->expense('EXP000005');
        $this->voucher(ChevronJobExpense::WIP_SOURCE, $expense->id, 'EXP000005', 'Job expense EXP000005');

        $this->patchNumber($this->url($expense), 'EXP000001')->assertJsonValidationErrors('number');

        session(['active_branch_id' => 5]);
        $this->patchNumber($this->url($expense), 'EXP000001')->assertNotFound();
    }

    private function url(ChevronJobExpense $expense): string
    {
        return route('chevron.cnf.job-expenses.number.update', $expense->id);
    }

    private function expense(string $number): ChevronJobExpense
    {
        return ChevronJobExpense::create(['expense_no' => $number, 'branch_id' => 6, 'date' => '2026-12-01', 'status' => 'Draft']);
    }
}
