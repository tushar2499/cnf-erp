<?php

namespace App\Http\Controllers\Api\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobNumberChange;
use App\Models\Chevron\ChevronJobTypeSeries;
use App\Models\Company;
use App\Services\ActivityLogService;
use App\Services\Chevron\BillHeaderFields;
use App\Services\Chevron\BillNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Chevron bill importer for the "CNF Statement" workbook (context/plans/041).
 *
 * Reads only the sheets CTG, DK and Other_Transport. The header row is located by the column names.
 *
 * Rules:
 *   - The rows of one Bill Number are one bill. Its money is the sum of their "NET Bill Amount".
 *     No other money column is read. A net amount of 0 is saved as a bill of 0, below 0 is skipped.
 *   - No bill item is saved: the bill is saved by its sub total.
 *   - The job and the customer must exist, nothing else is created. The customer is found by the
 *     10-digit ledger code at the start of "Importer Name", never by name.
 *   - A bill is saved under the ERP number made from its Bill Number, such as 0501_PB/BPL/CTG/2026, and keeps the
 *     Bill Number in `statement_bill_no` (context/plans/048).
 *   - A Bill Number already in the system is skipped and never updated, so uploading the same file
 *     twice adds nothing. A job that already has a bill made in the ERP is skipped too, and so is a bill whose
 *     serial another bill of that branch and year has.
 *   - No voucher is posted.
 *   - Bills that cannot be imported are skipped and reported by reason.
 */
class BillStatementImportController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    /** Sheet name => code of the branch its bills belong to. */
    private const SHEETS = ['CTG' => 'CTG', 'DK' => 'DK', 'Other_Transport' => 'CTG'];

    /** Normalized header text of every column we read. */
    private const HEADERS = [
        'job_no'    => 'jobnumber',
        'type'      => 'importexport',
        'importer'  => 'importername',
        'bill_no'   => 'billnumber',
        'bill_date' => 'billdate',
        'lc_no'     => 'lcnumber',
        'bl_no'     => 'hblmawbno',
        'be_no'     => 'billofentryno',
        'be_date'   => 'billofentrydate',
        'goods'     => 'descriptionofgoods',
        'net'       => 'netbillamount',
        'remarks'   => 'remarks',
    ];

    private const REQUIRED_COLUMNS = ['job_no', 'type', 'importer', 'bill_no', 'bill_date', 'net'];

    /** Columns A to AL. */
    private const LAST_COLUMN = 38;

    private const CHUNK_SIZE = 200;

    private const PREVIEW_LIMIT = 100;

    private const SKIP_SAMPLE_LIMIT = 10;

    // ─── Endpoints ────────────────────────────────────────────────────────────

    public function preview(Request $request): JsonResponse
    {
        $this->validateFile($request);

        if (! extension_loaded('zip')) {
            return $this->zipError();
        }

        set_time_limit(300);
        ini_set('memory_limit', '768M');

        try {
            [$bills, $rowCount] = $this->parseWorkbook($request->file('file')->getPathname());
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        [$ready, $skipped] = $this->matchBills($bills);

        $sheets = [];
        foreach (array_keys(self::SHEETS) as $sheet) {
            $sheets[$sheet] = [
                'bills'     => count(array_filter($bills, fn (array $bill) => $bill['sheet'] === $sheet)),
                'to_insert' => count(array_filter($ready, fn (array $bill) => $bill['sheet'] === $sheet)),
            ];
        }

        return response()->json([
            'summary' => [
                'total_rows'      => $rowCount,
                'total_bills'     => count($bills),
                'bills_to_insert' => count($ready),
                'skipped_bills'   => count($bills) - count($ready),
                'net_amount'      => round(array_sum(array_column($ready, 'net')), 2),
                'sheets'          => $sheets,
            ],
            'skipped_rows' => $skipped,
            'preview'      => array_map(fn (array $bill) => [
                'sheet'      => $bill['sheet'],
                'row'        => $bill['row'],
                'bill_no'    => $bill['bill_no'],
                'bill_date'  => $bill['bill_date'],
                'bill_type'  => $this->billType($bill),
                'job_no'     => $bill['erp_job_no'],
                'party_name' => $bill['customer']->name,
                'net_amount' => round($bill['net'], 2),
            ], array_slice($ready, 0, self::PREVIEW_LIMIT)),
        ]);
    }

    public function import(Request $request): JsonResponse
    {
        $this->validateFile($request);

        if (! extension_loaded('zip')) {
            return $this->zipError();
        }

        set_time_limit(0);
        ini_set('memory_limit', '768M');

        try {
            [$bills] = $this->parseWorkbook($request->file('file')->getPathname());
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        [$ready, $skipped] = $this->matchBills($bills);
        [$inserted, $amount] = $this->persistBills($ready, $skipped);

        $response = [
            'message'        => "{$inserted} bill(s) imported successfully.",
            'inserted_bills' => $inserted,
            'net_amount'     => $amount,
            'skipped_bills'  => count($bills) - $inserted,
            'skipped_rows'   => $skipped,
        ];

        $this->activityLogService->logImport(ActivityLogNameEnum::CHEVRON_BILL, 'bill statement', $response, 'chevron-lines');

        return response()->json($response);
    }

    // ─── Spreadsheet ──────────────────────────────────────────────────────────

    /**
     * The bills of the three sheets, one entry for each Bill Number, and the number of rows read.
     *
     * @return array{0: array<string, array<string, mixed>>, 1: int}
     */
    private function parseWorkbook(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $sheetNames = $reader->listWorksheetNames($path);

        foreach (array_keys(self::SHEETS) as $sheetName) {
            if (! in_array($sheetName, $sheetNames, true)) {
                throw new \RuntimeException('Sheet "'.$sheetName.'" was not found in the workbook.');
            }
        }

        // Only these sheets and columns are loaded, values only, to keep memory low on a large workbook.
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly(array_keys(self::SHEETS));
        $reader->setReadFilter(new class(self::LAST_COLUMN) implements IReadFilter
        {
            /** @var array<int, string> */
            private array $columns;

            public function __construct(int $lastColumn)
            {
                $this->columns = array_map(fn (int $index) => Coordinate::stringFromColumnIndex($index), range(1, $lastColumn));
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return in_array($columnAddress, $this->columns, true);
            }
        });

        $spreadsheet = $reader->load($path);
        $bills = [];
        $rowCount = 0;

        foreach (array_keys(self::SHEETS) as $sheetName) {
            $rows = $this->sheetRows($spreadsheet->getSheetByName($sheetName));
            $rowCount += $this->addRows($bills, $sheetName, $rows);
        }

        $spreadsheet->disconnectWorksheets();

        return [$bills, $rowCount];
    }

    /**
     * Formula cells are replaced by their cached value: the table formulas cannot be calculated here.
     *
     * @return array<int, array<int, mixed>>
     */
    private function sheetRows(Worksheet $sheet): array
    {
        $lastColumn = Coordinate::stringFromColumnIndex(self::LAST_COLUMN);
        $rows = $sheet->rangeToArray('A1:'.$lastColumn.$sheet->getHighestDataRow(), null, false, false, false);

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                if (is_string($value) && str_starts_with($value, '=')) {
                    $rows[$rowIndex][$columnIndex] = $sheet->getCell([$columnIndex + 1, $rowIndex + 1])->getOldCalculatedValue();
                }
            }
        }

        return $rows;
    }

    /**
     * Adds the rows of one sheet to their bills. A row without a Bill Number is a job not billed yet, or one of
     * the totals under the table, and is left out.
     *
     * @param  array<string, array<string, mixed>>  $bills
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function addRows(array &$bills, string $sheetName, array $rows): int
    {
        [$headerIndex, $columns] = $this->locateColumns($rows, $sheetName);
        $read = 0;

        foreach ($rows as $index => $row) {
            if ($index <= $headerIndex) {
                continue;
            }

            $billNo = $this->cellText($row, $columns['bill_no']);

            if ($billNo === '') {
                continue;
            }

            $read++;
            $key = mb_strtoupper($billNo);
            $type = strtoupper($this->cellText($row, $columns['type']));

            $bill = $bills[$key] ?? [
                'bill_no'    => $billNo,
                'sheet'      => $sheetName,
                'row'        => $index + 1,
                'job_no'     => $this->cellText($row, $columns['job_no']),
                'export'     => str_starts_with($type, 'EXPORT'),
                'transport'  => true,
                'importer'   => $this->cellText($row, $columns['importer']),
                'bill_date'  => null,
                'net'        => 0.0,
                'bad_amount' => false,
                'lc_no'      => null,
                'bl_no'      => null,
                'be_no'      => null,
                'be_date'    => null,
                'goods'      => null,
                'remarks'    => [],
            ];

            $amount = $this->parseAmount($row[$columns['net']] ?? null);
            $bill['net'] += $amount ?? 0.0;
            $bill['bad_amount'] = $bill['bad_amount'] || $amount === null;
            $bill['transport'] = $bill['transport'] && str_contains($type, 'TRANSPORT');
            $bill['bill_date'] ??= $this->parseDate($row[$columns['bill_date']] ?? null);
            $bill['be_date'] ??= $columns['be_date'] === null ? null : $this->parseDate($row[$columns['be_date']] ?? null);

            foreach (['lc_no', 'bl_no', 'be_no', 'goods'] as $field) {
                $bill[$field] ??= $this->filledText($row, $columns[$field]);
            }

            if (($remark = $this->remarkText($row, $columns['remarks'])) !== null) {
                $bill['remarks'][$remark] = $remark;
            }

            $bills[$key] = $bill;
        }

        return $read;
    }

    /**
     * Find the header row (first 10 rows) and map each field to its column index.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{0: int, 1: array<string, int|null>}
     */
    private function locateColumns(array $rows, string $sheetName): array
    {
        foreach (array_slice($rows, 0, 10, true) as $index => $row) {
            $normalized = array_map(
                fn ($value) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $value)),
                $row
            );

            if (! in_array(self::HEADERS['job_no'], $normalized, true) || ! in_array(self::HEADERS['bill_no'], $normalized, true)) {
                continue;
            }

            $columns = [];
            foreach (self::HEADERS as $field => $header) {
                $position = array_search($header, $normalized, true);
                $columns[$field] = $position === false ? null : $position;
            }

            $missing = array_filter(self::REQUIRED_COLUMNS, fn (string $field) => $columns[$field] === null);
            if ($missing !== []) {
                throw new \RuntimeException('Missing column(s) in sheet "'.$sheetName.'": '.implode(', ', array_map(fn (string $field) => self::HEADERS[$field], $missing)).'.');
            }

            return [$index, $columns];
        }

        throw new \RuntimeException('Header row not found. Expected columns "Job Number" and "Bill Number" in the first 10 rows of sheet "'.$sheetName.'".');
    }

    // ─── Matching ─────────────────────────────────────────────────────────────

    /**
     * Splits the bills into those that can be saved, with their job, customer and branch, and the skipped ones.
     *
     * @param  array<string, array<string, mixed>>  $bills
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, array{count: int, rows: array<int, string>}>}
     */
    private function matchBills(array $bills): array
    {
        $existing = $this->knownNumbers(ChevronBill::query()->toBase()->get(['bill_no', 'statement_bill_no']));
        $billedJobIds = ChevronBill::whereNull('statement_bill_no')->whereNotNull('bill_serial')->pluck('job_id')->filter()->flip();
        $series = ChevronBill::seriesTaken(ChevronBill::writtenSerials(array_values(array_filter(array_map(fn (array $bill) => BillNumber::parseStatement($bill['bill_no'])['serial'] ?? null, $bills)))));
        $jobs = $this->jobIndex();
        $prefixes = ChevronJob::billSeriesPrefixesOf(array_values(array_unique(array_column($jobs, 'id'))));
        $customers = $this->customersByLedgerCode();
        $branches = ChevronBranch::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper(trim((string) $code)) => $id]);
        $branchCodes = ChevronBranch::pluck('code', 'id');

        $ready = [];
        $skipped = [];

        foreach ($bills as $key => $bill) {
            $job = $jobs[$this->statementJobKey($bill)] ?? null;
            $customer = preg_match('/^\s*(\d{10})(?!\d)/', $bill['importer'], $code) ? $customers->get($code[1]) : null;
            $branchId = $branches->get(self::SHEETS[$bill['sheet']]);

            $reason = match (true) {
                $existing->has($key)                                                                => 'bill_exists',
                $bill['bad_amount']                                                                 => 'invalid_amount',
                round($bill['net'], 2) < 0                                                          => 'net_negative',
                $bill['bill_date'] === null                                                         => 'no_bill_date',
                $job === null                                                                       => 'job_not_found',
                $customer === null                                                                  => 'customer_not_found',
                $branchId === null                                                                  => 'branch_not_found',
                $billedJobIds->has($job['id'])                                                      => 'job_billed_in_erp',
                default                                                                             => null,
            };

            // The number takes the branch of the job, which is the sheet's when the job has none.
            $number = null;
            if ($reason === null && ($number = BillNumber::parseStatement($bill['bill_no'])) !== null) {
                $seriesBranch = $job['branch_id'] ?: (int) $branchId;
                $number += ['branch_id' => $seriesBranch, 'branch_code' => (string) $branchCodes->get($seriesBranch), 'job_prefix' => $prefixes[$job['id']] ?? ChevronJobTypeSeries::DEFAULT_PREFIX];
                $key = $this->seriesKeyOf($number);
                $reason = isset($series[$key]) ? 'serial_taken' : null;
                $series[$key] = true;
            }

            if ($reason !== null) {
                $this->recordSkip($skipped, $reason, $bill);

                continue;
            }

            $ready[] = $bill + [
                'job_id'     => $job['id'],
                'erp_job_no' => $job['job_no'],
                'customer'   => $customer,
                'branch_id'  => $branchId,
                'number'     => $number,
            ];
        }

        return [$ready, $skipped];
    }

    /**
     * Every number the bills of the database go by: their own and the one the statement gave them.
     *
     * @param  Collection<int, object>  $bills
     * @return Collection<string, true>
     */
    private function knownNumbers(Collection $bills): Collection
    {
        return $bills->flatMap(fn (object $bill) => [$bill->bill_no, $bill->statement_bill_no])
            ->filter()
            ->mapWithKeys(fn ($billNo) => [mb_strtoupper(trim((string) $billNo)) => true]);
    }

    /**
     * ERP jobs by the parts of their number, so that `2025/0001` finds `CF_IMCTG-2025-000001`.
     *
     * @return array<string, array{id: int, job_no: string, branch_id: int}>
     */
    private function jobIndex(): array
    {
        $jobs = [];

        $live = ChevronJob::query()->select('id', 'job_no', 'branch_id')->orderBy('id')->toBase()->get();
        $branchIds = $live->pluck('branch_id', 'id');
        // The statement may still name a number that was replaced. A live number wins (context/plans/072).
        $old = ChevronJobNumberChange::oldNumbers()->map(fn (ChevronJobNumberChange $change) => (object) [
            'id' => $change->job_id, 'job_no' => $change->old_job_no, 'now' => $change->job_no, 'branch_id' => $branchIds[$change->job_id],
        ]);

        foreach ($live->concat($old) as $job) {
            if (preg_match('/^(CF|TR)_(IM|EX)(CTG|DHK)-(\d{4})-0*(\d+)(?:_(PJ\d*))?$/i', trim((string) $job->job_no), $part)) {
                $key = strtoupper(implode('|', [$part[1], $part[2], $part[3], $part[4], (int) $part[5], $part[6] ?? '']));
                $jobs[$key] ??= ['id' => (int) $job->id, 'job_no' => $job->now ?? $job->job_no, 'branch_id' => (int) $job->branch_id];
            }
        }

        return $jobs;
    }

    /**
     * The job index key of a bill's statement job number. The sheet and the Import/Export column give the rest of
     * it. Chittagong export jobs are numbered from 8001 in the statement and from 800001 in the ERP.
     *
     * @param  array<string, mixed>  $bill
     */
    private function statementJobKey(array $bill): string
    {
        if (! preg_match('/^(\d{4})\/0*(\d+)(?:[_-](PJ\d*))?$/i', $bill['job_no'], $part)) {
            return '';
        }

        $prefix = $bill['sheet'] === 'Other_Transport' ? 'TR' : 'CF';
        $station = $bill['sheet'] === 'DK' ? 'DHK' : 'CTG';
        $serial = (int) $part[2];

        if ($prefix === 'CF' && $station === 'CTG' && $bill['export']) {
            $serial = 800000 + $serial - 8000;
        }

        return strtoupper(implode('|', [$prefix, $bill['export'] ? 'EX' : 'IM', $station, $part[1], $serial, $part[3] ?? '']));
    }

    /**
     * @return Collection<string, ChevronCustomer> keyed by the 10-digit ledger code
     */
    private function customersByLedgerCode(): Collection
    {
        $partyIds = AccPartyLedger::query()
            ->join('acc_accounts', 'acc_accounts.id', '=', 'acc_party_ledgers.account_id')
            ->where('acc_party_ledgers.company_id', Company::where('slug', 'chevron-lines')->value('id'))
            ->where('acc_party_ledgers.party_type', AccPartyControlHead::TYPE_CUSTOMER)
            ->pluck('acc_party_ledgers.party_id', 'acc_accounts.code');

        $customers = ChevronCustomer::whereIn('id', $partyIds->unique()->values())->get(['id', 'name', 'address', 'prefix'])->keyBy('id');

        return $partyIds->map(fn ($partyId) => $customers->get($partyId))->filter();
    }

    /**
     * @param  array<string, array{count: int, rows: array<int, string>}>  $skipped
     * @param  array<string, mixed>  $bill
     */
    private function recordSkip(array &$skipped, string $reason, array $bill): void
    {
        $skipped[$reason] ??= ['count' => 0, 'rows' => []];
        $skipped[$reason]['count']++;

        if (count($skipped[$reason]['rows']) < self::SKIP_SAMPLE_LIMIT) {
            $skipped[$reason]['rows'][] = $bill['sheet'].'!'.$bill['row'];
        }
    }

    // ─── Persistence ──────────────────────────────────────────────────────────

    /**
     * One transaction for each chunk. The Bill Numbers are read again inside it, so a second upload running at
     * the same time does not stop the run or add a bill twice.
     *
     * @param  array<int, array<string, mixed>>  $bills
     * @param  array<string, array{count: int, rows: array<int, string>}>  $skipped
     * @return array{0: int, 1: float} bills saved and their total amount
     */
    private function persistBills(array $bills, array &$skipped): array
    {
        $inserted = 0;
        $amount = 0.0;

        foreach (array_chunk($bills, self::CHUNK_SIZE) as $chunk) {
            DB::transaction(function () use ($chunk, &$skipped, &$inserted, &$amount) {
                $numbers = array_column($chunk, 'bill_no');
                $taken = $this->knownNumbers(ChevronBill::whereIn('statement_bill_no', $numbers)->orWhereIn('bill_no', $numbers)
                    ->lockForUpdate()->toBase()->get(['bill_no', 'statement_bill_no']));
                $series = ChevronBill::seriesTaken(ChevronBill::writtenSerials(array_column(array_filter(array_column($chunk, 'number')), 'serial')), lock: true);
                $jobs = ChevronJob::whereIn('id', array_column($chunk, 'job_id'))->get()->keyBy('id');

                foreach ($chunk as $bill) {
                    $number = $bill['number'];
                    $reason = match (true) {
                        $taken->has(mb_strtoupper($bill['bill_no']))                                                                                           => 'bill_exists',
                        $number !== null && isset($series[$this->seriesKeyOf($number)])                                                                        => 'serial_taken',
                        default                                                                                                                                => null,
                    };

                    if ($reason !== null) {
                        $this->recordSkip($skipped, $reason, $bill);

                        continue;
                    }

                    $data = $this->billData($bill, $jobs[$bill['job_id']]);
                    ChevronBill::create($data);
                    $inserted++;
                    $amount += $data['sub_total'];
                }
            });
        }

        return [$inserted, round($amount, 2)];
    }

    /**
     * The print header is copied from the job as the bill form does it. A filled statement cell wins over the job.
     *
     * @param  array<string, mixed>  $bill
     * @return array<string, mixed>
     */
    private function billData(array $bill, ChevronJob $job): array
    {
        $header = BillHeaderFields::copyFromJob($job);
        $amount = round($bill['net'], 2);
        $text = fn (mixed $value, int $length = 255): ?string => filled($value) ? mb_substr((string) $value, 0, $length) : null;

        return $this->numberColumns($bill) + [
            'statement_bill_no'     => $bill['bill_no'],
            'branch_id'             => $bill['branch_id'],
            'bill_type'             => $this->billType($bill),
            'bill_date'             => $bill['bill_date'],
            'delivery_date'         => $header['delivery_date'],
            'job_id'                => $job->id,
            'customer_id'           => $bill['customer']->id,
            'goods_description'     => $text($bill['goods'] ?? $header['goods_name']),
            'mate_code'             => $header['mate_code'],
            'po_no'                 => $header['po_no'],
            'quantity'              => $header['quantity'] ?: null,
            'quantity_unit'         => $header['quantity_unit'] ?: 'KG',
            'gross_weight'          => $header['gross_weight'] ?: null,
            'gross_weight_unit'     => $header['gross_weight_unit'],
            'lc_no'                 => $text($bill['lc_no'] ?? $header['lc_no']),
            'lc_ref'                => $header['lc_ref'],
            'be_no'                 => $text($bill['be_no'] ?? $header['be_no']),
            'be_date'               => $bill['be_date'] ?? $header['be_date'],
            'invoice_no'            => $header['invoice_no'],
            'invoice_ref'           => $header['invoice_ref'],
            'invoice_date'          => $header['invoice_date'],
            'bl_no'                 => $text($bill['bl_no'] ?? $header['bl_no']),
            'bl_ref'                => $header['bl_ref'],
            'bl_date'               => $header['bl_date'],
            'assessable_value'      => $header['assessable_value'] ?: null,
            'invoice_value'         => $header['invoice_value'] ?: null,
            'invoice_value_bdt'     => $header['invoice_value_bdt'] ?: null,
            'currency_type'         => $text($header['currency_type'], 10),
            'currency_rate'         => $header['currency_rate'] ?: null,
            'remarks'               => $bill['remarks'] === [] ? null : implode('; ', $bill['remarks']),
            'sub_total'             => $amount,
            'commission_on'         => 'FIXED',
            'commission_amount'     => 0,
            'total_payable'         => $amount,
            'less_customs_duty_tax' => 0,
            'income_tax_cnf_com'    => 0,
            'net_payable'           => $amount,
            'advance_amount'        => 0,
            'due_amount'            => $amount,
            'status'                => 'Active',
            'created_by'            => auth()->id(),
            'updated_by'            => auth()->id(),
        ];
    }

    /**
     * The ERP number of the bill and its series. A Bill Number that is not of the statement's form is kept as it is.
     *
     * @param  array<string, mixed>  $bill
     * @return array<string, mixed>
     */
    private function numberColumns(array $bill): array
    {
        $number = $bill['number'];

        if ($number === null) {
            return ['bill_no' => $bill['bill_no']];
        }

        return BillNumber::columns($number, $number['job_prefix'], (string) $bill['customer']->prefix, $number['branch_id'], $number['branch_code']);
    }

    /**
     * @param  array<string, mixed>  $number  A parsed statement number with its branch and the prefix of its job.
     */
    private function seriesKeyOf(array $number): string
    {
        $written = BillNumber::written($number, $number['job_prefix'], $number['branch_id']);

        return BillNumber::seriesKey($number['branch_id'], $number['year'], (int) $written['serial'], $written['suffix']);
    }

    /**
     * @param  array<string, mixed>  $bill
     */
    private function billType(array $bill): string
    {
        return $bill['transport'] ? 'Transport' : 'C&F';
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * A whole number is read without a decimal point or an exponent, such as an L/C or a Bill of Entry number.
     *
     * @param  array<int, mixed>  $row
     */
    private function cellText(array $row, ?int $column): string
    {
        $value = $column === null ? null : ($row[$column] ?? null);

        if (is_float($value) && floor($value) === $value) {
            return number_format($value, 0, '.', '');
        }

        return trim((string) $value);
    }

    /**
     * The cell's text, or null when it holds nothing worth copying.
     *
     * @param  array<int, mixed>  $row
     */
    private function filledText(array $row, ?int $column): ?string
    {
        $value = $this->cellText($row, $column);

        return $value === '' || str_starts_with($value, '#') || in_array(strtoupper($value), ['N/A', 'NA', '-'], true) ? null : $value;
    }

    /**
     * A date typed into Remarks arrives as an Excel day number, because only values are read.
     *
     * @param  array<int, mixed>  $row
     */
    private function remarkText(array $row, ?int $column): ?string
    {
        $value = $column === null ? null : ($row[$column] ?? null);

        // The day numbers of the years 2009 to 2064. Amounts in this column carry paisa.
        if ((is_int($value) || is_float($value)) && floor($value) == $value && $value >= 40000 && $value < 60000) {
            return ExcelDate::excelToDateTimeObject($value)->format('d-m-Y');
        }

        return $this->filledText($row, $column);
    }

    /**
     * An empty cell is 0. Text that is not a number, such as an Excel error, is null.
     */
    private function parseAmount(mixed $value): ?float
    {
        $clean = preg_replace('/[\s,]/', '', (string) $value) ?? '';

        if ($clean === '' || $clean === '-') {
            return 0.0;
        }

        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }

    /**
     * An Excel date, or day-first text such as 29-11-2026, 01/12/2026 or 07.02.2026.
     */
    private function parseDate(mixed $value): ?string
    {
        if (is_numeric($value)) {
            // A time on its own, such as 00:00, is not a date.
            if ((float) $value <= 1) {
                return null;
            }

            try {
                $date = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Exception) {
                return null;
            }
        } elseif (preg_match('/^\s*(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})\s*$/', (string) $value, $part) && checkdate((int) $part[2], (int) $part[1], (int) $part[3])) {
            $date = sprintf('%04d-%02d-%02d', $part[3], $part[2], $part[1]);
        } else {
            return null;
        }

        $year = (int) substr($date, 0, 4);

        return $year >= 2000 && $year <= 2100 ? $date : null;
    }

    private function validateFile(Request $request): void
    {
        $request->validate(
            ['file' => 'required|file|mimes:xlsx,xls|max:51200'],
            [
                'file.required' => 'Please select a file to upload.',
                'file.file'     => 'The uploaded value is not a valid file.',
                'file.mimes'    => 'Only Excel files (.xlsx, .xls) are allowed.',
                'file.max'      => 'The file size must not exceed 50 MB.',
            ]
        );
    }

    private function zipError(): JsonResponse
    {
        return response()->json([
            'message' => 'The server is missing the PHP "zip" extension required to read .xlsx files.',
        ], 500);
    }
}
