<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ExpenseHeadActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\ExpenseHead\DestroyExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\GetEmployeesExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\ImportExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\ImportPreviewExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\IndexExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\SearchEmployeesExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\StoreExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\SyncEmployeesExpenseHeadRequest;
use App\Http\Requests\Chevron\ExpenseHead\UpdateExpenseHeadRequest;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Employee;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Yajra\DataTables\Facades\DataTables;

class ExpenseHeadController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexExpenseHeadRequest $request)
    {
        if ($request->ajax()) {
            $query = ChevronExpenseHead::query()
                ->select('chevron_expense_heads.*')
                ->with(['expenseCategory', 'employees.designation'])
                ->orderBy('chevron_expense_heads.created_at', 'desc');

            return DataTables::of($query)
                ->addIndexColumn()
                ->with('customs_duty_head_id', ChevronExpenseHead::customsDutyId())
                ->with('less_e_payment_head_id', ChevronExpenseHead::lessEPayment()?->id)
                ->editColumn('name', fn ($row) => e($row->name)
                    .($row->is_customs_duty ? ' <span class="badge bg-warning text-dark">Customs Duty</span>' : '')
                    .($row->is_less_e_payment ? ' <span class="badge bg-info text-dark">Less E-Payment</span>' : ''))
                ->addColumn('category_name', fn ($row) => $row->expenseCategory?->name ?? '-')
                ->addColumn('applicable_badge', fn ($row) => $row->applicabilityBadge())
                ->filterColumn('applicable_badge', function ($query, $keyword) {
                    $keyword = strtolower(trim($keyword));
                    if (str_contains($keyword, 'bill') && str_contains($keyword, 'job')) {
                        $query->where('is_bill', true)->where('is_job', true);
                    } elseif (str_contains($keyword, 'bill')) {
                        $query->where('is_bill', true);
                    } elseif (str_contains($keyword, 'job')) {
                        $query->where('is_job', true);
                    }
                })
                ->editColumn('amount', fn ($row) => $row->amount !== null && $row->amount !== '' ? number_format((float) $row->amount, 2) : '—')
                ->addColumn('employees_list', function ($row) {
                    if ($row->employees->isEmpty()) {
                        return '<span class="text-muted" style="font-size:12px">—</span>';
                    }

                    return '<div class="d-flex flex-wrap gap-1 align-items-center py-1" style="white-space:normal;">'
                        .$row->employees->map(function ($emp) {
                            $desig = e($emp->designation?->name ?? 'N/A');

                            return '<span class="badge bg-light text-dark border" style="font-size:11px;font-weight:500;white-space:normal;display:inline-block;">'
                                .e($emp->name)
                                .' <span class="text-muted fw-normal">('.$desig.')</span>'
                                .'</span>';
                        })->implode('')
                        .'</div>';
                })
                ->filterColumn('employees_list', function ($query, $keyword) {
                    $query->whereHas('employees', function ($q) use ($keyword) {
                        $q->where('employees.name', 'like', "%{$keyword}%")
                            ->orWhere('employees.code', 'like', "%{$keyword}%");
                    });
                })
                ->addColumn('status_badge', fn ($row) => $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->filterColumn('status_badge', function ($query, $keyword) {
                    $keyword = strtolower(trim($keyword));
                    if (str_contains('active', $keyword) && ! str_contains('inactive', $keyword)) {
                        $query->where('is_active', true);
                    } elseif (str_contains('inactive', $keyword)) {
                        $query->where('is_active', false);
                    }
                })
                ->addColumn('action', function ($row) use ($request) {
                    $html = '<div class="d-inline-flex gap-1">';

                    if ($request->user()->hasPermission('cnf.expense-head.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit"
                            data-id="'.$row->id.'"
                            data-name="'.e($row->name).'"
                            data-expense_category_id="'.$row->expense_category_id.'"
                            data-is_bill="'.(int) $row->is_bill.'"
                            data-is_job="'.(int) $row->is_job.'"
                            data-type="'.$row->type.'"
                            data-amount="'.$row->amount.'"
                            data-is_active="'.(int) $row->is_active.'"
                            data-is_customs_duty="'.(int) $row->is_customs_duty.'"
                            data-is_less_e_payment="'.(int) $row->is_less_e_payment.'">
                            <i class="fa fa-edit"></i>
                        </button>';
                    }

                    if ($request->user()->hasPermission('cnf.expense-head.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.settings.expense-heads.destroy', $row->id).'"
                            data-name="'.e($row->name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html.'</div>';
                })
                ->rawColumns(['name', 'applicable_badge', 'employees_list', 'status_badge', 'action'])
                ->make(true);
        }

        $categories = ChevronExpenseCategory::where('is_active', true)->orderBy('name')->get();
        $employees = Employee::with('designation')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'designation_id']);

        return view('chevron.settings.expense-heads.index', compact('categories', 'employees'));
    }

    public function store(StoreExpenseHeadRequest $request)
    {
        [$isBill, $isJob] = $this->resolveApplicability($request->expense_category_id, $request);

        $head = ChevronExpenseHead::create([
            'name'                => $request->name,
            'expense_category_id' => $request->expense_category_id,
            'is_bill'             => $isBill,
            'is_job'              => $isJob,
            'type'                => $request->type,
            'amount'              => $request->amount,
            'is_active'           => $request->boolean('is_active', true),
            'is_customs_duty'     => $request->boolean('is_customs_duty'),
            'is_less_e_payment'   => $request->boolean('is_less_e_payment'),
            'created_by'          => auth()->id(),
            'updated_by'          => auth()->id(),
        ]);

        $head->employees()->sync($this->resolveRelevantEmployeeIds($request->input('employee_ids', [])));

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_EXPENSE_HEAD,
            description: ExpenseHeadActivityEnum::CREATE->value.': '.$head->name,
            subject: $head,
            additionalProperties: array_merge_recursive(
                ['attributes' => $this->activityLogService->values($head)],
                $this->activityLogService->listChanges('employees', [], $this->employeeLabels($head)),
            ),
            event: ExpenseHeadActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Expense head created successfully.']);
    }

    public function update(UpdateExpenseHeadRequest $request, ChevronExpenseHead $expenseHead)
    {
        [$isBill, $isJob] = $this->resolveApplicability($request->expense_category_id, $request);

        $original = $expenseHead->getRawOriginal();
        $employees = $this->employeeLabels($expenseHead);

        $expenseHead->update([
            'name'                => $request->name,
            'expense_category_id' => $request->expense_category_id,
            'is_bill'             => $isBill,
            'is_job'              => $isJob,
            'type'                => $request->type,
            'amount'              => $request->amount,
            'is_active'           => $request->boolean('is_active', true),
            // The form sends a mark only when it shows its checkbox: without it the mark stays.
            'is_customs_duty'     => $request->boolean('is_customs_duty', (bool) $expenseHead->is_customs_duty),
            'is_less_e_payment'   => $request->boolean('is_less_e_payment', (bool) $expenseHead->is_less_e_payment),
            'updated_by'          => auth()->id(),
        ]);
        // Rows or lists may be all that changed: the shown "last updated" date must still move.
        $expenseHead->touch();

        $expenseHead->employees()->sync($this->resolveRelevantEmployeeIds($request->input('employee_ids', [])));

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_EXPENSE_HEAD,
            description: ExpenseHeadActivityEnum::UPDATE->value.': '.$expenseHead->name,
            subject: $expenseHead,
            additionalProperties: array_merge_recursive(
                $this->activityLogService->changes($expenseHead, $original),
                $this->activityLogService->listChanges('employees', $employees, $this->employeeLabels($expenseHead)),
            ),
            event: ExpenseHeadActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Expense head updated successfully.']);
    }

    public function destroy(DestroyExpenseHeadRequest $request, ChevronExpenseHead $expenseHead)
    {
        DB::transaction(function () use ($expenseHead) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_EXPENSE_HEAD,
                description: ExpenseHeadActivityEnum::DELETE->value.': '.$expenseHead->name,
                subject: $expenseHead,
                additionalProperties: array_merge_recursive(
                    ['old' => $this->activityLogService->values($expenseHead)],
                    $this->activityLogService->listChanges('employees', $this->employeeLabels($expenseHead), []),
                ),
                event: ExpenseHeadActivityEnum::DELETE->name,
            );

            $expenseHead->delete();
        });

        return response()->json(['message' => 'Expense head deleted.']);
    }

    public function getEmployees(GetEmployeesExpenseHeadRequest $request, ChevronExpenseHead $expenseHead)
    {
        $employees = $expenseHead->employees()
            ->orderBy('name')
            ->get(['employees.id', 'name', 'code']);

        return response()->json(['employees' => $employees]);
    }

    public function searchEmployees(SearchEmployeesExpenseHeadRequest $request)
    {
        $q = $request->input('q', '');

        $employees = Employee::where('is_active', true)
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%");
            })
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'code']);

        return response()->json([
            'results' => $employees->map(fn ($e) => [
                'id'   => $e->id,
                'text' => "{$e->name} ({$e->code})",
            ]),
        ]);
    }

    public function syncEmployees(SyncEmployeesExpenseHeadRequest $request, ChevronExpenseHead $expenseHead)
    {
        $employees = $this->employeeLabels($expenseHead);

        $expenseHead->employees()->sync($this->resolveRelevantEmployeeIds($request->input('employee_ids', [])));
        $expenseHead->update(['updated_by' => auth()->id()]);
        // Rows or lists may be all that changed: the shown "last updated" date must still move.
        $expenseHead->touch();

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_EXPENSE_HEAD,
            description: ExpenseHeadActivityEnum::EMPLOYEES->value.': '.$expenseHead->name,
            subject: $expenseHead,
            additionalProperties: $this->activityLogService->listChanges('employees', $employees, $this->employeeLabels($expenseHead)),
            event: ExpenseHeadActivityEnum::EMPLOYEES->name,
        );

        return response()->json(['message' => 'Employees updated successfully.']);
    }

    /**
     * @return list<string> "Name (code)"
     */
    private function employeeLabels(ChevronExpenseHead $head): array
    {
        return $head->employees()->get()->map(fn (Employee $e) => $e->code ? "{$e->name} ({$e->code})" : $e->name)->all();
    }

    protected function resolveRelevantEmployeeIds(array $employeeIds): array
    {
        return Employee::whereIn('id', $employeeIds)
            ->where('is_active', true)
            ->pluck('id')
            ->all();
    }

    /**
     * A head can only be as broad as its category. When the category covers
     * both bill and job, the user may narrow the head to one or both.
     *
     * @return array{0: bool, 1: bool}
     */
    protected function resolveApplicability(int $categoryId, Request $request): array
    {
        $category = ChevronExpenseCategory::findOrFail($categoryId);

        if ($category->is_bill && $category->is_job) {
            $isBill = $request->boolean('is_bill');
            $isJob = $request->boolean('is_job');

            if (! $isBill && ! $isJob) {
                throw ValidationException::withMessages([
                    'applicability' => 'Select at least one: Bill or Job (or both).',
                ]);
            }

            return [$isBill, $isJob];
        }

        return [$category->is_bill, $category->is_job];
    }

    public function sampleDownload(StoreExpenseHeadRequest $request)
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Expense Heads');

        $sheet->fromArray(['Name', 'Category', 'Type', 'Amount', 'Status', 'Applicable To'], null, 'A1');
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);
        $sheet->getStyle('A1:F1')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FF1A4A6B');
        $sheet->getStyle('A1:F1')->getFont()->getColor()->setARGB('FFFFFFFF');

        // Sample rows — pull first 3 categories from DB
        $cats = ChevronExpenseCategory::limit(3)->get();
        $applicable = fn (?ChevronExpenseCategory $cat) => $cat
            ? ($cat->is_bill && $cat->is_job ? 'Both' : ($cat->is_bill ? 'Bill' : 'Job'))
            : 'Both';

        $sheet->fromArray([
            ['PORT HANDLING FEE',   $cats[0]?->name ?? 'CUSTOMS',      'External', '',       'Active', $applicable($cats[0] ?? null)],
            ['DOCUMENTATION CHARGE', $cats[1]?->name ?? 'TRANSPORTATION', 'Internal', '500.00', 'Active', $applicable($cats[1] ?? null)],
            ['CUSTOMS DUTY',        $cats[2]?->name ?? 'PORT & JETTY',  'External', '',       'Active', $applicable($cats[2] ?? null)],
        ], null, 'A2');

        foreach (['A' => 36, 'B' => 28, 'C' => 12, 'D' => 12, 'E' => 10, 'F' => 16] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'expense-heads-sample.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importPreview(ImportPreviewExpenseHeadRequest $request)
    {
        $spreadsheet = IOFactory::load($request->file('file')->getPathname());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

        // Existing head names (lowercase)
        $existingHeads = ChevronExpenseHead::pluck('name')
            ->map(fn ($n) => strtolower(trim($n)))
            ->flip()->all();

        // Category name → model map (lowercase keys)
        $catMap = ChevronExpenseCategory::get(['id', 'name', 'is_bill', 'is_job'])
            ->mapWithKeys(fn ($cat) => [strtolower(trim($cat->name)) => $cat])
            ->all();

        $preview = [];
        foreach ($rows as $i => $row) {
            if ($i === 0) {
                continue;
            }

            $name = trim($row[0] ?? '');
            if ($name === '') {
                continue;
            }

            $catName = trim($row[1] ?? '');
            $type = trim($row[2] ?? '');
            $amount = trim($row[3] ?? '');
            $status = trim($row[4] ?? 'Active') ?: 'Active';
            $applicable = trim($row[5] ?? '');

            // Resolve category
            $category = $catMap[strtolower($catName)] ?? null;
            $catId = $category?->id;
            $catFound = $catId !== null;

            [$isBill, $isJob] = $this->parseApplicability($applicable, $category);

            // Normalise type
            $typeNorm = match (strtolower($type)) {
                'internal' => 'Internal',
                'external' => 'External',
                default    => null,
            };

            $preview[] = [
                'name'                => $name,
                'category_name'       => $catName,
                'expense_category_id' => $catId,
                'category_found'      => $catFound,
                'is_bill'             => $isBill,
                'is_job'              => $isJob,
                'type'                => $typeNorm ?? $type,
                'type_valid'          => $typeNorm !== null,
                'amount'              => is_numeric($amount) ? $amount : null,
                'status'              => $status,
                'exists'              => isset($existingHeads[strtolower($name)]),
            ];
        }

        return response()->json(['rows' => $preview]);
    }

    public function import(ImportExpenseHeadRequest $request)
    {
        $inserted = 0;
        foreach ($request->rows as $row) {
            $name = trim($row['name'] ?? '');
            if ($name === '') {
                continue;
            }

            if (ChevronExpenseHead::whereRaw('LOWER(name) = ?', [strtolower($name)])->exists()) {
                continue;
            }

            ChevronExpenseHead::create([
                'name'                => $name,
                'expense_category_id' => $row['expense_category_id'] ?? null,
                'is_bill'             => (bool) ($row['is_bill'] ?? true),
                'is_job'              => (bool) ($row['is_job'] ?? false),
                'type'                => in_array($row['type'] ?? '', ['Internal', 'External']) ? $row['type'] : 'External',
                'amount'              => is_numeric($row['amount'] ?? '') ? $row['amount'] : null,
                'is_active'           => strtolower($row['status'] ?? 'active') === 'active',
                'created_by'          => auth()->id(),
                'updated_by'          => auth()->id(),
            ]);
            $inserted++;
        }

        $response = [
            'message'  => "{$inserted} expense head(s) imported successfully.",
            'inserted' => $inserted,
        ];

        $this->activityLogService->logImport(ActivityLogNameEnum::CHEVRON_EXPENSE_HEAD, 'expense heads', $response);

        return response()->json($response);
    }

    /**
     * @return array{0: bool, 1: bool}
     */
    private function parseApplicability(string $value, ?ChevronExpenseCategory $category): array
    {
        [$isBill, $isJob] = match (strtolower($value)) {
            'bill'  => [true, false],
            'job'   => [false, true],
            'both'  => [true, true],
            default => $category
                ? [$category->is_bill, $category->is_job]
                : [true, false],
        };

        if (! $category) {
            return [$isBill, $isJob];
        }

        $isBill = $isBill && $category->is_bill;
        $isJob = $isJob && $category->is_job;

        if (! $isBill && ! $isJob) {
            return [$category->is_bill, $category->is_job];
        }

        return [$isBill, $isJob];
    }
}
