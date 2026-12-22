<?php

namespace Tests\Feature\Accounting;

use App\Services\Accounting\ReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The worked example of context/plans/056, section 10, settled as plan 057 does it, in two parts: after the 20
 * lines are settled, the Ledger and Trial Balance show its figures. The four lines of the fund's own contra ledger are
 * picked as the contra ledger of the other account, since a fund's own ledgers cannot be picked.
 */
class StatementUploadLedgerTest extends StatementUploadTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');
        $this->settleThrough($statement->refresh());

        // The ledger list without an account looks up job numbers.
        foreach (['chevron_jobs' => ['job_no'], 'chevron_bills' => ['bill_no', 'job_id'], 'chevron_job_expenses' => ['expense_no', 'job_id']] as $table => $columns) {
            Schema::create($table, function (Blueprint $blueprint) use ($columns) {
                $blueprint->id();
                foreach ($columns as $column) {
                    $blueprint->string($column)->nullable();
                }
                $blueprint->timestamps();
            });
        }
    }

    public function test_the_trial_balance_shows_the_balances_of_the_example(): void
    {
        $report = app(ReportService::class)->trialBalance($this->chevron()->id, '2025-10-01', '2025-12-31');

        $this->assertSame([
            '0102020001' => 694365.0,
            '0102070004' => 909000.0,
            '0201010003' => 450000.0,
            '0201010012' => 36000.0,
            '0201080001' => -4900000.0,
            '0201080002' => 0.0,
            '0502030049' => 130000.0,
            '0502040006' => 635.0,
            '0601010002' => 2680000.0,
        ], collect($report['rows'])->pluck('closing', 'code')->all());
        $this->assertSame(13405635.0, $report['totals']['debit']);
        $this->assertSame(13405635.0, $report['totals']['credit']);
        $this->assertSame($report['totals']['closing_dr'], $report['totals']['closing_cr']);
    }

    public function test_the_bank_ledger_runs_to_the_closing_balance_of_the_statement(): void
    {
        $ledger = app(ReportService::class)->ledger($this->acc['bank'], $this->chevron()->id, '2025-10-01', '2025-12-31');

        $this->assertCount(20, $ledger['rows']);
        $this->assertSame([7050000.0, 6355635.0, 694365.0], [$ledger['total_debit'], $ledger['total_credit'], $ledger['closing']]);
        $this->assertSame(
            [20000.0, 1020000.0, 1019925.0, 1019425.0, 110425.0],
            array_column(array_slice($ledger['rows'], 0, 5), 'balance'),
        );
        $this->assertSame('Contra 338675', $ledger['rows'][0]['particulars']);
        $this->assertSame('Contra Assets › Contra 338675', $ledger['rows'][0]['particulars_with_head']);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function ledgerPage(array $query = []): string
    {
        return (string) $this->actingAs($this->userWith(['admin.accounting.report.ledger']))
            ->get(route('admin.accounting.reports.ledger', $query + [
                'company_id' => $this->chevron()->id, 'account_id' => $this->acc['bank']->id, 'from' => '2025-10-01', 'to' => '2025-12-31',
            ]))
            ->assertOk()
            ->getContent();
    }

    public function test_the_ledger_screen_names_the_chart_head(): void
    {
        $html = $this->ledgerPage();

        $this->assertStringContainsString('Ledger — Cash At Bank › 0102020001 Bank 336301', $html);
        $this->assertStringContainsString('<div class="side-head"><span class="side-mark" title="Credit">Cr</span>020108 – Loan From Directors</div>', $html);
        $this->assertStringContainsString('<div class="side-ledger">0201080001 – Loan From Managing Directors - A.H.M Abdullah</div>', $html);
        $this->assertStringContainsString('Show both sides', $html);
        $this->assertStringNotContainsString('class="other-side"', $html);
    }

    public function test_both_sides_shows_the_other_entry_of_each_voucher_and_keeps_the_totals(): void
    {
        $html = $this->ledgerPage(['both' => 1]);

        $this->assertSame(20, substr_count($html, 'class="other-side"'));
        $this->assertStringContainsString('<div class="side-head"><span class="side-mark" title="Credit">Cr</span>060101 – Contra Assets</div>', $html);
        $this->assertStringContainsString('<div class="side-head"><span class="side-mark" title="Debit">Dr</span>010202 – Cash At Bank</div>', $html);
        $this->assertStringContainsString('<div class="side-ledger">0102020001 – Bank 336301</div>', $html);
        $this->assertStringContainsString('7,050,000.00', $html);
        $this->assertStringContainsString('6,355,635.00', $html);
    }

    public function test_every_row_of_the_ledger_list_carries_the_other_side_of_its_voucher_marked_dr_or_cr(): void
    {
        $entries = app(ReportService::class)->entries($this->chevron()->id, '2025-10-01', '2025-12-31');
        $rows = collect($entries['rows']);

        $this->assertCount(40, $rows);
        $this->assertTrue($rows->every(fn (array $row) => count($row['others']) === 1));

        // The first voucher: the bank is debited and the contra ledger credited, and each row names the other one.
        [$bankRow, $contraRow] = [$rows[0], $rows[1]];
        $this->assertSame([$this->acc['bank']->id, 20000.0, 0.0], [$bankRow['account_id'], $bankRow['debit'], $bankRow['credit']]);
        $this->assertSame([$this->acc['contra_other']->id, 0.0, 20000.0], [$contraRow['account_id'], $contraRow['debit'], $contraRow['credit']]);
        $this->assertSame([0.0, 20000.0, '060101', 'Contra Assets', '0601010002', 'Contra 338675'], [$bankRow['others'][0]['debit'], $bankRow['others'][0]['credit'], $bankRow['others'][0]['head_code'], $bankRow['others'][0]['head'], $bankRow['others'][0]['code'], $bankRow['others'][0]['name']]);
        $this->assertSame([20000.0, 0.0, '010202', 'Cash At Bank', '0102020001', 'Bank 336301'], [$contraRow['others'][0]['debit'], $contraRow['others'][0]['credit'], $contraRow['others'][0]['head_code'], $contraRow['others'][0]['head'], $contraRow['others'][0]['code'], $contraRow['others'][0]['name']]);
        $this->assertSame('Contra 338675', $bankRow['particulars']);
    }

    public function test_the_ledger_list_shows_the_particulars_as_the_voucher_shows_the_other_side(): void
    {
        $html = $this->ledgerPage(['account_id' => '']);

        // A debit row names the credited side and a credit row the debited side, so no head sits next to the wrong amount.
        $this->assertSame(20, substr_count($html, 'title="Credit">Cr</span>'));
        $this->assertSame(20, substr_count($html, 'title="Debit">Dr</span>'));
        $this->assertSame(40, substr_count($html, 'class="side-entry"'));
        $this->assertStringContainsString('<div class="side-head"><span class="side-mark" title="Credit">Cr</span>060101 – Contra Assets</div><div class="side-arrow" aria-hidden="true">&gt;&gt;</div><div class="side-ledger">0601010002 – Contra 338675</div>', preg_replace('/>\s+</', '><', $html));
        $this->assertStringContainsString('<div class="side-head"><span class="side-mark" title="Debit">Dr</span>010202 – Cash At Bank</div><div class="side-arrow" aria-hidden="true">&gt;&gt;</div><div class="side-ledger">0102020001 – Bank 336301</div>', preg_replace('/>\s+</', '><', $html));
        $this->assertStringContainsString('.side-cell .side-mark', $html);
    }

    public function test_the_cash_book_shows_the_other_side_the_same_way(): void
    {
        $html = (string) $this->actingAs($this->superUser())
            ->get(route('admin.accounting.reports.cash-book', ['company_id' => $this->chevron()->id, 'from' => '2025-10-01', 'to' => '2025-12-31']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('title="Credit">Cr</span>060101 – Contra Assets', preg_replace('/>\s+</', '><', $html));
        $this->assertStringContainsString('<div class="side-ledger">0601010002 – Contra 338675</div>', preg_replace('/>\s+</', '><', $html));
    }
}
