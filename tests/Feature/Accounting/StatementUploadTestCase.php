<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementLine;
use App\Models\Accounting\AccStatementUpload;
use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;
use App\Models\Chevron\ChevronAccount;
use App\Models\User;
use App\Services\Accounting\BankStatementImporter;
use App\Services\Accounting\StatementFileException;
use App\Services\Accounting\StatementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The fund, chart and lines of the worked example of context/plans/056 (section 10) as plan 057 parks and
 * settles them, and a helper that writes them as a statement workbook.
 *
 * The workbook has its title in row 1, the header in row 3 and the "Opening Balance" in row 4, so the 20
 * example lines stand in sheet rows 5 to 24. The own-contra lines (rows 5, 11, 16 and 20) match as head only.
 */
abstract class StatementUploadTestCase extends AccountingTestCase
{
    protected const HEADER = ['SL.', 'Date', 'Details', 'Particulars', 'Voucher_No.', 'Chart_of_Accounts', 'Ledger', 'Deprtment', 'Debit', 'Credit', 'Balance', 'Remarks'];

    protected ChevronAccount $fund;

    protected ChevronAccount $otherFund;

    protected User $user;

    /**
     * @var array<string, string>
     */
    private array $builtFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-21 10:00:00');

        $this->chevronAccountsTable();
        (require database_path('migrations/2026_11_25_120629_add_contra_asset_groups_to_acc_accounts.php'))->up();
        (require database_path('migrations/2026_12_21_173750_create_acc_statement_uploads_table.php'))->up();
        (require database_path('migrations/2026_12_22_142006_create_acc_statements_and_lines_tables.php'))->up();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->buildStatementChart();

        $this->fund = $this->chevronFundWithoutLedger('Bank', 'Chevron Lines (C&F) Ltd.', ['account_no' => '1111-001336-301', 'bank_name' => 'Mercantile Bank PLC']);
        $this->otherFund = $this->chevronFundWithoutLedger('Bank', 'Chevron Lines (C&F) Ltd.', ['account_no' => '1111-001338-675', 'bank_name' => 'Mercantile Bank PLC']);

        $this->linkFund($this->fund, 'bank', 'contra');
        $this->linkFund($this->otherFund, 'bank_other', 'contra_other');
    }

    private function buildStatementChart(): void
    {
        $this->acc['bank']->update(['name' => 'Bank 336301']);

        foreach ([['010207', 'Advance Deposit and Prepayment', '0102'], ['020101', 'Accounts Payable', '0201'],
            ['020108', 'Loan From Directors', '0201'], ['050204', 'Financial Expense', '0502']] as [$code, $name, $parent]) {
            $this->group($code, $name, $parent);
        }

        $this->ledger('bank_other', '0102020002', 'Bank 338675', '010202', ['is_cash_bank' => true]);
        $this->ledger('office_rent', '0102070004', 'CTG Office Rent (advance)', '010207');
        $this->ledger('advertising', '0201010003', 'A4B Advertising For Business', '020101');
        $this->ledger('brush', '0201010012', 'Bangladesh Brush Industries Ltd.', '020101');
        $this->ledger('loan_md', '0201080001', 'Loan From Managing Directors - A.H.M Abdullah', '020108');
        $this->ledger('loan_sorifa', '0201080002', 'Loan From Ms. Sorifa Khatun', '020108');
        $this->ledger('salaries', '0502030049', 'Salaries and Allowance Expense', '050203');
        $this->ledger('charges', '0502040006', 'Bank Charges & Fees (Finance)', '050204');
        $this->ledger('contra', '0601010001', 'Contra 336301', '060101');
        $this->ledger('contra_other', '0601010002', 'Contra 338675', '060101');
    }

    private function group(string $code, string $name, string $parentCode): void
    {
        $parent = AccAccount::where('code', $parentCode)->firstOrFail();

        AccAccount::create(['code' => $code, 'name' => $name, 'level' => 3, 'type' => $parent->type, 'nature' => $parent->nature,
            'is_group'             => true, 'parent_id' => $parent->id]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function ledger(string $key, string $code, string $name, string $parentCode, array $extra = []): AccAccount
    {
        $parent = AccAccount::where('code', $parentCode)->firstOrFail();

        return $this->acc[$key] = AccAccount::create(['code' => $code, 'name' => $name, 'level' => 4, 'type' => $parent->type,
            'nature'                                         => $parent->nature, 'is_group' => false, 'parent_id' => $parent->id] + $extra);
    }

    protected function linkFund(ChevronAccount $fund, string $bankKey, string $contraKey): void
    {
        foreach ([[AccPartyControlHead::TYPE_FUND, AccPartyControlHead::ROLE_BANK, $bankKey],
            [AccPartyControlHead::TYPE_FUND_CONTRA, AccPartyControlHead::ROLE_CONTRA, $contraKey]] as [$type, $role, $key]) {
            AccPartyLedger::create(['company_id' => $this->chevron()->id, 'party_type' => $type, 'party_id' => $fund->id,
                'role'                           => $role, 'account_id' => $this->acc[$key]->id]);
        }
    }

    /**
     * One statement line. $ledger is a ledger key of this test or the cell text itself; "out" is the
     * sheet's Debit and "in" its Credit. $cells overrides single cells by header name.
     *
     * @param  array<string, mixed>  $cells
     * @return array<string, mixed>
     */
    protected function line(string $date, string $details, string $ledger, float $out = 0, float $in = 0, array $cells = []): array
    {
        $account = isset($this->acc[$ledger]) ? $this->acc[$ledger]->load('parent') : null;

        return $cells + [
            'Date'              => Date::PHPToExcel(Carbon::parse($date)->startOfDay()),
            'Details'           => $details,
            'Chart_of_Accounts' => $account ? $account->parent->code.'_'.$account->parent->name : '',
            'Ledger'            => $account ? $account->code.'_'.$account->name : $ledger,
            'Debit'             => $out ?: null,
            'Credit'            => $in ?: null,
        ];
    }

    /**
     * The 20 transactions of the worked example, sheet rows 9 to 28 of the real statement.
     *
     * @return list<array<string, mixed>>
     */
    protected function exampleLines(): array
    {
        return [
            $this->line('2025-10-27', 'Cash Deposit MOUDUD AHMED TT25300MZ6VH', 'contra', 0, 20000),
            $this->line('2025-11-05', 'Transfer Credit TRF TO CHEVRON LINES (C&F)', 'loan_md', 0, 1000000),
            $this->line('2025-11-06', 'VAT Debited CDC. 1111001336301.0000001', 'charges', 75),
            $this->line('2025-11-06', 'Cheque Issue Comm Cr CDC.1111001336301.0000001', 'charges', 500),
            $this->line('2025-11-09', 'Inward Clg Dr. BANK ASIA, RELIANCE INSU. PLC', 'office_rent', 909000),
            $this->line('2025-12-03', 'Transfer Credit TRF FROM 1121002613688', 'loan_md', 0, 1500000),
            $this->line('2025-12-03', 'Transfer Chq Dr TRFTO 1111001338675', 'contra', 1000000),
            $this->line('2025-12-04', 'Inward Clg Dr. FAZLAY RABBY, AB BANK', 'salaries', 130000),
            $this->line('2025-12-04', 'Inward Clg Dr. FAZLAY RABBY, AB BANK', 'salaries', 0, 130000),
            $this->line('2025-12-07', 'Transfer Credit TRF FROM 11212613688 FT25341WPPR4', 'loan_md', 0, 500000),
            $this->line('2025-12-07', 'Transfer Credit TRF FROM 11212613688 FT253415R9CK', 'loan_md', 0, 1200000),
            $this->line('2025-12-07', 'Transfer Chq Dr TRF TO 1111001338675', 'contra', 1000000),
            $this->line('2025-12-07', 'Inward Clg Dr. FAZLAY RABBY, AB BANK', 'salaries', 130000),
            $this->line('2025-12-07', 'Inward Clg Dr. ADVERTISING FOR BUSINESS ( A4B)', 'advertising', 450000),
            $this->line('2025-12-11', 'Transfer Credit CITY BANK PLC', 'loan_md', 0, 700000),
            $this->line('2025-12-11', 'Transfer Chq Dr TRF TO 1111001338675', 'contra', 700000),
            $this->line('2025-12-15', 'Inward Clg Dr. BANGLADESH BRUSH INDUSTRIES', 'brush', 36000),
            $this->line('2025-12-18', 'Outward Clg Cr. 6427898', 'loan_sorifa', 0, 2000000),
            $this->line('2025-12-18', 'Bach Charge 6427898', 'charges', 60),
            $this->line('2025-12-18', 'Cheque 6427898 Insufficent Fund', 'loan_sorifa', 2000000),
        ];
    }

    /**
     * A statement like the bank's: a title, the header row, an "Opening Balance" row and the lines. The
     * running balance is worked out unless a line brings its own.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    protected function statement(array $lines, float $opening = 0, bool $calculate = true): string
    {
        return $this->save(array_merge([['Mercantile Bank PLC.'], []], $this->accountRows($lines, $opening)), $calculate);
    }

    /**
     * Several accounts one below another, as the bank's workbook holds them: a title row that names the
     * account and carries totals, the header, the lines, then carried balances and a total row.
     *
     * @param  array<int|string, list<array<string, mixed>>>  $accounts  account number => lines
     */
    protected function workbook(array $accounts): string
    {
        $rows = [['Mercantile Bank PLC.'], []];

        foreach ($accounts as $number => $lines) {
            $rows[] = $this->sheetRow(['Details' => "Account Number-{$number}", 'Debit' => 900, 'Credit' => 900, 'Balance' => 0]);
            $block = $this->accountRows($lines, 0);
            $rows = array_merge($rows, $block, [$this->sheetRow(['Balance' => end($block)[10]]), $this->sheetRow(['Debit' => 'CTG Received', 'Credit' => 500])]);
        }

        return $this->save($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<list<mixed>> the header, the "Opening Balance" row and the lines
     */
    private function accountRows(array $lines, float $opening): array
    {
        $rows = [self::HEADER];
        $first = $lines[0]['Date'] ?? Date::PHPToExcel(Carbon::parse('2025-10-27'));
        $rows[] = $this->sheetRow(['Date' => $first, 'Details' => 'Opening Balance', 'Balance' => $opening]);

        $balance = $opening;
        foreach ($lines as $line) {
            $balance = round($balance + (float) ($line['Credit'] ?? 0) - (float) ($line['Debit'] ?? 0), 2);
            $rows[] = $this->sheetRow($line + ['Balance' => $balance]);
        }

        return $rows;
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function save(array $rows, bool $calculate = true): string
    {
        $path = tempnam(sys_get_temp_dir(), 'statement').'.xlsx';
        $key = md5(serialize([$rows, $calculate]));

        // A workbook stores the second it was written in its zip entries, so two files built from the same rows differ
        // whenever a second ticks over between them, and the "same file" check (a hash of the bytes) would fail at random.
        // The same rows therefore give a copy of the first file built in this test.
        if (isset($this->builtFiles[$key])) {
            copy($this->builtFiles[$key], $path);

            return $path;
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1', true);

        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas($calculate);
        $writer->save($path);

        $this->builtFiles[$key] = $path;

        return $path;
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return list<mixed>
     */
    private function sheetRow(array $cells): array
    {
        return array_map(fn (string $header) => $cells[$header] ?? null, self::HEADER);
    }

    protected function importer(): BankStatementImporter
    {
        return app(BankStatementImporter::class);
    }

    protected function service(): StatementService
    {
        return app(StatementService::class);
    }

    /**
     * Park a workbook for the fund (the main fund unless another is given).
     */
    protected function park(string $path, ?ChevronAccount $fund = null, string $name = 'statement.xlsx'): AccStatement
    {
        return $this->service()->park($fund ?? $this->fund, $path, $name, $this->user->id)['statement'];
    }

    protected function parkExample(): AccStatement
    {
        return $this->park($this->statement($this->exampleLines()));
    }

    /**
     * The message of the refusal when a workbook is parked. A file problem and a validation refusal both count.
     */
    protected function parkRefusal(string $path, ?ChevronAccount $fund = null): string
    {
        try {
            $this->park($path, $fund);
        } catch (StatementFileException|ValidationException $e) {
            return $e->getMessage();
        }

        $this->fail('The file was parked.');
    }

    protected function lineAt(AccStatement $statement, int $row): AccStatementLine
    {
        return $statement->lines()->where('sheet_row', $row)->firstOrFail();
    }

    /**
     * Pick a ledger by its key in this test. The head is the ledger's own parent.
     */
    protected function pickKey(AccStatement $statement, int $row, string $key): AccStatementLine
    {
        $ledger = $this->acc[$key];

        return $this->service()->pick($this->lineAt($statement, $row), $ledger->parent_id, $ledger->id, $this->user->id)['line'];
    }

    /**
     * Give every pending line that still has no ledger the ledger of this key.
     */
    protected function pickRest(AccStatement $statement, string $key = 'contra_other'): void
    {
        foreach ($statement->lines()->where('status', AccStatementLine::STATUS_PENDING)->whereNull('ledger_account_id')->get() as $line) {
            $this->pickKey($statement, $line->sheet_row, $key);
        }
    }

    /**
     * @return array<string, mixed> the checked batch
     */
    protected function checkThrough(AccStatement $statement, ?string $date = null): array
    {
        return $this->service()->check($statement, $date, $this->user->id);
    }

    protected function settleThrough(AccStatement $statement, ?string $date = null): AccStatementUpload
    {
        $this->checkThrough($statement, $date);

        return $this->service()->settle($statement->refresh(), $this->user->id);
    }

    /**
     * The 20 lines parked, every missing ledger picked, and all of them settled in one go.
     */
    protected function settleExample(): AccStatement
    {
        $statement = $this->parkExample();
        $this->pickRest($statement);
        $this->settleThrough($statement);

        return $statement->refresh();
    }

    protected function bankBalance(): float
    {
        return round((float) AccVoucherLine::where('account_id', $this->acc['bank']->id)
            ->whereHas('voucher', fn ($voucher) => $voucher->posted())
            ->sum(DB::raw('debit - credit')), 2);
    }

    protected function assertRefused(string $message, callable $action): void
    {
        try {
            $action();
            $this->fail('Nothing was refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    /**
     * A voucher typed by hand on the fund's bank ledger.
     */
    protected function manualDeposit(string $date, float $amount, ?int $companyId = null): AccVoucher
    {
        $voucher = AccVoucher::create([
            'company_id'   => $companyId ?? $this->chevron()->id, 'voucher_no' => 'JV-2025-9'.random_int(1000, 9999), 'voucher_type' => 'journal',
            'voucher_date' => $date, 'status' => 'posted', 'total_amount' => $amount,
        ]);
        $voucher->lines()->create(['account_id' => $this->acc['bank']->id, 'debit' => $amount, 'credit' => 0]);
        $voucher->lines()->create(['account_id' => $this->acc['capital']->id, 'debit' => 0, 'credit' => $amount]);

        return $voucher;
    }

    protected function assertNothingPosted(): void
    {
        $this->assertSame(0, AccVoucher::where('source_type', 'bank.statement')->count());
        $this->assertSame(0, DB::table('acc_statement_uploads')->count());
    }
}
