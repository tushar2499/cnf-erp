<?php

namespace App\Http\Controllers\Api\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobNumberChange;
use App\Models\Chevron\ChevronJobType;
use App\Models\Chevron\ChevronPort;
use App\Services\ActivityLogService;
use App\Services\Chevron\DhkWorkbookReader;
use App\Services\Chevron\StatementJobRows;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Head Office / Dhaka (branch "DK") job importer.
 *
 * Reads the job sheet ("C&F_Job_D_DHK" or "DHK JOB INFORMATION") of the Dhaka workbook and must be used
 * before the DHK job expense import so expenses link up to existing jobs.
 * A job that was registered from an old bill file (context/plans/046) is not skipped: this list has its real details.
 * The "CNF Statement" workbook is accepted too: the Dhaka jobs it names that the ERP lacks (StatementJobRows).
 * Deliberately separate from JobImportController (Chittagong) so the
 * Chittagong pipeline is never affected.
 */
class DhkJobImportController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService, private DhkWorkbookReader $workbookReader, private StatementJobRows $statementJobs) {}

    private const HEAD_OFFICE_BRANCH_ID = 5;

    private const SHEET_NAMES = ['C&F_Job_D_DHK', 'DHK JOB INFORMATION'];

    private const STATUS_MAP = [
        'submitted' => 'Pending',
        'active'    => 'Active',
        'pending'   => 'Pending',
        'closed'    => 'Closed',
    ];

    public function preview(Request $request): JsonResponse
    {
        $this->validateFile($request);

        if (! extension_loaded('zip')) {
            return $this->zipError();
        }

        try {
            $rows = $this->loadRows($request->file('file')->getPathname());
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        $lookups = $this->buildLookups();
        $existingJobNos = $this->finishedJobNos()
            ->map(fn ($v) => strtolower(trim($v)))
            ->flip()
            ->all();

        $preview = [];
        foreach ($rows as $row) {
            $jobNo = ChevronJobNumberChange::current(trim($row[2] ?? ''));
            if ($jobNo === '' || $this->isUnusedJobNo($row)) {
                continue;
            }

            $mapped = $this->mapRow($row, $lookups);
            $mapped['exists'] = isset($existingJobNos[strtolower($jobNo)]);
            $preview[] = $mapped;
        }

        return response()->json(['preview' => $preview]);
    }

    public function import(Request $request): JsonResponse
    {
        $this->validateFile($request);

        if (! extension_loaded('zip')) {
            return $this->zipError();
        }

        try {
            $rows = $this->loadRows($request->file('file')->getPathname());
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read the file: '.$e->getMessage()], 422);
        }

        $lookups = $this->buildLookups();
        $existingJobNos = $this->finishedJobNos()
            ->map(fn ($v) => strtolower(trim($v)))
            ->flip()
            ->all();

        $parsed = [];
        foreach ($rows as $row) {
            $jobNo = ChevronJobNumberChange::current(trim($row[2] ?? ''));
            if ($jobNo === '' || $this->isUnusedJobNo($row) || isset($existingJobNos[strtolower($jobNo)])) {
                continue;
            }

            $parsed[] = $this->mapRow($row, $lookups);
        }

        if (empty($parsed)) {
            return response()->json([
                'message'  => 'No new jobs to import. All records already exist.',
                'inserted' => 0,
            ]);
        }

        $inserted = $this->persistRows($parsed);

        $response = [
            'message'  => "{$inserted} job(s) imported successfully.",
            'inserted' => $inserted,
        ];

        $this->activityLogService->logImport(ActivityLogNameEnum::CHEVRON_JOB, 'jobs (Dhaka)', $response, 'chevron-lines');

        return response()->json($response);
    }

    /**
     * The jobs the import leaves alone: all but those registered from an old bill file.
     *
     * @return Collection<int, string>
     */
    private function finishedJobNos(): Collection
    {
        return ChevronJob::query()
            ->where(fn ($query) => $query->whereNull('remarks')->orWhere('remarks', '!=', ChevronJob::REGISTERED_FROM_BILL))
            ->pluck('job_no');
    }

    // ─── Spreadsheet loading ─────────────────────────────────────────────────

    private function loadRows(string $pathname): array
    {
        set_time_limit(300);
        ini_set('memory_limit', '768M');

        if ($this->statementJobs->isStatement($pathname)) {
            return $this->statementJobs->dhkRows($pathname);
        }

        return $this->workbookReader->rows($pathname, self::SHEET_NAMES, 'AA');
    }

    /**
     * The sheet numbers its rows ahead of use: such a row holds only Sl, Job No, Type and Port.
     */
    private function isUnusedJobNo(array $row): bool
    {
        foreach ($row as $column => $value) {
            if (! in_array($column, [0, 1, 2, 5, 6], true) && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    // ─── Mapping ──────────────────────────────────────────────────────────────

    private function buildLookups(): array
    {
        $ports = [];
        ChevronPort::get(['id', 'name', 'code'])->each(function ($p) use (&$ports) {
            $ports[strtolower(trim($p->name))] = $p->id;
            if (trim($p->code) !== '') {
                $ports[strtolower(trim($p->code))] = $p->id;
            }
        });

        $jobTypes = ChevronJobType::where('is_active', true)
            ->get(['id', 'name'])
            ->mapWithKeys(fn ($t) => [strtolower(trim($t->name)) => $t->id])
            ->all();

        $customers = ChevronCustomer::get(['id', 'name'])
            ->mapWithKeys(fn ($c) => [strtolower(trim($c->name)) => ['id' => $c->id, 'name' => $c->name]])
            ->all();

        return compact('ports', 'jobTypes', 'customers');
    }

    /**
     * DHK job sheet columns (A–AA): Sl, Action, Job No, Job Date, Job Type,
     * Type, Port, Customer, Goods Name, B/E, B/E Date, B/L, Lc, Invoice,
     * M B/L/M A W/B, Gross Weight, Qty, Unit, Assessable Value, Invoice Value,
     * Currency Name, Currency Rate, Invoice Value B D T, Total Payable,
     * Remarks, Status, Bill Status.
     *
     * @return array<string, mixed>
     */
    private function mapRow(array $row, array $lookups): array
    {
        $jobNo = ChevronJobNumberChange::current(trim($row[2] ?? ''));
        $jobTypeName = trim($row[5] ?? '');
        $portName = trim($row[6] ?? '');
        $customerName = trim($row[7] ?? '');
        $statusRaw = strtolower(trim($row[25] ?? ''));

        $portId = $portName !== '' ? ($lookups['ports'][strtolower($portName)] ?? null) : null;
        $jobTypeId = $jobTypeName !== '' ? ($lookups['jobTypes'][strtolower($jobTypeName)] ?? null) : null;
        $customer = $customerName !== '' ? ($lookups['customers'][strtolower($customerName)] ?? null) : null;

        $warnings = [];
        if ($portId === null && $portName !== '') {
            $warnings[] = "Port '{$portName}' will be created.";
        }
        if ($jobTypeId === null && $jobTypeName !== '') {
            $warnings[] = "Job type '{$jobTypeName}' will be created.";
        }
        if ($customer === null && $customerName !== '') {
            $warnings[] = "Customer '{$customerName}' not found; saved as party name only.";
        }

        return [
            'job_no'                => $jobNo,
            'job_date'              => $this->parseDate($row[3] ?? ''),
            'service_id'            => 1,
            'job_type_id'           => $jobTypeId,
            'port_id'               => $portId,
            '_port_name'            => $portName,
            '_job_type_name'        => $jobTypeName,
            'customer_id'           => $customer['id'] ?? null,
            'party_name'            => $customer['name'] ?? $customerName,
            'goods_name'            => trim($row[8] ?? '') ?: null,
            'be_no'                 => trim($row[9] ?? '') ?: null,
            'be_date'               => $this->parseDate($row[10] ?? ''),
            'bl_no'                 => trim($row[11] ?? '') ?: null,
            'lc_no'                 => trim($row[12] ?? '') ?: null,
            'invoice_no'            => trim($row[13] ?? '') ?: null,
            'mbl_mawb_no'           => trim($row[14] ?? '') ?: null,
            'gross_weight'          => is_numeric($row[15] ?? null) ? (float) $row[15] : null,
            'pack_quantity'         => is_numeric($row[16] ?? null) ? (float) $row[16] : null,
            'pack_unit'             => trim($row[17] ?? '') ?: null,
            'assessable_value'      => is_numeric($row[18] ?? null) ? (float) $row[18] : null,
            'currency_type'         => trim($row[20] ?? '') ?: null,
            'currency_rate'         => is_numeric($row[21] ?? null) ? (float) $row[21] : null,
            'assessable_value_bdt'  => is_numeric($row[22] ?? null) ? (float) $row[22] : null,
            'total_payable_1'       => is_numeric($row[23] ?? null) ? (float) $row[23] : null,
            'remarks'               => trim($row[24] ?? '') ?: null,
            'status'                => self::STATUS_MAP[$statusRaw] ?? 'Active',
            'warnings'              => $warnings,
        ];
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Exception) {
            return null;
        }
    }

    private function persistRows(array $rows): int
    {
        $inserted = 0;

        DB::transaction(function () use ($rows, &$inserted) {
            foreach ($rows as $row) {
                $jobNo = ChevronJobNumberChange::current(trim($row['job_no'] ?? ''));
                if ($jobNo === '') {
                    continue;
                }

                $existing = ChevronJob::whereRaw('LOWER(TRIM(job_no)) = ?', [strtolower($jobNo)])->first();
                if ($existing !== null && $existing->remarks !== ChevronJob::REGISTERED_FROM_BILL) {
                    continue;
                }

                $portId = $row['port_id'] ?? null;
                $jobTypeId = $row['job_type_id'] ?? null;

                $rawPortName = trim($row['_port_name'] ?? '');
                $rawJobTypeName = trim($row['_job_type_name'] ?? '');

                if ($portId === null && $rawPortName !== '') {
                    $port = ChevronPort::firstOrCreate(
                        ['name' => $rawPortName, 'code' => strtoupper($rawPortName)],
                        ['branch_id' => self::HEAD_OFFICE_BRANCH_ID, 'is_active' => true, 'created_by' => auth()->id(), 'updated_by' => auth()->id()]
                    );
                    $portId = $port->id;
                }

                if ($jobTypeId === null && $rawJobTypeName !== '') {
                    $jobType = ChevronJobType::firstOrCreate(
                        ['name' => $rawJobTypeName],
                        ['is_active' => true, 'created_by' => auth()->id(), 'updated_by' => auth()->id()]
                    );
                    $jobTypeId = $jobType->id;
                }

                $values = [
                    'job_no'               => $jobNo,
                    'job_category'         => ChevronJob::categoryForJobNo($jobNo),
                    'branch_id'            => self::HEAD_OFFICE_BRANCH_ID,
                    'service_id'           => $row['service_id'] ?? 1,
                    'job_type_id'          => $jobTypeId,
                    'port_id'              => $portId,
                    'job_date'             => $row['job_date'] ?? null,
                    'customer_id'          => $row['customer_id'] ?? null,
                    'party_name'           => $row['party_name'] ?? null,
                    'goods_name'           => $row['goods_name'] ?? null,
                    'be_no'                => $row['be_no'] ?? null,
                    'be_date'              => $row['be_date'] ?? null,
                    'bl_no'                => $row['bl_no'] ?? null,
                    'lc_no'                => $row['lc_no'] ?? null,
                    'invoice_no'           => $row['invoice_no'] ?? null,
                    'mbl_mawb_no'          => $row['mbl_mawb_no'] ?? null,
                    'gross_weight'         => $row['gross_weight'] ?? null,
                    'pack_quantity'        => $row['pack_quantity'] ?? null,
                    'pack_unit'            => $row['pack_unit'] ?? null,
                    'assessable_value'     => $row['assessable_value'] ?? null,
                    'currency_type'        => $row['currency_type'] ?? null,
                    'currency_rate'        => $row['currency_rate'] ?? null,
                    'assessable_value_bdt' => $row['assessable_value_bdt'] ?? null,
                    'total_payable_1'      => $row['total_payable_1'] ?? null,
                    'remarks'              => $row['remarks'] ?? null,
                    'status'               => $row['status'] ?? 'Active',
                ];

                if ($existing !== null) {
                    // What the list leaves blank keeps the value of the bill file. The remark goes, so it happens once.
                    $existing->update(array_filter($values, fn ($value) => $value !== null) + ['remarks' => null, 'updated_by' => auth()->id()]);
                    $existing->syncLinesWithTotals();
                } else {
                    ChevronJob::create($values + ['created_by' => auth()->id(), 'updated_by' => auth()->id()])->syncLinesWithTotals();
                }

                $inserted++;
            }
        });

        return $inserted;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function validateFile(Request $request): void
    {
        $request->validate(
            ['file' => 'required|file|mimes:xlsx,xlsm,xls,csv|max:20480'],
            [
                'file.required' => 'Please select a file to upload.',
                'file.file'     => 'The uploaded value is not a valid file.',
                'file.mimes'    => 'Only Excel files (.xlsx, .xlsm, .xls) and CSV files are allowed.',
                'file.max'      => 'The file size must not exceed 20 MB.',
            ]
        );
    }

    private function zipError(): JsonResponse
    {
        return response()->json([
            'message' => 'The server is missing the PHP "zip" extension required to read .xlsx files. Please enable it in cPanel → MultiPHP INI Editor, or upload a .csv file instead.',
        ], 500);
    }
}
