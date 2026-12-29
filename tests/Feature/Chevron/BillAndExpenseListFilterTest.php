<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Employee;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The C&F bill and job expense lists and pages by branch (plans 055 and 100): the main branch sees every branch's
 * records, may narrow to one, and may read and edit them.
 * Delete, approve and post voucher stay with the record's own branch.
 */
class BillAndExpenseListFilterTest extends AuditTestCase
{
    private const MAIN = 1;

    private const CTG = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');

        // Columns the app sets itself, so no model lists them as fillable.
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_job_id')->nullable();
            $table->unsignedInteger('partial_seq')->nullable();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'is_active' => 1]);
        DB::table('chevron_branches')->insert([
            ['id' => self::MAIN, 'name' => 'Head Office', 'code' => 'DK', 'is_main' => 1],
            ['id' => self::CTG, 'name' => 'Chittagong', 'code' => 'CTG', 'is_main' => 0],
        ]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function lists(): array
    {
        return [
            'bills'        => ['chevron.cnf.bills.index', 'bill_no'],
            'job expenses' => ['chevron.cnf.job-expenses.index', 'expense_no'],
        ];
    }

    #[Test]
    #[DataProvider('lists')]
    public function a_normal_branch_lists_only_its_own_records_even_when_it_asks_for_another(string $route, string $number): void
    {
        $this->record($route, 'DK-1', self::MAIN);
        $this->record($route, 'CTG-1', self::CTG);

        $this->onBranch(self::CTG);

        $this->assertSame(['CTG-1'], $this->numbers($this->rows($route), $number));
        $this->assertSame(['CTG-1'], $this->numbers($this->rows($route, ['branch_id' => self::MAIN]), $number));
        $this->assertSame(['CTG-1'], $this->numbers($this->rows($route, ['branch_id' => '']), $number));
    }

    #[Test]
    #[DataProvider('lists')]
    public function the_main_branch_lists_every_branchs_records_first_and_one_branch_when_picked(string $route, string $number): void
    {
        $this->record($route, 'DK-1', self::MAIN, '2026-12-01');
        $this->record($route, 'CTG-1', self::CTG, '2026-12-01');
        $this->record($route, 'CTG-2', self::CTG, '2026-12-15');

        $this->onBranch(self::MAIN);

        // First load, with no branch picked: every branch.
        $this->assertSame(['CTG-1', 'CTG-2', 'DK-1'], $this->numbers($this->rows($route), $number));
        $this->assertSame(['DK-1'], $this->numbers($this->rows($route, ['branch_id' => self::MAIN]), $number));

        $all = $this->rows($route, ['branch_id' => '']);
        $this->assertSame(['CTG-1', 'CTG-2', 'DK-1'], $this->numbers($all, $number));
        $this->assertEqualsCanonicalizing(
            ['Head Office', 'Chittagong', 'Chittagong'],
            array_column($all->json('data'), 'branch_name'),
        );
        $this->assertSame(['CTG-1', 'CTG-2'], $this->numbers($this->rows($route, ['branch_id' => self::CTG]), $number));
        $this->assertSame(['CTG-2'], $this->numbers($this->rows($route, ['branch_id' => '', 'from_date' => '2026-12-15']), $number));
        $this->assertSame(['CTG-1', 'DK-1'], $this->numbers($this->rows($route, ['branch_id' => '', 'to_date' => '2026-12-01']), $number));
        $this->assertSame(['DK-1'], $this->numbers($this->rows($route, ['branch_id' => self::MAIN, 'to_date' => '2026-12-01']), $number));
    }

    #[Test]
    public function the_list_totals_follow_the_filters(): void
    {
        $this->bill('DK-1', self::MAIN, '2026-12-01')->update(['net_payable' => 100]);
        $this->bill('CTG-1', self::CTG, '2026-12-15')->update(['net_payable' => 250]);
        $this->expense('DK-E', self::MAIN, '2026-12-01')->update(['total_expense_amount' => 40]);
        $this->expense('CTG-E', self::CTG, '2026-12-15')->update(['total_expense_amount' => 60]);

        $this->onBranch(self::MAIN);

        $bills = 'chevron.cnf.bills.index';
        $expenses = 'chevron.cnf.job-expenses.index';

        $this->assertSame('350.00', $this->rows($bills)->json('totals.net_payable'));
        $this->assertSame('100.00', $this->rows($bills, ['branch_id' => self::MAIN])->json('totals.net_payable'));
        $this->assertSame('350.00', $this->rows($bills, ['branch_id' => ''])->json('totals.net_payable'));
        $this->assertSame('250.00', $this->rows($bills, ['branch_id' => self::CTG])->json('totals.net_payable'));
        $this->assertSame('100.00', $this->rows($bills, ['branch_id' => '', 'to_date' => '2026-12-10'])->json('totals.net_payable'));
        $this->assertSame('100.00', $this->rows($expenses)->json('totals.expense'));
        $this->assertSame('40.00', $this->rows($expenses, ['branch_id' => self::MAIN])->json('totals.expense'));
        $this->assertSame('100.00', $this->rows($expenses, ['branch_id' => ''])->json('totals.expense'));
        $this->assertSame('60.00', $this->rows($expenses, ['branch_id' => '', 'from_date' => '2026-12-10'])->json('totals.expense'));
    }

    #[Test]
    public function the_bill_list_shows_the_round_off_and_totals_what_was_added_and_taken_off(): void
    {
        $this->bill('UP', self::MAIN, '2026-12-01')->update(['round_off' => 0.33]);
        $this->bill('DOWN', self::MAIN, '2026-12-15')->update(['round_off' => -0.12]);
        $this->bill('WHOLE', self::MAIN, '2026-12-15')->update(['round_off' => 0]);
        $this->bill('PAISA', self::MAIN, '2026-12-15');

        $this->onBranch(self::MAIN);

        $bills = 'chevron.cnf.bills.index';
        $all = $this->rows($bills);
        $cells = array_column($all->json('data'), 'round_off_fmt', 'bill_no');
        ksort($cells);

        $this->assertSame(['DOWN' => '-0.12', 'PAISA' => '', 'UP' => '+0.33', 'WHOLE' => '0.00'], $cells);
        $this->assertSame('0.33', $all->json('totals.round_off_plus'));
        $this->assertSame('-0.12', $all->json('totals.round_off_minus'));
        $this->assertSame('0.21', $all->json('totals.round_off_net'));

        $later = $this->rows($bills, ['from_date' => '2026-12-10']);
        $this->assertSame('0.00', $later->json('totals.round_off_plus'));
        $this->assertSame('-0.12', $later->json('totals.round_off_net'));
    }

    #[Test]
    #[DataProvider('lists')]
    public function the_branch_dropdown_and_column_show_only_on_the_main_branch(string $route): void
    {
        $this->onBranch(self::MAIN);
        $this->get(route($route))
            ->assertOk()
            ->assertSee('id="branchFilter"', false)
            ->assertSee('id="fromDate"', false)
            ->assertSee('id="btnReset"', false)
            ->assertSee('All Branches')
            ->assertSee('<option value="" selected>All Branches</option>', false)
            ->assertSee('<option value="1">Head Office</option>', false)
            ->assertSee('Chittagong')
            ->assertSee('<th>Branch</th>', false)
            ->assertSee("data: 'branch_name'", false);

        $this->onBranch(self::CTG);
        $this->get(route($route))
            ->assertOk()
            ->assertSee('id="fromDate"', false)
            ->assertSee('id="btnReset"', false)
            ->assertDontSee('id="branchFilter"', false)
            ->assertDontSee('All Branches')
            ->assertDontSee('<th>Branch</th>', false)
            ->assertDontSee("data: 'branch_name'", false);
    }

    #[Test]
    public function the_bill_list_offers_only_view_and_print_on_another_branchs_bill(): void
    {
        $this->bill('DK-1', self::MAIN);
        $this->bill('CTG-1', self::CTG);

        $this->onBranch(self::MAIN);
        $actions = array_column($this->rows('chevron.cnf.bills.index', ['branch_id' => ''])->json('data'), 'action', 'bill_no');

        foreach (['View', 'Print', 'Post voucher', 'Edit', 'Delete'] as $button) {
            $this->assertStringContainsString('title="'.$button.'"', $actions['DK-1']);
        }

        $this->assertStringContainsString('title="View"', $actions['CTG-1']);
        $this->assertStringContainsString('title="Print"', $actions['CTG-1']);
        $this->assertStringContainsString('title="Edit"', $actions['CTG-1']);

        foreach (['Post voucher', 'Delete'] as $button) {
            $this->assertStringNotContainsString('title="'.$button.'"', $actions['CTG-1']);
        }
    }

    #[Test]
    public function the_expense_list_offers_view_and_edit_on_another_branchs_expense(): void
    {
        foreach ([['DK-1', self::MAIN], ['CTG-1', self::CTG]] as [$number, $branch]) {
            $this->expense($number, $branch)->update(['status' => ChevronJobExpense::STATUS_DRAFT]);
            $this->expense($number.'-A', $branch)->update(['status' => ChevronJobExpense::STATUS_APPROVED]);
        }

        $this->onBranch(self::MAIN);
        $actions = array_column($this->rows('chevron.cnf.job-expenses.index', ['branch_id' => ''])->json('data'), 'action', 'expense_no');

        foreach (['View', 'Approve', 'Edit', 'Delete'] as $button) {
            $this->assertStringContainsString('title="'.$button.'"', $actions['DK-1']);
        }

        $this->assertStringContainsString('title="Post voucher"', $actions['DK-1-A']);

        foreach (['CTG-1', 'CTG-1-A'] as $other) {
            $this->assertStringContainsString('title="View"', $actions[$other]);
            $this->assertStringContainsString('title="Edit"', $actions[$other]);

            foreach (['Approve', 'Post voucher', 'Delete'] as $button) {
                $this->assertStringNotContainsString('title="'.$button.'"', $actions[$other]);
            }
        }
    }

    #[Test]
    public function the_main_branch_edits_another_branchs_bill_and_it_stays_in_that_branch(): void
    {
        $bill = $this->bill('1/AC/CTG/2026', self::CTG);

        $this->onBranch(self::MAIN);

        $this->get(route('chevron.cnf.bills.show', $bill))
            ->assertOk()
            ->assertSee(route('chevron.cnf.bills.print', $bill), false)
            ->assertSee(route('chevron.cnf.bills.edit', $bill), false)
            ->assertDontSee(route('chevron.cnf.bills.voucher.preview', $bill), false);
        $this->get(route('chevron.cnf.bills.print', $bill))->assertOk();

        $this->get(route('chevron.cnf.bills.edit', $bill))
            ->assertOk()
            ->assertSee('Editing a Chittagong branch bill. It stays in that branch.');
        $this->put(route('chevron.cnf.bills.update', $bill), $this->billPayload($bill))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('chevron.cnf.bills.index'));
        $this->assertDatabaseHas('chevron_bills', ['id' => $bill->id, 'branch_id' => self::CTG, 'sub_total' => 500]);

        $this->patchJson(route('chevron.cnf.bills.number.update', $bill), ['number' => '2/AC/CTG/2026'])->assertOk();
        $this->assertDatabaseHas('chevron_bills', ['id' => $bill->id, 'branch_id' => self::CTG, 'bill_no' => '2/AC/CTG/2026']);

        $this->delete(route('chevron.cnf.bills.destroy', $bill))->assertNotFound();
        $this->getJson(route('chevron.cnf.bills.voucher.preview', $bill))->assertNotFound();
        $this->postJson(route('chevron.cnf.bills.voucher.store', $bill))->assertNotFound();
        $this->assertDatabaseHas('chevron_bills', ['id' => $bill->id, 'branch_id' => self::CTG]);
    }

    #[Test]
    public function the_main_branch_edits_another_branchs_expense_and_it_stays_in_that_branch(): void
    {
        $expense = $this->expense('EXP000001', self::CTG);
        $payload = $this->expensePayload($expense);
        $employee = Employee::create(['code' => 'E-CTG', 'name' => 'Ctg Worker', 'is_active' => true]);
        $employee->branchAccess()->create(['branch_id' => self::CTG]);
        $payload['employee_id'] = $employee->id;

        $this->onBranch(self::MAIN);

        $this->get(route('chevron.cnf.job-expenses.show', $expense))
            ->assertOk()
            ->assertSee('This expense belongs to the Chittagong branch.')
            ->assertSee(route('chevron.cnf.job-expenses.edit', $expense), false);

        $this->get(route('chevron.cnf.job-expenses.edit', $expense))
            ->assertOk()
            ->assertSee('Editing a Chittagong branch expense. It stays in that branch.')
            ->assertSee('Ctg Worker');
        $this->put(route('chevron.cnf.job-expenses.update', $expense), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('chevron_job_expenses', [
            'id' => $expense->id, 'branch_id' => self::CTG, 'employee_id' => $employee->id, 'total_expense_amount' => 500,
        ]);

        // The saved employee stays selectable after losing the branch, and the expense still saves.
        $employee->branchAccess()->delete();
        $this->get(route('chevron.cnf.job-expenses.edit', $expense))->assertOk()->assertSee('Ctg Worker');
        $this->put(route('chevron.cnf.job-expenses.update', $expense), $payload)->assertSessionHasNoErrors();

        $this->patchJson(route('chevron.cnf.job-expenses.number.update', $expense), ['number' => 'EXP000002'])->assertOk();
        $this->assertDatabaseHas('chevron_job_expenses', ['id' => $expense->id, 'branch_id' => self::CTG, 'expense_no' => 'EXP000002']);

        $this->getJson(route('chevron.cnf.job-expenses.approval.show', $expense))->assertNotFound();
        $this->delete(route('chevron.cnf.job-expenses.destroy', $expense))->assertNotFound();
        $this->getJson(route('chevron.cnf.job-expenses.voucher.preview', $expense))->assertNotFound();
        $this->postJson(route('chevron.cnf.job-expenses.voucher.store', $expense))->assertNotFound();
        $this->assertDatabaseHas('chevron_job_expenses', ['id' => $expense->id, 'branch_id' => self::CTG]);
    }

    #[Test]
    public function a_branch_that_is_not_main_cannot_edit_another_branchs_records(): void
    {
        $bill = $this->bill('1/AC/DK/2026', self::MAIN);
        $expense = $this->expense('EXP000001', self::MAIN);

        $this->onBranch(self::CTG);

        $this->get(route('chevron.cnf.bills.edit', $bill))->assertNotFound();
        $this->put(route('chevron.cnf.bills.update', $bill), $this->billPayload($bill))->assertNotFound();
        $this->patchJson(route('chevron.cnf.bills.number.update', $bill), ['number' => '2/AC/DK/2026'])->assertNotFound();
        $this->get(route('chevron.cnf.job-expenses.edit', $expense))->assertNotFound();
        $this->put(route('chevron.cnf.job-expenses.update', $expense), $this->expensePayload($expense))->assertNotFound();
        $this->patchJson(route('chevron.cnf.job-expenses.number.update', $expense), ['number' => 'EXP000002'])->assertNotFound();
    }

    #[Test]
    public function editing_another_branchs_record_searches_the_jobs_of_that_branch(): void
    {
        $bill = $this->bill('CTG-1', self::CTG);
        $expense = $this->expense('CTG-E', self::CTG);
        $this->job(self::MAIN);
        ChevronJob::query()->update(['status' => 'Active']);

        $this->onBranch(self::MAIN);

        foreach ([
            route('chevron.cnf.bills.search-jobs', ['q' => 'JOB', 'bill_id' => $bill->id]),
            route('chevron.cnf.job-expenses.search-jobs', ['q' => 'JOB', 'expense_id' => $expense->id]),
        ] as $url) {
            $this->assertSame(['JOB-2'], array_map(
                fn (string $text) => strtok($text, ' '),
                array_column($this->getJson($url)->assertOk()->json(), 'text'),
            ));
        }

        $this->put(route('chevron.cnf.bills.update', $bill), ['job_id' => $this->job(self::MAIN)->id] + $this->billPayload($bill))
            ->assertSessionHasErrors('job_id');
    }

    #[Test]
    public function the_main_branch_reads_another_branchs_posted_vouchers(): void
    {
        $bill = $this->bill('CTG-1', self::CTG);
        $expense = $this->expense('CTG-E', self::CTG);
        $this->voucher('JV-1', ChevronBill::ACCOUNTING_SOURCE, $bill->id);
        $this->voucher('JV-2', ChevronJobExpense::WIP_SOURCE, $expense->id);

        $this->onBranch(self::MAIN);

        $this->getJson(route('chevron.cnf.bills.voucher.view', $bill))->assertOk()->assertJsonPath('voucher_no', 'JV-1');
        $this->getJson(route('chevron.cnf.job-expenses.voucher.view', $expense))->assertOk()->assertJsonPath('voucher_no', 'JV-2');
    }

    #[Test]
    public function a_normal_branch_cannot_open_another_branchs_bill(): void
    {
        $bill = $this->bill('DK-1', self::MAIN);
        $this->voucher('JV-1', ChevronBill::ACCOUNTING_SOURCE, $bill->id);

        $this->onBranch(self::CTG);

        $this->get(route('chevron.cnf.bills.show', $bill))->assertNotFound();
        $this->get(route('chevron.cnf.bills.print', $bill))->assertNotFound();
        $this->getJson(route('chevron.cnf.bills.voucher.view', $bill))->assertNotFound();
    }

    private function onBranch(int $branchId): void
    {
        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', $branchId);
    }

    private function record(string $route, string $number, int $branchId, string $date = '2026-12-10'): void
    {
        $route === 'chevron.cnf.bills.index'
            ? $this->bill($number, $branchId, $date)
            : $this->expense($number, $branchId, $date);
    }

    private function bill(string $billNo, int $branchId, string $date = '2026-12-10'): ChevronBill
    {
        return ChevronBill::create([
            'bill_no'       => $billNo,
            'branch_id'     => $branchId,
            'job_id'        => $this->job($branchId)->id,
            'bill_type'     => 'C&F',
            'bill_date'     => $date,
            'sub_total'     => 100,
            'total_payable' => 100,
            'status'        => 'Active',
        ]);
    }

    private function expense(string $expenseNo, int $branchId, string $date = '2026-12-10'): ChevronJobExpense
    {
        return ChevronJobExpense::create([
            'expense_no' => $expenseNo,
            'branch_id'  => $branchId,
            'job_id'     => $this->job($branchId)->id,
            'date'       => $date,
            'status'     => ChevronJobExpense::STATUS_DRAFT,
        ]);
    }

    private function job(int $branchId): ChevronJob
    {
        return ChevronJob::firstOrCreate(
            ['job_no' => 'JOB-'.$branchId],
            ['branch_id' => $branchId, 'party_name' => 'Acme', 'status' => 'Active'],
        );
    }

    private function voucher(string $voucherNo, string $sourceType, int $sourceId): void
    {
        DB::table('acc_vouchers')->insert([
            'voucher_no'  => $voucherNo,
            'source_type' => $sourceType,
            'source_id'   => $sourceId,
            'status'      => 'posted',
        ]);
    }

    /**
     * A bill form that passes validation, so a refusal is the branch rule and nothing else.
     *
     * @return array<string, mixed>
     */
    private function billPayload(ChevronBill $bill): array
    {
        return ['bill_type' => 'C&F', 'bill_date' => '2026-12-10', 'job_id' => $bill->job_id, 'sub_total' => 500];
    }

    /**
     * @return array<string, mixed>
     */
    private function expensePayload(ChevronJobExpense $expense): array
    {
        DB::table('chevron_expense_heads')->insert(['id' => 1, 'name' => 'Customs duty', 'is_job' => 1]);

        return [
            'job_id' => $expense->job_id, 'employee_id' => 1, 'date' => '2026-12-10',
            'rows'   => [['expense_head_id' => 1, 'expense_date' => '2026-12-10', 'expense_amount' => 500]],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function rows(string $route, array $filters = []): TestResponse
    {
        return $this->get(
            route($route, $filters + ['draw' => 1, 'start' => 0, 'length' => 100]),
            ['X-Requested-With' => 'XMLHttpRequest'],
        )->assertOk();
    }

    /**
     * @return list<string>
     */
    private function numbers(TestResponse $response, string $column): array
    {
        return collect($response->json('data'))->pluck($column)->sort()->values()->all();
    }
}
