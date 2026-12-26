<?php

namespace App\Http\Controllers\Api\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobNumberChange;
use App\Models\Employee;
use App\Services\ActivityLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Chittagong (branch ID 6) transport job expense importer for the "Transport Job & Expense" workbook (plan 027).
 *
 * Reads only the "Transport_Statement" sheet, columns A to L. The header row is located by name, so the
 * rows above it, the formula columns after L and the blank rows holding only a serial number do not matter.
 *
 * Rules:
 *   - The job must already exist in chevron_jobs, in this branch, with the Transport category. Nothing creates a job,
 *     so the transport job import must run first.
 *   - The employee ("EXP. BY", the transporter) must match an existing row of the central "employees" table
 *     and the expense head an existing chevron_expense_heads row. Nothing is created.
 *   - Rows are grouped by job + date + employee into one expense with its items. The unit of work is the
 *     job + date: all employees of one job on one date are imported together or skipped together, so a
 *     bad row never leaves half a day in the database.
 *   - A job + date that already has an expense in this branch is skipped, whoever the employee is, so
 *     uploading the same file twice never duplicates. The check is repeated inside the transaction.
 *   - Rows that cannot be imported are skipped and reported by reason.
 */
class TransportJobExpenseImportController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    private const SHEET_NAME = 'Transport_Statement';

    private const BRANCH_ID = 6;

    private const CHUNK_SIZE = 100;

    private const PREVIEW_LIMIT = 100;

    private const SKIP_SAMPLE_LIMIT = 10;

    private const HEADER_SCAN_ROWS = 10;

    private const LAST_COLUMN = 'L';

    /** Normalized header text of every column we read. */
    private const HEADERS = [
        'job_no'      => 'jobno',
        'date'        => 'expdate',
        'employee'    => 'expby',
        'head'        => 'expensehead',
        'receiptable' => 'receiptable',
        'amount'      => 'amount',
        'note'        => 'remarks',
    ];

    private const REQUIRED_COLUMNS = ['job_no', 'date', 'employee', 'head', 'amount'];

    // ─── Endpoints ────────────────────────────────────────────────────────────

    public function preview(Request $request): JsonResponse
    {
        $this->validateFile($request);

        if (! extension_loaded('zip')) {
            return $this->zipError();
        }

        set_time_limit(300);
        ini_set('memory_limit', '768M');

        $lookups = $this->buildLookups();

        try {
            [$groups, $skipped, $rowsInFile] = $this->parseRows($this->loadRows($request->file('file')->getPathname()), $lookups);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        $summary = [
            'rows_in_file'       => $rowsInFile,
            'total_groups'       => count($groups),
            'total_items'        => array_sum(array_map(fn ($group) => count($group['items']), $groups)),
            'total_amount'       => round(array_sum(array_map(fn ($group) => $group['total_amount'], $groups)), 2),
            'job_date_buckets'   => count(array_unique(array_map(fn ($group) => $this->bucketKey($group), $groups))),
            'existing_expenses'  => 0,
            'expenses_to_insert' => 0,
            'items_to_insert'    => 0,
            'amount_to_insert'   => 0.0,
            'skipped_rows'       => array_sum(array_column($skipped, 'count')),
        ];

        $previewGroups = [];

        foreach ($groups as $group) {
            $exists = isset($lookups['existingExpenses'][$this->bucketKey($group)]);

            if ($exists) {
                $summary['existing_expenses']++;
            } else {
                $summary['expenses_to_insert']++;
                $summary['items_to_insert'] += count($group['items']);
                $summary['amount_to_insert'] += $group['total_amount'];
            }

            if (count($previewGroups) < self::PREVIEW_LIMIT) {
                $previewGroups[] = $group + ['exists' => $exists];
            }
        }

        $summary['amount_to_insert'] = round($summary['amount_to_insert'], 2);

        return response()->json([
            'summary'      => $summary,
            'skipped_rows' => $skipped,
            'preview'      => $previewGroups,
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

        $lookups = $this->buildLookups();

        try {
            [$groups, $skipped] = $this->parseRows($this->loadRows($request->file('file')->getPathname()), $lookups);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        $pending = array_values(array_filter(
            $groups,
            fn ($group) => ! isset($lookups['existingExpenses'][$this->bucketKey($group)])
        ));

        $stats = $this->persistExpenses($lookups, $pending);

        $response = [
            'message' => $stats['inserted'] === 0
                ? 'No new expenses to import. All records already exist or were skipped.'
                : "{$stats['inserted']} expense(s) imported successfully.",
            'inserted_expenses' => $stats['inserted'],
            'inserted_items'    => $stats['inserted_items'],
            'skipped_existing'  => count($groups) - count($pending) + $stats['skipped_existing'],
            'skipped_rows'      => $skipped,
        ];

        $this->activityLogService->logImport(ActivityLogNameEnum::CHEVRON_JOB_EXPENSE, 'transport job expenses (Chittagong)', $response, 'chevron-lines');

        return response()->json($response);
    }

    // ─── Spreadsheet loading ─────────────────────────────────────────────────

    /**
     * Load the statement sheet only, columns A to L, values only: the formula columns are never touched.
     *
     * @return array<int, array<int, mixed>>
     */
    private function loadRows(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $sheetName = $this->resolveSheetName($reader->listWorksheetNames($path));

        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$sheetName]);
        $reader->setReadFilter(new class(range('A', self::LAST_COLUMN)) implements IReadFilter
        {
            /**
             * @param  array<int, string>  $columns
             */
            public function __construct(private array $columns) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return in_array($columnAddress, $this->columns, true);
            }
        });

        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getSheet(0);
        $highestRow = max(1, $sheet->getHighestDataRow());
        $rows = $sheet->rangeToArray('A1:'.self::LAST_COLUMN.$highestRow, null, false, false, false);

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                if (is_string($value) && str_starts_with($value, '=')) {
                    $rows[$rowIndex][$columnIndex] = $sheet->getCell([$columnIndex + 1, $rowIndex + 1])->getOldCalculatedValue();
                }
            }
        }

        $spreadsheet->disconnectWorksheets();

        return $rows;
    }

    /**
     * @param  array<int, string>  $sheetNames
     */
    private function resolveSheetName(array $sheetNames): string
    {
        foreach ($sheetNames as $name) {
            if (strtolower(trim($name)) === strtolower(self::SHEET_NAME)) {
                return $name;
            }
        }

        throw new \RuntimeException('Sheet "'.self::SHEET_NAME.'" was not found in the workbook.');
    }

    // ─── Parsing ─────────────────────────────────────────────────────────────

    /**
     * Returns the expense groups that can be imported, the skipped rows by reason and the number of rows
     * that held data.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, mixed>  $lookups
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, array{count: int, rows: array<int, int>}>, 2: int}
     */
    private function parseRows(array $rows, array $lookups): array
    {
        [$headerIndex, $columns] = $this->locateColumns($rows);

        $skipped = [];
        $records = [];
        $rowsInFile = 0;

        foreach ($rows as $index => $row) {
            if ($index <= $headerIndex) {
                continue;
            }

            $sheetRow = $index + 1;
            $jobNo = ChevronJobNumberChange::current($this->cellText($row, $columns['job_no']));
            $head = $this->cellText($row, $columns['head']);
            $rawAmount = $this->cellText($row, $columns['amount']);

            // A row holding only a serial number is a blank row.
            if ($jobNo === '' && $head === '' && $rawAmount === '') {
                continue;
            }

            $rowsInFile++;

            if ($jobNo === '') {
                $this->recordSkip($skipped, 'missing_job_no', $sheetRow);

                continue;
            }

            $jobKey = strtolower($jobNo);
            $job = $lookups['jobs'][$jobKey] ?? null;
            $date = $this->parseDate($this->cellValue($row, $columns['date']));
            $amount = $this->parseAmount($rawAmount);
            $employeeName = $this->cleanEmployeeName($this->cellText($row, $columns['employee']));
            $employeeKey = $employeeName === '' ? '' : $this->normalizeName($employeeName);
            $headKey = $this->normalizeText($head);

            $reason = match (true) {
                $job === null                                          => 'job_not_found',
                ! $job['is_transport']                                 => 'not_transport_job',
                $date === null                                         => 'invalid_date',
                $head === ''                                           => 'missing_expense_head',
                $amount === null                                       => 'invalid_amount',
                $employeeKey === ''                                    => 'missing_employee',
                ! isset($lookups['employees'][$employeeKey])           => 'unknown_employee',
                ! isset($lookups['heads'][$headKey])                   => 'unknown_expense_head',
                default                                                => null,
            };

            $records[] = [
                'sheet_row'     => $sheetRow,
                'job_key'       => $jobKey,
                'job_no'        => $job['job_no'] ?? $jobNo,
                'job_id'        => $job['id'] ?? null,
                'date'          => $date,
                'employee_name' => $employeeName,
                'employee_key'  => $employeeKey,
                'expense_head'  => $head,
                'head_key'      => $headKey,
                'receiptable'   => strtolower($this->cellText($row, $columns['receiptable'])) === 'yes' ? 'Yes' : 'No',
                'amount'        => $amount,
                'note'          => $this->cellText($row, $columns['note']) ?: null,
                'reason'        => $reason,
            ];
        }

        return [$this->groupRecords($records, $skipped), $skipped, $rowsInFile];
    }

    /**
     * A job + date holding a bad row is dropped whole. A bad row with no usable date taints every date of its job.
     *
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<string, array{count: int, rows: array<int, int>}>  $skipped
     * @return array<int, array<string, mixed>>
     */
    private function groupRecords(array $records, array &$skipped): array
    {
        $badBuckets = [];
        $badJobs = [];

        foreach ($records as $record) {
            if ($record['reason'] === null) {
                continue;
            }

            if ($record['date'] === null && $record['job_id'] !== null) {
                $badJobs[$record['job_key']] = true;
            } elseif ($record['date'] !== null) {
                $badBuckets[$record['job_key'].'|'.$record['date']] = true;
            }
        }

        $groups = [];

        foreach ($records as $record) {
            if ($record['reason'] !== null) {
                $this->recordSkip($skipped, $record['reason'], $record['sheet_row']);

                continue;
            }

            if (isset($badJobs[$record['job_key']]) || isset($badBuckets[$record['job_key'].'|'.$record['date']])) {
                $this->recordSkip($skipped, 'rows_in_skipped_bucket', $record['sheet_row']);

                continue;
            }

            $groupKey = $record['job_key'].'|'.$record['date'].'|'.$record['employee_key'];

            $groups[$groupKey] ??= [
                'job_no'        => $record['job_no'],
                'job_key'       => $record['job_key'],
                'job_id'        => $record['job_id'],
                'date'          => $record['date'],
                'employee_name' => $record['employee_name'],
                'employee_key'  => $record['employee_key'],
                'total_amount'  => 0.0,
                'items'         => [],
            ];

            $groups[$groupKey]['items'][] = [
                'expense_head' => $record['expense_head'],
                'head_key'     => $record['head_key'],
                'receiptable'  => $record['receiptable'],
                'amount'       => $record['amount'],
                'note'         => $record['note'],
                'sheet_row'    => $record['sheet_row'],
            ];
            $groups[$groupKey]['total_amount'] = round($groups[$groupKey]['total_amount'] + $record['amount'], 2);
        }

        return array_values($groups);
    }

    /**
     * Find the header row and map each field to its column index.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{0: int, 1: array<string, int|null>}
     */
    private function locateColumns(array $rows): array
    {
        foreach (array_slice($rows, 0, self::HEADER_SCAN_ROWS, true) as $index => $row) {
            $normalized = array_map(fn ($value) => $this->normalizeHeader($value), $row);

            if (! in_array(self::HEADERS['job_no'], $normalized, true) || ! in_array(self::HEADERS['amount'], $normalized, true)) {
                continue;
            }

            $columns = [];
            foreach (self::HEADERS as $field => $header) {
                $position = array_search($header, $normalized, true);
                $columns[$field] = $position === false ? null : $position;
            }

            $missing = array_filter(self::REQUIRED_COLUMNS, fn ($field) => $columns[$field] === null);
            if ($missing !== []) {
                throw new \RuntimeException('Missing column(s) in the header row: '.implode(', ', array_map(fn ($field) => self::HEADERS[$field], $missing)).'.');
            }

            return [$index, $columns];
        }

        throw new \RuntimeException('Header row not found. Expected columns "Job NO:" and "AMOUNT" in the first '.self::HEADER_SCAN_ROWS.' rows of sheet "'.self::SHEET_NAME.'".');
    }

    /**
     * @param  array<string, array{count: int, rows: array<int, int>}>  $skipped
     */
    private function recordSkip(array &$skipped, string $reason, int $sheetRow): void
    {
        $skipped[$reason] ??= ['count' => 0, 'rows' => []];
        $skipped[$reason]['count']++;

        if (count($skipped[$reason]['rows']) < self::SKIP_SAMPLE_LIMIT) {
            $skipped[$reason]['rows'][] = $sheetRow;
        }
    }

    private function normalizeHeader(mixed $value): string
    {
        return is_scalar($value) ? preg_replace('/[^a-z0-9]/', '', strtolower((string) $value)) : '';
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function cellValue(array $row, ?int $column): mixed
    {
        return $column === null ? null : ($row[$column] ?? null);
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function cellText(array $row, ?int $column): string
    {
        $value = $this->cellValue($row, $column);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function bucketKey(array $group): string
    {
        return $group['job_key'].'|'.$group['date'];
    }

    // ─── Lookups ──────────────────────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function buildLookups(): array
    {
        $jobs = [];
        ChevronJob::query()->toBase()
            ->where('branch_id', self::BRANCH_ID)
            ->get(['id', 'job_no', 'job_category'])
            ->each(function ($job) use (&$jobs) {
                $jobs[strtolower(trim($job->job_no))] = [
                    'id'           => (int) $job->id,
                    'job_no'       => $job->job_no,
                    'is_transport' => $job->job_category === ChevronJob::CATEGORY_TRANSPORT,
                ];
            });

        $heads = [];
        ChevronExpenseHead::orderBy('id')->get(['id', 'name'])->each(function ($head) use (&$heads) {
            $heads[$this->normalizeText($head->name)] ??= $head->id;
        });

        $employees = [];
        Employee::orderBy('id')->get(['id', 'name'])->each(function ($employee) use (&$employees) {
            $key = $this->normalizeName($employee->name);

            if ($key !== '') {
                $employees[$key] ??= $employee->id;
            }
        });

        $existingExpenses = [];
        foreach (DB::table('chevron_job_expenses as e')->join('chevron_jobs as j', 'j.id', '=', 'e.job_id')->where('e.branch_id', self::BRANCH_ID)->select('j.job_no', 'e.date')->cursor() as $expense) {
            $existingExpenses[strtolower(trim((string) $expense->job_no)).'|'.$expense->date] = true;
        }

        $headEmployeePairs = DB::table('chevron_expense_head_employees')
            ->get(['expense_head_id', 'employee_id'])
            ->mapWithKeys(fn ($row) => ["{$row->expense_head_id}:{$row->employee_id}" => true])
            ->all();

        return [
            'jobs'              => $jobs,
            'heads'             => $heads,
            'employees'         => $employees,
            'existingExpenses'  => $existingExpenses,
            'headEmployeePairs' => $headEmployeePairs,
        ];
    }

    // ─── Persistence ──────────────────────────────────────────────────────────

    /**
     * Insert the groups bucket by bucket. All groups of one job + date stay in the same transaction.
     *
     * @param  array<string, mixed>  $lookups
     * @param  array<int, array<string, mixed>>  $groups
     * @return array{inserted: int, inserted_items: int, skipped_existing: int}
     */
    private function persistExpenses(array &$lookups, array $groups): array
    {
        $stats = ['inserted' => 0, 'inserted_items' => 0, 'skipped_existing' => 0];

        $buckets = [];
        foreach ($groups as $group) {
            $buckets[$this->bucketKey($group)][] = $group;
        }

        foreach (array_chunk($buckets, self::CHUNK_SIZE) as $bucketChunk) {
            DB::transaction(function () use ($bucketChunk, &$lookups, &$stats) {
                // The counter is read under a lock, so two uploads at the same moment never share a number.
                $expenseCounter = (DB::table('chevron_job_expenses')
                    ->lockForUpdate()
                    ->max(DB::raw('CAST(SUBSTRING(expense_no, 4) AS UNSIGNED)')) ?? 0) + 1;

                $taken = $this->existingBuckets(array_merge(...$bucketChunk));
                $now = now();
                $itemRows = [];
                $pairRows = [];

                foreach ($bucketChunk as $bucketGroups) {
                    $bucketKey = $this->bucketKey($bucketGroups[0]);

                    if (isset($taken[$bucketKey])) {
                        $stats['skipped_existing'] += count($bucketGroups);

                        continue;
                    }

                    foreach ($bucketGroups as $group) {
                        $employeeId = $lookups['employees'][$group['employee_key']];

                        $expenseId = DB::table('chevron_job_expenses')->insertGetId([
                            'created_by'            => auth()->id(),
                            'updated_by'            => auth()->id(),
                            'expense_no'            => 'EXP'.str_pad((string) $expenseCounter++, 6, '0', STR_PAD_LEFT),
                            'branch_id'             => self::BRANCH_ID,
                            'job_id'                => $group['job_id'],
                            'employee_id'           => $employeeId,
                            'date'                  => $group['date'],
                            'total_expense_amount'  => $group['total_amount'],
                            'total_approved_amount' => $group['total_amount'],
                            'status'                => 'Approved',
                            'created_at'            => $now,
                            'updated_at'            => $now,
                        ]);
                        $stats['inserted']++;

                        foreach ($group['items'] as $item) {
                            $headId = $lookups['heads'][$item['head_key']];

                            $itemRows[] = [
                                'job_expense_id'  => $expenseId,
                                'expense_head_id' => $headId,
                                'receiptable'     => $item['receiptable'],
                                'expense_amount'  => $item['amount'],
                                'approved_amount' => $item['amount'],
                                'expense_date'    => $group['date'],
                                'note'            => $item['note'],
                                'created_at'      => $now,
                                'updated_at'      => $now,
                            ];
                            $stats['inserted_items']++;

                            $pairKey = "{$headId}:{$employeeId}";
                            if (! isset($lookups['headEmployeePairs'][$pairKey])) {
                                $lookups['headEmployeePairs'][$pairKey] = true;
                                $pairRows[$pairKey] = ['expense_head_id' => $headId, 'employee_id' => $employeeId];
                            }
                        }
                    }
                }

                if ($itemRows !== []) {
                    DB::table('chevron_job_expense_items')->insert($itemRows);
                }

                if ($pairRows !== []) {
                    DB::table('chevron_expense_head_employees')->insertOrIgnore(array_values($pairRows));
                }
            });
        }

        return $stats;
    }

    /**
     * The job + date keys of these groups that already hold an expense. Read inside the transaction.
     *
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<string, true>
     */
    private function existingBuckets(array $groups): array
    {
        $jobNos = array_values(array_unique(array_column($groups, 'job_no')));

        $taken = [];
        foreach (DB::table('chevron_job_expenses as e')->join('chevron_jobs as j', 'j.id', '=', 'e.job_id')->where('e.branch_id', self::BRANCH_ID)->whereIn('j.job_no', $jobNos)->select('j.job_no', 'e.date')->get() as $expense) {
            $taken[strtolower(trim((string) $expense->job_no)).'|'.$expense->date] = true;
        }

        return $taken;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Lower-case text with every run of spaces collapsed to one.
     */
    private function normalizeText(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }

    /**
     * Lower-case, dot-free, whitespace-collapsed name without honorific or "_dk" suffix, used to match employees.
     */
    private function normalizeName(string $name): string
    {
        $normalized = mb_strtolower(trim(preg_replace('/[.\s]+/u', ' ', $name) ?? $name));

        foreach (['mr ', 'md ', 'mrs ', 'ms ', 'sir '] as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $normalized = trim(substr($normalized, strlen($prefix)));
            }
        }

        return trim(preg_replace('/_dk$/', '', $normalized) ?? $normalized);
    }

    private function cleanEmployeeName(string $name): string
    {
        return trim(preg_replace('/_dk$/i', '', $name) ?? $name);
    }

    private function parseAmount(string $value): ?float
    {
        $clean = preg_replace('/[\s,]/', '', $value) ?? '';

        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = null;

        if (is_numeric($value) && (float) $value > 1) {
            try {
                $date = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Exception) {
                $date = null;
            }
        } else {
            foreach (['Y-m-d', 'd/M/Y', 'd-M-Y', 'd/m/Y'] as $format) {
                try {
                    $date = Carbon::createFromFormat($format, trim((string) $value))->format('Y-m-d');

                    break;
                } catch (\Exception) {
                    continue;
                }
            }
        }

        $year = $date === null ? 0 : (int) substr($date, 0, 4);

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
