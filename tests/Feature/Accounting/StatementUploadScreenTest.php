<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementLine;
use App\Models\Accounting\AccStatementUpload;
use App\Models\Accounting\AccVoucher;
use App\Services\Accounting\BankStatementReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Activitylog\Models\Activity;

/**
 * Plan 057, phase 5: the routes, permissions, JSON answers and screens of Statement Upload.
 */
class StatementUploadScreenTest extends StatementUploadTestCase
{
    private const ALL = [
        'admin.accounting.statement.list', 'admin.accounting.statement.upload', 'admin.accounting.statement.undo',
        'admin.accounting.voucher.view', 'admin.accounting.voucher.list', 'admin.accounting.voucher.cancel', 'admin.accounting.report.ledger',
    ];

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private function file(string $path, string $name = 'october.xlsx'): UploadedFile
    {
        return new UploadedFile($path, $name, null, null, true);
    }

    private function sendPark(string $path, string $name = 'october.xlsx'): TestResponse
    {
        return $this->post(route('admin.accounting.statement-uploads.store'),
            ['chevron_account_id' => $this->fund->id, 'file' => $this->file($path, $name)], self::AJAX);
    }

    private function parkAsUser(): AccStatement
    {
        $this->actingAs($this->userWith(self::ALL));
        $this->sendPark($this->statement($this->exampleLines()))->assertOk();

        return AccStatement::firstOrFail();
    }

    private function url(string $name, AccStatement|AccStatementUpload $model, mixed ...$more): string
    {
        return route("admin.accounting.statement-uploads.{$name}", [$model, ...$more]);
    }

    /**
     * @return array<string, mixed>
     */
    private function listJson(array $query = []): array
    {
        return $this->get(route('admin.accounting.statement-uploads.index', ['draw' => 1, 'start' => 0, 'length' => 10] + $query), self::AJAX)
            ->assertOk()
            ->json();
    }

    public function test_the_list_page_shows_the_new_upload_button_and_no_form(): void
    {
        $this->actingAs($this->userWith(self::ALL))
            ->get(route('admin.accounting.statement-uploads.index'))
            ->assertOk()
            ->assertSee('New statement upload')
            ->assertSee(route('admin.accounting.statement-uploads.create'))
            ->assertDontSee('id="statementForm"', false)
            ->assertDontSee('Park file')
            ->assertSee('No statement has been uploaded yet. Choose New statement upload.')
            ->assertSee('Show discarded')
            ->assertSee("label: 'Statement Upload'", false);
    }

    public function test_the_create_page_shows_the_steps_the_form_and_the_funds(): void
    {
        $this->actingAs($this->userWith(self::ALL))
            ->get(route('admin.accounting.statement-uploads.create'))
            ->assertOk()
            ->assertSee('New Statement Upload')
            ->assertSee('Park file')
            ->assertSee('Pick ledgers')
            ->assertSee('Check batch')
            ->assertSee('Settle')
            ->assertSee('id="statementForm"', false)
            ->assertSee('Select cash or bank fund')
            ->assertSee('1111-001336-301 · Chevron Lines (C&amp;F) Ltd. · Mercantile Bank PLC (Bank)', false)
            ->assertSee('data-ledger="0102020001"', false)
            ->assertSee('data-contra="0601010001"', false)
            ->assertSee('Choose statement Excel file (.xlsx)')
            ->assertSee('Back to list')
            ->assertSee(route('admin.accounting.statement-uploads.index'));
    }

    public function test_a_user_who_may_only_look_sees_the_list_but_not_the_create_page(): void
    {
        $this->actingAs($this->userWith(['admin.accounting.statement.list']));

        $this->get(route('admin.accounting.statement-uploads.index'))
            ->assertOk()
            ->assertDontSee('New statement upload')
            ->assertDontSee('id="statementForm"', false)
            ->assertSee('Statements');
        $this->get(route('admin.accounting.statement-uploads.create'))->assertForbidden();
    }

    public function test_a_user_who_may_only_upload_gets_the_create_page_without_the_list_link(): void
    {
        $this->actingAs($this->userWith(['admin.accounting.statement.upload']))
            ->get(route('admin.accounting.statement-uploads.create'))
            ->assertOk()
            ->assertDontSee('Back to list');
    }

    public function test_the_next_steps_show_on_the_statement_page_after_the_file_is_parked(): void
    {
        $this->actingAs($this->userWith(self::ALL));
        $response = $this->sendPark($this->statement($this->exampleLines()))->assertOk();
        $statement = AccStatement::firstOrFail();

        $this->assertSame($this->url('show', $statement), $response->json('redirect'));
        $this->get($response->json('redirect'))
            ->assertOk()
            ->assertSee($statement->number())
            ->assertSee('Pick ledgers')
            ->assertSee('Check batch');
    }

    public function test_every_action_needs_its_permission(): void
    {
        $statement = $this->parkAsUser();
        $line = $this->lineAt($statement, 6);
        $path = $this->statement($this->exampleLines());

        $this->actingAs($this->userWith(['admin.accounting.voucher.list']));

        $this->get(route('admin.accounting.statement-uploads.index'))->assertForbidden();
        $this->get(route('admin.accounting.statement-uploads.create'))->assertForbidden();
        $this->get(route('admin.accounting.statement-uploads.sample'))->assertForbidden();
        foreach (['show', 'lines', 'options', 'batch', 'demo', 'demo-ledger', 'history', 'references'] as $name) {
            $this->get($this->url($name, $statement))->assertForbidden();
        }
        $this->get($this->url('trail', $statement, $line))->assertForbidden();
        $this->sendPark($path)->assertForbidden();
        $this->patch($this->url('pick', $statement, $line), [], self::AJAX)->assertForbidden();
        foreach (['bulk', 'rematch', 'check', 'reopen', 'settle'] as $name) {
            $this->post($this->url($name, $statement), [], self::AJAX)->assertForbidden();
        }
        $this->delete($this->url('discard', $statement), ['reason' => 'x'], self::AJAX)->assertForbidden();

        $this->actingAs($this->userWith(['admin.accounting.statement.list']));
        $this->get($this->url('lines', $statement))->assertOk();
        $this->post($this->url('check', $statement), [], self::AJAX)->assertForbidden();
        $this->delete($this->url('discard', $statement), ['reason' => 'x'], self::AJAX)->assertForbidden();
    }

    public function test_undo_and_the_settlement_page_need_their_permissions(): void
    {
        $statement = $this->settleExample();
        $upload = $statement->settlements()->firstOrFail();

        $this->actingAs($this->userWith(['admin.accounting.voucher.list']));
        $this->get($this->url('settlements.show', $upload))->assertForbidden();
        $this->post($this->url('settlements.undo', $upload), ['reason' => 'x'], self::AJAX)->assertForbidden();

        $this->actingAs($this->userWith(['admin.accounting.statement.list', 'admin.accounting.statement.upload']));
        $this->post($this->url('settlements.undo', $upload), ['reason' => 'x'], self::AJAX)->assertForbidden();
    }

    public function test_the_form_names_what_is_missing(): void
    {
        $this->actingAs($this->userWith(self::ALL));
        $url = route('admin.accounting.statement-uploads.store');

        $this->post($url, [], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.chevron_account_id.0', 'Select a fund.')
            ->assertJsonPath('errors.file.0', 'Choose an .xlsx file.');

        $this->fund->update(['is_active' => false]);
        $this->post($url, ['chevron_account_id' => $this->fund->id, 'file' => UploadedFile::fake()->create('notes.pdf', 5, 'application/pdf')], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.chevron_account_id.0', 'Select a fund.')
            ->assertJsonPath('errors.file.0', 'Choose an .xlsx file.');
    }

    public function test_a_file_that_is_not_a_statement_says_why_under_the_field(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['Name', 'Amount']]);
        $path = tempnam(sys_get_temp_dir(), 'statement').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $this->actingAs($this->userWith(self::ALL));

        $this->sendPark($path)->assertStatus(422)->assertJsonPath('errors.file.0', BankStatementReader::noLinesMessage());
    }

    public function test_parking_answers_with_the_statement_page_and_logs_one_import(): void
    {
        $this->actingAs($this->userWith(self::ALL));

        $response = $this->sendPark($this->statement($this->exampleLines()))->assertOk();
        $statement = AccStatement::firstOrFail();

        $response->assertJsonPath('redirect', route('admin.accounting.statement-uploads.show', $statement));
        $this->assertStringContainsString("{$statement->number()} parked with 20 lines. Nothing is posted yet.", $response->json('message'));
        $this->assertSame('october.xlsx', $statement->file_name);
        $this->assertNothingPosted();

        $log = Activity::where('description', 'Imported: bank statement parked')->sole();
        $this->assertSame('october.xlsx', $log->properties['attributes']['file']);
        $this->assertSame(20, $log->properties['attributes']['lines']);
        $this->assertSame($this->chevron()->id, (int) $log->company_id);
    }

    public function test_the_same_file_again_opens_the_statement_and_another_file_is_refused_with_its_link(): void
    {
        $statement = $this->parkAsUser();
        $path = $this->statement($this->exampleLines());

        $this->sendPark($path)->assertOk()->assertJsonPath('message', "This file is already parked as {$statement->number()}. It is open.");
        $this->assertSame(1, AccStatement::count());

        $this->sendPark($this->statement([$this->line('2025-12-20', 'Loan', 'loan_md', 0, 100)]))
            ->assertStatus(422)
            ->assertJsonPath('statement_url', route('admin.accounting.statement-uploads.show', $statement));
    }

    public function test_the_statement_page_shows_the_fund_file_and_dates(): void
    {
        $statement = $this->parkAsUser();

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee($statement->number())
            ->assertSee('1111-001336-301 · Chevron Lines (C&amp;F) Ltd. · Mercantile Bank PLC (Bank)', false)
            ->assertSee('october.xlsx')
            ->assertSee('From 27-10-2025 To 18-12-2025')
            ->assertSee('Chevron Lines')
            ->assertSee('Draft')
            ->assertSee('Settle through')
            ->assertSee('Check batch')
            ->assertSee('Discard')
            ->assertSee('Reference list in Excel')
            ->assertSee('Set the same ledger on the ticked lines')
            ->assertSee('Select chart of account head')
            ->assertSee('Select ledger head under the chart head')
            ->assertDontSee('Cannot be deleted');
    }

    public function test_the_lines_table_has_head_and_ledger_columns_and_amounts_but_no_voucher_sides_or_balance(): void
    {
        $statement = $this->parkAsUser();

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('<th>Chart of account head</th><th>Ledger head</th><th>Type</th><th class="num">Debit</th><th class="num">Credit</th><th>State</th>', false)
            ->assertDontSee('Debit (Dr)')
            ->assertDontSee('Credit (Cr)')
            ->assertDontSee('(this fund)')
            ->assertDontSee('<th class="num">Balance</th>', false)
            ->assertDontSee('<th class="num">Amount</th>', false);
    }

    public function test_the_lines_and_the_options_come_as_json_without_the_own_ledgers(): void
    {
        $statement = $this->parkAsUser();

        $lines = $this->get($this->url('lines', $statement))->assertOk()->assertJsonCount(20, 'lines')->json();
        $this->assertSame(['total' => 20, 'pending' => 20, 'checked' => 0, 'settled' => 0, 'skipped' => 0], $lines['counts']);
        $this->assertSame([$statement->number().'-R0005', 5, 'head_only', null], [$lines['lines'][0]['ref'], $lines['lines'][0]['row'], $lines['lines'][0]['match'], $lines['lines'][0]['ledger_id']]);
        $this->assertSame('0201080001 – Loan From Managing Directors - A.H.M Abdullah', $lines['lines'][1]['ledger_text']);

        $options = $this->get($this->url('options', $statement))->assertOk()->json();
        $codes = collect($options['ledgers'])->pluck('code');
        $this->assertFalse($codes->contains('0102020001'));
        $this->assertFalse($codes->contains('0601010001'));
        $this->assertTrue($codes->contains('0601010002'));
    }

    public function test_the_lines_show_debit_and_credit_as_the_file_prints_them(): void
    {
        $statement = $this->parkAsUser();

        $lines = collect($this->get($this->url('lines', $statement))->assertOk()->json('lines'));

        $deposit = $lines->firstWhere('row', 5);
        $this->assertSame('in', $deposit['money']);
        $this->assertEquals([20000, 0, 20000], [$deposit['amount'], $deposit['debit'], $deposit['credit']]);

        $charge = $lines->first(fn (array $line) => $line['money'] === 'out');
        $this->assertEquals([$charge['amount'], 0], [$charge['debit'], $charge['credit']]);

        foreach ($lines as $line) {
            $this->assertEquals($line['money'] === 'out' ? $line['amount'] : 0, $line['debit'], "Debit of row {$line['row']}");
            $this->assertEquals($line['money'] === 'in' ? $line['amount'] : 0, $line['credit'], "Credit of row {$line['row']}");
        }

        $this->assertEqualsWithDelta(6355635, $lines->sum('debit'), 0.005);
        $this->assertEqualsWithDelta(7050000, $lines->sum('credit'), 0.005);
    }

    public function test_a_pick_answers_with_the_line_and_the_counts_and_a_refusal_says_why(): void
    {
        $statement = $this->parkAsUser();
        $line = $this->lineAt($statement, 5);
        $ledger = $this->acc['contra_other'];

        $this->patch($this->url('pick', $statement, $line), ['head_id' => $ledger->parent_id, 'ledger_id' => $ledger->id], self::AJAX)
            ->assertOk()
            ->assertJsonPath('line.ledger_id', $ledger->id)
            ->assertJsonPath('line.match', 'picked')
            ->assertJsonPath('line.ledger_text', '0601010002 – Contra 338675')
            ->assertJsonPath('counts.pending', 20);

        $own = $this->acc['contra'];
        $this->patch($this->url('pick', $statement, $line), ['head_id' => $own->parent_id, 'ledger_id' => $own->id], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.ledger_id.0', "0601010001 is this fund's own contra ledger. Choose another.");

        $this->patch($this->url('pick', $statement, $line), ['head_id' => $ledger->parent_id, 'ledger_id' => $this->acc['bank_other']->id], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.ledger_id.0', 'That ledger is not under the chart head.');
    }

    public function test_a_line_of_another_statement_is_not_found(): void
    {
        $statement = $this->parkAsUser();
        $other = $this->park($this->statement([$this->line('2025-11-12', 'Cash Deposit', 'contra_other', 0, 100000)]), $this->otherFund);

        $this->patch($this->url('pick', $statement, $this->lineAt($other, 5)), [], self::AJAX)->assertNotFound();
    }

    public function test_a_bulk_pick_and_a_re_match_answer_with_counts(): void
    {
        $statement = $this->parkAsUser();
        $head = $this->acc['contra_other']->parent_id;
        $ids = $statement->lines()->whereIn('sheet_row', [5, 11])->pluck('id')->all();

        $this->post($this->url('bulk', $statement), ['line_ids' => $ids, 'head_id' => $head, 'ledger_id' => $this->acc['contra_other']->id], self::AJAX)
            ->assertOk()
            ->assertJsonPath('message', '2 lines set.');
        $this->assertSame(AccStatementLine::MATCH_PICKED, $this->lineAt($statement, 11)->match_status);

        $this->post($this->url('bulk', $statement), ['line_ids' => []], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.line_ids.0', 'Tick at least one line.');

        $this->post($this->url('rematch', $statement), [], self::AJAX)->assertOk()->assertJsonPath('message', '18 lines matched again. 0 changed.');
    }

    public function test_check_refuses_while_a_ledger_is_missing_and_then_returns_the_batch(): void
    {
        $statement = $this->parkAsUser();

        $this->post($this->url('check', $statement), ['through' => '2025-11-09'], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.statement.0', '1 line still needs a ledger. Rows: 5.');

        $this->service()->bulkPick($statement, $statement->lines()->whereNull('ledger_account_id')->pluck('id')->all(), $this->acc['contra_other']->parent_id, $this->acc['contra_other']->id, $this->user->id);
        $this->actingAs($this->userWith(self::ALL));

        $this->post($this->url('check', $statement), ['through' => '2025-11-09'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('batch.lines', 5)
            ->assertJsonPath('batch.checked', true)
            ->assertJsonPath('batch.closing', 110425);

        $this->get($this->url('batch', $statement))->assertOk()->assertJsonPath('checked', true)->assertJsonPath('through', '2025-11-09');
        $this->assertNothingPosted();

        $log = Activity::where('description', "Statement {$statement->number()} checked")->sole();
        $this->assertSame('CHECK', $log->event);
        $this->assertSame($this->chevron()->id, (int) $log->company_id);
    }

    public function test_the_batch_answer_offers_the_complete_days_and_opens_on_the_last_one(): void
    {
        $statement = $this->parkAsUser();

        $none = $this->get($this->url('batch', $statement))->assertOk()->json();
        $this->assertNull($none['ready_through']);
        $this->assertSame('2025-10-27', $none['through']);
        $this->assertSame(['date' => '2025-10-27', 'lines' => 1, 'missing' => 1, 'ready' => false], $none['days'][0]);

        $this->pickKey($statement, 5, 'contra_other');

        $default = $this->get($this->url('batch', $statement))->assertOk()->json();
        $this->assertSame(['2025-11-09', '2025-11-09', 5], [$default['ready_through'], $default['through'], $default['lines']]);
        $this->assertSame(['2025-12-03', 2, 1, false], [$default['days'][4]['date'], $default['days'][4]['lines'], $default['days'][4]['missing'], $default['days'][4]['ready']]);

        $chosen = $this->get($this->url('batch', $statement).'?through=2025-12-04')->assertOk()->json();
        $this->assertSame(['2025-12-04', '2025-11-09'], [$chosen['through'], $chosen['ready_through']], 'a date the user picks is kept');
    }

    public function test_the_statement_page_has_the_complete_days_button_and_note(): void
    {
        $statement = $this->parkAsUser();

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('id="completeDays"', false)
            ->assertSee('id="readyInfo"', false)
            ->assertSee('Through last complete day');
    }

    public function test_the_batch_answer_names_the_dates_and_the_balance_problem(): void
    {
        $this->actingAs($this->userWith(self::ALL));
        $this->sendPark($this->statement($this->exampleLines(), 500))->assertOk();
        $statement = AccStatement::firstOrFail();

        $this->get($this->url('batch', $statement).'?through=2025-12-18')
            ->assertOk()
            ->assertJsonPath('dates.0', '2025-10-27')
            ->assertJsonPath('lines', 20)
            ->assertJsonPath('problems.0', 'The ERP balance before 27-10-2025 is 0.00, but the statement is at 500.00 there.');

        $this->get($this->url('batch', $statement))
            ->assertOk()
            ->assertJsonPath('through', '2025-10-27')
            ->assertJsonPath('lines', 1)
            ->assertJsonPath('problems.0', 'The ERP balance before 27-10-2025 is 0.00, but the statement is at 500.00 there.');

        $this->get($this->url('show', $statement))->assertOk()->assertSee('The ERP balance before 27-10-2025 is 0.00');
    }

    public function test_the_demo_screen_after_check_shows_the_banner_and_the_settle_button(): void
    {
        $statement = $this->parkAsUser();
        $this->pickRest($statement);
        $this->checkThrough($statement, '2025-11-09');

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('5 lines checked. The vouchers below are a demo. Nothing is posted yet.')
            ->assertSee('Edit ledgers')
            ->assertSee('I have checked the demo vouchers and ledgers')
            ->assertSee('Settle 5 lines')
            ->assertSee('Demo vouchers')
            ->assertSee('Demo ledger')
            ->assertSee('Ledger effect');

        $demo = $this->get($this->url('demo', $statement))->assertOk()->assertJsonCount(5, 'vouchers')->json();
        $this->assertSame($statement->number().'-R0006 · october.xlsx row 6', $demo['vouchers'][1]['document']);

        $this->get($this->url('demo-ledger', $statement).'?account_id='.$this->acc['bank']->id)
            ->assertOk()
            ->assertJsonPath('is_fund', true)
            ->assertJsonPath('after', 110425);
    }

    public function test_the_demo_vouchers_show_head_then_ledger_on_two_lines_and_no_file_said_column(): void
    {
        $statement = $this->parkAsUser();
        $this->pickRest($statement);
        $this->checkThrough($statement, '2025-11-09');

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('<th>Type</th><th>Debit (Dr)</th><th>Credit (Cr)</th>', false)
            ->assertSee('<th>Party</th><th>Voucher</th>', false)
            ->assertDontSee('File said → you picked')
            ->assertDontSee('Debit (Dr) head › ledger')
            ->assertDontSee('Credit (Cr) head › ledger')
            ->assertSee('function sideHtml(side, mark)', false)
            ->assertSee('<th>Type</th><th>Particulars</th>', false)
            ->assertDontSee('Entry (head › ledger)')
            ->assertSee('<div class="side-arrow" aria-hidden="true">&gt;&gt;</div>', false)
            ->assertSee('class="side-cell"', false);

        $voucher = $this->get($this->url('demo', $statement))->assertOk()->json('vouchers.1');
        $this->assertSame(['010202', 'Cash At Bank', '0102020001'], [$voucher['debit']['head_code'], $voucher['debit']['head'], $voucher['debit']['code']]);
        $this->assertNotEmpty($voucher['credit']['head_code']);
        $this->assertNotEmpty($voucher['credit']['head']);
    }

    public function test_the_voucher_of_a_settled_line_comes_as_json_for_the_modal(): void
    {
        $statement = $this->settleExample();
        $this->actingAs($this->userWith(self::ALL));
        $line = $statement->lines()->where('sheet_row', 6)->firstOrFail();

        $voucher = $this->get($this->url('voucher', $statement, $line))->assertOk()->json();

        $this->assertSame($line->voucher->voucher_no, $voucher['voucher_no']);
        $this->assertSame([$line->voucher_id, 'Receipt', '05-11-2025', true, null], [$voucher['id'], $voucher['type'], $voucher['date'], $voucher['posted'], $voucher['cancel_reason']]);
        $this->assertSame($statement->number().'-R0006', $voucher['reference']);
        $this->assertSame($statement->number().'-R0006 · statement.xlsx row 6', $voucher['document']);
        $this->assertCount(2, $voucher['lines']);
        $this->assertSame(['010202', 'Cash At Bank', '0102020001'], [$voucher['lines'][0]['head_code'], $voucher['lines'][0]['head'], $voucher['lines'][0]['code']]);
        $this->assertSame(['020108', '0201080001'], [$voucher['lines'][1]['head_code'], $voucher['lines'][1]['code']]);
        $this->assertEquals([1000000.0, 0.0], [$voucher['lines'][0]['debit'], $voucher['lines'][0]['credit']]);
        $this->assertEquals([0.0, 1000000.0], [$voucher['lines'][1]['debit'], $voucher['lines'][1]['credit']]);
        $this->assertEquals([1000000.0, 1000000.0], [$voucher['total_debit'], $voucher['total_credit']]);
        $this->assertNotNull($voucher['prepared_by']);
    }

    public function test_a_line_without_a_voucher_gives_404_and_a_line_of_another_statement_is_not_found(): void
    {
        $settledStatement = $this->settleExample();
        $settled = $settledStatement->lines()->whereNotNull('voucher_id')->firstOrFail();
        $this->actingAs($this->userWith(self::ALL));

        $other = $this->park($this->statement($this->exampleLines()), $this->otherFund, 'other.xlsx');
        $pending = $other->lines()->orderBy('sheet_row')->firstOrFail();

        $this->get($this->url('voucher', $other, $pending))->assertNotFound();
        $this->get($this->url('voucher', $other, $settled))->assertNotFound();
        $this->get($this->url('voucher', $settledStatement, $settled))->assertOk();
    }

    public function test_the_voucher_modal_needs_the_voucher_permission(): void
    {
        $statement = $this->settleExample();
        $line = $statement->lines()->where('sheet_row', 6)->firstOrFail();

        $this->actingAs($this->userWith(['admin.accounting.statement.list']));
        $this->get($this->url('voucher', $statement, $line))->assertForbidden();
        $this->get($this->url('show', $statement))->assertOk()->assertSee('"canVoucher":false', false);

        $this->actingAs($this->userWith(['admin.accounting.voucher.view']));
        $this->get($this->url('voucher', $statement, $line))->assertForbidden();

        $this->actingAs($this->userWith(['admin.accounting.statement.list', 'admin.accounting.voucher.view']));
        $this->get($this->url('voucher', $statement, $line))->assertOk();
    }

    public function test_the_statement_page_opens_vouchers_in_one_modal_and_not_on_another_page(): void
    {
        $statement = $this->settleExample();
        $this->actingAs($this->userWith(self::ALL));

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('id="voucherModal"', false)
            ->assertSee('id="voucherBody"', false)
            ->assertSee('"voucherOf":"'.str_replace('/', '\/', route('admin.accounting.statement-uploads.voucher', [$statement, '__LINE__'])).'"', false)
            ->assertSee('class="voucher-open"', false)
            ->assertSee("\$(document).on('click', 'a.voucher-open'", false)
            ->assertSee('function openPostedVoucher(lineId)', false)
            ->assertSee('function showVoucher(view)', false)
            ->assertDontSee('demoVoucherModal')
            ->assertDontSee('demoVoucherBody');
    }

    public function test_edit_ledgers_over_http_gives_the_lines_back(): void
    {
        $statement = $this->parkAsUser();
        $this->pickRest($statement);
        $this->checkThrough($statement, '2025-11-09');
        $this->actingAs($this->userWith(self::ALL));

        $this->post($this->url('reopen', $statement), [], self::AJAX)->assertOk();

        $this->assertSame(0, $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->count());
        $this->post($this->url('reopen', $statement), [], self::AJAX)->assertStatus(422)->assertJsonPath('errors.statement.0', 'No batch is checked.');
        $this->assertSame(1, Activity::where('event', 'REOPEN')->count());
    }

    public function test_settle_over_http_posts_logs_and_shows_the_settled_statement(): void
    {
        $statement = $this->parkAsUser();
        $this->pickRest($statement);
        $this->checkThrough($statement);
        $this->actingAs($this->userWith(self::ALL));

        $this->post($this->url('settle', $statement), [], self::AJAX)
            ->assertOk()
            ->assertJsonPath('message', 'Settlement 1: 20 vouchers posted. '.$statement->number().' is settled.')
            ->assertJsonPath('redirect', route('admin.accounting.statement-uploads.show', $statement));

        $log = Activity::where('event', 'SETTLE')->sole();
        $this->assertSame([1, 20, '694,365.00'], [$log->properties['attributes']['settlement'], $log->properties['attributes']['vouchers'], $log->properties['attributes']['closing']]);

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('Statement '.$statement->number().' is settled')
            ->assertSee('1111-001336-301 · Chevron Lines (C&amp;F) Ltd. · Mercantile Bank PLC (Bank)', false)
            ->assertSee('october.xlsx')
            ->assertSee('From 27-10-2025 To 18-12-2025')
            ->assertSee('Settlement 1 on 21-12-2026')
            ->assertSee('Lines')
            ->assertSee('694,365.00, the same as the statement')
            ->assertSee('Open ledger')
            ->assertSee('Upload another file')
            ->assertSee('Cannot be deleted: 20 lines settled');
    }

    public function test_the_statements_list_shows_stage_progress_fund_and_the_lock(): void
    {
        $statement = $this->parkAsUser();

        $row = $this->listJson()['data'][0];
        $this->assertStringContainsString($statement->number(), $row['number']);
        $this->assertStringContainsString('1111-001336-301', $row['fund_label']);
        $this->assertStringContainsString('Mercantile Bank PLC', $row['fund_label']);
        $this->assertStringContainsString('Books: Chevron Lines', $row['fund_label']);
        $this->assertEquals(['october.xlsx', '27-10-2025', '18-12-2025', 20, 20], [$row['file_name'], $row['from_date'], $row['to_date'], $row['lines_total'], $row['pending']]);
        $this->assertStringContainsString('Draft', $row['stage_badge']);
        $this->assertStringContainsString('0 of 20', $row['settled_bar']);
        $this->assertStringContainsString('btn-discard', $row['action']);
        $this->assertStringContainsString('Open', $row['action']);

        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');

        $part = $this->listJson()['data'][0];
        $this->assertStringContainsString('Part settled', $part['stage_badge']);
        $this->assertStringContainsString('5 of 20', $part['settled_bar']);
        $this->assertEquals(15, $part['pending']);
        $this->assertStringContainsString('Cannot be deleted: 5 lines settled', $part['action']);
        $this->assertStringNotContainsString('btn-discard', $part['action']);

        $this->settleThrough($statement->refresh());

        $done = $this->listJson()['data'][0];
        $this->assertStringContainsString('✓ Settled', $done['stage_badge']);
        $this->assertStringContainsString('20 of 20', $done['settled_bar']);
        $this->assertStringContainsString('View', $done['action']);
        $this->assertStringContainsString('Cannot be deleted: 20 lines settled', $done['action']);
    }

    public function test_the_list_filters_by_stage_fund_period_and_search(): void
    {
        $this->actingAs($this->userWith(self::ALL));
        $statement = $this->parkExample();
        $this->park($this->statement([$this->line('2025-11-12', 'Cash Deposit', 'contra_other', 0, 100000)]), $this->otherFund, 'other.xlsx');

        $this->assertSame(2, $this->listJson()['recordsTotal']);
        $this->assertCount(1, $this->listJson(['stage' => 'draft', 'chevron_account_id' => $this->otherFund->id])['data']);
        $this->assertCount(0, $this->listJson(['stage' => 'settled'])['data']);
        $this->assertCount(1, $this->listJson(['q' => $statement->number()])['data']);
        $this->assertCount(1, $this->listJson(['q' => 'other'])['data']);
        $this->assertCount(1, $this->listJson(['q' => $statement->number().'-R0010'])['data']);
        $this->assertCount(0, $this->listJson(['q' => 'STM9999-R0001'])['data']);
        $this->assertCount(2, $this->listJson(['from' => '2025-11-01', 'to' => '2025-11-30'])['data'], 'both overlap November');
        $this->assertCount(1, $this->listJson(['from' => '2025-12-01'])['data'], 'only the first reaches December');
        $this->assertCount(0, $this->listJson(['to' => '2025-10-01'])['data']);
    }

    public function test_a_discarded_statement_is_hidden_until_asked_for(): void
    {
        $statement = $this->parkAsUser();
        $this->delete($this->url('discard', $statement), ['reason' => 'Wrong month'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('message', $statement->number().' discarded.');

        $this->assertCount(0, $this->listJson()['data']);
        $shown = $this->listJson(['show_discarded' => 1, 'stage' => 'discarded'])['data'];
        $this->assertCount(1, $shown);
        $this->assertStringContainsString('Discarded', $shown[0]['stage_badge']);

        $this->get($this->url('show', $statement))->assertOk()->assertSee('was discarded. Reason: Wrong month');
        $this->assertSame(1, Activity::where('event', 'DISCARD')->count());
    }

    public function test_discard_needs_a_reason_and_is_refused_after_a_settle(): void
    {
        $statement = $this->parkAsUser();
        $this->delete($this->url('discard', $statement), [], self::AJAX)->assertStatus(422)->assertJsonPath('errors.reason.0', 'Give a reason.');

        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');
        $this->actingAs($this->userWith(self::ALL));

        $this->delete($this->url('discard', $statement), ['reason' => 'Mistake'], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.statement.0', $statement->number().' has 5 settled lines. Undo its settlements first.');

        $this->assertSame(AccStatement::STATUS_OPEN, $statement->refresh()->status);
        $this->assertSame(20, $statement->lines()->count());

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('Cannot be deleted: 5 lines settled')
            ->assertDontSee('id="discardButton"', false);
    }

    public function test_a_statement_with_its_settlements_undone_can_be_discarded_over_http(): void
    {
        $statement = $this->settleExample();
        $upload = $statement->settlements()->firstOrFail();
        $this->actingAs($this->userWith(self::ALL));

        $this->post($this->url('settlements.undo', $upload), ['reason' => 'Wrong ledger'], self::AJAX)
            ->assertOk()
            ->assertJsonPath('message', 'Settlement undone. 20 vouchers cancelled.');
        $this->delete($this->url('discard', $statement), ['reason' => 'Not needed'], self::AJAX)->assertOk();

        $this->assertTrue($statement->refresh()->isDiscarded());
        $this->assertSame(1, Activity::where('event', 'UNDO')->count());
    }

    public function test_undo_needs_a_reason_and_the_settlement_page_shows_its_lines_and_references(): void
    {
        $statement = $this->settleExample();
        $upload = $statement->settlements()->firstOrFail();
        $this->actingAs($this->userWith(self::ALL));
        $first = AccVoucher::orderBy('id')->firstOrFail();

        $this->get($this->url('settlements.show', $upload))
            ->assertOk()
            ->assertSee($upload->label())
            ->assertSee($statement->number().'-R0005')
            ->assertSee($first->voucher_no)
            ->assertSee(route('admin.accounting.vouchers.show', $first), false)
            ->assertSee('Open ledger')
            ->assertSee('Undo this settlement');

        $this->post($this->url('settlements.undo', $upload), [], self::AJAX)->assertStatus(422)->assertJsonPath('errors.reason.0', 'Give a reason.');
        $this->post($this->url('settlements.undo', $upload), ['reason' => 'Mistake'], self::AJAX)->assertOk();

        $this->get($this->url('settlements.show', $upload->refresh()))->assertOk()->assertSee('This settlement was undone by');
        $this->get($this->url('show', $statement))->assertOk()->assertSee('Checked');
    }

    public function test_the_settlements_tab_offers_undo_for_the_newest_only(): void
    {
        $statement = $this->parkAsUser();
        $this->pickRest($statement);
        $first = $this->settleThrough($statement, '2025-11-09');
        $second = $this->settleThrough($statement->refresh());
        $this->actingAs($this->userWith(self::ALL));

        $html = $this->get($this->url('show', $statement))->assertOk()->getContent();

        $this->assertStringContainsString($this->url('settlements.undo', $second), $html);
        $this->assertStringNotContainsString($this->url('settlements.undo', $first), $html);
        $this->assertStringContainsString($this->url('settlements.show', $first), $html);
    }

    public function test_a_statement_voucher_cannot_be_cancelled_from_the_voucher_list(): void
    {
        $statement = $this->settleExample();
        $voucher = AccVoucher::findOrFail($this->lineAt($statement, 6)->voucher_id);
        $manual = $this->manualDeposit('2025-12-19', 5);
        $this->actingAs($this->userWith(self::ALL));

        $this->post(route('admin.accounting.vouchers.cancel', $voucher), ['reason' => 'Mistake'], self::AJAX)
            ->assertStatus(422)
            ->assertJsonPath('errors.voucher.0', 'This voucher belongs to a bank statement settlement. Undo the settlement instead.');
        $this->assertSame('posted', $voucher->refresh()->status);

        $rows = $this->get(route('admin.accounting.vouchers.index', ['draw' => 1, 'start' => 0, 'length' => 50, 'status' => 'posted']), self::AJAX)->assertOk()->json('data');
        $byNo = collect($rows)->keyBy('voucher_no');
        $this->assertStringNotContainsString('btn-cancel', $byNo[$voucher->voucher_no]['action']);
        $this->assertStringContainsString('Undo the settlement instead.', $byNo[$voucher->voucher_no]['action']);
        $this->assertStringContainsString('btn-cancel', $byNo[$manual->voucher_no]['action']);
    }

    public function test_the_voucher_screen_links_its_document_to_the_settlement(): void
    {
        $statement = $this->settleExample();
        $upload = $statement->settlements()->firstOrFail();
        $voucher = AccVoucher::findOrFail($this->lineAt($statement, 6)->voucher_id);
        $this->actingAs($this->userWith(self::ALL));

        $this->get(route('admin.accounting.vouchers.show', $voucher))
            ->assertOk()
            ->assertSee('Bank and cash statement upload')
            ->assertSee($statement->number().'-R0006 · statement.xlsx row 6', false)
            ->assertSee($this->url('settlements.show', $upload), false);

        $this->actingAs($this->userWith(['admin.accounting.voucher.view']))
            ->get(route('admin.accounting.vouchers.show', $voucher))
            ->assertOk()
            ->assertDontSee($this->url('settlements.show', $upload), false);
    }

    public function test_the_trail_of_a_line_tells_where_it_comes_from(): void
    {
        $statement = $this->settleExample();
        $line = $this->lineAt($statement, 6);
        $this->actingAs($this->userWith(self::ALL));

        $trail = $this->get($this->url('trail', $statement, $line))->assertOk()->json();

        $this->assertSame($statement->number().'-R0006', $trail['reference']);
        $this->assertSame($statement->number().' · statement.xlsx · sheet row 6', $trail['statement']);
        $this->assertSame('020108_Loan From Directors', $trail['file_chart']);
        $this->assertSame('0201080001_Loan From Managing Directors - A.H.M Abdullah', $trail['file_ledger']);
        $this->assertNull($trail['picked'], 'matched from the file, not picked by a user');
        $this->assertSame($this->user->name, $trail['checked']['by']);
        $this->assertSame([1, $this->user->name], [$trail['settled']['settlement'], $trail['settled']['by']]);
        $this->assertSame($line->voucher_id, $trail['voucher']['id']);

        $picked = $this->lineAt($statement, 5)->id;
        $this->assertSame('Contra Assets › 0601010002 – Contra 338675', $this->get($this->url('trail', $statement, AccStatementLine::findOrFail($picked)))->json('picked.text'));
    }

    public function test_the_history_lists_each_step_newest_first_and_filters(): void
    {
        $statement = $this->settleExample();
        $this->actingAs($this->userWith(self::ALL));

        $rows = $this->get($this->url('history', $statement).'?draw=1&start=0&length=100', self::AJAX)->assertOk()->json('data');

        $this->assertSame('Settled', $rows[0]['event_label']);
        $this->assertSame('Parked', end($rows)['event_label']);
        $this->assertSame(e($this->user->name), $rows[0]['who']);
        $this->assertStringContainsString('Settlement 1: 20 vouchers', $rows[0]['detail']);

        $filtered = $this->get($this->url('history', $statement).'?draw=1&start=0&length=100&event=picked', self::AJAX)->json('data');
        $this->assertCount(4, $filtered);
        $this->assertStringContainsString($statement->number().'-R0005', $filtered[3]['reference_no']);

        $byRef = $this->get($this->url('history', $statement).'?draw=1&start=0&length=100&reference='.$statement->number().'-R0005', self::AJAX)->json('data');
        $this->assertCount(1, $byRef);
    }

    public function test_the_reference_list_is_an_excel_sheet_with_every_line(): void
    {
        $statement = $this->settleExample();
        $this->actingAs($this->userWith(self::ALL));

        $response = $this->get($this->url('references', $statement))->assertOk()->assertDownload(strtolower($statement->number()).'-references.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'references').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $rows = IOFactory::load($path)->getActiveSheet()->toArray();

        $this->assertCount(21, $rows);
        $this->assertSame(['Reference', 'Sheet row', 'Date', 'Details'], array_slice($rows[0], 0, 4));
        $this->assertSame($statement->number().'-R0005', $rows[1][0]);
        $this->assertSame('Settled', $rows[1][11]);
        $this->assertSame('Settlement 1', $rows[1][12]);
        $this->assertNotEmpty($rows[1][13], 'the voucher number');
    }

    public function test_a_part_settled_statement_page_lists_both_states_and_the_settlements(): void
    {
        $statement = $this->parkAsUser();
        $this->pickRest($statement);
        $this->settleThrough($statement, '2025-11-09');
        $this->actingAs($this->userWith(self::ALL));

        $this->get($this->url('show', $statement))
            ->assertOk()
            ->assertSee('Part settled')
            ->assertSee('5 of 20 lines settled')
            ->assertSee('Settled 5 · Checked 0 · Pending 15 · Skipped 0')
            ->assertSee('Cannot be deleted: 5 lines settled')
            ->assertSee('09-11-2025', false)
            ->assertDontSee('Statement '.$statement->number().' is settled');
    }

    public function test_the_sample_is_a_statement_the_reader_accepts(): void
    {
        $response = $this->actingAs($this->userWith(self::ALL))
            ->get(route('admin.accounting.statement-uploads.sample'))
            ->assertOk()
            ->assertDownload('statement-upload-sample.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'sample').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $file = app(BankStatementReader::class)->read($path);

        $this->assertCount(3, $file['lines']);
        $this->assertSame([], array_merge(...array_column($file['lines'], 'errors')));
        $this->assertSame([1000.0, 3925.0], [$file['opening'], $file['closing']]);
    }
}
