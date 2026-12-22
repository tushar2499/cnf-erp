<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementEvent;
use App\Models\Accounting\AccStatementLine;
use App\Models\Accounting\AccStatementUpload;
use App\Models\Accounting\AccVoucher;
use App\Services\Accounting\StatementLedgerMatcher;
use App\Services\Accounting\VoucherService;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Throwable;

/**
 * Plan 057, phases 2 to 4: pick ledgers, check a batch, settle it in parts, undo, and the lock after a settle.
 */
class StatementUploadPostTest extends StatementUploadTestCase
{
    // ---------------------------------------------------------------- pick

    public function test_a_pick_saves_the_head_and_ledger_and_writes_one_event(): void
    {
        $statement = $this->parkExample();

        $line = $this->pickKey($statement, 5, 'contra_other');

        $this->assertSame([$this->acc['contra_other']->parent_id, $this->acc['contra_other']->id, AccStatementLine::MATCH_PICKED], [$line->chart_account_id, $line->ledger_account_id, $line->match_status]);
        $this->assertSame([$this->user->id], [$line->picked_by]);
        $this->assertNotNull($line->picked_at);

        $event = $statement->events()->where('event', AccStatementEvent::PICKED)->firstOrFail();
        $this->assertSame([$line->id, $line->reference_no], [$event->line_id, $event->reference_no]);
        $this->assertSame('Row 5: ledger empty → 0601010002', $event->detail);
    }

    public function test_a_head_without_a_ledger_is_head_only_and_clearing_both_leaves_the_line_unmatched(): void
    {
        $statement = $this->parkExample();
        $line = $this->lineAt($statement, 6);

        $headOnly = $this->service()->pick($line, $this->acc['loan_md']->parent_id, null, $this->user->id)['line'];
        $this->assertSame([AccStatementLine::MATCH_HEAD_ONLY, null], [$headOnly->match_status, $headOnly->ledger_account_id]);

        $cleared = $this->service()->pick($line, null, null, $this->user->id)['line'];
        $this->assertSame([AccStatementLine::MATCH_UNMATCHED, null, null], [$cleared->match_status, $cleared->chart_account_id, $cleared->ledger_account_id]);
    }

    public function test_the_funds_own_ledgers_cannot_be_picked(): void
    {
        $statement = $this->parkExample();
        $line = $this->lineAt($statement, 6);

        $this->assertRefused("is this fund's own ledger", fn () => $this->service()->pick($line, $this->acc['bank']->parent_id, $this->acc['bank']->id, $this->user->id));
        $this->assertRefused("is this fund's own contra ledger", fn () => $this->service()->pick($line, $this->acc['contra']->parent_id, $this->acc['contra']->id, $this->user->id));
        $this->assertSame(AccStatementLine::MATCH_MATCHED, $line->refresh()->match_status);
    }

    public function test_a_ledger_under_another_head_an_inactive_ledger_and_a_ledger_without_a_head_are_refused(): void
    {
        $statement = $this->parkExample();
        $line = $this->lineAt($statement, 6);
        $this->acc['salaries']->update(['is_active' => false]);

        $this->assertRefused('not under the chart head', fn () => $this->service()->pick($line, $this->acc['loan_md']->parent_id, $this->acc['charges']->id, $this->user->id));
        $this->assertRefused('Choose an active ledger', fn () => $this->service()->pick($line, $this->acc['salaries']->parent_id, $this->acc['salaries']->id, $this->user->id));
        $this->assertRefused('Choose the chart head first', fn () => $this->service()->pick($line, null, $this->acc['charges']->id, $this->user->id));
        $this->assertRefused('Choose an active chart head', fn () => $this->service()->pick($line, 999999, null, $this->user->id));
    }

    public function test_another_funds_contra_ledger_is_picked_and_its_bank_ledger_gives_a_warning(): void
    {
        $statement = $this->parkExample();
        $line = $this->lineAt($statement, 5);

        $contra = $this->service()->pick($line, $this->acc['contra_other']->parent_id, $this->acc['contra_other']->id, $this->user->id);
        $this->assertNull($contra['warning']);

        $bank = $this->service()->pick($line, $this->acc['bank_other']->parent_id, $this->acc['bank_other']->id, $this->user->id);
        $this->assertStringContainsString('Use its contra ledger', $bank['warning']);
        $this->assertSame($this->acc['bank_other']->id, $bank['line']->ledger_account_id);
    }

    public function test_the_options_never_offer_the_funds_own_ledgers_and_hide_a_head_with_no_ledger_left(): void
    {
        $statement = $this->parkExample();
        $matcher = app(StatementLedgerMatcher::class);

        $options = $matcher->options($statement);
        $ledgers = collect($options['ledgers'])->keyBy('code');

        $this->assertFalse($ledgers->has('0102020001'), 'own bank ledger');
        $this->assertFalse($ledgers->has('0601010001'), 'own contra ledger');
        $this->assertTrue($ledgers->has('0601010002'), "another fund's contra ledger");
        $this->assertTrue($ledgers->has('0102020002'), "another fund's bank ledger");
        $this->assertTrue($ledgers['0102020002']['warn']);
        $this->assertFalse($ledgers['0601010002']['warn']);
        $this->assertTrue(collect($options['heads'])->contains('code', '060101'));

        $this->acc['contra_other']->update(['is_active' => false]);
        $this->assertFalse(collect($matcher->options($statement)['heads'])->contains('code', '060101'), 'Contra head has no ledger left to pick');
    }

    public function test_a_bulk_pick_sets_pending_lines_only_and_writes_an_event_for_each(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');

        $ids = $statement->lines()->whereIn('sheet_row', [5, 10, 11])->pluck('id')->all();
        $count = $this->service()->bulkPick($statement->refresh(), $ids, $this->acc['salaries']->parent_id, $this->acc['salaries']->id, $this->user->id);

        $this->assertSame(2, $count);
        $this->assertSame($this->acc['salaries']->id, $this->lineAt($statement, 10)->ledger_account_id);
        $this->assertSame($this->acc['contra_other']->id, $this->lineAt($statement, 5)->ledger_account_id, 'a settled line is left alone');
        $this->assertSame(2, $statement->events()->where('event', AccStatementEvent::PICKED)->where('detail', 'like', '%→ 0502030049')->count());
        $this->assertSame(1, $statement->events()->where('event', AccStatementEvent::BULK_PICKED)->count());
        $this->assertRefused('still pending', fn () => $this->service()->bulkPick($statement, [$this->lineAt($statement, 5)->id], $this->acc['salaries']->parent_id, $this->acc['salaries']->id, $this->user->id));
    }

    public function test_matching_again_fills_a_ledger_added_to_the_chart_and_keeps_the_picks(): void
    {
        $path = $this->statement($this->exampleLines());
        $this->acc['advertising']->delete();
        $statement = $this->park($path);
        $this->assertSame(AccStatementLine::MATCH_HEAD_ONLY, $this->lineAt($statement, 18)->match_status);
        $this->pickKey($statement, 5, 'contra_other');

        $this->ledger('advertising', '0201010003', 'A4B Advertising For Business', '020101');
        $result = $this->service()->rematch($statement, $this->user->id);

        $this->assertSame(1, $result['changed']);
        $this->assertSame([AccStatementLine::MATCH_MATCHED, $this->acc['advertising']->id], [$this->lineAt($statement, 18)->match_status, $this->lineAt($statement, 18)->ledger_account_id]);
        $this->assertSame(AccStatementLine::MATCH_PICKED, $this->lineAt($statement, 5)->match_status);
        $this->assertSame(1, $statement->events()->where('event', AccStatementEvent::REMATCHED)->count());
    }

    // ---------------------------------------------------------------- check

    public function test_check_stops_while_a_line_has_no_ledger_and_names_the_rows(): void
    {
        $statement = $this->parkExample();

        $this->assertRefused('4 lines still need a ledger. Rows: 5, 11, 16, 20.', fn () => $this->checkThrough($statement));
        $this->assertSame(0, $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->count());
    }

    public function test_a_batch_holds_whole_dates_up_to_the_chosen_date(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);

        $batch = $this->service()->batch($statement, '2025-11-09');

        $this->assertSame([5, 9, 5], [$batch['first_row'], $batch['last_row'], $batch['lines']->count()]);
        $this->assertSame(['2025-10-27', '2025-11-09'], [$batch['from'], $batch['to']]);
        $this->assertSame([1020000.0, 909575.0, 0.0, 110425.0], [$batch['money_in'], $batch['money_out'], $batch['opening'], $batch['closing']]);
        $this->assertSame(['2025-10-27', '2025-11-05', '2025-11-06', '2025-11-09', '2025-12-03', '2025-12-04', '2025-12-07', '2025-12-11', '2025-12-15', '2025-12-18'], $batch['dates']);

        $whole = $this->service()->batch($statement);
        $this->assertSame([20, '2025-12-18'], [$whole['lines']->count(), $whole['through']]);
    }

    public function test_no_day_is_complete_while_the_first_day_has_a_line_without_a_ledger(): void
    {
        $statement = $this->parkExample();

        $batch = $this->service()->batch($statement);

        $this->assertNull($batch['ready_through']);
        $this->assertSame(['date' => '2025-10-27', 'lines' => 1, 'missing' => 1, 'ready' => false], $batch['days'][0]);
        $this->assertSame(['2025-12-03', 2, 1, false], [$batch['days'][4]['date'], $batch['days'][4]['lines'], $batch['days'][4]['missing'], $batch['days'][4]['ready']]);

        $default = $this->service()->defaultBatch($statement);
        $this->assertSame(['2025-10-27', 1], [$default['through'], $default['lines']->count()]);
    }

    public function test_the_complete_days_end_before_the_first_day_with_a_missing_ledger(): void
    {
        $statement = $this->parkExample();
        $this->pickKey($statement, 5, 'contra_other');

        $batch = $this->service()->batch($statement);

        $this->assertSame('2025-11-09', $batch['ready_through']);
        $this->assertSame([true, true, true, true, false, false, false, false, false, false], array_column($batch['days'], 'ready'));
        $this->assertSame([0, 0, 0, 0, 1, 0, 1, 1, 0, 0], array_column($batch['days'], 'missing'), 'rows 11, 16 and 20 have no ledger');

        $default = $this->service()->defaultBatch($statement);
        $this->assertSame(['2025-11-09', 5], [$default['through'], $default['lines']->count()]);
    }

    public function test_every_day_is_complete_when_every_line_has_a_ledger_and_the_default_batch_is_the_whole_file(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);

        $batch = $this->service()->defaultBatch($statement);

        $this->assertSame(['2025-12-18', 20], [$batch['ready_through'], $batch['lines']->count()]);
        $this->assertSame([], array_filter(array_column($batch['days'], 'ready'), fn (bool $ready) => ! $ready));
    }

    public function test_the_complete_days_can_be_checked_and_settled_while_a_later_day_has_no_ledger(): void
    {
        $statement = $this->parkExample();
        $this->pickKey($statement, 5, 'contra_other');

        $through = $this->service()->defaultBatch($statement)['ready_through'];
        $this->assertSame(5, $this->checkThrough($statement, $through)['lines']->count());
        $this->service()->settle($statement->refresh(), $this->user->id);

        $this->assertSame(5, $statement->lines()->where('status', AccStatementLine::STATUS_SETTLED)->count());
        $this->assertSame(15, $statement->lines()->where('status', AccStatementLine::STATUS_PENDING)->count());

        $next = $this->service()->batch($statement);
        $this->assertNull($next['ready_through'], 'the next day, 03-12-2025, still has row 11 without a ledger');
        $this->assertSame('2025-12-03', $next['days'][0]['date']);

        $this->pickKey($statement, 11, 'contra_other');
        $this->assertSame('2025-12-04', $this->service()->batch($statement)['ready_through']);
    }

    public function test_check_saves_the_demo_vouchers_on_the_lines_and_writes_no_voucher(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);

        $batch = $this->checkThrough($statement, '2025-11-06');

        $this->assertTrue($batch['checked']);
        $this->assertSame(4, $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->count());
        $this->assertSame(16, $statement->lines()->where('status', AccStatementLine::STATUS_PENDING)->count());
        $this->assertSame(AccStatement::STAGE_CHECKED, $statement->stage());
        $this->assertNothingPosted();

        $deposit = $this->lineAt($statement, 5);
        $this->assertSame(['contra', $this->acc['bank']->id, $this->acc['contra_other']->id, $this->user->id], [$deposit->voucher_type, $deposit->debit_account_id, $deposit->credit_account_id, $deposit->checked_by]);
        $loan = $this->lineAt($statement, 6);
        $this->assertSame(['receipt', $this->acc['bank']->id, $this->acc['loan_md']->id], [$loan->voucher_type, $loan->debit_account_id, $loan->credit_account_id]);
        $charge = $this->lineAt($statement, 7);
        $this->assertSame(['payment', $this->acc['charges']->id, $this->acc['bank']->id], [$charge->voucher_type, $charge->debit_account_id, $charge->credit_account_id]);
        $this->assertSame(1, $statement->events()->where('event', AccStatementEvent::CHECKED)->count());
    }

    public function test_a_checked_batch_blocks_a_second_check_and_a_pick_and_edit_ledgers_gives_the_lines_back(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->checkThrough($statement, '2025-11-06');

        $this->assertRefused('A batch is already checked', fn () => $this->checkThrough($statement));
        $this->assertRefused('is checked. Use Edit ledgers first', fn () => $this->pickKey($statement, 6, 'charges'));

        $this->assertSame(4, $this->service()->reopen($statement, $this->user->id));
        $line = $this->lineAt($statement, 6);
        $this->assertSame([AccStatementLine::STATUS_PENDING, null, null, null], [$line->status, $line->voucher_type, $line->debit_account_id, $line->checked_by]);
        $this->assertSame($this->acc['loan_md']->id, $line->ledger_account_id, 'the pick stays');
        $this->assertSame(1, $statement->events()->where('event', AccStatementEvent::LEDGERS_EDITED)->count());

        $this->assertSame($this->acc['charges']->id, $this->pickKey($statement, 6, 'charges')->ledger_account_id);
        $this->assertRefused('No batch is checked', fn () => $this->service()->reopen($statement, $this->user->id));
    }

    public function test_check_stops_when_the_books_do_not_open_with_the_balance_of_the_statement(): void
    {
        $statement = $this->park($this->statement($this->exampleLines(), 500));
        $this->pickRest($statement);

        $this->assertRefused('The ERP balance before 27-10-2025 is 0.00, but the statement is at 500.00 there.', fn () => $this->checkThrough($statement));
    }

    public function test_check_stops_when_a_deposit_of_these_dates_is_already_posted_elsewhere(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->manualDeposit('2025-11-05', 1000000);

        $this->assertRefused('After settling, the ERP balance would be 1,694,365.00, but the statement closes with 694,365.00', fn () => $this->checkThrough($statement));
    }

    public function test_a_line_posted_since_the_file_was_parked_is_skipped_and_check_stops(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $line = $this->lineAt($statement, 6);
        $this->manualDeposit('2025-01-01', 1)->update(['source_ref' => $line->line_hash]);

        $this->assertRefused('1 lines were posted since the file was parked and are now skipped (rows 6)', fn () => $this->checkThrough($statement));

        $this->assertSame(AccStatementLine::STATUS_SKIPPED, $line->refresh()->status);
        $this->assertSame(1, $statement->refresh()->lines_skipped);
    }

    // ---------------------------------------------------------------- demo

    public function test_the_demo_shows_the_checked_batch_and_writes_nothing(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->checkThrough($statement, '2025-11-09');

        $demo = $this->service()->demo($statement);

        $this->assertCount(5, $demo['vouchers']);
        $this->assertSame($statement->number().'-R0006', $demo['vouchers'][1]['ref']);
        $this->assertSame('Receipt', $demo['vouchers'][1]['type']);
        $this->assertSame('0102020001', $demo['vouchers'][1]['debit']['code']);
        $this->assertSame('0201080001', $demo['vouchers'][1]['credit']['code']);
        $this->assertSame($statement->number().'-R0006 · statement.xlsx row 6', $demo['vouchers'][1]['document']);
        $this->assertSame('010202', $demo['vouchers'][1]['debit']['head_code']);
        $this->assertSame('Cash At Bank', $demo['vouchers'][1]['debit']['head']);
        $this->assertSame(['id', 'code', 'name', 'head', 'head_code'], array_keys($demo['vouchers'][1]['credit']));
        $this->assertArrayNotHasKey('file_said', $demo['vouchers'][1]);
        $this->assertArrayNotHasKey('picked', $demo['vouchers'][1]);
        $this->assertSame($demo['totals']['debit'], $demo['totals']['credit']);
        $this->assertSame([1020000.0 + 909575.0, 1929575.0], [$demo['totals']['debit'], $demo['totals']['credit']]);
        $this->assertSame($this->acc['bank']->id, $demo['ledgers'][0]['id'], "the fund's ledger comes first");
        $this->assertNothingPosted();

        $ledger = $this->service()->demoLedger($statement, $this->acc['bank']->id);
        $this->assertTrue($ledger['is_fund']);
        $this->assertSame([0.0, 1020000.0, 909575.0, 110425.0], [$ledger['before'], $ledger['debit'], $ledger['credit'], $ledger['after']]);
        $this->assertSame([true, true, true, true, true], array_column($ledger['rows'], 'agrees'));
        $this->assertSame(['side' => 'Cr', 'head_code' => '060101', 'head' => 'Contra Assets', 'code' => '0601010002', 'name' => 'Contra 338675'], $ledger['rows'][0]['other']);
        $this->assertArrayNotHasKey('entry', $ledger['rows'][0]);
        $this->assertSame([20000.0, 1020000.0, 1019925.0, 1019425.0, 110425.0], array_column($ledger['rows'], 'balance'));
    }

    public function test_the_demo_is_what_settle_posts(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->checkThrough($statement);
        $demo = $this->service()->demo($statement);

        $this->service()->settle($statement->refresh(), $this->user->id);

        $posted = AccVoucher::with('lines')->orderBy('id')->get();
        $this->assertCount(20, $posted);
        foreach ($demo['vouchers'] as $index => $row) {
            $this->assertSame($row['document'], $posted[$index]->source_doc_no);
            $this->assertSame($row['amount'], (float) $posted[$index]->total_amount);
            $this->assertSame($row['debit']['id'], $posted[$index]->lines->firstWhere('debit', '>', 0)->account_id);
            $this->assertSame($row['credit']['id'], $posted[$index]->lines->firstWhere('credit', '>', 0)->account_id);
        }
    }

    // ---------------------------------------------------------------- settle

    public function test_settling_everything_posts_one_voucher_for_each_line_and_settles_the_statement(): void
    {
        $statement = $this->settleExample();

        $this->assertSame(20, AccVoucher::count());
        $this->assertEqualsCanonicalizing(['contra' => 4, 'receipt' => 7, 'payment' => 9], AccVoucher::pluck('voucher_type')->countBy()->all());
        $this->assertSame(694365.0, $this->bankBalance());
        $this->assertSame([AccStatement::STATUS_SETTLED, 20, AccStatement::STATUS_SETTLED], [$statement->status, $statement->lines_settled, $statement->stage()]);
        $this->assertNotNull($statement->settled_at);

        $upload = $statement->settlements()->firstOrFail();
        $this->assertSame([1, 20, 0, AccStatementUpload::STATUS_POSTED], [$upload->settlement_no, $upload->lines_posted, $upload->lines_skipped, $upload->status]);
        $this->assertSame([7050000.0, 6355635.0, 694365.0], [(float) $upload->money_in, (float) $upload->money_out, (float) $upload->closing_balance]);
        $this->assertSame(['2025-10-27', '2025-12-18'], [$upload->from_date->toDateString(), $upload->to_date->toDateString()]);
    }

    public function test_every_voucher_carries_the_line_reference_first_and_its_settlement(): void
    {
        $statement = $this->settleExample();
        $upload = $statement->settlements()->firstOrFail();
        $line = $this->lineAt($statement, 6);
        $voucher = AccVoucher::findOrFail($line->voucher_id);

        $this->assertSame($statement->number().'-R0006 · statement.xlsx row 6', $voucher->source_doc_no);
        $this->assertSame([AccStatementUpload::SOURCE_TYPE, $upload->id, $line->line_hash, true], [$voucher->source_type, $voucher->source_id, $voucher->source_ref, (bool) $voucher->is_auto]);
        $this->assertSame([AccStatementLine::STATUS_SETTLED, $upload->id, $this->user->id], [$line->status, $line->settlement_id, $line->settled_by]);
        $this->assertSame(20, $upload->vouchers()->count());
    }

    public function test_a_long_file_name_is_cut_so_the_reference_stays(): void
    {
        $statement = $this->service()->park($this->fund, $this->statement([$this->line('2025-11-01', 'Loan', 'loan_md', 0, 100)]), str_repeat('long-name-', 12).'.xlsx', $this->user->id)['statement'];
        $this->settleThrough($statement);

        $voucher = AccVoucher::firstOrFail();
        $this->assertLessThanOrEqual(100, mb_strlen($voucher->source_doc_no));
        $this->assertStringStartsWith($statement->number().'-R0005 · long-name-', $voucher->source_doc_no);
        $this->assertStringEndsWith(' row 5', $voucher->source_doc_no);
    }

    public function test_the_statement_settles_in_two_parts_with_the_worked_example_totals(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);

        $first = $this->settleThrough($statement, '2025-11-09');
        $statement->refresh();

        $this->assertSame([1, 5, '2025-10-27', '2025-11-09'], [$first->settlement_no, $first->lines_posted, $first->from_date->toDateString(), $first->to_date->toDateString()]);
        $this->assertSame([1020000.0, 909575.0, 110425.0], [(float) $first->money_in, (float) $first->money_out, (float) $first->closing_balance]);
        $this->assertSame([AccStatement::STAGE_PART_SETTLED, 5, 15, AccStatement::STATUS_OPEN], [$statement->stage(), $statement->lines_settled, $statement->linesPending(), $statement->status]);
        $this->assertSame(110425.0, $this->bankBalance());
        $this->assertNull($statement->settled_at);

        $second = $this->settleThrough($statement);
        $statement->refresh();

        $this->assertSame([2, 15, '2025-12-03', '2025-12-18'], [$second->settlement_no, $second->lines_posted, $second->from_date->toDateString(), $second->to_date->toDateString()]);
        $this->assertSame([6030000.0, 5446060.0, 694365.0, 110425.0], [(float) $second->money_in, (float) $second->money_out, (float) $second->closing_balance, (float) $second->opening_balance]);
        $this->assertSame([AccStatement::STATUS_SETTLED, 20, 0], [$statement->stage(), $statement->lines_settled, $statement->linesPending()]);
        $this->assertSame(694365.0, $this->bankBalance());
        $this->assertSame(20, AccVoucher::count());
    }

    public function test_pending_lines_stay_editable_while_earlier_dates_are_settled(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');

        $line = $this->pickKey($statement->refresh(), 10, 'charges');

        $this->assertSame($this->acc['charges']->id, $line->ledger_account_id);
        $this->assertRefused('is settled. Undo its settlement to change it', fn () => $this->pickKey($statement, 5, 'charges'));
    }

    public function test_settle_needs_a_checked_batch(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);

        $this->assertRefused('Nothing is checked. Check a batch first.', fn () => $this->service()->settle($statement, $this->user->id));
        $this->assertNothingPosted();
    }

    public function test_a_settled_batch_cannot_be_settled_again(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');

        $this->assertRefused('Nothing is checked', fn () => $this->service()->settle($statement->refresh(), $this->user->id));
        $this->assertSame(5, AccVoucher::count());
    }

    public function test_a_deposit_posted_after_the_check_stops_settle_and_gives_the_batch_back(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->checkThrough($statement, '2025-11-09');
        $this->manualDeposit('2025-11-05', 1000);

        $this->assertRefused('The books changed after the check. Nothing was posted.', fn () => $this->service()->settle($statement->refresh(), $this->user->id));

        $this->assertSame(0, AccVoucher::where('source_type', 'bank.statement')->count());
        $this->assertSame(0, $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->count());
        $this->assertSame(20, $statement->lines()->where('status', AccStatementLine::STATUS_PENDING)->count());
        $this->assertSame(1, $statement->events()->where('event', AccStatementEvent::LEDGERS_EDITED)->count());
    }

    public function test_a_line_posted_elsewhere_after_the_check_stops_settle_and_gives_the_batch_back(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->checkThrough($statement, '2025-11-09');

        $voucher = AccVoucher::create([
            'company_id' => $this->chevron()->id, 'voucher_no' => 'JV-2025-9001', 'voucher_type' => 'journal', 'voucher_date' => '2025-11-05',
            'status'     => 'posted', 'total_amount' => 10, 'source_ref' => $this->lineAt($statement, 6)->line_hash,
        ]);
        $voucher->lines()->create(['account_id' => $this->acc['charges']->id, 'debit' => 10, 'credit' => 0]);
        $voucher->lines()->create(['account_id' => $this->acc['capital']->id, 'debit' => 0, 'credit' => 10]);

        $this->assertRefused('Some lines were posted since the check. Nothing was posted.', fn () => $this->service()->settle($statement->refresh(), $this->user->id));

        $this->assertSame(0, AccVoucher::where('source_type', 'bank.statement')->count());
        $this->assertSame(0, $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->count());
    }

    public function test_one_failing_voucher_saves_nothing(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->checkThrough($statement);
        $this->acc['brush']->update(['is_active' => false]);

        try {
            $this->service()->settle($statement->refresh(), $this->user->id);
            $this->fail('Settle did not fail.');
        } catch (Throwable $e) {
            $this->assertNotSame('Settle did not fail.', $e->getMessage());
        }

        $this->assertSame(0, AccVoucher::count());
        $this->assertSame(0, AccStatementUpload::count());
        $this->assertSame(20, $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->count());
        $this->assertSame(0, $statement->refresh()->lines_settled);
    }

    public function test_the_customer_of_a_ledger_is_carried_on_its_voucher_line(): void
    {
        $this->acc['loan_md']->update(['party_type' => 'customer']);
        $customer = $this->chevronCustomerWithoutLedger('ABC Traders');
        AccPartyLedger::create(['company_id' => $this->chevron()->id, 'party_type' => 'customer', 'party_id' => $customer->id,
            'role'                           => 'receivable', 'account_id' => $this->acc['loan_md']->id]);

        $statement = $this->park($this->statement([$this->line('2025-11-01', 'Receipt', 'loan_md', 0, 100)]));
        $this->checkThrough($statement);

        $line = $this->lineAt($statement, 5);
        $this->assertSame(['customer', $customer->id, 'ABC Traders'], [$line->party_type, $line->party_id, $line->party_name]);

        $this->service()->settle($statement->refresh(), $this->user->id);
        $voucherLine = AccVoucher::firstOrFail()->lines()->where('account_id', $this->acc['loan_md']->id)->firstOrFail();
        $this->assertSame(['customer', $customer->id], [$voucherLine->party_type, $voucherLine->party_id]);
    }

    public function test_an_action_waits_for_the_one_that_is_running(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);

        $lock = Cache::lock('statement-upload:'.$statement->account_id, 60);
        $lock->get();

        try {
            $this->assertRefused('Another action on this fund is running', fn () => $this->checkThrough($statement));
        } finally {
            $lock->release();
        }

        $this->assertTrue($this->checkThrough($statement)['checked']);
    }

    // ---------------------------------------------------------------- undo

    public function test_undo_cancels_the_vouchers_and_gives_the_lines_back_as_checked(): void
    {
        $statement = $this->settleExample();
        $upload = $statement->settlements()->firstOrFail();

        $count = $this->service()->undo($upload, 'Wrong file', $this->user->id);
        $statement->refresh();

        $this->assertSame(20, $count);
        $this->assertSame(0, AccVoucher::posted()->count());
        $this->assertSame(0.0, $this->bankBalance());
        $this->assertSame(AccStatementUpload::STATUS_UNDONE, $upload->refresh()->status);
        $this->assertSame([AccStatement::STATUS_OPEN, 0, AccStatement::STAGE_CHECKED], [$statement->status, $statement->lines_settled, $statement->stage()]);
        $this->assertNull($statement->settled_at);

        $line = $this->lineAt($statement, 6);
        $this->assertSame([AccStatementLine::STATUS_CHECKED, null, null, null], [$line->status, $line->settlement_id, $line->voucher_id, $line->settled_by]);
        $this->assertSame($this->acc['loan_md']->id, $line->credit_account_id, 'the demo voucher is kept');
        $this->assertSame(1, $statement->events()->where('event', AccStatementEvent::UNDONE)->count());
        $this->assertSame(AccVoucher::count(), AccVoucher::where('status', 'cancelled')->where('cancel_reason', 'Wrong file')->count());
    }

    public function test_after_an_undo_the_batch_settles_again_with_new_vouchers(): void
    {
        $statement = $this->settleExample();
        $this->service()->undo($statement->settlements()->firstOrFail(), 'Again', $this->user->id);

        $upload = $this->service()->settle($statement->refresh(), $this->user->id);

        $this->assertSame([2, 20], [$upload->settlement_no, $upload->lines_posted]);
        $this->assertSame(20, AccVoucher::posted()->count());
        $this->assertSame(694365.0, $this->bankBalance());
        $this->assertTrue($statement->refresh()->isSettled());
    }

    public function test_only_the_newest_settlement_of_a_fund_can_be_undone_and_only_once(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $first = $this->settleThrough($statement, '2025-11-09');
        $second = $this->settleThrough($statement->refresh());

        $this->assertRefused('Only the newest settlement of this fund can be undone', fn () => $this->service()->undo($first, 'No', $this->user->id));

        $this->service()->undo($second, 'Last first', $this->user->id);
        $this->assertRefused('already undone', fn () => $this->service()->undo($second, 'Twice', $this->user->id));

        $this->service()->undo($first->refresh(), 'Then the first', $this->user->id);
        $this->assertSame(0, AccVoucher::posted()->count());
    }

    // ---------------------------------------------------------------- discard and the lock

    public function test_a_statement_without_a_settled_line_can_be_discarded_with_a_reason(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);

        $this->service()->discard($statement, 'Wrong month', $this->user->id);
        $statement->refresh();

        $this->assertSame([AccStatement::STATUS_DISCARDED, 'Wrong month', AccStatement::STATUS_DISCARDED], [$statement->status, $statement->discard_reason, $statement->stage()]);
        $this->assertSame(0, $statement->lines()->count());
        $this->assertSame(1, $statement->events()->where('event', AccStatementEvent::DISCARDED)->count());
        $this->assertGreaterThan(3, $statement->events()->count(), 'the history stays');
    }

    public function test_a_discarded_statement_lets_the_same_file_be_parked_again_as_a_new_statement(): void
    {
        $path = $this->statement($this->exampleLines());
        $first = $this->park($path);
        $this->service()->discard($first, 'Start again', $this->user->id);

        $again = $this->park($path);

        $this->assertNotSame($first->id, $again->id);
        $this->assertSame(20, $again->lines()->count());
        $this->assertSame(2, AccStatement::count());
    }

    public function test_a_statement_with_a_settled_line_cannot_be_discarded(): void
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');

        $this->assertRefused($statement->number().' has 5 settled lines. Undo its settlements first.', fn () => $this->service()->discard($statement->refresh(), 'No', $this->user->id));

        $statement->refresh();
        $this->assertSame([AccStatement::STATUS_OPEN, 20, 5], [$statement->status, $statement->lines()->count(), $statement->lines_settled]);
        $this->assertTrue($statement->isLocked());
    }

    public function test_a_fully_settled_statement_cannot_be_discarded_either(): void
    {
        $statement = $this->settleExample();

        $this->assertRefused('has 20 settled lines', fn () => $this->service()->discard($statement, 'No', $this->user->id));
        $this->assertSame(20, $statement->lines()->count());
    }

    public function test_a_statement_whose_settlements_were_all_undone_can_be_discarded(): void
    {
        $statement = $this->settleExample();
        $this->service()->undo($statement->settlements()->firstOrFail(), 'Undo', $this->user->id);
        $statement->refresh();

        $this->assertFalse($statement->isLocked());

        $this->service()->discard($statement, 'Not needed', $this->user->id);

        $this->assertTrue($statement->refresh()->isDiscarded());
        $this->assertSame(1, AccStatementUpload::count(), 'the undone settlement stays as history');
    }

    public function test_a_discarded_statement_cannot_be_discarded_again_or_changed(): void
    {
        $statement = $this->parkExample();
        $this->service()->discard($statement, 'Gone', $this->user->id);

        $this->assertRefused('already discarded', fn () => $this->service()->discard($statement, 'Again', $this->user->id));
        $this->assertRefused('is Discarded. It cannot be changed.', fn () => $this->service()->rematch($statement, $this->user->id));
    }

    public function test_a_settled_line_refuses_every_change_and_delete(): void
    {
        $statement = $this->settleExample();
        $line = $this->lineAt($statement, 6);

        try {
            $line->update(['ledger_account_id' => $this->acc['charges']->id]);
            $this->fail('A settled line was changed.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('is settled. Undo its settlement to change it', $e->getMessage());
        }

        try {
            $line->delete();
            $this->fail('A settled line was deleted.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Undo its settlement to remove it', $e->getMessage());
        }

        $this->assertSame($this->acc['loan_md']->id, $line->refresh()->ledger_account_id);
    }

    public function test_a_settled_settlement_cannot_be_deleted(): void
    {
        $upload = $this->settleExample()->settlements()->firstOrFail();

        $this->expectException(LogicException::class);

        $upload->delete();
    }

    public function test_a_statement_voucher_cannot_be_cancelled_directly(): void
    {
        $statement = $this->settleExample();
        $voucher = AccVoucher::findOrFail($this->lineAt($statement, 6)->voucher_id);

        $this->assertRefused('Undo the settlement instead.', fn () => app(VoucherService::class)->cancel($voucher, 'Mistake', $this->user->id));

        $this->assertSame('posted', $voucher->refresh()->status);
        $this->assertNotNull($voucher->source_ref);
        $this->assertSame(AccStatementLine::STATUS_SETTLED, $this->lineAt($statement, 6)->status);
    }

    public function test_an_ordinary_voucher_can_still_be_cancelled(): void
    {
        $voucher = $this->manualDeposit('2025-11-01', 50);

        app(VoucherService::class)->cancel($voucher, 'Typo', $this->user->id);

        $this->assertSame('cancelled', $voucher->refresh()->status);
    }
}
