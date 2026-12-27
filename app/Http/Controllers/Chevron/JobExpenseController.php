<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\JobExpenseActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\JobExpense\ApproveJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\CreateJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\DestroyJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\EditJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\IndexJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\PreviewJobExpenseApprovalRequest;
use App\Http\Requests\Chevron\JobExpense\QuickStoreExpenseHeadRequest;
use App\Http\Requests\Chevron\JobExpense\ShowJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\StoreJobExpenseRequest;
use App\Http\Requests\Chevron\JobExpense\UpdateJobExpenseNumberRequest;
use App\Http\Requests\Chevron\JobExpense\UpdateJobExpenseRequest;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronJobExpenseItem;
use App\Models\Employee;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\Chevron\QuickExpenseHead;
use App\Services\Chevron\RecordNumberChange;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class JobExpenseController extends Controller
{
    private const OTHER_BRANCH_JOB = 'This job belongs to another branch. Only the main branch can use it.';

    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexJobExpenseRequest $request)
    {
        $activeBranchId = (int) session('active_branch_id');
        $isMainBranch = ChevronBranch::isMain($activeBranchId);

        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            // The main branch starts on its own expenses and may pick another branch, or all of them (an empty
            // branch_id). Any other branch lists its own, whatever it sends.
            $branchId = $isMainBranch && $request->has('branch_id') ? $request->integer('branch_id') : $activeBranchId;

            $query = ChevronJobExpense::with(['employee', 'branch:id,name', 'job:id,job_no,party_name', 'postedVouchers:id,source_id,source_type,voucher_no'])
                ->when(! $isMainBranch || $branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->when($fromDate, fn ($q) => $q->whereDate('date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('date', '<=', $toDate));

            $dataTable = DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('date', fn ($r) => $r->date?->format('d M Y') ?? '—')
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '—')
                ->addColumn('job_no', fn ($r) => $r->job_no)
                ->filterColumn('job_no', fn (Builder $builder, string $keyword) => $builder
                    ->whereHas('job', fn (Builder $job) => $job->where('job_no', 'like', "%{$keyword}%")))
                ->orderColumn('job_no', fn (Builder $builder, string $direction) => $builder
                    ->orderBy(ChevronJob::select('job_no')->whereColumn('chevron_jobs.id', 'chevron_job_expenses.job_id'), $direction))
                ->addColumn('employee_name', fn ($r) => $r->employee?->name ?? '—')
                ->addColumn('customer_name', fn ($r) => $r->job?->party_name ?: '—')
                ->addColumn('total_expense_amount_fmt', fn ($r) => number_format($r->total_expense_amount, 2))
                ->addColumn('total_approved_amount_fmt', fn ($r) => number_format($r->total_approved_amount, 2))
                ->addColumn('invoice_value_usd_fmt', fn ($r) => $r->invoice_value_usd ? number_format($r->invoice_value_usd, 2) : '—')
                ->filterColumn('employee_name', fn ($q, $k) => $q->whereHas('employee', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('job', fn ($s) => $s->where('party_name', 'like', "%{$k}%")))
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Submitted' => '<span class="badge bg-warning text-dark">Submitted</span>',
                    'Approved'  => '<span class="badge bg-success">Approved</span>',
                    default     => '<span class="badge bg-secondary">Draft</span>',
                })
                ->addColumn('action', fn ($r) => $this->actionButtons($r, $request->user()))
                ->addColumn('voucher', fn ($r) => $this->voucherCell($r))
                ->filterColumn('voucher', fn (Builder $builder, string $keyword) => $this->filterByVoucher($builder, $keyword))
                ->filterColumn('status', fn (Builder $builder, string $keyword) => $builder->where('status', $keyword))
                ->orderColumn('employee_name', fn (Builder $builder, string $direction) => $builder->orderBy(
                    Employee::select('name')->whereColumn('employees.id', 'chevron_job_expenses.employee_id'),
                    $direction,
                ))
                ->withQuery('totals', fn (Builder $filtered) => $this->listTotals($filtered))
                ->rawColumns(['status_badge', 'voucher', 'action']);

            // After the column the user sorted by: newest first, and equal rows keep their order from page to page.
            $dataTable->getFilteredQuery()->latest()->orderByDesc('id');

            return $dataTable->make(true);
        }

        return view('chevron.cnf.job-expenses.index', [
            'branches' => $isMainBranch ? ChevronBranch::orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    /**
     * The job the form shows as chosen: the one sent back after a failed save, else the expense's.
     */
    private function selectedJob(?ChevronJobExpense $expense): ?ChevronJob
    {
        $jobId = (int) old('job_id', $expense?->job_id);

        return $jobId ? ChevronJob::find($jobId) : null;
    }

    public function create(CreateJobExpenseRequest $request)
    {
        $heads = ChevronExpenseHead::where('is_active', true)
            ->where('is_job', true)
            ->orderBy('name')
            ->get();

        $employees = Employee::whereHas('branchAccess', fn ($q) => $q->where('branch_id', session('active_branch_id')))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return view('chevron.cnf.job-expenses.create', [
            'expense'          => null,
            'selectedJob'      => $this->selectedJob(null),
            'expenseHeads'     => $heads,
            'expenseHeadsJson' => $heads->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'amount' => (float) $h->amount])->values(),
            'employees'        => $employees,
            'today'            => now()->format('Y-m-d'),
            'noJobText'        => $this->noJobText($this->workingBranch(null)),
            'headCategories'   => $this->jobCategories(),
        ]);
    }

    public function quickStoreExpenseHead(QuickStoreExpenseHeadRequest $request, QuickExpenseHead $quickHead): JsonResponse
    {
        $head = $quickHead->save($request->validated('name'), (int) $request->validated('expense_category_id'), 'is_job', $request->validated('amount'));

        return response()->json($quickHead->answer($head));
    }

    public function store(StoreJobExpenseRequest $request)
    {

        $job = ChevronJob::find($request->job_id);
        if (! $job || $job->status !== 'Active') {
            return back()->withInput()->withErrors(['job_id' => 'Selected job is not active.']);
        }
        if (! $job->isOpenToBranch((int) session('active_branch_id'))) {
            return back()->withInput()->withErrors(['job_id' => self::OTHER_BRANCH_JOB]);
        }

        $employee = Employee::find($request->employee_id);
        if (! $employee || ! $employee->branchAccess()->where('branch_id', session('active_branch_id'))->exists()) {
            return back()->withInput()->withErrors(['employee_id' => 'Selected employee does not belong to the active branch.']);
        }

        $rows = $this->rowsWithOneAmount($request->rows);

        DB::transaction(function () use ($request, $job, $rows) {
            $expense = ChevronJobExpense::create([
                'expense_no'        => ChevronJobExpense::generateExpenseNo(),
                'branch_id'         => session('active_branch_id'),
                'job_id'            => $job->id,
                'employee_id'       => $request->employee_id,
                'be_no'             => $request->be_no,
                'invoice_no'        => $request->invoice_no,
                'invoice_value_usd' => $request->invoice_value_usd ?: null,
                'bl_no'             => $request->bl_no,
                'date'              => $request->date,
                'remarks'           => $request->remarks,
                'created_by'        => auth()->id(),
                'updated_by'        => auth()->id(),
            ] + $this->totals($rows));

            $this->saveRows($expense, $rows);

            $this->logActivity($expense, JobExpenseActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($expense)]);
        });

        return redirect()->route('chevron.cnf.job-expenses.index')
            ->with('success', 'Job expense created successfully.');
    }

    /**
     * Read-only view. A posted expense cannot be opened through Edit. Another branch's expense opens without
     * Edit and Post voucher.
     */
    public function show(ShowJobExpenseRequest $request, ChevronJobExpense $jobExpense): View
    {
        $user = $request->user();
        $branchId = (int) session('active_branch_id');
        abort_unless($jobExpense->isViewableBy($user, $branchId), 404);
        $isOwnBranch = $jobExpense->belongsToBranch($branchId);

        $jobExpense->load([
            'employee', 'job:id,job_no,party_name', 'branch', 'items' => fn ($q) => $q->orderBy('id'), 'items.expenseHead',
            'postedVouchers.lines.account', 'postedVouchers.creator',
        ]);

        return view('chevron.cnf.job-expenses.show', [
            'expense'        => $jobExpense,
            'isOtherBranch'  => ! $isOwnBranch,
            'canEditBranch'  => $jobExpense->isOpenToBranch($branchId),
            'canEdit'        => $jobExpense->isOpenToBranch($branchId) && $jobExpense->isEditable() && (bool) $user->hasPermission('cnf.job-expense.edit'),
            'canApprove'     => $isOwnBranch && $jobExpense->canBeApproved() && (bool) $user->hasPermission('cnf.job-expense.approve'),
            'canPostVoucher' => $isOwnBranch && $jobExpense->canBePosted() && (bool) $user->hasPermission('cnf.job-expense.post-voucher'),
            'canViewVoucher' => (bool) $user->hasPermission('admin.accounting.voucher.view'),
        ]);
    }

    public function edit(EditJobExpenseRequest $request, ChevronJobExpense $jobExpense)
    {
        $this->guardEdit($jobExpense);
        $lockReason = $jobExpense->lockReason();
        abort_if($lockReason !== null, 403, (string) $lockReason);

        $jobExpense->load('items');

        $heads = ChevronExpenseHead::where('is_active', true)
            ->where('is_job', true)
            ->orderBy('name')
            ->get();

        $branchId = $this->workingBranch($jobExpense);
        // The saved employee stays in the list: many imported expenses name one the branch cannot pick.
        $employees = Employee::where(fn (Builder $query) => $query
            ->where('is_active', true)
            ->whereHas('branchAccess', fn (Builder $access) => $access->where('branch_id', $branchId)))
            ->orWhere('id', $jobExpense->employee_id)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return view('chevron.cnf.job-expenses.create', [
            'otherBranch'      => $jobExpense->belongsToBranch((int) session('active_branch_id')) ? null : ($jobExpense->branch?->name ?? 'another'),
            'expense'          => $jobExpense,
            'selectedJob'      => $this->selectedJob($jobExpense),
            'expenseHeads'     => $heads,
            'expenseHeadsJson' => $heads->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'amount' => (float) $h->amount])->values(),
            'employees'        => $employees,
            'today'            => now()->format('Y-m-d'),
            'noJobText'        => $this->noJobText($branchId),
            'headCategories'   => $this->jobCategories(),
        ]);
    }

    public function update(UpdateJobExpenseRequest $request, ChevronJobExpense $jobExpense)
    {
        $this->guardEdit($jobExpense);
        $branchId = $this->workingBranch($jobExpense);

        $job = ChevronJob::find($request->job_id);
        if (! $job) {
            return back()->withInput()->withErrors(['job_id' => 'Selected job was not found.']);
        }
        // An expense that keeps its job stays editable, also after its branch stops being the main branch.
        if ((int) $job->id !== (int) $jobExpense->job_id && ! $job->isOpenToBranch($branchId)) {
            return back()->withInput()->withErrors(['job_id' => self::OTHER_BRANCH_JOB]);
        }

        $keepsEmployee = (int) $request->employee_id === (int) $jobExpense->employee_id;
        if (! $keepsEmployee && ! Employee::find($request->employee_id)?->branchAccess()->where('branch_id', $branchId)->exists()) {
            return back()->withInput()->withErrors(['employee_id' => 'Selected employee does not belong to the branch of this expense.']);
        }

        $rows = $this->rowsWithOneAmount($request->rows);

        $lockReason = DB::transaction(function () use ($request, $jobExpense, $job, $rows) {
            // Voucher posting takes the same row lock.
            $expense = ChevronJobExpense::lockForUpdate()->findOrFail($jobExpense->id);
            if ($reason = $expense->lockReason()) {
                return $reason;
            }

            $before = $this->activitySnapshot($expense);

            $expense->update([
                'job_id'            => $job->id,
                'employee_id'       => $request->employee_id,
                'be_no'             => $request->be_no,
                'invoice_no'        => $request->invoice_no,
                'invoice_value_usd' => $request->invoice_value_usd ?: null,
                'bl_no'             => $request->bl_no,
                'date'              => $request->date,
                'remarks'           => $request->remarks,
                'updated_by'        => auth()->id(),
            ] + $this->totals($rows));

            $expense->items()->delete();
            $this->saveRows($expense, $rows);

            // Rows alone can change (the receiptable flag), and accounting must still see the expense as changed.
            $expense->touch();

            $this->logActivity($expense, JobExpenseActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($expense)));

            return null;
        });

        if ($lockReason !== null) {
            return redirect()->route('chevron.cnf.job-expenses.show', $jobExpense->id)->with('error', $lockReason);
        }

        return back()->with('success', 'Job expense updated successfully.');
    }

    /**
     * The rows for the approve dialog. "problem" is null only when the expense can be approved. Changes nothing.
     */
    public function approvalPreview(PreviewJobExpenseApprovalRequest $request, ChevronJobExpense $jobExpense): JsonResponse
    {
        $this->guardBranch($jobExpense);
        $jobExpense->load(['employee', 'items' => fn ($q) => $q->orderBy('id'), 'items.expenseHead']);

        return response()->json([
            'expense_no' => $jobExpense->expense_no,
            'job_no'     => $jobExpense->job_no,
            'employee'   => $jobExpense->employee?->name,
            'date'       => $jobExpense->date?->format('d M Y'),
            'problem'    => $this->approvalProblem($jobExpense),
            'items'      => $jobExpense->items->map(fn (ChevronJobExpenseItem $item) => [
                'id'          => $item->id,
                'head'        => $item->expenseHead?->name ?? '—',
                'receiptable' => $item->receiptable,
                'claimed'     => (float) $item->expense_amount,
            ])->values(),
        ]);
    }

    /**
     * Save the approved amount of every row, which makes a draft expense Approved. No voucher is posted.
     */
    public function approve(ApproveJobExpenseRequest $request, ChevronJobExpense $jobExpense): JsonResponse
    {
        $this->guardBranch($jobExpense);
        $amounts = collect($request->validated('items'))->pluck('approved_amount', 'id');

        DB::transaction(function () use ($jobExpense, $amounts) {
            // Edit, delete and voucher posting take the same row lock.
            $expense = ChevronJobExpense::lockForUpdate()->findOrFail($jobExpense->id);
            if ($problem = $this->approvalProblem($expense)) {
                throw ValidationException::withMessages(['expense' => $problem]);
            }

            // An edit recreates the rows, so other row ids mean the dialog shows old data.
            $items = $expense->items()->get();
            $sent = $amounts->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($items->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all() !== $sent) {
                throw ValidationException::withMessages(['expense' => 'This expense was changed after you opened it. Close this and approve again.']);
            }

            if (round((float) $amounts->sum(), 2) <= 0) {
                throw ValidationException::withMessages(['expense' => 'Enter an approved amount on at least one row.']);
            }

            $before = $this->activitySnapshot($expense);

            $items->each(fn (ChevronJobExpenseItem $item) => $item->update(['approved_amount' => $amounts[$item->id]]));
            $expense->update($this->totals($items->toArray()) + ['updated_by' => auth()->id()]);

            $this->logActivity($expense, JobExpenseActivityEnum::APPROVE, $this->activityLogService->difference($before, $this->activitySnapshot($expense)));
        });

        return response()->json(['message' => $jobExpense->expense_no.' approved.']);
    }

    public function updateNumber(UpdateJobExpenseNumberRequest $request, ChevronJobExpense $jobExpense, RecordNumberChange $change): JsonResponse
    {
        $this->guardEdit($jobExpense);

        $number = $change->expense($jobExpense, $request->validated('number'));

        return response()->json(['number' => $number, 'message' => 'Expense No changed to '.$number.'.']);
    }

    public function destroy(DestroyJobExpenseRequest $request, ChevronJobExpense $jobExpense)
    {
        $this->guardBranch($jobExpense);

        DB::transaction(function () use ($jobExpense) {
            // Voucher posting takes the same row lock.
            $expense = ChevronJobExpense::lockForUpdate()->findOrFail($jobExpense->id);
            if ($lockReason = $expense->lockReason()) {
                throw ValidationException::withMessages(['expense' => $lockReason]);
            }

            $this->logActivity($expense, JobExpenseActivityEnum::DELETE, ['old' => $this->activitySnapshot($expense)]);

            $expense->delete();
        });

        return response()->json(['message' => 'Expense '.$jobExpense->expense_no.' deleted.']);
    }

    public function searchJobs(IndexJobExpenseRequest $request)
    {
        $q = $request->get('q', '');
        $results = ChevronJob::where('status', 'Active')
            ->openToBranch($this->workingBranch($this->requestedExpense($request)))
            ->where(fn ($s) => $s->where('job_no', 'like', '%'.$q.'%')
                ->orWhere('party_name', 'like', '%'.$q.'%'))
            ->limit(20)
            ->select(['id', 'job_no', 'be_no', 'invoice_no', 'invoice_value_1', 'bl_no'])
            ->get()
            ->map(fn ($j) => [
                'id'                => $j->id,
                'text'              => $j->job_no,
                'be_no'             => $j->be_no,
                'invoice_no'        => $j->invoice_no,
                'invoice_value_usd' => $j->invoice_value_1,
                'bl_no'             => $j->bl_no,
            ]);

        return response()->json($results);
    }

    public function searchEmployees(IndexJobExpenseRequest $request)
    {
        $q = $request->get('q', '');

        $results = Employee::whereHas('branchAccess', fn ($q2) => $q2->where('branch_id', session('active_branch_id')))
            ->where('is_active', true)
            ->where(fn ($s) => $s->where('name', 'like', '%'.$q.'%')
                ->orWhere('code', 'like', '%'.$q.'%'))
            ->limit(20)
            ->get(['id', 'code', 'name'])
            ->map(fn ($e) => [
                'id'   => $e->id,
                'text' => $e->code.' — '.$e->name,
                'name' => $e->name,
            ]);

        return response()->json($results);
    }

    /**
     * The saved expense with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(ChevronJobExpense $expense): array
    {
        $expense = $expense->fresh(['items.expenseHead', 'employee']);

        // The job number is not a column of the expense: the log still shows which job it was.
        return $this->activityLogService->values($expense) + array_filter(['job_no' => $expense->job_no], 'filled') + [
            'employee' => $expense->employee?->name,
            'rows'     => $expense->items
                ->map(fn ($item) => ($item->expenseHead?->name ?? 'Row')." [{$item->receiptable}] "
                    .number_format((float) $item->expense_amount, 2).' / '.number_format((float) $item->approved_amount, 2))
                ->implode('; '),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(ChevronJobExpense $document, JobExpenseActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_JOB_EXPENSE,
            description: $event->value.': '.$document->expense_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }

    /**
     * What the job search says when it finds nothing. A branch that is not main searches only its own jobs.
     */
    /**
     * The categories a head added from this form can go under.
     *
     * @return Collection<int, ChevronExpenseCategory>
     */
    private function jobCategories(): Collection
    {
        return ChevronExpenseCategory::where('is_active', true)->where('is_job', true)->orderBy('name')->get(['id', 'name']);
    }

    private function noJobText(int $branchId): string
    {
        return ChevronBranch::isMain($branchId) ? 'No job found.' : 'No job found in this branch.';
    }

    private function guardEdit(ChevronJobExpense $expense): void
    {
        abort_unless($expense->isOpenToBranch((int) session('active_branch_id')), 404);
    }

    /**
     * The branch an expense is worked on in: its own, also when the main branch edits it, else the active branch.
     * Jobs and employees are picked from it.
     */
    private function workingBranch(?ChevronJobExpense $expense): int
    {
        return (int) ($expense?->branch_id ?? session('active_branch_id'));
    }

    /**
     * The saved expense the form is editing (`expense_id`), when the active branch may open it.
     */
    private function requestedExpense(Request $request): ?ChevronJobExpense
    {
        $expense = $request->filled('expense_id') ? ChevronJobExpense::find($request->integer('expense_id')) : null;

        return $expense?->isOpenToBranch((int) session('active_branch_id')) ? $expense : null;
    }

    private function guardBranch(ChevronJobExpense $expense): void
    {
        abort_unless($expense->belongsToBranch((int) session('active_branch_id')), 404);
    }

    /**
     * Why the expense cannot be approved, or null when it can.
     */
    private function approvalProblem(ChevronJobExpense $expense): ?string
    {
        if ($expense->canBeApproved()) {
            return null;
        }

        return $expense->lockReason() ?? "{$expense->expense_no} is {$expense->status}. Only a Draft expense can be approved.";
    }

    /**
     * The form has one Amount per row. For now it is saved as both the expense amount and the approved amount, so an
     * approved amount sent by the browser is ignored.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array<int|string, array<string, mixed>>
     */
    private function rowsWithOneAmount(array $rows): array
    {
        return array_map(function (array $row) {
            $amount = $row['expense_amount'] ?? 0;

            return ['expense_amount' => $amount, 'approved_amount' => $amount] + $row;
        }, $rows);
    }

    /**
     * The header totals and status, worked out from the rows. The browser's totals are not trusted.
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array{total_expense_amount: float, total_approved_amount: float, status: string}
     */
    private function totals(array $rows): array
    {
        $approved = round((float) collect($rows)->sum('approved_amount'), 2);

        return [
            'total_expense_amount'  => round((float) collect($rows)->sum('expense_amount'), 2),
            'total_approved_amount' => $approved,
            'status'                => $approved > 0 ? ChevronJobExpense::STATUS_APPROVED : ChevronJobExpense::STATUS_DRAFT,
        ];
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows
     */
    private function saveRows(ChevronJobExpense $expense, array $rows): void
    {
        foreach ($rows as $row) {
            $expense->items()->create([
                'expense_head_id' => $row['expense_head_id'],
                'receiptable'     => $row['receiptable'] ?? 'No',
                'expense_amount'  => $row['expense_amount'] ?? 0,
                'approved_amount' => $row['approved_amount'] ?? 0,
                'expense_date'    => $row['expense_date'],
                'note'            => $row['note'] ?? null,
            ]);
        }
    }

    /**
     * Totals of every expense the list filters match, not only the page on screen.
     *
     * @return array{expense: string, approved: string}
     */
    private function listTotals(Builder $filtered): array
    {
        // The filtered query still has the list's order and page offset.
        $totals = (clone $filtered)->toBase()->reorder()->offset(0)
            ->selectRaw('SUM(total_expense_amount) as expense, SUM(total_approved_amount) as approved')
            ->first();

        return [
            'expense'  => number_format((float) $totals->expense, 2),
            'approved' => number_format((float) $totals->approved, 2),
        ];
    }

    /**
     * The list's Voucher column: the posted voucher number, "Not posted" when it can be posted, a dash otherwise.
     */
    private function voucherCell(ChevronJobExpense $expense): string
    {
        $voucher = $expense->wipVoucher();

        if (! $voucher) {
            return $expense->canBePosted()
                ? '<span class="badge bg-light text-dark border">Not posted</span>'
                : '<span class="text-muted">—</span>';
        }

        $number = e($voucher->voucher_no);
        $url = e(route('chevron.cnf.job-expenses.voucher.view', $expense->id));

        return '<button type="button" class="btn btn-link btn-sm p-0 btn-view-voucher" data-url="'.$url.'" title="View voucher" aria-label="View voucher '.$number.'"><span class="badge bg-success"><i class="fa fa-check me-1" aria-hidden="true"></i>'.$number.'</span></button>';
    }

    /**
     * The list's Voucher filter. Any other keyword (the table's global search) matches nothing here.
     */
    private function filterByVoucher(Builder $query, string $keyword): void
    {
        $fromList = fn (Builder $voucher) => $voucher->where('source_type', ChevronJobExpense::WIP_SOURCE);

        match ($keyword) {
            'posted'   => $query->whereHas('postedVouchers', $fromList),
            'unposted' => $query->where('status', ChevronJobExpense::STATUS_APPROVED)->whereDoesntHave('postedVouchers', $fromList),
            default    => $query->whereRaw('1 = 0'),
        };
    }

    private function actionButtons(ChevronJobExpense $expense, User $user): string
    {
        $number = e($expense->expense_no);
        $html = '<a href="'.route('chevron.cnf.job-expenses.show', $expense->id).'" class="btn btn-sm btn-outline-info py-0 px-1" title="View" aria-label="View expense '.$number.'"><i class="fa fa-eye" aria-hidden="true"></i></a> ';

        $activeBranchId = (int) session('active_branch_id');
        if (! $expense->isOpenToBranch($activeBranchId)) {
            return $html;
        }

        // On another branch's expense the main branch edits only: approve, posting and delete stay with that branch.
        $isOwnBranch = $expense->belongsToBranch($activeBranchId);

        if ($isOwnBranch && $expense->canBeApproved() && $user->hasPermission('cnf.job-expense.approve')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-success py-0 px-1 btn-approve-expense" data-url="'.route('chevron.cnf.job-expenses.approval.show', $expense->id).'" title="Approve" aria-label="Approve expense '.$number.'"><i class="fa fa-circle-check" aria-hidden="true"></i></button> ';
        }

        if ($isOwnBranch && $expense->canBePosted() && $user->hasPermission('cnf.job-expense.post-voucher')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-success py-0 px-1 btn-post-voucher" data-url="'.route('chevron.cnf.job-expenses.voucher.preview', $expense->id).'" title="Post voucher" aria-label="Post voucher for expense '.$number.'"><i class="fa fa-book" aria-hidden="true"></i></button> ';
        }

        $lockReason = $expense->lockReason();
        if ($lockReason !== null) {
            return $html.'<span class="text-muted ms-1" title="'.e($lockReason).'"><i class="fa fa-lock" aria-hidden="true"></i><span class="visually-hidden">Locked: '.e($lockReason).'</span></span>';
        }

        if ($user->hasPermission('cnf.job-expense.edit')) {
            $html .= '<a href="'.route('chevron.cnf.job-expenses.edit', $expense->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit" aria-label="Edit expense '.$number.'"><i class="fa fa-edit" aria-hidden="true"></i></a> ';
        }
        if ($isOwnBranch && $user->hasPermission('cnf.job-expense.delete')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('chevron.cnf.job-expenses.destroy', $expense->id).'" data-name="'.$number.'" title="Delete" aria-label="Delete expense '.$number.'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
        }

        return $html;
    }
}
