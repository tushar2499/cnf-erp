<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\JobActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Job\CreateJobRequest;
use App\Http\Requests\Chevron\Job\DestroyJobRequest;
use App\Http\Requests\Chevron\Job\EditJobRequest;
use App\Http\Requests\Chevron\Job\ExpenseSummaryJobRequest;
use App\Http\Requests\Chevron\Job\IndexJobRequest;
use App\Http\Requests\Chevron\Job\PrintJobRequest;
use App\Http\Requests\Chevron\Job\ShowJobRequest;
use App\Http\Requests\Chevron\Job\StoreJobRequest;
use App\Http\Requests\Chevron\Job\StorePartialJobRequest;
use App\Http\Requests\Chevron\Job\UpdateJobNumberRequest;
use App\Http\Requests\Chevron\Job\UpdateJobRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronItem;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobCargoLine;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronJobType;
use App\Models\Chevron\ChevronPort;
use App\Models\Chevron\ChevronService;
use App\Models\Chevron\ChevronSupplier;
use App\Services\ActivityLogService;
use App\Services\Chevron\RecordNumberChange;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class CnfJobController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    private const DELETE_BLOCKER_LIST_LIMIT = 10;

    private function formData(?ChevronJob $job = null): array
    {
        // The main branch edits other branches' jobs, so the ports are the job's branch, not the active one.
        $branchId = $job?->branch_id ?? session('active_branch_id');

        $cargoLines = ($job ?? new ChevronJob)->formCargoLines();

        // old() first, so the supplier box keeps the choice after a failed save
        $supplierId = old('supplier_id', $job?->supplier_id);

        return [
            'job'             => $job,
            'supplier'        => $supplierId ? ChevronSupplier::find($supplierId) : null,
            'cargoLines'      => $cargoLines,
            'cargoTypes'      => $this->cargoTypeOptions($cargoLines->pluck('cargo_type_id')),
            'packingLines'    => ($job ?? new ChevronJob)->formLines('packings'),
            'assessableLines' => ($job ?? new ChevronJob)->formLines('assessableValues'),
            'services'        => ChevronService::where('is_active', true)->orderBy('name')->get(),
            'jobTypes'        => ChevronJobType::where('is_active', true)->orderBy('name')->get(),
            'categories'      => ChevronJob::categories(),
            'ports'           => ChevronPort::where('branch_id', $branchId)->where('is_active', true)->orderBy('name')->get(),
            'currencies'      => ChevronJob::currencies(),
            'countries'       => ChevronJob::countries(),
            'units'           => ChevronItem::units(),
        ];
    }

    /**
     * The active types by load type, plus any inactive one the job already uses.
     */
    private function cargoTypeOptions(Collection $usedIds): Collection
    {
        return ChevronCargoType::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $usedIds->filter()->all()))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'load_type', 'name'])
            ->toBase()
            ->groupBy('load_type');
    }

    public function index(IndexJobRequest $request)
    {
        $activeBranchId = (int) session('active_branch_id');
        $isMainBranch = ChevronBranch::isMain($activeBranchId);

        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            // The main branch sees every branch's jobs and may pick one (no or an empty branch_id means all).
            // A branch_id sent by any other branch is ignored.
            $branchId = $isMainBranch ? $request->integer('branch_id') : $activeBranchId;

            $query = ChevronJob::with(['service', 'jobType', 'port', 'branch'])
                ->openToBranch($activeBranchId)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->when($fromDate, fn ($q) => $q->whereDate('job_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('job_date', '<=', $toDate))
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '—')
                ->addColumn('service_name', fn ($r) => $r->service?->name ?? '—')
                ->addColumn('job_type_name', fn ($r) => $r->jobType?->name ?? '—')
                ->addColumn('port_name', fn ($r) => $r->port?->name ?? '—')
                ->editColumn('job_date', fn ($r) => $r->job_date?->format('d M Y') ?? '—')
                ->editColumn('be_date', fn ($r) => $r->be_date?->format('d M Y') ?? '—')
                ->editColumn('bl_date', fn ($r) => $r->bl_date?->format('d M Y') ?? '—')
                ->editColumn('invoice_date', fn ($r) => $r->invoice_date?->format('d M Y') ?? '—')
                ->editColumn('delivery_date', fn ($r) => $r->delivery_date?->format('d M Y') ?? '—')
                ->editColumn('eta_date', fn ($r) => $r->eta_date?->format('d M Y') ?? '—')
                ->addColumn('invoice_value_1_fmt', fn ($r) => $r->invoice_value_1 ? number_format($r->invoice_value_1, 2) : '—')
                ->addColumn('invoice_value_2_fmt', fn ($r) => $r->invoice_value_2 ? number_format($r->invoice_value_2, 2) : '—')
                ->addColumn('assessable_value_fmt', fn ($r) => $r->assessable_value ? number_format($r->assessable_value, 2) : '—')
                ->addColumn('assessable_value_bdt_fmt', fn ($r) => $r->assessable_value_bdt ? number_format($r->assessable_value_bdt, 2) : '—')
                ->addColumn('duty_amount_fmt', fn ($r) => $r->duty_amount ? number_format($r->duty_amount, 2) : '—')
                ->addColumn('vat_amount_fmt', fn ($r) => $r->vat_amount ? number_format($r->vat_amount, 2) : '—')
                ->addColumn('net_payable_1_fmt', fn ($r) => $r->net_payable_1 ? number_format($r->net_payable_1, 2) : '—')
                ->addColumn('net_payable_2_fmt', fn ($r) => $r->net_payable_2 ? number_format($r->net_payable_2, 2) : '—')
                ->filterColumn('service_name', fn ($q, $k) => $q->whereHas('service', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->filterColumn('job_type_name', fn ($q, $k) => $q->whereHas('jobType', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->filterColumn('port_name', fn ($q, $k) => $q->whereHas('port', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Active'  => '<span class="badge bg-success">Active</span>',
                    'Pending' => '<span class="badge bg-warning text-dark">Pending</span>',
                    default   => '<span class="badge bg-secondary">Closed</span>',
                })
                ->addColumn('action', function ($r) use ($request, $activeBranchId, $isMainBranch) {
                    $html = '';
                    $isOwnJob = $r->belongsToBranch($activeBranchId);

                    if ($request->user()->hasPermission('cnf.job.view')) {
                        $html .= '<a href="'.route('chevron.cnf.jobs.show', $r->id).'" class="btn btn-sm btn-outline-secondary py-0 px-1" title="View"><i class="fa fa-eye"></i></a> ';
                    }

                    if ($request->user()->hasPermission('cnf.job.print')) {
                        $html .= '<a href="'.route('chevron.cnf.jobs.print', $r->id).'" target="_blank" class="btn btn-sm btn-outline-dark py-0 px-1" title="Print"><i class="fa fa-print"></i></a> ';
                    }

                    if ($request->user()->hasPermission('cnf.report.job-expense-summary')) {
                        $html .= '<a href="'.route('chevron.cnf.jobs.expense-summary', $r->id).'" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success py-0 px-1" title="Expense Summary" aria-label="Expense summary for '.e($r->job_no).'"><i class="fa fa-file-invoice-dollar"></i></a> ';
                    }

                    if (($isOwnJob || $isMainBranch) && $request->user()->hasPermission('cnf.job.edit')) {
                        $html .= '<a href="'.route('chevron.cnf.jobs.edit', $r->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit"><i class="fa fa-edit"></i></a> ';
                    }

                    if ($isOwnJob && $request->user()->hasPermission('cnf.job.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('chevron.cnf.jobs.destroy', $r->id).'" data-name="'.e($r->job_no).'" title="Delete"><i class="fa fa-trash"></i></button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('chevron.cnf.jobs.index', [
            'branches' => $isMainBranch ? ChevronBranch::orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    public function create(CreateJobRequest $request)
    {
        return view('chevron.cnf.jobs.create', $this->formData());
    }

    public function store(StoreJobRequest $request)
    {

        $lines = $this->postedLines($request);
        $data = $this->prepareData($request, $lines);
        $cargoLines = $this->postedCargoLines($request);

        if ($cargoLines !== null) {
            $data = array_merge($data, (new ChevronJob)->cargoTotals($cargoLines));
            $lines['cargoLines'] = $cargoLines;
        }

        $jobTypeId = (int) $request->job_type_id;
        $branchId = (int) session('active_branch_id');
        $data['branch_id'] = $branchId;
        $category = (string) $request->input('job_category', ChevronJob::CATEGORY_REGULAR);

        $saveJob = fn () => DB::transaction(function () use ($data, $lines, $jobTypeId, $branchId, $category) {
            $data['job_no'] = ChevronJob::generateJobNo($jobTypeId, $branchId, $category);
            $data['created_by'] = $data['updated_by'] = auth()->id();

            $job = ChevronJob::create($data);
            $job->replaceLines($lines);
            $job->syncLinesWithTotals();

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_JOB,
                description: JobActivityEnum::CREATE->value.': '.$job->job_no,
                subject: $job,
                additionalProperties: ['attributes' => $this->activityLogService->values($job) + array_filter($this->lineSummary($job))],
                event: JobActivityEnum::CREATE->name,
            );

            return $job;
        });

        try {
            $job = $saveJob();
        } catch (UniqueConstraintViolationException) {
            // Two users saved at the same moment and drew the same number: draw the next one, once.
            $job = $saveJob();
        }

        return redirect()->route('chevron.cnf.jobs.index')
            ->with('success', 'Job '.$job->job_no.' created successfully.');
    }

    public function storePartial(StorePartialJobRequest $request, ChevronJob $job)
    {
        abort_unless($job->isOpenToBranch((int) session('active_branch_id')), 404);

        if ($job->isPartial()) {
            return redirect()->route('chevron.cnf.jobs.show', $job->id)
                ->with('error', 'Job '.$job->job_no.' is already a partial job. Create the partial from its parent job.');
        }

        $partial = DB::transaction(function () use ($job) {
            $partial = $job->createPartialJob();

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_JOB,
                description: JobActivityEnum::CREATE->value.': '.$partial->job_no,
                subject: $partial,
                additionalProperties: ['attributes' => $this->activityLogService->values($partial) + ['parent_job' => $job->job_no]],
                event: JobActivityEnum::CREATE->name,
            );

            return $partial;
        });
        $partialCount = $job->partials()->count();

        return redirect()->route('chevron.cnf.jobs.edit', $partial->id)
            ->with('success', 'Partial job '.$partial->job_no.' created. '.$job->job_no.' now has '
                .$partialCount.' '.Str::plural('partial job', $partialCount).'. Review and adjust the amounts.');
    }

    public function show(ShowJobRequest $request, ChevronJob $job)
    {
        abort_unless($job->isOpenToBranch((int) session('active_branch_id')), 404);

        $this->loadPartialRelations($job);
        $job->load(['jobType', 'port', 'customer', 'item', 'supplier']);
        $packingLines = $job->formLines('packings');
        $assessableLines = $job->formLines('assessableValues');
        $cargoLines = $job->cargoLines()->with('cargoType')->get();

        return view('chevron.cnf.jobs.show', compact('job', 'packingLines', 'assessableLines', 'cargoLines'));
    }

    public function print(PrintJobRequest $request, ChevronJob $job)
    {
        abort_unless($job->isOpenToBranch((int) session('active_branch_id')), 404);

        $job->load(['jobType', 'port', 'customer', 'item', 'supplier']);

        return view('chevron.cnf.jobs.print', compact('job'));
    }

    /**
     * Print preview of every expense line booked against the job (matched by id, or by job number for
     * imported rows without a job id).
     */
    public function expenseSummary(ExpenseSummaryJobRequest $request, ChevronJob $job)
    {
        abort_unless($job->isOpenToBranch((int) session('active_branch_id')), 404);

        $job->load('jobType');

        $rows = ChevronJobExpense::with(['employee:id,name', 'items.expenseHead:id,name'])
            ->where('branch_id', $job->branch_id)
            ->where('job_id', $job->id)
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->flatMap(fn (ChevronJobExpense $expense) => $expense->items
                ->sortBy(fn ($item) => [$item->expense_date?->timestamp ?? 0, $item->id])
                ->map(fn ($item) => [
                    'expense_no'   => $expense->expense_no,
                    'expense_date' => $item->expense_date ?? $expense->date,
                    'expense_by'   => $expense->employee?->name,
                    'expense_head' => $item->expenseHead?->name,
                    'remarks'      => $item->note,
                    'receiptable'  => $item->receiptable === 'Yes',
                    'amount'       => (float) $item->expense_amount,
                ]))
            ->values();

        $totalAmount = $rows->sum('amount');
        $receiptableRows = $rows->where('receiptable', true);
        $receiptableAmount = $receiptableRows->sum('amount');

        return view('chevron.cnf.jobs.expense-summary-print', [
            'job'                  => $job,
            'rows'                 => $rows,
            'totalAmount'          => $totalAmount,
            'receiptableAmount'    => $receiptableAmount,
            'nonReceiptableAmount' => $totalAmount - $receiptableAmount,
            'receiptableCount'     => $receiptableRows->count(),
            'nonReceiptableCount'  => $rows->count() - $receiptableRows->count(),
        ]);
    }

    public function edit(EditJobRequest $request, ChevronJob $job)
    {
        abort_unless($job->isOpenToBranch((int) session('active_branch_id')), 404);

        $this->loadPartialRelations($job);

        return view('chevron.cnf.jobs.create', $this->formData($job));
    }

    public function update(UpdateJobRequest $request, ChevronJob $job)
    {
        abort_unless($job->isOpenToBranch((int) session('active_branch_id')), 404);

        $original = $job->getRawOriginal();
        $linesBefore = $this->lineSummary($job);

        $lines = $this->postedLines($request);
        $data = $this->prepareData($request, $lines);
        unset($data['job_category']); // the category (job number series) is fixed when the job is created
        $cargoLines = $this->postedCargoLines($request);

        if ($cargoLines !== null) {
            $data = array_merge($data, $job->cargoTotals($cargoLines));
            $lines['cargoLines'] = $cargoLines;
        }

        DB::transaction(function () use ($job, $data, $lines, $original, $linesBefore) {
            $job->update($data + ['updated_by' => auth()->id()]);
            $job->replaceLines($lines);
            $job->syncLinesWithTotals();

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_JOB,
                description: JobActivityEnum::UPDATE->value.': '.$job->job_no,
                subject: $job,
                additionalProperties: array_merge_recursive(
                    $this->activityLogService->changes($job, $original),
                    $this->activityLogService->difference($linesBefore, $this->lineSummary($job)),
                ),
                event: JobActivityEnum::UPDATE->name,
            );
        });

        return redirect()->route('chevron.cnf.jobs.index')
            ->with('success', 'Job '.$job->job_no.' updated successfully.');
    }

    public function updateNumber(UpdateJobNumberRequest $request, ChevronJob $job, RecordNumberChange $change): JsonResponse
    {
        abort_unless($job->isOpenToBranch((int) session('active_branch_id')), 404);

        $number = $change->job($job, $request->validated('number'));

        return response()->json(['number' => $number, 'message' => 'Job No changed to '.$number.'.']);
    }

    public function destroy(DestroyJobRequest $request, ChevronJob $job)
    {
        abort_unless($job->belongsToBranch((int) session('active_branch_id')), 404);

        $blockers = $this->deleteBlockers($job);

        if ($blockers !== []) {
            return response()->json([
                'message'  => 'Job '.$job->job_no.' cannot be deleted because it is still in use.',
                'blockers' => $blockers,
            ], 422);
        }

        DB::transaction(function () use ($job) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_JOB,
                description: JobActivityEnum::DELETE->value.': '.$job->job_no,
                subject: $job,
                additionalProperties: ['old' => $this->activityLogService->values($job) + array_filter($this->lineSummary($job))],
                event: JobActivityEnum::DELETE->name,
            );

            $job->delete();
        });

        return response()->json(['message' => 'Job '.$job->job_no.' deleted.']);
    }

    public function searchCustomers(IndexJobRequest $request)
    {
        $q = $request->get('q', '');
        $results = ChevronCustomer::where('name', 'like', '%'.$q.'%')
            ->orWhere('customer_id', 'like', '%'.$q.'%')
            ->limit(20)
            ->select(['id', 'name', 'customer_id', 'address'])
            ->get()
            ->map(fn ($c) => [
                'id'      => $c->id,
                'text'    => $c->customer_id.' — '.$c->name,
                'name'    => $c->name,
                'address' => $c->address,
            ]);

        return response()->json($results);
    }

    public function searchItems(IndexJobRequest $request)
    {
        $q = $request->get('q', '');
        $results = ChevronItem::where('item_code', 'like', '%'.$q.'%')
            ->orWhere('item_name', 'like', '%'.$q.'%')
            ->where('status', 'Active')
            ->limit(20)
            ->select(['id', 'item_code', 'item_name', 'purchase_unit'])
            ->get()
            ->map(fn ($i) => [
                'id'            => $i->id,
                'text'          => $i->item_code.' — '.$i->item_name,
                'name'          => $i->item_name ?: $i->item_code,
                'purchase_unit' => $i->purchase_unit,
            ]);

        return response()->json($results);
    }

    public function searchSuppliers(IndexJobRequest $request): JsonResponse
    {
        $q = (string) $request->input('q', '');

        return response()->json(
            ChevronSupplier::where('is_active', true)
                ->where('name', 'like', '%'.$q.'%')
                ->orderBy('name')
                ->limit(20)
                ->get(['id', 'name', 'address'])
                ->map(fn (ChevronSupplier $supplier) => [
                    'id'      => $supplier->id,
                    'text'    => $supplier->name,
                    'address' => $supplier->address,
                ])
        );
    }

    /**
     * Everything that still points at the job and so blocks its deletion: its partial jobs, and the job
     * expenses and bills booked against it (matched by id, or by job number for imported rows without a job id).
     * Each blocker lists at most DELETE_BLOCKER_LIST_LIMIT records; "total" is the full count.
     *
     * @return list<array{type: string, title: string, total: int, items: list<array{label: string, detail: string}>}>
     */
    private function deleteBlockers(ChevronJob $job): array
    {
        $blockers = [];

        $partials = $job->partials();
        $partialTotal = $partials->count();

        if ($partialTotal > 0) {
            $blockers[] = [
                'type'  => 'partial_jobs',
                'title' => 'Partial jobs',
                'total' => $partialTotal,
                'items' => $partials->limit(self::DELETE_BLOCKER_LIST_LIMIT)->get(['id', 'job_no', 'status'])
                    ->map(fn (ChevronJob $partial) => [
                        'label'  => $partial->job_no,
                        'detail' => 'Status: '.($partial->status ?: '—'),
                    ])->all(),
            ];
        }

        $expenses = ChevronJobExpense::where('job_id', $job->id);
        $expenseTotal = $expenses->count();

        if ($expenseTotal > 0) {
            $blockers[] = [
                'type'  => 'job_expenses',
                'title' => 'Job expenses',
                'total' => $expenseTotal,
                'items' => $expenses->orderBy('id')->limit(self::DELETE_BLOCKER_LIST_LIMIT)
                    ->get(['id', 'expense_no', 'date', 'status', 'total_expense_amount'])
                    ->map(fn (ChevronJobExpense $expense) => [
                        'label'  => $expense->expense_no,
                        'detail' => ($expense->date?->format('d M Y') ?? '—').' · '.($expense->status ?: '—')
                        .' · '.number_format((float) $expense->total_expense_amount, 2),
                    ])->all(),
            ];
        }

        $bills = ChevronBill::where('job_id', $job->id);
        $billTotal = $bills->count();

        if ($billTotal > 0) {
            $blockers[] = [
                'type'  => 'bills',
                'title' => 'Bills',
                'total' => $billTotal,
                'items' => $bills->orderBy('id')->limit(self::DELETE_BLOCKER_LIST_LIMIT)
                    ->get(['id', 'bill_no', 'bill_date', 'status', 'net_payable'])
                    ->map(fn (ChevronBill $bill) => [
                        'label'  => $bill->bill_no,
                        'detail' => ($bill->bill_date?->format('d M Y') ?? '—').' · '.($bill->status ?: '—')
                        .' · '.number_format((float) $bill->net_payable, 2),
                    ])->all(),
            ];
        }

        return $blockers;
    }

    private function loadPartialRelations(ChevronJob $job): void
    {
        $columns = ['id', 'job_no', 'branch_id', 'parent_job_id', 'partial_seq', 'job_date', 'status', 'net_payable_1', 'net_payable_2'];

        $job->load([
            'parent:id,job_no',
            'partials' => fn ($q) => $q->select($columns),
        ]);
    }

    /**
     * The job's lines as readable text for the activity log.
     *
     * @return array{packing_lines: string, assessable_value_lines: string, cargo_lines: string}
     */
    private function lineSummary(ChevronJob $job): array
    {
        return [
            'packing_lines'          => $this->activityLogService->lines($job->formLines('packings'), ['pack_quantity' => 'qty', 'gross_weight' => 'gross', 'net_weight' => 'net', 'chargeable_weight' => 'chargeable']),
            'assessable_value_lines' => $this->activityLogService->lines($job->formLines('assessableValues'), ['assessable_value' => '']),
            'cargo_lines'            => $this->activityLogService->lines(
                $job->cargoLines()->with('cargoType')->get(),
                ['load_type' => '', 'cargoType.name' => '', 'quantity' => 'qty', 'container_no' => 'no'],
            ),
        ];
    }

    /**
     * The lines sent by the job form, without the empty ones, keyed by relation name. A relation the request
     * does not carry (a form opened before lines existed) is left out, so its saved lines stay.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function postedLines(Request $request): array
    {
        $lines = [];

        foreach (ChevronJob::LINE_SCALES as $relation => $scales) {
            $key = Str::snake($relation);

            if (! $request->has($key)) {
                continue;
            }

            $lines[$relation] = collect((array) $request->input($key))
                ->map(fn (array $row) => array_filter(Arr::only($row, array_keys($scales)), fn (mixed $value) => $value !== null && $value !== ''))
                ->filter()
                ->values()
                ->all();
        }

        return $lines;
    }

    /**
     * The cargo lines sent by the job form, without the empty ones. Null when the request carries none, so the
     * saved lines stay.
     *
     * @return list<array<string, mixed>>|null
     */
    private function postedCargoLines(Request $request): ?array
    {
        if (! $request->has('cargo_lines')) {
            return null;
        }

        return collect((array) $request->input('cargo_lines'))
            ->map(function (array $row) {
                $isLcl = ($row['load_type'] ?? null) === ChevronJobCargoLine::LCL;
                $line = array_map(fn (mixed $value) => blank($value) ? null : $value, Arr::only($row, ChevronJobCargoLine::COLUMNS));

                // A line keeps only the fields of its load type
                return [
                    'load_type'     => $isLcl ? ChevronJobCargoLine::LCL : ChevronJobCargoLine::CONTAINER,
                    'cargo_type_id' => $line['cargo_type_id'] ?? null,
                    'quantity'      => $line['quantity'] ?? null,
                    'container_no'  => $isLcl ? null : ($line['container_no'] ?? null),
                ];
            })
            ->filter(fn (array $line) => array_filter(Arr::except($line, 'load_type')) !== [])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $lines
     */
    private function prepareData(Request $request, array $lines): array
    {
        $data = $request->except(['_token', '_method', 'job_no', 'branch_id', 'parent_job_id', 'partial_seq', 'created_by', 'updated_by', 'packings', 'assessable_values', 'cargo_lines']);

        // The job columns hold the totals of the lines
        foreach ($lines as $relation => $rows) {
            foreach (ChevronJob::LINE_SCALES[$relation] as $column => $scale) {
                $data[$column] = ChevronJob::totalOf(array_column($rows, $column), $scale);
            }

        }

        // Null-ify empty strings for date / numeric fields
        $nullable = [
            'job_date',
            'copy_doc_received_date',
            'original_doc_received_date',
            'eta_date',
            'hbi_hawb_date',
            'be_date',
            'lc_date',
            'lca_date',
            'bl_date',
            'mbl_mawb_date',
            'invoice_date',
            'lading_date',
            'flight_date',
            'arrived_date',
            'common_lading_date',
            'w_rent_due_date',
            'berthing_date',
            'port_bill_date',
            'labour_bill_date',
            'etb_date',
            'delivery_date',
            'etd_date',
        ];

        foreach ($nullable as $field) {

            if (isset($data[$field]) && $data[$field] === '') {
                $data[$field] = null;
            }

        }

        // Calculate assessable_value_bdt
        $av = (float) ($data['assessable_value'] ?? 0);
        $rate = (float) ($data['currency_rate'] ?? 0);
        $data['assessable_value_bdt'] = ($av > 0 && $rate > 0) ? round($av * $rate, 2) : null;

        // Null-ify numeric zeros stored as empty strings
        $numerics = [
            'pack_quantity',
            'gross_weight',
            'net_weight',
            'chargeable_weight',
            'received_amount',
            'due_amount',
            'assessable_value',
            'currency_rate',
            'port_bill_amount',
            'labour_bill_amount',
            'shipping_charge',
            'pickup_charge_1',
            'pickup_charge_2',
            'cnf_charge_1',
            'cnf_charge_2',
            'stuffing_charge_1',
            'stuffing_charge_2',
            'carrier_bill_1',
            'carrier_bill_2',
            'mbl_free_1',
            'mbl_free_2',
            'hbl_charge_1',
            'hbl_charge_2',
            'ps_to_agent_1',
            'ps_to_agent_2',
            'ps_to_b_co_1',
            'ps_to_b_co_2',
            'noc_charge_1',
            'noc_charge_2',
            'other_charge_1',
            'other_charge_2',
            'invoice_value_1',
            'invoice_value_2',
            'duty_rate',
            'duty_amount',
            'ait_rate',
            'ait_amount',
            'sup_tax_rate',
            'sup_tax_amount',
            'vat_rate',
            'vat_amount',
            'rd_rate',
            'rd_amount',
            'atv_rate',
            'atv_amount',
            'df_vat_rate',
            'df_vat_amount',
            'total_payable_1',
            'total_payable_2',
            'comm_discount_pct',
            'comm_discount_1',
            'comm_discount_2',
            'net_payable_1',
            'net_payable_2',
        ];

        foreach ($numerics as $field) {

            if (isset($data[$field]) && $data[$field] === '') {
                $data[$field] = null;
            }

        }

        return $data;
    }
}
