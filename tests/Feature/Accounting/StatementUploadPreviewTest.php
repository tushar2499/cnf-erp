<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementEvent;
use App\Models\Accounting\AccStatementLine;
use App\Models\Accounting\AccVoucher;
use App\Services\Accounting\BankStatementReader;
use App\Services\Accounting\StatementFileException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Plan 057, phase 1: parking the file, the matching table of section 5.3, and the duplicate rules.
 */
class StatementUploadPreviewTest extends StatementUploadTestCase
{
    /**
     * @return array{0: ?int, 1: ?int, 2: string, 3: ?string}
     */
    private function matchOf(AccStatement $statement, int $row): array
    {
        $line = $this->lineAt($statement, $row);

        return [$line->chart_account_id, $line->ledger_account_id, $line->match_status, $line->match_note];
    }

    public function test_parking_saves_the_twenty_lines_and_posts_nothing(): void
    {
        $statement = $this->parkExample();

        $this->assertSame('STM'.str_pad((string) $statement->id, 4, '0', STR_PAD_LEFT), $statement->number());
        $this->assertSame([20, 0, 0, AccStatement::STATUS_OPEN], [$statement->lines_total, $statement->lines_skipped, $statement->lines_settled, $statement->status]);
        $this->assertSame(['2025-10-27', '2025-12-18'], [$statement->from_date->toDateString(), $statement->to_date->toDateString()]);
        $this->assertSame([0.0, 694365.0], [(float) $statement->opening_balance, (float) $statement->closing_balance]);
        $this->assertSame([$this->fund->id, $this->acc['bank']->id, $this->acc['contra']->id], [$statement->chevron_account_id, $statement->account_id, $statement->contra_account_id]);
        $this->assertSame('statement.xlsx', $statement->file_name);
        $this->assertSame(64, strlen($statement->file_hash));

        $this->assertSame(20, $statement->lines()->count());
        $this->assertSame(20, $statement->lines()->where('status', AccStatementLine::STATUS_PENDING)->count());
        $this->assertSame(AccStatement::STAGE_DRAFT, $statement->stage());
        $this->assertNothingPosted();
        $this->assertSame(0, AccVoucher::count());
    }

    public function test_each_line_carries_its_row_reference_and_what_the_file_said(): void
    {
        $statement = $this->parkExample();
        $line = $this->lineAt($statement, 6);

        $this->assertSame($statement->number().'-R0006', $line->reference_no);
        $this->assertSame('2025-11-05', $line->line_date->toDateString());
        $this->assertSame(['in', '1000000.00', '1020000.00'], [$line->money, (string) $line->amount, (string) $line->file_balance]);
        $this->assertSame('020108_Loan From Directors', $line->file_chart);
        $this->assertSame('0201080001_Loan From Managing Directors - A.H.M Abdullah', $line->file_ledger);
        $this->assertSame(20, $statement->lines()->pluck('reference_no')->unique()->count());
    }

    public function test_the_history_starts_with_parked_and_matched(): void
    {
        $statement = $this->parkExample();

        $events = $statement->events()->orderBy('id')->get();
        $this->assertSame([AccStatementEvent::PARKED, AccStatementEvent::MATCHED], $events->pluck('event')->all());
        $this->assertSame($this->user->id, $events[0]->created_by);
        $this->assertSame('16 matched, 4 head only, 0 unmatched, 0 already posted.', $events[1]->detail);
    }

    public function test_lines_with_a_head_and_a_ledger_in_the_chart_are_matched_and_the_own_contra_ledger_is_head_only(): void
    {
        $statement = $this->parkExample();

        $this->assertSame(
            [$this->acc['loan_md']->parent_id, $this->acc['loan_md']->id, AccStatementLine::MATCH_MATCHED, null],
            $this->matchOf($statement, 6),
        );

        [$head, $ledger, $status, $note] = $this->matchOf($statement, 5);
        $this->assertSame([$this->acc['contra']->parent_id, null, AccStatementLine::MATCH_HEAD_ONLY], [$head, $ledger, $status]);
        $this->assertStringContainsString('own contra', $note);

        $counts = $statement->lines()->pluck('match_status')->countBy()->all();
        $this->assertEquals([AccStatementLine::MATCH_MATCHED => 16, AccStatementLine::MATCH_HEAD_ONLY => 4], $counts);
    }

    public function test_the_funds_own_bank_ledger_is_head_only_and_never_selected(): void
    {
        $statement = $this->park($this->statement([$this->line('2025-11-01', 'Own', 'bank', 0, 10)]));

        [$head, $ledger, $status, $note] = $this->matchOf($statement, 5);

        $this->assertSame([$this->acc['bank']->parent_id, null, AccStatementLine::MATCH_HEAD_ONLY], [$head, $ledger, $status]);
        $this->assertStringContainsString("fund's own ledger", $note);
    }

    public function test_another_funds_contra_ledger_is_matched_because_a_transfer_posts_there(): void
    {
        $statement = $this->park($this->statement([$this->line('2025-11-01', 'Transfer', 'contra_other', 10)], 100));

        $this->assertSame(
            [$this->acc['contra_other']->parent_id, $this->acc['contra_other']->id, AccStatementLine::MATCH_MATCHED, null],
            $this->matchOf($statement, 5),
        );
    }

    public function test_a_ledger_missing_from_the_chart_leaves_the_head_selected_and_the_ledger_empty(): void
    {
        $path = $this->statement($this->exampleLines());
        $this->acc['advertising']->delete();

        $statement = $this->park($path);

        [$head, $ledger, $status, $note] = $this->matchOf($statement, 18);
        $this->assertSame([$this->acc['advertising']->parent_id, null, AccStatementLine::MATCH_HEAD_ONLY], [$head, $ledger, $status]);
        $this->assertStringContainsString('0201010003', $note);
        $this->assertStringContainsString('not in Chart of Accounts', $note);
    }

    public function test_an_empty_or_unwritten_cell_selects_nothing_and_does_not_reject_the_file(): void
    {
        $statement = $this->park($this->statement([
            $this->line('2025-11-01', 'No head', 'charges', 10, cells: ['Chart_of_Accounts' => null]),
            $this->line('2025-11-01', 'No ledger', 'charges', 10, cells: ['Ledger' => null]),
            $this->line('2025-11-01', 'No code', 'Bank Charges', 10, cells: ['Chart_of_Accounts' => '050204_Financial Expense']),
        ], 100));

        $this->assertSame([null, null, AccStatementLine::MATCH_UNMATCHED], array_slice($this->matchOf($statement, 5), 0, 3));
        $this->assertSame([$this->acc['charges']->parent_id, null, AccStatementLine::MATCH_HEAD_ONLY], array_slice($this->matchOf($statement, 6), 0, 3));
        $this->assertSame([$this->acc['charges']->parent_id, null, AccStatementLine::MATCH_HEAD_ONLY], array_slice($this->matchOf($statement, 7), 0, 3));
        $this->assertSame(3, $statement->lines()->count());
    }

    public function test_a_ledger_under_another_head_than_the_file_says_selects_nothing(): void
    {
        $statement = $this->park($this->statement([
            $this->line('2025-11-01', 'Loan', 'loan_md', 0, 100, ['Chart_of_Accounts' => '020101_Accounts Payable']),
        ]));

        $this->assertSame([null, null, AccStatementLine::MATCH_UNMATCHED], array_slice($this->matchOf($statement, 5), 0, 3));
    }

    public function test_a_wrongly_named_inactive_or_group_ledger_is_head_only_and_a_wrong_head_name_selects_nothing(): void
    {
        $this->acc['salaries']->update(['is_active' => false]);
        $statement = $this->park($this->statement([
            $this->line('2025-11-01', 'Inactive', 'salaries', 0, 10),
            $this->line('2025-11-01', 'Wrong name', '0502040006_Office Rent', 0, 10, ['Chart_of_Accounts' => '050204_Financial Expense']),
            $this->line('2025-11-01', 'Group', '050204_Financial Expense', 0, 10, ['Chart_of_Accounts' => '050204_Financial Expense']),
            $this->line('2025-11-01', 'Wrong head name', 'charges', 0, 10, ['Chart_of_Accounts' => '050204_Office Rent']),
        ]));

        foreach ([5, 6, 7] as $row) {
            $this->assertSame(AccStatementLine::MATCH_HEAD_ONLY, $this->matchOf($statement, $row)[2], "row {$row}");
            $this->assertNull($this->matchOf($statement, $row)[1], "row {$row}");
        }
        $this->assertSame([null, null, AccStatementLine::MATCH_UNMATCHED], array_slice($this->matchOf($statement, 8), 0, 3));
    }

    public function test_capitals_spaces_and_punctuation_do_not_change_a_name(): void
    {
        $statement = $this->park($this->statement([
            $this->line('2025-11-01', 'Charge', '0502040006_bank charges and fees', 0, 10, ['Chart_of_Accounts' => 'Financial Expense']),
            $this->line('2025-11-01', 'Charge', '0502040006_BANK CHARGES &  FEES FINANCE', 0, 10, ['Chart_of_Accounts' => '050204_FINANCIAL   expense']),
        ]));

        $this->assertSame(AccStatementLine::MATCH_UNMATCHED, $this->matchOf($statement, 5)[2], 'a head without its code selects nothing');
        $this->assertSame(AccStatementLine::MATCH_MATCHED, $this->matchOf($statement, 6)[2]);
    }

    public function test_the_file_may_have_no_chart_or_ledger_columns_filled_at_all(): void
    {
        $statement = $this->park($this->statement([
            $this->line('2025-11-01', 'Loan', 'x', 0, 100, ['Chart_of_Accounts' => null, 'Ledger' => null]),
        ]));

        $this->assertSame([null, null, AccStatementLine::MATCH_UNMATCHED], array_slice($this->matchOf($statement, 5), 0, 3));
    }

    public function test_a_problem_line_rejects_the_whole_file_and_saves_nothing(): void
    {
        $message = $this->parkRefusal($this->statement([
            $this->line('2025-11-01', 'Both', 'charges', 10, 30),
            $this->line('2025-11-01', 'Neither', 'charges', cells: ['Balance' => 500]),
        ]));

        $this->assertStringContainsString('Row 5: Both Debit and Credit have an amount.', $message);
        $this->assertStringContainsString('Row 6: No Debit or Credit, but the balance changed.', $message);
        $this->assertSame(0, AccStatement::count());
        $this->assertSame(0, AccStatementLine::count());
    }

    public function test_a_date_after_today_and_a_broken_running_balance_reject_the_file(): void
    {
        $message = $this->parkRefusal($this->statement([
            $this->line('2026-12-22', 'Tomorrow', 'loan_md', 0, 100),
            $this->line('2026-12-22', 'Wrong balance', 'loan_md', 0, 100, ['Balance' => 250]),
        ]));

        $this->assertStringContainsString('Row 5: Dated after today.', $message);
        $this->assertStringContainsString('Row 6: Balance should be 200.00, not 250.00.', $message);
    }

    public function test_lines_must_be_in_date_order(): void
    {
        $message = $this->parkRefusal($this->statement([
            $this->line('2025-11-05', 'Later first', 'loan_md', 0, 100),
            $this->line('2025-11-01', 'Earlier second', 'loan_md', 0, 100),
        ]));

        $this->assertStringContainsString('Row 6 is dated 01-11-2025 before row 5. Lines must be in date order.', $message);
        $this->assertSame(0, AccStatement::count());
    }

    public function test_a_formula_gives_its_saved_value_and_one_without_it_is_refused(): void
    {
        $lines = [$this->line('2025-11-01', 'Loan', 'loan_md', 0, 100, ['Balance' => '=J5+0'])];

        $this->assertSame(1, $this->park($this->statement($lines))->lines_total);

        $this->assertStringContainsString(
            'Row 5: Balance is a formula with no saved value. Open and save the file in Excel.',
            $this->parkRefusal($this->statement($lines, calculate: false), $this->otherFund),
        );
    }

    public function test_amounts_and_dates_typed_as_text_are_read(): void
    {
        $statement = $this->park($this->statement([
            $this->line('2025-11-01', 'Loan', 'loan_md', cells: ['Date' => '05-11-2025', 'Credit' => '1,500.50', 'Balance' => '1,500.50']),
        ]));

        $line = $this->lineAt($statement, 5);
        $this->assertSame(['2025-11-05', '1500.50'], [$line->line_date->toDateString(), (string) $line->amount]);
    }

    public function test_a_file_without_lines_says_which_headers_it_needs(): void
    {
        $this->assertSame(BankStatementReader::noLinesMessage(), $this->parkRefusal($this->statement([])));
    }

    public function test_a_file_without_the_header_row_is_refused(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['Name', 'Amount']]);
        $path = tempnam(sys_get_temp_dir(), 'statement').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $this->expectException(StatementFileException::class);
        $this->expectExceptionMessage('No transaction lines were found.');

        $this->park($path);
    }

    public function test_a_workbook_of_several_accounts_parks_only_the_selected_fund(): void
    {
        $path = $this->workbook([
            '1111001336301' => $this->exampleLines(),
            '1111001338675' => [$this->line('2025-11-12', 'Cash Deposit', 'contra_other', 0, 100000), $this->line('2025-11-20', 'VAT', 'charges', 75)],
        ]);

        $first = $this->park($path);
        $this->assertSame([20, 694365.0], [$first->lines_total, (float) $first->closing_balance]);

        $second = $this->park($path, $this->otherFund);
        $this->assertSame([2, 99925.0, $this->otherFund->id], [$second->lines_total, (float) $second->closing_balance, $second->chevron_account_id]);
    }

    public function test_a_workbook_without_the_selected_account_says_which_it_holds(): void
    {
        $path = $this->workbook([
            '1111001338675' => [$this->line('2025-11-01', 'Deposit', 'contra_other', 0, 500)],
            '1111001335991' => [$this->line('2025-11-01', 'Loan', 'loan_md', 0, 700)],
        ]);

        $this->expectException(StatementFileException::class);
        $this->expectExceptionMessage('This file holds 2 accounts (1111001338675, 1111001335991), and none of them is 1111-001336-301.');

        $this->park($path);
    }

    public function test_a_fund_without_a_ledger_cannot_be_parked(): void
    {
        AccPartyLedger::where('party_id', $this->fund->id)->delete();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('This fund has no bank ledger. Set it first.');

        $this->park($this->statement($this->exampleLines()));
    }

    public function test_a_fund_ledger_with_vouchers_of_another_company_is_refused(): void
    {
        $this->manualDeposit('2025-01-01', 10, $this->freights->id);

        $this->assertStringContainsString('The ledger 0102020001 already has vouchers of another company.', $this->parkRefusal($this->statement($this->exampleLines())));
    }

    public function test_the_same_file_again_opens_the_same_statement_and_adds_nothing(): void
    {
        $path = $this->statement($this->exampleLines());
        $first = $this->park($path);
        $this->pickKey($first, 5, 'contra_other');

        $again = $this->service()->park($this->fund, $path, 'renamed.xlsx', $this->user->id);

        $this->assertTrue($again['reopened']);
        $this->assertSame($first->id, $again['statement']->id);
        $this->assertSame(1, AccStatement::count());
        $this->assertSame(20, AccStatementLine::count());
        $this->assertSame('statement.xlsx', $again['statement']->file_name);
        $this->assertSame(AccStatementLine::MATCH_PICKED, $this->lineAt($first, 5)->match_status);
        $this->assertSame(1, $first->events()->where('event', AccStatementEvent::FILE_REOPENED)->count());
    }

    public function test_a_different_file_for_a_fund_with_an_open_statement_is_refused_with_a_link_to_it(): void
    {
        $first = $this->parkExample();

        try {
            $this->park($this->statement([$this->line('2025-12-20', 'Loan', 'loan_md', 0, 100)]));
            $this->fail('Nothing was refused.');
        } catch (StatementFileException $e) {
            $this->assertSame($first->id, $e->statementId);
            $this->assertStringContainsString($first->number().' open (Draft). Settle or discard it first.', $e->getMessage());
        }

        $this->assertSame(1, AccStatement::count());
    }

    public function test_another_fund_may_have_its_own_open_statement(): void
    {
        $this->parkExample();
        $other = $this->park($this->statement([$this->line('2025-11-12', 'Cash Deposit', 'contra_other', 0, 100000)]), $this->otherFund);

        $this->assertSame(2, AccStatement::count());
        $this->assertSame($this->otherFund->id, $other->chevron_account_id);
    }

    public function test_lines_already_on_a_posted_voucher_are_parked_as_skipped(): void
    {
        $first = $this->park($this->statement(array_slice($this->exampleLines(), 0, 3)));
        $this->pickRest($first);
        $this->settleThrough($first);
        $this->assertTrue($first->refresh()->isSettled());

        $second = $this->park($this->statement($this->exampleLines()));

        $this->assertSame([20, 3, 17], [$second->lines_total, $second->lines_skipped, $second->linesPending()]);
        $skipped = $second->lines()->where('status', AccStatementLine::STATUS_SKIPPED)->orderBy('sheet_row')->get();
        $this->assertSame([5, 6, 7], $skipped->pluck('sheet_row')->all());
        $this->assertSame([null, null], [$skipped[0]->chart_account_id, $skipped[0]->ledger_account_id]);
        $this->assertStringContainsString('Already posted', $skipped[0]->match_note);
    }

    public function test_a_file_whose_every_line_is_already_posted_is_refused(): void
    {
        $statement = $this->settleExample();
        $this->assertTrue($statement->isSettled());

        $this->assertSame('Every line of this file is already posted.', $this->parkRefusal($this->statement($this->exampleLines())));
    }

    public function test_equal_lines_of_one_day_are_both_kept(): void
    {
        $statement = $this->park($this->statement([
            $this->line('2025-11-01', 'Same', 'loan_md', 0, 100),
            $this->line('2025-11-01', 'Same', 'loan_md', 0, 100),
        ]));

        $this->assertSame(2, $statement->lines()->pluck('line_hash')->unique()->count());
    }

    public function test_a_line_is_never_parked_twice_in_one_statement(): void
    {
        $statement = $this->parkExample();

        $this->expectException(QueryException::class);

        $statement->lines()->create([
            'sheet_row' => 99, 'reference_no' => $statement->number().'-R0099', 'line_date' => '2025-11-05', 'money' => 'in', 'amount' => 1,
            'line_hash' => $this->lineAt($statement, 6)->line_hash, 'match_status' => 'unmatched', 'status' => 'pending',
        ]);
    }

    public function test_the_history_cannot_be_changed_or_deleted(): void
    {
        $event = $this->parkExample()->events()->firstOrFail();

        $this->expectException(\LogicException::class);

        $event->update(['detail' => 'changed']);
    }
}
