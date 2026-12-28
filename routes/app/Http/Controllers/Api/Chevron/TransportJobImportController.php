<?php

namespace App\Http\Controllers\Api\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobNumberChange;
use App\Models\Chevron\ChevronJobType;
use App\Models\Chevron\ChevronPort;
use App\Models\Chevron\ChevronService;
use App\Services\ActivityLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Chittagong (branch ID 6) transport job importer for the "Transport Job & Expense" workbook (plan 027).
 *
 * Reads only the "Transport_Job_D" sheet. The header row is located by its "Job No" cell and every column
 * is found by header name, so blank rows above the header do not matter.
 *
 * Rules:
 *   - A job number must read TR_IMCTG-<year>-<serial> or TR_EXCTG-<year>-<serial>. Anything else is skipped,
 *     so a C&F number or another branch cannot enter through this route.
 *   - Every job is saved with the Transport job category. "IM" / "EX" in the number picks the Import / Export
 *     job type and service.
 *   - A job number that already exists in chevron_jobs (any branch, case ignored) is skipped.
 *   - A job number repeated inside the file is imported once (first row wins); the repeats are reported.
 *   - Every chunk is saved in one transaction and re-checks the job numbers under a lock, and the unique
 *     job_no index is caught, so a failed or repeated upload never duplicates a job.
 *   - Customers and ports are matched only (spaces collapsed, case ignored). An unknown one is left empty or
 *     kept as the party name, with a warning. Nothing is created.
 *   - Rows that cannot be imported are skipped and reported by reason.
 *
 * Must be run before the transport job-expense import so the expenses find their jobs.
 */
class TransportJobImportController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    private const SHEET_NAME = 'Transport_Job_D';

    private const BRANCH_ID = 6;

    private const BRANCH_CODE = 'CTG';

    private const CHUNK_SIZE = 200;

    private const PREVIEW_LIMIT = 100;

    private const SKIP_SAMPLE_LIMIT = 10;

    private const HEADER_SCAN_ROWS = 30;

    private const MIN_DATE_YEAR = 2000;

    private const MAX_DATE_YEAR = 2100;

    private const STATUS_MAP = [
        'submitted' => 'Pending',
        'active'    => 'Active',
        'confirmed' => 'Active',
        'pending'   => 'Pending',
        'closed'    => 'Closed',
    ];

    /** Normalized header text of every column we read. */
    private const HEADERS = [
        'job_no'               => 'jobno',
        'job_date'             => 'jobdate',
        'type'                 => 'type',
        'port'                 => 'port',
        'customer'             => 'customer',
        'goods_name'           => 'goodsname',
        'be_no'                => 'be',
        'be_date'              => 'bedate',
        'bl_no'                => 'bl',
        'lc_no'                => 'lc',
        'invoice_no'           => 'invoice',
        'mbl_mawb_no'          => 'mblmawb',
        'gross_weight'         => 'grossweight',
        'pack_quantity'        => 'qty',
        'pack_unit'            => 'unit',
        'assessable_value'     => 'assessablevalue',
        'currency_type'        => 'currencyname',
        'currency_rate'        => 'currencyrate',
        'assessable_value_bdt' => 'invoicevaluebdt',
        'total_payable_1'      => 'totalpayable',
        'remarks'              => 'remarks',
        'status'               => 'status',
    ];

    // ─── Endpoints ────────────────────────────────────────────────────────────

    public function preview(Request $request): JsonResponse
    {
        $this->validateFile($request);

        if (! extension_loaded('zip')) {
            return $this->zipError();
        }

        set_time_limit(300);
        ini_set('memory_limit', '768M');

        if (($problem = $this->missingSetup()) !== null) {
            return $problem;
        }

        $lookups = $this->buildLookups();

        try {
            [$parsed, $skipped] = $this->parseRows($this->loadRows($request->file('file')->getPathname()), $lookups);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        $summary = [
            'rows_in_file'        => count($parsed) + array_sum(array_column($skipped, 'count')),
            'new_jobs'            => 0,
            'existing_jobs'       => 0,
            'duplicate_in_file'   => $skipped['duplicate_in_file']['count'] ?? 0,
            'invalid_job_no'      => $skipped['invalid_job_no']['count'] ?? 0,
            'unmatched_customers' => 0,
            'unmatched_ports'     => 0,
        ];

        $seenCustomers = [];
        $seenPorts = [];
        $previewRows = [];

        foreach ($parsed as $row) {
            $exists = isset($lookups['jobs'][strtolower($row['job_no'])]);
            $row['exists'] = $exists;

            if ($exists) {
                $summary['existing_jobs']++;
            } else {
                $summary['new_jobs']++;

                $customerKey = $this->normalizeName($row['party_name'] ?? '');
                if ($row['customer_id'] === null && $customerKey !== '' && ! isset($seenCustomers[$customerKey])) {
                    $seenCustomers[$customerKey] = true;
                    $summary['unmatched_customers']++;
                }

                $portKey = $this->normalizeName($row['_port_name']);
                if ($row['port_id'] === null && $portKey !== '' && ! isset($seenPorts[$portKey])) {
                    $seenPorts[$portKey] = true;
                    $summary['unmatched_ports']++;
                }
            }

            if (count($previewRows) < self::PREVIEW_LIMIT) {
                $previewRows[] = $row;
            }
        }

        return response()->json([
            'summary'      => $summary,
            'skipped_rows' => $skipped,
            'preview'      => $previewRows,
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

        if (($problem = $this->missingSetup()) !== null) {
            return $problem;
        }

        $lookups = $this->buildLookups();

        try {
            [$parsed, $skipped] = $this->parseRows($this->loadRows($request->file('file')->getPathname()), $lookups);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        $pending = array_values(array_filter(
            $parsed,
            fn (array $row) => ! isset($lookups['jobs'][strtolower($row['job_no'])])
        ));

        $stats = $this->persistRows($pending);

        $response = [
            'message' => $stats['inserted'] === 0
                ? 'No new jobs to import. All records already exist.'
                : "{$stats['inserted']} job(s) imported successfully.",
            'inserted'         => $stats['inserted'],
            'skipped_existing' => count($parsed) - count($pending) + $stats['skipped_existing'],
            'skipped_rows'     => $skipped,
        ];

        $this->activityLogService->logImport(ActivityLogNameEnum::CHEVRON_JOB, 'transport jobs (Chittagong)', $response, 'chevron-lines');

        return response()->json($response);
    }

    // ─── Spreadsheet loading ─────────────────────────────────────────────────

    /**
     * @return array<int, array<int, mixed>>
     */
    private function loadRows(string $pathname): array
    {
        $reader = IOFactory::createReaderForFile($pathname);
        $reader->setReadDataOnly(true);

        $sheetName = $this->resolveSheetName($reader->listWorksheetNames($pathname));
        $reader->setLoadSheetsOnly([$sheetName]);

        $spreadsheet = $reader->load($pathname);
        $sheet = $spreadsheet->getSheet(0);
        $highestRow = $sheet->getHighestDataRow();

        if ($highestRow <= 1) {
            $spreadsheet->disconnectWorksheets();

            return [];
        }

        $rows = $sheet->rangeToArray('A1:'.$sheet->getHighestDataColumn().$highestRow, null, false, false, false);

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

    // ─── Parsing ──────────────────────────────────────────────────────────────

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, mixed>  $lookups
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, array{count: int, rows: array<int, int>}>}
     */
    private function parseRows(array $rows, array $lookups): array
    {
        [$headerIndex, $columns] = $this->locateColumns($rows);

        $parsed = [];
        $skipped = [];
        $seenJobNos = [];

        foreach ($rows as $index => $row) {
            if ($index <= $headerIndex) {
                continue;
            }

            $sheetRow = $index + 1;
            $jobNo = ChevronJobNumberChange::current($this->cellText($row, $columns['job_no']));

            if ($jobNo === '') {
                if ($this->hasData($row, $columns)) {
                    $this->recordSkip($skipped, 'missing_job_no', $sheetRow);
                }

                continue;
            }

            if (! $this->isTransportJobNo($jobNo)) {
                $this->recordSkip($skipped, 'invalid_job_no', $sheetRow);

                continue;
            }

            $jobNo = strtoupper($jobNo);
            $jobKey = strtolower($jobNo);
            if (isset($seenJobNos[$jobKey])) {
                $this->recordSkip($skipped, 'duplicate_in_file', $sheetRow);

                continue;
            }
            $seenJobNos[$jobKey] = true;

            $parsed[] = $this->mapRow($row, $columns, $jobNo, $sheetRow, $lookups);
        }

        return [$parsed, $skipped];
    }

    /**
     * Find the header row (the first one holding a "Job No" cell) and the column index of every field.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{0: int, 1: array<string, int|null>}
     */
    private function locateColumns(array $rows): array
    {
        foreach (array_slice($rows, 0, self::HEADER_SCAN_ROWS, true) as $index => $row) {
            $found = [];
            foreach ($row as $column => $value) {
                $text = $this->normalizeHeader($value);
                if ($text !== '') {
                    $found[$text] ??= $column;
                }
            }

            if (isset($found['jobno'])) {
                $columns = [];
                foreach (self::HEADERS as $key => $header) {
                    $columns[$key] = $found[$header] ?? null;
                }

                return [$index, $columns];
            }
        }

        throw new \RuntimeException('Header row with a "Job No" column was not found in the first '.self::HEADER_SCAN_ROWS.' rows.');
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<string, int|null>  $columns
     * @param  array<string, mixed>  $lookups
     * @return array<string, mixed>
     */
    private function mapRow(array $row, array $columns, string $jobNo, int $sheetRow, array $lookups): array
    {
        $portName = $this->cellText($row, $columns['port']);
        $typeName = $this->cellText($row, $columns['type']);
        $customerName = $this->cellText($row, $columns['customer']);
        $statusRaw = strtolower($this->cellText($row, $columns['status']));

        $direction = $this->directionOf($jobNo);
        $portId = $portName !== '' ? ($lookups['ports'][$this->normalizeName($portName)] ?? null) : null;
        $customer = $customerName !== '' ? ($lookups['customers'][$this->normalizeName($customerName)] ?? null) : null;

        $warnings = [];
        if ($typeName !== '' && strtolower($typeName) !== strtolower($direction)) {
            $warnings[] = "Type '{$typeName}' differs from the job number ({$direction}); the job number is used.";
        }
        if ($portId === null && $portName !== '') {
            $warnings[] = "Port '{$portName}' not found; saved empty.";
        }
        if ($customer === null && $customerName !== '') {
            $warnings[] = "Customer '{$customerName}' not found; saved as party name only.";
        }

        $jobDateRaw = $this->cellValue($row, $columns['job_date']);
        $beDateRaw = $this->cellValue($row, $columns['be_date']);
        $jobDate = $this->parseDate($jobDateRaw);
        $beDate = $this->parseDate($beDateRaw);

        if ($jobDate === null && $this->hasValue($jobDateRaw)) {
            $warnings[] = "Job date '{$jobDateRaw}' not recognised; saved empty.";
        }
        if ($beDate === null && $this->hasValue($beDateRaw)) {
            $warnings[] = "B/E date '{$beDateRaw}' not recognised; saved empty.";
        }

        return [
            'sheet_row'            => $sheetRow,
            'job_no'               => $jobNo,
            'direction'            => $direction,
            'job_type_id'          => $lookups['jobTypes'][strtolower($direction)] ?? null,
            'service_id'           => $lookups['services'][strtolower($direction)] ?? null,
            'job_date'             => $jobDate,
            'port_id'              => $portId,
            '_port_name'           => $portName,
            'customer_id'          => $customer['id'] ?? null,
            'party_name'           => $customer['name'] ?? ($customerName !== '' ? $customerName : null),
            'goods_name'           => $this->cellText($row, $columns['goods_name']) ?: null,
            'be_no'                => $this->cellText($row, $columns['be_no']) ?: null,
            'be_date'              => $beDate,
            'bl_no'                => $this->cellText($row, $columns['bl_no']) ?: null,
            'lc_no'                => $this->cellText($row, $columns['lc_no']) ?: null,
            'invoice_no'           => $this->cellText($row, $columns['invoice_no']) ?: null,
            'mbl_mawb_no'          => $this->cellText($row, $columns['mbl_mawb_no']) ?: null,
            'gross_weight'         => $this->parseNumber($this->cellValue($row, $columns['gross_weight'])),
            'pack_quantity'        => $this->parseNumber($this->cellValue($row, $columns['pack_quantity'])),
            'pack_unit'            => $this->cellText($row, $columns['pack_unit']) ?: null,
            'assessable_value'     => $this->parseNumber($this->cellValue($row, $columns['assessable_value'])),
            'currency_type'        => $this->cellText($row, $columns['currency_type']) ?: null,
            'currency_rate'        => $this->parseNumber($this->cellValue($row, $columns['currency_rate'])),
            'assessable_value_bdt' => $this->parseNumber($this->cellValue($row, $columns['assessable_value_bdt'])),
            'total_payable_1'      => $this->parseNumber($this->cellValue($row, $columns['total_payable_1'])),
            'remarks'              => $this->cellText($row, $columns['remarks']) ?: null,
            'status'               => self::STATUS_MAP[$statusRaw] ?? 'Active',
            'warnings'             => $warnings,
        ];
    }

    private function isTransportJobNo(string $jobNo): bool
    {
        return (bool) preg_match('/^TR_(IM|EX)'.self::BRANCH_CODE.'-\d{4}-\d+$/i', $jobNo);
    }

    /**
     * "Import" for TR_IM..., "Export" for TR_EX... Call only with a number that passed isTransportJobNo().
     */
    private function directionOf(string $jobNo): string
    {
        return strtoupper(substr($jobNo, 3, 2)) === 'IM' ? 'Import' : 'Export';
    }

    /**
     * Excel serial numbers and "17 Nov 2025" / "27/8/2026" / "2026-08-27" text are accepted. Anything else,
     * or a year outside 2000-2100, returns null instead of guessing.
     */
    private function parseDate(mixed $value): ?string
    {
        if (! $this->hasValue($value)) {
            return null;
        }

        if (is_numeric($value)) {
            $serial = (float) $value;

            if ($serial < 20000 || $serial > 80000) {
                return null;
            }

            return $this->withinYearRange(ExcelDate::excelToDateTimeObject($serial))?->format('Y-m-d');
        }

        $text = trim((string) $value);

        foreach (['j M Y', 'j F Y', 'j/n/Y', 'j-n-Y', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $text);
            $errors = \DateTimeImmutable::getLastErrors();

            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $this->withinYearRange($date)?->format('Y-m-d');
            }
        }

        return null;
    }

    private function withinYearRange(\DateTimeInterface $date): ?\DateTimeInterface
    {
        $year = (int) $date->format('Y');

        return $year >= self::MIN_DATE_YEAR && $year <= self::MAX_DATE_YEAR ? $date : null;
    }

    private function parseNumber(mixed $value): ?float
    {
        if (is_string($value)) {
            $value = str_replace(',', '', trim($value));
        }

        return is_numeric($value) ? (float) $value : null;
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
     * Lower-case name with every run of spaces collapsed to one, so "SMC  ENTERPRISE   LTD." equals "SMC ENTERPRISE LTD.".
     */
    private function normalizeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));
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

    private function hasValue(mixed $value): bool
    {
        return is_scalar($value) && trim((string) $value) !== '';
    }

    /**
     * True when the row holds anything besides an (empty) job number.
     *
     * @param  array<int, mixed>  $row
     * @param  array<string, int|null>  $columns
     */
    private function hasData(array $row, array $columns): bool
    {
        foreach ($columns as $key => $column) {
            if ($key !== 'job_no' && $this->cellText($row, $column) !== '') {
                return true;
            }
        }

        return false;
    }

    // ─── Lookups ──────────────────────────────────────────────────────────────

    /**
     * The import cannot run without the Import and Export job types.
     */
    private function missingSetup(): ?JsonResponse
    {
        if (ChevronJobType::whereIn('name', ['Import', 'Export'])->count() < 2) {
            return response()->json(['message' => 'The Import and Export job types must exist before transport jobs can be imported.'], 422);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLookups(): array
    {
        $ports = [];
        ChevronPort::where('branch_id', self::BRANCH_ID)->orderBy('id')->get(['id', 'name', 'code'])->each(function ($port) use (&$ports) {
            $ports[$this->normalizeName($port->name)] ??= $port->id;
            if (trim((string) $port->code) !== '') {
                $ports[$this->normalizeName($port->code)] ??= $port->id;
            }
        });

        $customers = [];
        ChevronCustomer::orderBy('id')->get(['id', 'name'])->each(function ($customer) use (&$customers) {
            $customers[$this->normalizeName($customer->name)] ??= ['id' => $customer->id, 'name' => $customer->name];
        });

        $services = ChevronService::whereIn('name', ['Import', 'Export'])->get(['id', 'name'])
            ->mapWithKeys(fn ($service) => [strtolower(trim($service->name)) => $service->id])
            ->all();

        $jobTypes = ChevronJobType::whereIn('name', ['Import', 'Export'])->get(['id', 'name'])
            ->mapWithKeys(fn ($jobType) => [strtolower(trim($jobType->name)) => $jobType->id])
            ->all();

        $jobs = ChevronJob::query()->toBase()->pluck('id', 'job_no')
            ->mapWithKeys(fn ($id, $jobNo) => [strtolower(trim($jobNo)) => $id])
            ->all();

        return [
            'ports'     => $ports,
            'customers' => $customers,
            'jobTypes'  => $jobTypes,
            'services'  => $services,
            'jobs'      => $jobs,
        ];
    }

    // ─── Persistence ──────────────────────────────────────────────────────────

    /**
     * Insert the rows chunk by chunk, one transaction each.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{inserted: int, skipped_existing: int}
     */
    private function persistRows(array $rows): array
    {
        $stats = ['inserted' => 0, 'skipped_existing' => 0];

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::transaction(function () use ($chunk, &$stats) {
                $taken = ChevronJob::lockForUpdate()
                    ->whereIn('job_no', array_column($chunk, 'job_no'))
                    ->pluck('job_no')
                    ->mapWithKeys(fn ($jobNo) => [strtolower(trim($jobNo)) => true])
                    ->all();

                foreach ($chunk as $row) {
                    if (isset($taken[strtolower($row['job_no'])])) {
                        $stats['skipped_existing']++;

                        continue;
                    }

                    $this->insertRow($row, $stats);
                }
            });
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $stats
     */
    private function insertRow(array $row, array &$stats): void
    {
        $job = (new ChevronJob)->forceFill([
            'created_by'           => auth()->id(),
            'updated_by'           => auth()->id(),
            'job_no'               => $row['job_no'],
            'branch_id'            => self::BRANCH_ID,
            'job_category'         => ChevronJob::CATEGORY_TRANSPORT,
            'service_id'           => $row['service_id'],
            'job_type_id'          => $row['job_type_id'],
            'port_id'              => $row['port_id'],
            'job_date'             => $row['job_date'],
            'customer_id'          => $row['customer_id'],
            'party_name'           => $row['party_name'],
            'goods_name'           => $row['goods_name'],
            'be_no'                => $row['be_no'],
            'be_date'              => $row['be_date'],
            'bl_no'                => $row['bl_no'],
            'lc_no'                => $row['lc_no'],
            'invoice_no'           => $row['invoice_no'],
            'mbl_mawb_no'          => $row['mbl_mawb_no'],
            'gross_weight'         => $row['gross_weight'],
            'pack_quantity'        => $row['pack_quantity'],
            'pack_unit'            => $row['pack_unit'],
            'assessable_value'     => $row['assessable_value'],
            'currency_type'        => $row['currency_type'],
            'currency_rate'        => $row['currency_rate'],
            'assessable_value_bdt' => $row['assessable_value_bdt'],
            'total_payable_1'      => $row['total_payable_1'],
            'remarks'              => $row['remarks'],
            'status'               => $row['status'],
        ]);

        try {
            $job->save();
        } catch (UniqueConstraintViolationException) {
            $stats['skipped_existing']++;

            return;
        }

        $job->syncLinesWithTotals();

        $stats['inserted']++;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function validateFile(Request $request): void
    {
        $request->validate(
            ['file' => 'required|file|mimes:xlsx,xls|max:10240'],
            [
                'file.required' => 'Please select a file to upload.',
                'file.file'     => 'The uploaded value is not a valid file.',
                'file.mimes'    => 'Only Excel files (.xlsx, .xls) are allowed.',
                'file.max'      => 'The file size must not exceed 10 MB.',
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
