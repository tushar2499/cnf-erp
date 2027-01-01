<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BillActivityEnum;
use App\Helpers\CollectionCell;
use App\Helpers\NumberHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Bill\CreateBillRequest;
use App\Http\Requests\Chevron\Bill\DestroyBillRequest;
use App\Http\Requests\Chevron\Bill\EditBillRequest;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Http\Requests\Chevron\Bill\PrintBillRequest;
use App\Http\Requests\Chevron\Bill\QuickStoreExpenseHeadRequest;
use App\Http\Requests\Chevron\Bill\ShowBillRequest;
use App\Http\Requests\Chevron\Bill\StoreBillRequest;
use App\Http\Requests\Chevron\Bill\UpdateBillNumberRequest;
use App\Http\Requests\Chevron\Bill\UpdateBillRequest;
use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronJobExpenseItem;
use App\Models\Chevron\ChevronJobTypeSeries;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillHeaderFields;
use App\Services\Chevron\BillReceiptable;
use App\Services\Chevron\CustomerBillingRules;
use App\Services\Chevron\CustomerCode;
use App\Services\Chevron\LessEPayment;
use App\Services\Chevron\QuickExpenseHead;
use App\Services\Chevron\RecordNumberChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class BillController extends Controller
{
    public function __construct(
        private ActivityLogService $activityLogService,
        private CustomerBillingRules $billingRules,
        private LessEPayment $lessEPayment,
    ) {}

    private function formData(int $branchId, ?ChevronBill $bill = null): array
    {
        $allCategories = ChevronExpenseCategory::orderBy('name')->get();
        $allHeads = ChevronExpenseHead::orderBy('name')->get();
        $lessEPaymentHead = $allHeads->firstWhere('is_less_e_payment', true);
        $heads = $allHeads->where('is_active', true)->where('is_bill', true)->values();

        return [
            'customsDutyHeadId'        => $allHeads->firstWhere('is_customs_duty', true)?->id,
            'lessEPaymentHead'         => $lessEPaymentHead,
            'lessEPaymentCategory'     => $allCategories->firstWhere('id', $lessEPaymentHead?->expense_category_id)?->name,
            'lessEPaymentFormat'       => LessEPayment::BILL_FORMAT,
            'billTypes'                => ChevronBill::billTypes(),
            'commissionOnOptions'      => ChevronBill::commissionOnOptions(),
            'typedCommissionModes'     => ChevronBill::typedAmountCommissionModes(),
            'expenseCategories'        => $allCategories->where('is_active', true)->where('is_bill', true)->values(),
            'expenseHeads'             => $heads,
            'receiptRules'             => BillReceiptable::formRules($allHeads, $allCategories->pluck('name', 'id')),
            'expenseHeadsJson'         => $heads->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'cat' => $h->expense_category_id, 'amount' => (float) $h->amount])->values()->all(),
            'allExpenseCategoriesJson' => $allCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'allExpenseHeadsJson'      => $allHeads->map(fn ($h) => ['id' => $h->id, 'name' => $h->name, 'cat' => $h->expense_category_id, 'amount' => (float) $h->amount])->values()->all(),
            'today'                    => now()->format('Y-m-d'),
            'bankAccounts'             => AccFund::forSlug('chevron-lines')
                ->where(ChevronBill::bankAccountChoice($bill?->bank_fund_id))
                ->orderBy('bank_name')->orderBy('account_name')
                ->get(),
            // A branch that is not main searches only its own jobs, and the empty result says so.
            'noJobText'                => ChevronBranch::isMain($branchId) ? 'No job found.' : 'No job found in this branch.',
        ];
    }

    /**
     * The job the form shows as selected: the one sent back after a failed save, else the bill's.
     */
    private function selectedJob(?ChevronBill $bill): ?ChevronJob
    {
        $jobId = (int) old('job_id', $bill?->job_id);

        return $jobId ? ChevronJob::find($jobId) : null;
    }

    public function index(IndexBillRequest $request)
    {
        $activeBranchId = (int) session('active_branch_id');
        $isMainBranch = ChevronBranch::isMain($activeBranchId);

        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            // The main branch sees every branch's bills and may pick one (no or an empty branch_id means all).
            // Any other branch lists its own, whatever it sends.
            $branchId = $isMainBranch ? $request->integer('branch_id') : $activeBranchId;

            $query = ChevronBill::with([
                'postedVoucher:id,source_id,source_type,voucher_no',
                // Job No, Party Name and the job's values are read from these.
                'job:id,job_no,parent_job_id,customer_id,party_name,be_no,invoice_no,assessable_value',
                'job.parent:id,be_no,invoice_no,assessable_value',
                'customer:id,name',
                'branch:id,name',
            ])
                ->when(! $isMainBranch || $branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->when($fromDate, fn ($q) => $q->whereDate('bill_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('bill_date', '<=', $toDate));

            $dataTable = DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('bill_date', fn ($r) => $r->bill_date?->format('d M Y') ?? '—')
                ->addColumn('be_no', fn ($r) => $r->be_no)
                ->addColumn('invoice_no', fn ($r) => $r->invoice_no)
                ->addColumn('assessable_value', fn ($r) => $r->assessable_value === null ? '—' : number_format((float) $r->assessable_value, 2))
                ->editColumn('advance_amount', fn ($r) => number_format((float) $r->advance_amount, 2))
                ->addColumn('net_payable_fmt', fn ($r) => number_format($r->net_payable, 2))
                ->addColumn('received_amount_fmt', fn ($r) => CollectionCell::received($r, false))
                ->addColumn('settled_amount_fmt', fn ($r) => number_format((float) $r->settled_amount, 2))
            // Due is what is still collectable: receipts lower it, the saved due_amount stays as billed.
                ->addColumn('due_amount_fmt', fn ($r) => number_format($r->balance, 2))
                ->addColumn('payment_status', fn ($r) => $this->paymentStatusBadge($r))
                ->orderColumn('due_amount', fn (Builder $builder, string $direction) => $builder
                    ->orderByRaw('due_amount - ('.ChevronBill::COVERED_SQL.') '.($direction === 'asc' ? 'asc' : 'desc')))
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Submitted' => '<span class="badge bg-warning text-dark">Submitted</span>',
                    'Approved'  => '<span class="badge bg-success">Approved</span>',
                    default     => '<span class="badge bg-primary">Active</span>',
                })
                ->addColumn('action', fn ($r) => $this->actionButtons($r, $request->user()))
                ->addColumn('voucher', fn ($r) => $this->voucherCell($r))
                ->filterColumn('voucher', fn (Builder $builder, string $keyword) => $this->filterByVoucher($builder, $keyword))
                ->addColumn('job_no', fn ($r) => $r->job_no)
                ->addColumn('party_name', fn ($r) => $r->party_name)
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '—')
                ->removeColumn('job', 'customer', 'branch')
            // An uploaded bill is also known by the number on its statement.
                ->filterColumn('bill_no', fn (Builder $builder, string $keyword) => $builder
                    ->where('bill_no', 'like', "%{$keyword}%")
                    ->orWhere('statement_bill_no', 'like', "%{$keyword}%"))
                ->filterColumn('job_no', fn (Builder $builder, string $keyword) => $builder
                    ->whereHas('job', fn (Builder $job) => $job->where('job_no', 'like', "%{$keyword}%")))
                ->orderColumn('job_no', fn (Builder $builder, string $direction) => $builder
                    ->orderBy(ChevronJob::select('job_no')->whereColumn('chevron_jobs.id', 'chevron_bills.job_id'), $direction))
                ->filterColumn('party_name', fn (Builder $builder, string $keyword) => $this->filterByPartyName($builder, $keyword))
                ->orderColumn('party_name', fn (Builder $builder, string $direction) => $this->orderByPartyName($builder, $direction))
                ->filterColumn('be_no', fn (Builder $builder, string $keyword) => $this->filterByJobValue($builder, 'be_no', $keyword))
                ->filterColumn('invoice_no', fn (Builder $builder, string $keyword) => $this->filterByJobValue($builder, 'invoice_no', $keyword))
                ->orderColumn('be_no', fn (Builder $builder, string $direction) => $this->orderByJobValue($builder, 'be_no', $direction))
                ->orderColumn('invoice_no', fn (Builder $builder, string $direction) => $this->orderByJobValue($builder, 'invoice_no', $direction))
                ->orderColumn('assessable_value', fn (Builder $builder, string $direction) => $this->orderByJobValue($builder, 'assessable_value', $direction))
                ->withQuery('totals', fn (Builder $filtered) => $this->listTotals($filtered))
                ->rawColumns(['status_badge', 'voucher', 'action', 'received_amount_fmt', 'payment_status']);

            // After the column the user sorted by: newest first.
            $dataTable->getFilteredQuery()->orderByDesc('id');

            return $dataTable->make(true);
        }

        return view('chevron.cnf.bills.index', [
            'branches' => $isMainBranch ? ChevronBranch::orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    public function create(CreateBillRequest $request)
    {
        $selectedJob = $this->selectedJob(null);

        return view('chevron.cnf.bills.create', array_merge($this->formData($this->workingBranch(null)), [
            'selectedJob'      => $selectedJob,
            'bill'             => null,
            'billFormat'       => $this->billCustomer($selectedJob, null)?->bill_format,
            'roundedBillTypes' => $this->roundedBillTypes($this->billCustomer($selectedJob, null), null),
            'existingRows'     => [],
        ]));
    }

    public function quickStoreExpenseHead(QuickStoreExpenseHeadRequest $request, QuickExpenseHead $quickHead): JsonResponse
    {
        $head = $quickHead->save($request->validated('name'), (int) $request->validated('expense_category_id'), 'is_bill', $request->validated('amount'));

        return response()->json($quickHead->answer($head));
    }

    public function store(StoreBillRequest $request)
    {
        // Two saves of one series at once can deadlock, and the loser runs again.
        DB::transaction(function () use ($request) {
            $entry = $this->billEntry($request);
            $rounds = in_array($request->bill_type, $this->roundedBillTypes($entry['customer'], null), true);
            $data = $this->reserveAdvance($this->prepareData($request, $entry, $this->workingBranch(null), $rounds), $request);

            $bill = ChevronBill::create(array_merge(
                $data,
                ChevronBill::numberInSeries($this->jobBranchId($data), now()->year, $this->billPrefix($data), $this->jobSeriesPrefix($data['job_id'])),
                ['created_by' => auth()->id(), 'updated_by' => auth()->id()],
            ));
            $this->saveItems($bill, $entry['rows']);

            $this->refreshAdvanceBalances([$bill->customer_id]);

            $this->logActivity($bill, BillActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($bill)]);
        }, 3);

        return redirect()->route('chevron.cnf.bills.index')
            ->with('success', 'Bill created successfully.');
    }

    public function edit(EditBillRequest $request, ChevronBill $bill)
    {
        $this->guardEdit($bill);
        $lockReason = $bill->lockReason();
        abort_if($lockReason !== null, 403, (string) $lockReason);

        $bill->load(['items.expenseHead', 'items.expenseCategory', 'job', 'customer']);
        $entry = $this->lessEPayment->unfold($bill);
        $selectedJob = $this->selectedJob($bill);
        $billFormat = $this->billCustomer($selectedJob, $bill)?->bill_format;
        $existingRows = $entry['items']->map(fn ($i) => [
            'expense_category_id' => $i->expense_category_id,
            'expense_head_id'     => $i->expense_head_id,
            'amount'              => $i->amount,
            'apply_vat'           => $i->apply_vat,
            // An item saved without the value opens with what it prints as: the print goes by the bill's own customer
            'receiptable'         => $i->isReceiptable($bill->customer?->bill_format ?? $billFormat) ? BillReceiptable::YES : BillReceiptable::NO,
            'note'                => $i->note,
        ])->values();

        return view('chevron.cnf.bills.create', array_merge($this->formData($this->workingBranch($bill), $bill), [
            'otherBranch'         => $bill->belongsToBranch((int) session('active_branch_id')) ? null : ($bill->branch?->name ?? 'another'),
            'selectedJob'         => $selectedJob,
            'bill'                => $bill,
            'billFormat'          => $billFormat,
            'roundedBillTypes'    => $this->roundedBillTypes($this->billCustomer($selectedJob, $bill), $bill),
            'incomeTaxValue'      => $entry['incomeTax'],
            'savedEPaymentAmount' => $entry['ePayment'] ? (float) $entry['ePayment']->amount : null,
            'existingRows'        => $existingRows,
            // The Print and View buttons of the header (context/plans/143).
            'canPrint'            => (bool) $request->user()?->hasPermission('cnf.bill.print'),
            'canView'             => (bool) $request->user()?->hasPermission('cnf.bill.list'),
        ]));
    }

    public function update(UpdateBillRequest $request, ChevronBill $bill)
    {
        $this->guardEdit($bill);

        $lockReason = DB::transaction(function () use ($request, $bill) {
            $previousCustomerId = $bill->customer_id;
            $entry = $this->billEntry($request, $bill);
            $rounds = in_array($request->bill_type, $this->roundedBillTypes($entry['customer'], $bill), true);
            $data = $this->reserveAdvance($this->prepareData($request, $entry, $this->workingBranch($bill), $rounds, $bill), $request, $bill);

            // Voucher posting takes the same row lock.
            $bill = ChevronBill::lockForUpdate()->findOrFail($bill->id);

            if ($reason = $bill->currentLockReason()) {
                return $reason;
            }

            // The receipts are the old job's customer's money (context/plans/138). A locking read, so a receipt
            // saved after this transaction took its snapshot is still seen.
            if ($bill->job_id && (int) $bill->job_id !== (int) $data['job_id'] && $bill->allocations()->sharedLock()->exists()) {
                throw ValidationException::withMessages([
                    'job_id' => 'This bill has money receipts, so its job cannot change. Delete those receipts first.',
                ]);
            }

            // Without money collected the due may be below zero: the advance is above the bill.
            if ($bill->coveredAmount() > 0 && round($data['due_amount'] - $bill->coveredAmount(), 2) < 0) {
                throw ValidationException::withMessages([
                    'advance_amount' => 'Due amount cannot be lower than '.number_format($bill->coveredAmount(), 2).', already received through money receipts.',
                ]);
            }

            $before = $this->activitySnapshot($bill);

            // A job of another branch or with another serial prefix takes a new serial, in the year the bill already

            // has. Else the number only follows a new customer, or without one the party of a new job
            // (context/plans/048 and 070).
            $jobChanged = (int) $bill->job_id !== (int) $data['job_id'];
            $customerChanged = (int) $bill->customer_id !== (int) $data['customer_id'];
            $seriesBranchId = $jobChanged ? $this->jobBranchId($data) : (int) $bill->serial_branch_id;

            $newSeries = $bill->serial_branch_id && $jobChanged
                && ($seriesBranchId !== (int) $bill->serial_branch_id || $this->jobSeriesPrefix($bill->job_id) !== $this->jobSeriesPrefix($data['job_id']));

            if ($newSeries) {
                $data = array_merge($data, ChevronBill::numberInSeries($seriesBranchId, (int) $bill->bill_year, $this->billPrefix($data), $this->jobSeriesPrefix($data['job_id'])));
            } elseif ($customerChanged || (! $data['customer_id'] && $jobChanged)) {
                $data['bill_no'] = $bill->billNoWithPrefix($this->billPrefix($data));
            }

            $bill->update($data + ['updated_by' => auth()->id()]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $bill->touch();
            $bill->items()->delete();
            $this->saveItems($bill, $entry['rows']);

            $this->refreshAdvanceBalances([$previousCustomerId, $bill->customer_id]);

            $this->logActivity($bill, BillActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($bill)));

            return null;
        }, 3);

        if ($lockReason !== null) {
            return redirect()->route('chevron.cnf.bills.show', $bill->id)->with('error', $lockReason);
        }

        return redirect()->route('chevron.cnf.bills.index')
            ->with('success', 'Bill '.$bill->refresh()->bill_no.' updated successfully.');
    }

    public function updateNumber(UpdateBillNumberRequest $request, ChevronBill $bill, RecordNumberChange $change): JsonResponse
    {
        $this->guardEdit($bill);

        $number = $change->bill($bill, $request->validated('number'));

        return response()->json(['number' => $number, 'message' => 'Bill No changed to '.$number.'.']);
    }

    public function destroy(DestroyBillRequest $request, ChevronBill $bill)
    {
        $this->guardBranch($bill);

        if ($bill->allocations()->exists()) {
            return response()->json(['message' => 'Bill has money receipts collected against it. Delete those receipts first.'], 422);
        }

        $lockReason = DB::transaction(function () use ($bill) {
            $this->lockCustomers([$bill->customer_id]);

            // Voucher posting takes the same row lock.
            $locked = ChevronBill::lockForUpdate()->findOrFail($bill->id);

            if ($reason = $locked->currentLockReason()) {
                return $reason;
            }

            $this->logActivity($locked, BillActivityEnum::DELETE, ['old' => $this->activitySnapshot($locked)]);

            $locked->delete();

            $this->refreshAdvanceBalances([$locked->customer_id]);

            return null;
        });

        if ($lockReason !== null) {
            return response()->json(['message' => $lockReason], 422);
        }

        return response()->json(['message' => 'Bill deleted.']);
    }

    /**
     * The main branch also reads and edits another branch's bill: without Post voucher.
     */
    public function show(ShowBillRequest $request, ChevronBill $bill)
    {
        $branchId = (int) session('active_branch_id');
        abort_unless($bill->isOpenToBranch($branchId), 404);
        $isOwnBranch = $bill->belongsToBranch($branchId);

        $bill->load([
            'items.expenseCategory', 'items.expenseHead', 'job', 'customer', 'branch',
            'postedVoucher.lines.account', 'postedVoucher.creator',
        ]);
        $user = $request->user();
        $canOpenReceipts = (bool) $user?->hasPermission('cnf.money-receipt.list');
        // The main branch also collects other branches' bills, and such a receipt opens only for the main branch.
        $opensAllReceipts = ChevronBranch::isMain($branchId);

        return view('chevron.cnf.bills.show', [
            'bill'               => $bill,
            'grouped'            => $bill->items->groupBy(fn ($i) => $i->expenseCategory?->name ?? 'OTHER'),
            'inWords'            => $this->dueInWords($bill),
            'advanceCollections' => $bill->advanceCollections(),
            'receiptCollections' => $bill->receiptCollections()->map(fn (array $row) => $row + [
                'can_open' => $canOpenReceipts && ($opensAllReceipts || $row['branch_id'] === $branchId),
            ]),
            'canEdit'            => $bill->isEditable() && (bool) $user?->hasPermission('cnf.bill.edit'),
            'canPrint'           => (bool) $user?->hasPermission('cnf.bill.print'),
            'canOpenReceipts'    => $canOpenReceipts,
            'canPostVoucher'     => $isOwnBranch && $bill->canBePosted() && (bool) $user?->hasPermission('cnf.bill.post-voucher'),
            'canViewVoucher'     => (bool) $user?->hasPermission('admin.accounting.voucher.view'),
        ]);
    }

    public function print(PrintBillRequest $request, ChevronBill $bill)
    {
        abort_unless($bill->isOpenToBranch((int) session('active_branch_id')), 404);

        $bill->load(['items.expenseCategory', 'items.expenseHead', 'job', 'customer:id,bill_format,name,address', 'bankFund']);
        $grouped = $bill->items->groupBy(fn ($i) => $i->expenseCategory?->name ?? 'OTHER');
        $inWords = str_replace('BDT ', 'BDT. ', $this->dueInWords($bill));
        $advanceCollections = (float) $bill->advance_amount > 0 ? $bill->advanceCollections() : collect();

        $customerFormat = BillFormats::printedCode($bill->customer?->bill_format);
        $activeFormat = $this->printFormat($request, $bill);
        $formatChosen = $request->query->has('format');
        $commissionLimit = $bill->commissionLimit();
        $ruleBase = $bill->customer
        ? $this->billingRules->commission($bill->customer->commissionRules()->get(), $bill->billing_case, null, null)['base']
        : null;
        $commissionValue = $bill->commissionValue($ruleBase);

        // The job as this print shows it (context/plans/131)
        $bill = BillHeaderFields::forPrint($bill, $activeFormat);

        // Beximco names the job's supplier under the consignee address (context/plans/113), Healthcare in its shipment
        // reference (context/plans/152). Loaded from the job as shown, so a partial job's bill gets the parent's supplier
        // where its own is blank.
        if (in_array($activeFormat, ['beximco', 'healthcare-group'], true)) {
            $bill->job?->loadMissing('supplier');
        }

        // The BAT subject says the containers by size, from the job's container lines (context/plans/093).
        $containerSizes = $activeFormat === 'bat'
        ? ($bill->job?->loadMissing('cargoLines.cargoType')->containerSizes() ?? [])
        : [];

        return view(
            BillFormats::viewFor($activeFormat),
            compact('bill', 'grouped', 'inWords', 'advanceCollections', 'activeFormat', 'customerFormat', 'formatChosen', 'commissionLimit', 'commissionValue', 'containerSizes')
        );
    }

    /**
     * The format the bill prints in: the one in the address (`?format=`, a format code or `general`), else the
     * format of the bill's customer, else General (context/plans/035 and 038). The address value is checked
     * against the list before it is used, so an unknown or odd value is ignored. The result is the format that
     * is really on paper: a code with no view comes out as `general`.
     */
    private function printFormat(Request $request, ChevronBill $bill): string
    {
        $requested = $request->query('format');
        $askedFor = $requested === BillFormats::GENERAL || BillFormats::isAssignable($requested);

        return BillFormats::printedCode($askedFor ? $requested : $bill->customer?->bill_format);
    }

    /**
     * Customer advance for the bill form: what was collected for the selected job, the customer's total
     * advance balance and how much of it is recorded for this bill. When editing, `bill_id` hands the bill's own
     * advance back so it can be re-applied.
     */
    public function advanceInfo(IndexBillRequest $request): JsonResponse
    {
        $job = $request->filled('job_id') ? ChevronJob::find($request->integer('job_id')) : null;
        $bill = $this->requestedBill($request);
        $branchId = $this->workingBranch($bill);
        $customer = $this->billCustomer($job, $bill);
        $jobCollections = $customer && $job
        ? ChevronMoneyReceipt::advanceCollectionsForJob($branchId, $customer->id, $job->id)
        : collect();
        $canOpenReceipts = (bool) $request->user()?->hasPermission('cnf.money-receipt.list');

        return response()->json([
            'customer_id'      => $customer?->id,
            'customer_name'    => $customer?->name,
            'bill_format'      => $customer?->bill_format,
            'round_bill_types' => $this->roundedBillTypes($customer, $bill),
            'job_collections'  => $jobCollections->map(fn (array $row) => [
                'date'        => $row['receipt_date']?->format('d-M-Y'),
                'receipt_no'  => $row['receipt_no'],
                'receipt_url' => $canOpenReceipts ? route('chevron.cnf.money-receipts.show', $row['receipt_id']) : null,
                'amount'      => $row['amount'],
            ])->all(),
            'job_advance'      => round((float) $jobCollections->sum('amount'), 2),
            'total_advance'    => $customer ? max(ChevronMoneyReceipt::advanceBalance($branchId, $customer->id, null, $bill?->id), 0.0) : 0.0,
            'available'        => $this->availableAdvance($customer?->id, $bill),
            // The statement page shows the active branch only, so no link for another branch's bill.
            'statement_url'    => $customer && $branchId === (int) session('active_branch_id') ? route('chevron.cnf.advance-balances.show', $customer->id) : null,
        ]);
    }

    /**
     * What the selected job's customer has set for billing, in the order the customer form keeps it, for the rules card:
     * the billing notes (`rules`), the commission rule of each case in words (`commission`) and the fixed charges
     * (`charges`). The card is a guide. Only the commission is ever filled in by itself (see `billingSuggestion`).
     */
    public function customerRules(IndexBillRequest $request): JsonResponse
    {
        $job = $request->filled('job_id') ? ChevronJob::find($request->integer('job_id')) : null;
        $customer = $this->resolveCustomer($job);

        return response()->json([
            'customer_id'   => $customer?->id,
            'customer_name' => $customer?->name,
            'rules'         => $customer
            ? $customer->billRules()->get(['charge', 'applies_when', 'instruction'])->map(fn ($rule) => [
                'charge'       => $rule->charge,
                'applies_when' => $rule->applies_when,
                'instruction'  => $rule->instruction,
            ])->all()
            : [],
            'commission'    => $customer ? $this->billingRules->commissionLines($customer->commissionRules()->get()) : [],
            'charges'       => $customer
            ? $customer->headAmounts()->with('expenseHead:id,name')->get()->map(fn ($charge) => [
                'expense_head_id' => (int) $charge->expense_head_id,
                'head'            => $charge->expenseHead?->name,
                'case'            => filled($charge->case_label) ? trim($charge->case_label) : null,
                'amount'          => round((float) $charge->amount, 2),
                'basis_text'      => $charge->basisText(),
                'vat_rate'        => $charge->vat_rate === null ? null : (float) $charge->vat_rate,
                'note'            => $charge->note,
            ])->all()
            : [],
        ]);
    }

    /**
     * The commission the selected job's customer rule gives for the chosen billing case and the bill's values, the
     * cases the customer has, and the fixed charges of that case. The browser fills only the commission by itself.
     * The fixed charges are added by a button, and the bill save takes what is on the form. A charge per container is
     * worked out here from the job's containers (context/plans/093), which the answer also names.
     *
     * Query: `job_id`, `bill_type`, `case` and `auto_case`. The values are the job's (context/plans/131).
     */
    public function billingSuggestion(IndexBillRequest $request): JsonResponse
    {
        $job = $request->filled('job_id') ? ChevronJob::with('cargoLines.cargoType')->find($request->integer('job_id')) : null;
        $customer = $this->resolveCustomer($job);

        if (! $customer) {
            return response()->json([
                'customer_id'       => null,
                'cases'             => [],
                'commission_cases'  => [],
                'case'              => null,
                'container_pricing' => false,
                'commission'        => $this->billingRules->commission(collect(), null, null, null),
                'heads'             => [],
            ] + ($job ? $this->jobContainers($request, $job) : ['containers' => null, 'container_text' => null, 'job_url' => null, 'job_locked' => null]));
        }

        $billedJob = BillHeaderFields::jobWithParentValues($job);

        $answer = $this->billingRules->suggest(
            $customer,
            $request->filled('case') ? (string) $request->input('case') : null,
            $this->numberOrNull($billedJob->invoice_value_2),
            $this->numberOrNull($billedJob->assessable_value),
            $request->boolean('auto_case'),
            $job->containerCount(),
            // FCL and LCL are cases of the C&F bill. A Transport bill's case is a place the user picks.
            $request->input('bill_type') === ChevronBill::TYPE_CNF ? $job->loadCase() : null,
        );

        // A head turned off since the charge was saved cannot be a bill row any more
        $billHeadIds = ChevronExpenseHead::whereIn('id', array_column($answer['heads'], 'expense_head_id'))
            ->where('is_active', true)->where('is_bill', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $answer['heads'] = array_values(array_filter($answer['heads'], fn (array $head) => in_array($head['expense_head_id'], $billHeadIds, true)));

        return response()->json($answer + $this->jobContainers($request, $job));
    }

    /**
     * What the job says about its containers, for the Container Charges box, and the job's edit page. A user who may
     * not open it there gets no link but the reason, which the box shows on hover.
     *
     * @return array{containers: ?int, container_text: ?string, job_url: ?string, job_locked: ?string}
     */
    private function jobContainers(IndexBillRequest $request, ChevronJob $job): array
    {
        $count = $job->containerCount();
        $sizes = collect($job->containerSizes())->map(fn (int $quantity, string $size) => $quantity.' x '.$size)->implode(' + ');
        $locked = match (true) {
            ! $request->user()?->hasPermission('cnf.job.edit')        => 'You have no permission to edit jobs.',
            ! $job->isOpenToBranch((int) session('active_branch_id')) => 'This job belongs to another branch.',
            default                                                   => null,
        };

        return [
            'containers'     => $count,
            'container_text' => $sizes !== '' ? $sizes : ($count === null ? null : $count.' '.Str::plural('container', $count)),
            'job_url'        => $locked === null ? route('chevron.cnf.jobs.edit', $job) : null,
            'job_locked'     => $locked,
        ];
    }

    private function numberOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * The selected job's expenses of every branch for the bill form, grouped by expense category, then head.
     * Categories and heads follow first expense order. Repeated heads are merged and carry the expense numbers
     * they came from. Only approved expenses count towards the total, whichever branch made them. The approved
     * amount of other branches is also given on its own.
     */
    public function jobExpenses(IndexBillRequest $request): JsonResponse
    {
        $expenses = $request->filled('job_id')
        ? ChevronJobExpense::with([
            'employee:id,name',
            'branch:id,name',
            'postedVouchers:id,source_id,source_type,voucher_no',
            'items' => fn ($query) => $query->orderBy('id'),
            'items.expenseHead:id,name,expense_category_id',
            'items.expenseHead.expenseCategory:id,name',
        ])
            ->where('job_id', $request->integer('job_id'))
            ->orderBy('date')
            ->orderBy('id')
            ->get()
        : collect();
        $canOpen = (bool) $request->user()?->hasPermission('cnf.job-expense.list');
        $branchId = $this->workingBranch($this->requestedBill($request));
        $entries = $expenses->map(fn (ChevronJobExpense $expense) => $this->jobExpenseEntry($expense, $canOpen, $branchId));
        $approved = $entries->where('is_approved', true);

        return response()->json([
            'expenses'           => $this->groupJobExpensesByCategory($entries),
            'total_approved'     => round((float) $approved->sum('total'), 2),
            'total_unapproved'   => round((float) $entries->where('is_approved', false)->sum('total'), 2),
            'total_other_branch' => round((float) $approved->where('is_other_branch', true)->sum('total'), 2),
        ]);
    }

    public function searchJobs(IndexBillRequest $request)
    {
        $q = $request->input('q', '');
        // Spaces match any run of spaces: many stored names have two.
        $name = '%'.preg_replace('/\s+/', '%', trim((string) $q)).'%';
        $jobs = ChevronJob::openToBranch($this->workingBranch($this->requestedBill($request)))
            ->with(['customer:id,name', 'parent'])
            ->where(fn (Builder $match) => $match->where('job_no', 'like', "%{$q}%")
                ->orWhere('party_name', 'like', $name)
                ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $name)))
            ->limit(20)
            ->get([
                'id', 'job_no', 'parent_job_id', 'party_name', 'customer_id', 'assessable_value', 'invoice_value_2',
            ]);

        return response()->json($jobs->map(function (ChevronJob $job): array {
            // A partial job's blank values are its parent's (context/plans/094).
            $billed = BillHeaderFields::jobWithParentValues($job);

            return [
                'id'                => $job->id,
                // The name the bill will print (context/plans/044).
                'text'              => $job->job_no.' — '.($job->customer?->name ?? $job->party_name),
                'job_no'            => $job->job_no,
                // What the form works the commission out from
                'assessable_value'  => $billed->assessable_value,
                'invoice_value_bdt' => $billed->invoice_value_2,
            ];
        }));
    }

    /**
     * The print header information of the selected job for the bill form (context/plans/040): every field the
     * headers of the bill prints show, what each one would print, and which are blank. The customer's print format
     * is named so the form can mark what that format prints.
     *
     * Query: `job_id`, and `bill_id` when editing, so what is typed on the bill and its customer are checked too.
     */
    public function jobHeader(IndexBillRequest $request): JsonResponse
    {

        if (! $request->filled('job_id')) {
            throw ValidationException::withMessages(['job_id' => 'Select a job.']);
        }

        $jobId = $request->integer('job_id');
        $bill = $this->requestedBill($request);
        $branchId = $this->workingBranch($bill);
        $billOfJob = $bill && (int) $bill->job_id === $jobId ? $bill : null;
        $job = ChevronJob::openToBranch($branchId)->find($jobId) ?? $billOfJob?->job;

        if (! $job) {
            return response()->json(['message' => 'The job was not found.'], 404);
        }

        $customer = $billOfJob?->customer ?? $this->resolveCustomer($job);
        $format = BillFormats::printedCode($customer?->bill_format);

        return response()->json([
            'job'    => ['id' => $job->id, 'job_no' => $job->job_no],
            'format' => ['code' => $format, 'name' => BillFormats::options()[$format]],
            'fields' => BillHeaderFields::check($job, $billOfJob, $customer),
            'billed' => $this->billedTypes($job),
        ]);
    }

    /**
     * The bill types the job already has, so the form can disable them. No link for a bill the active branch may not open.
     *
     * @return array<string, array{bill_no: string, url: ?string}>
     */
    private function billedTypes(ChevronJob $job): array
    {
        $branchId = (int) session('active_branch_id');

        return ChevronBill::where('job_id', $job->id)
            ->get(['id', 'branch_id', 'bill_type', 'bill_no'])
            ->keyBy('bill_type')
            ->map(fn (ChevronBill $bill) => [
                'bill_no' => (string) $bill->bill_no,
                'url'     => $bill->isOpenToBranch($branchId) ? route('chevron.cnf.bills.show', $bill->id) : null,
            ])
            ->all();
    }

    /**
     * One job expense with its lines. An approved expense shows approved amounts; any other shows what was claimed.
     *
     * The links open the expense and its posted voucher, view only for another branch.
     *
     * @return array{expense_no: string, date: ?string, employee: ?string, branch: string, is_other_branch: bool, status: string, is_approved: bool, url: ?string, voucher_no: ?string, voucher_url: ?string, total: float, items: list<array{head: string, expense_head_id: ?int, expense_category_id: ?int, expense_category: string, amount: float, receiptable: bool, note: ?string}>}
     */
    private function jobExpenseEntry(ChevronJobExpense $expense, bool $canOpen, int $branchId): array
    {
        $isApproved = $expense->status === ChevronJobExpense::STATUS_APPROVED;
        $isOtherBranch = (int) $expense->branch_id !== $branchId;
        $voucher = $expense->wipVoucher();
        $amountColumn = $isApproved ? 'approved_amount' : 'expense_amount';
        $items = $expense->items->map(fn (ChevronJobExpenseItem $item) => [
            'head'                => $item->expenseHead?->name ?? '—',
            'expense_head_id'     => $item->expenseHead?->id,
            'expense_category_id' => $item->expenseHead?->expense_category_id,
            'expense_category'    => $item->expenseHead?->expenseCategory?->name ?? 'Uncategorized',
            'amount'              => round((float) $item->{$amountColumn}, 2),
            'receiptable'         => $item->receiptable === 'Yes',
            'note'                => $item->note,
        ]);

        return [
            'expense_no'      => (string) $expense->expense_no,
            'date'            => $expense->date?->format('d M Y'),
            'employee'        => $expense->employee?->name,
            'branch'          => $expense->branch?->name ?? 'Branch '.$expense->branch_id,
            'is_other_branch' => $isOtherBranch,
            'status'          => (string) $expense->status,
            'is_approved'     => $isApproved,
            'url'             => $canOpen ? route('chevron.cnf.job-expenses.show', $expense->id) : null,
            'voucher_no'      => $voucher?->voucher_no,
            'voucher_url'     => $canOpen && $voucher ? route('chevron.cnf.job-expenses.voucher.view', $expense->id) : null,
            'total'           => round((float) $items->sum('amount'), 2),
            'items'           => $items->values()->all(),
        ];
    }

    /**
     * Merge job expense items into categories, then rows keyed by head and approval state.
     * Categories and rows keep first expense order, and every row keeps its expense numbers. A row can mix
     * receiptable and other lines, so the receiptable amount and notes are also given on their own. An expense
     * number carries its branch name only when it belongs to another branch.
     *
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return list<array{category: string, category_id: ?int, rows: list<array{head: string, expense_head_id: ?int, expense_category_id: ?int, is_approved: bool, status: string, amount: float, receiptable: bool, receiptable_amount: float, notes: list<string>, receiptable_notes: list<string>, expenses: list<array{expense_no: string, url: ?string, branch: ?string, voucher_no: ?string, voucher_url: ?string}>}>}>
     */
    private function groupJobExpensesByCategory(Collection $entries): array
    {
        $rows = $entries->flatMap(fn (array $entry) => collect($entry['items'])->map(fn (array $item) => [
            'category_key'        => $item['expense_category_id'] ? 'id:'.$item['expense_category_id'] : 'name:'.$item['expense_category'],
            'expense_category'    => (string) $item['expense_category'],
            'head'                => (string) $item['head'],
            'head_key'            => $item['expense_head_id'] ? 'id:'.$item['expense_head_id'] : 'name:'.$item['head'],
            'expense_head_id'     => $item['expense_head_id'] ? (int) $item['expense_head_id'] : null,
            'expense_category_id' => $item['expense_category_id'] ? (int) $item['expense_category_id'] : null,
            'is_approved'         => (bool) $entry['is_approved'],
            'status'              => (string) $entry['status'],
            'amount'              => (float) $item['amount'],
            'receiptable'         => (bool) $item['receiptable'],
            'note'                => $item['note'],
            'expense'             => [
                'expense_no'  => (string) $entry['expense_no'],
                'url'         => $entry['url'],
                'branch'      => $entry['is_other_branch'] ? $entry['branch'] : null,
                'voucher_no'  => $entry['voucher_no'],
                'voucher_url' => $entry['voucher_url'],
            ],
        ]));
        $distinctNotes = fn (Collection $lines): array => $lines->pluck('note')->filter(fn ($note) => filled($note))->unique()->values()->all();

        $headGroups = $rows->groupBy(fn (array $row) => json_encode([$row['category_key'], $row['head_key'], $row['is_approved']]))
            ->map(function (Collection $group) use ($distinctNotes) {
                $first = $group->first();
                $receiptableLines = $group->where('receiptable', true);

                return [
                    'category_key'        => $first['category_key'],
                    'expense_category'    => $first['expense_category'],
                    'head'                => $first['head'],
                    'expense_head_id'     => $group->pluck('expense_head_id')->filter()->first(),
                    'expense_category_id' => $group->pluck('expense_category_id')->filter()->first(),
                    'is_approved'         => $first['is_approved'],
                    'status'              => $group->pluck('status')->unique()->implode(' / '),
                    'amount'              => round((float) $group->sum('amount'), 2),
                    'receiptable'         => $receiptableLines->isNotEmpty(),
                    'receiptable_amount'  => round((float) $receiptableLines->sum('amount'), 2),
                    'notes'               => $distinctNotes($group),
                    'receiptable_notes'   => $distinctNotes($receiptableLines),
                    'expenses'            => $group->pluck('expense')->unique('expense_no')->values()->all(),
                ];
            })
            ->values();

        return $headGroups->groupBy('category_key')
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'category'    => (string) $first['expense_category'],
                    'category_id' => $first['expense_category_id'] ? (int) $first['expense_category_id'] : null,
                    'rows'        => $group->map(fn (array $row) => collect($row)->except([
                        'category_key', 'head_key', 'expense_category',
                    ])->all())->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The customer part of the bill number: the linked customer's prefix, else the initials of the job's party name.
     *
     * @param  array<string, mixed>  $data
     */
    private function billPrefix(array $data): string
    {
        $prefix = $data['customer_id'] ? ChevronCustomer::whereKey($data['customer_id'])->value('prefix') : null;

        return $prefix ?: CustomerCode::initials((string) ChevronJob::find($data['job_id'])?->party_name);
    }

    private function jobSeriesPrefix(mixed $jobId): string
    {
        return ChevronJob::find($jobId)?->billSeriesPrefix() ?? ChevronJobTypeSeries::DEFAULT_PREFIX;
    }

    /**
     * The branch whose series numbers the bill: the job's, which is not always the branch making the bill.
     *
     * @param  array<string, mixed>  $data
     */
    private function jobBranchId(array $data): int
    {
        return (int) (ChevronJob::whereKey($data['job_id'])->value('branch_id') ?: $data['branch_id']);
    }

    /**
     * The customer a job's bill belongs to: the job's linked customer, else the one customer carrying the party name.
     */
    private function resolveCustomer(?ChevronJob $job): ?ChevronCustomer
    {

        if (! $job) {
            return null;
        }

        if ($job->customer_id) {
            return ChevronCustomer::find($job->customer_id);
        }

        if (trim((string) $job->party_name) === '') {
            return null;
        }

        $matches = ChevronCustomer::where('name', $job->party_name)->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * The customer a saved bill stays with while its job is unchanged: the one already on the bill, which on an
     * imported bill is the customer it was billed to and not always the job's. Else the job's customer.
     */
    private function billCustomer(?ChevronJob $job, ?ChevronBill $bill): ?ChevronCustomer
    {

        if ($bill?->customer_id && $job && (int) $bill->job_id === (int) $job->id) {
            return ChevronCustomer::find($bill->customer_id) ?? $this->resolveCustomer($job);
        }

        return $this->resolveCustomer($job);
    }

    /**
     * Recorded advance this bill can draw on: the customer's balance in the bill's branch (the bill's own advance
     * counts as available again). Without a linked customer only advance already entered by hand on an old bill stays
     * valid, and that is the limit.
     */
    private function availableAdvance(?int $customerId, ?ChevronBill $bill): float
    {

        if ($customerId) {
            return max(ChevronMoneyReceipt::advanceBalance($this->workingBranch($bill), $customerId, null, $bill?->id), 0.0);
        }

        return $bill && ! $bill->customer_id ? (float) $bill->advance_amount : 0.0;
    }

    /**
     * Refuses a job of another branch unless the bill's branch is the main branch. An edit that keeps its job is
     * always allowed.
     */
    private function ensureJobIsOpen(?ChevronJob $job, ?ChevronBill $bill): void
    {

        if (! $job || ($bill && (int) $bill->job_id === (int) $job->id)) {
            return;
        }

        if (! $job->isOpenToBranch($this->workingBranch($bill))) {
            throw ValidationException::withMessages(['job_id' => 'This job belongs to another branch. Only the main branch can bill it.']);
        }

    }

    /**
     * Checks the job against the bill's branch and the advance on the bill, and links the bill to its customer. Locks
     * the customer rows first, the same order money receipts use.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function reserveAdvance(array $data, Request $request, ?ChevronBill $bill = null): array
    {
        $job = $request->filled('job_id') ? ChevronJob::find($request->integer('job_id')) : null;
        $this->ensureJobIsOpen($job, $bill);

        $customer = $this->billCustomer($job, $bill);

        $this->lockCustomers([$bill?->customer_id, $customer?->id]);

        $advance = (float) $data['advance_amount'];

        // No upper limit: an advance above the net payable leaves the due below zero (context/plans/135).
        if ($advance < 0) {
            throw ValidationException::withMessages(['advance_amount' => 'Advance amount cannot be negative.']);
        }

        // A linked customer may use more than is recorded: the bank advance is entered later, and the balance stays

        // below zero until then (context/plans/135). Without a customer no later receipt could be matched.
        if (! $customer && round($advance - $this->availableAdvance(null, $bill), 2) > 0) {
            throw ValidationException::withMessages([
                'advance_amount' => 'Advance can only be applied from a customer\'s advance balance, and this job has no linked customer.',
            ]);
        }

        return $data + ['customer_id' => $customer?->id];
    }

    /**
     * The due amount in words. The words drop the sign, so a due below zero is marked.
     */
    private function dueInWords(ChevronBill $bill): string
    {
        $due = (float) $bill->due_amount;
        $words = NumberHelper::amountInWords($due);

        return $due < 0 ? str_replace('BDT ', 'BDT MINUS ', $words) : $words;
    }

    /**
     * @param  array<int, int|string|null>  $customerIds
     */
    private function lockCustomers(array $customerIds): void
    {
        $ids = collect($customerIds)->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values();

        if ($ids->isNotEmpty()) {
            ChevronCustomer::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        }

    }

    /**
     * @param  array<int, int|string|null>  $customerIds
     */
    private function refreshAdvanceBalances(array $customerIds): void
    {
        collect($customerIds)->filter()->map(fn ($id) => (int) $id)->unique()
            ->each(fn (int $id) => ChevronCustomer::refreshAdvanceBalance($id));
    }

    /**
     * The saved bill with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(ChevronBill $bill): array
    {
        $bill = $bill->fresh(['items.expenseHead', 'items.expenseCategory']);

        // The job number, party and bank account's label are not columns of the bill: the log still shows what they were.
        $party = array_filter(['job_no' => $bill->job_no, 'party_name' => $bill->party_name, 'party_address' => $bill->party_address, 'bank_account' => $bill->bankFund?->optionLabel()], 'filled');

        return $this->activityLogService->values($bill) + $party + [
            'rows' => $bill->items
                ->map(fn ($item) => ($item->expenseHead?->name ?? $item->expenseCategory?->name ?? $item->note ?? 'Row').': '.number_format((float) $item->amount, 2).($item->apply_vat ? ' (VAT)' : '').($item->receiptable === BillReceiptable::YES ? ' (Receiptable)' : ''))
                ->implode('; '),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(ChevronBill $document, BillActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_BILL,
            description: $event->value.': '.$document->bill_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }

    private function guardBranch(ChevronBill $bill): void
    {
        abort_unless($bill->belongsToBranch((int) session('active_branch_id')), 404);
    }

    private function guardEdit(ChevronBill $bill): void
    {
        abort_unless($bill->isOpenToBranch((int) session('active_branch_id')), 404);
    }

    /**
     * The branch a bill is worked on in: its own, also when the main branch edits it, else the active branch. Jobs,
     * advance and the saved branch all follow it.
     */
    private function workingBranch(?ChevronBill $bill): int
    {
        return (int) ($bill?->branch_id ?? session('active_branch_id'));
    }

    /**
     * The saved bill the form is editing (`bill_id`), when the active branch may open it.
     */
    private function requestedBill(Request $request): ?ChevronBill
    {
        $bill = $request->filled('bill_id') ? ChevronBill::find($request->integer('bill_id')) : null;

        return $bill?->isOpenToBranch((int) session('active_branch_id')) ? $bill : null;
    }

    /**
     * The amount of one charge row, as it is saved.
     *
     * @param  array<string, mixed>  $row
     */
    private function rowAmount(array $row): float
    {
        return round((float) ($row['amount'] ?? 0), 2);
    }

    /**
     * Whether VAT applies to a charge row. A minus row, such as Less E-Payment or another deduction, never has VAT.
     *
     * @param  array<string, mixed>  $row
     */
    private function rowHasVat(array $row): bool
    {
        return filter_var($row['apply_vat'] ?? false, FILTER_VALIDATE_BOOLEAN) && $this->rowAmount($row) >= 0;
    }

    /**
     * The rows and Income Tax C&F the bill is saved with (see LessEPayment).
     *
     * @return array{rows: array<int, array<string, mixed>>, incomeTax: float, customer: ?ChevronCustomer, job: ?ChevronJob}
     */
    private function billEntry(Request $request, ?ChevronBill $bill = null): array
    {
        $job = $request->filled('job_id') ? ChevronJob::find($request->integer('job_id')) : null;

        $customer = $this->billCustomer($job, $bill);

        return $this->lessEPayment->fold(
            (array) $request->input('rows', []),
            (float) $request->income_tax_cnf_com,
            $customer,
            $bill,
        ) + ['customer' => $customer, 'job' => $job];
    }

    /**
     * The bill types this bill is rounded for (context/plans/134): the customer's setting. A bill with money receipts
     * keeps what it was saved with, whatever its type, so what is due stays in step with what is collected.
     *
     * @return list<string>
     */
    private function roundedBillTypes(?ChevronCustomer $customer, ?ChevronBill $bill): array
    {
        $types = $customer?->round_bill_types ?? [];
        $keepsPaisa = $bill?->round_off === null;

        // Nothing to keep: a new bill, or a bill in paisa of a customer without the setting
        if (! $bill || ($keepsPaisa && $types === []) || ! $bill->allocations()->exists()) {
            return $types;
        }

        return $keepsPaisa ? [] : ChevronBill::billTypes();
    }

    /**
     * The columns the bill is saved with. It keeps no value of its job (context/plans/131): the commission is worked out
     * from what the job has now.
     *
     * @param  array{rows: array<int, array<string, mixed>>, incomeTax: float, customer: ?ChevronCustomer, job: ?ChevronJob}  $entry
     * @return array<string, mixed>
     */
    private function prepareData(Request $request, array $entry, int $branchId, bool $rounds, ?ChevronBill $bill = null): array
    {
        ['rows' => $rows, 'incomeTax' => $incomeTax] = $entry;
        $job = $entry['job'] ? BillHeaderFields::jobWithParentValues($entry['job']) : null;

        // With rows, worked out from them as they are saved: the browser's sub total is not trusted. A bill without
        // rows is saved by the typed sub total.
        $subTotal = $rows === []
        ? round((float) $request->input('sub_total'), 2)
        : round((float) collect($rows)->sum(fn (array $row) => $this->rowAmount($row)), 2);
        $commRate = (float) $request->commission_rate;
        $commOn = $request->commission_on ?? 'ASSESSABLE';

        if (in_array($commOn, ChevronBill::typedAmountCommissionModes(), true)) {
            $commAmt = round((float) $request->commission_amount, 2);
        } else {
            $base = (float) ($commOn === 'INVOICE VALUE' ? $job?->invoice_value_2 : $job?->assessable_value);
            $commAmt = round($base * $commRate / 100, 2);
        }

        // VAT of the ticked rows (context/plans/079). The Less E-Payment row is a deduction, so it never has VAT.
        $vatRate = (float) $request->vat_rate;
        $vatBase = collect($rows)->filter(fn (array $row) => $this->rowHasVat($row))->sum(fn (array $row) => $this->rowAmount($row));
        $vatAmount = ChevronBill::vatOn($vatRate, $vatBase);

        $totalPayable = round($subTotal + $commAmt + $vatAmount, 2);
        $lessDuty = (float) $request->less_customs_duty_tax;
        $netPayable = round($totalPayable - $lessDuty - $incomeTax, 2);
        // Only the net payable is rounded: rows, commission, VAT and total payable keep their paisa.
        $roundOff = $rounds ? ChevronBill::roundOffOf($netPayable) : null;
        $netPayable = round($netPayable + (float) $roundOff, 2);
        // The column is written only when there is something to record, or to clear.
        $roundOffData = $rounds || $bill?->round_off !== null ? ['round_off' => $roundOff] : [];
        // The same for the bank account the bill prints (context/plans/142).
        $bankData = $request->filled('bank_fund_id') || $bill?->bank_fund_id ? ['bank_fund_id' => $request->bank_fund_id ?: null] : [];
        $advance = (float) $request->advance_amount;
        $dueAmount = round($netPayable - $advance, 2);

        return [
            'bill_type'             => $request->bill_type,
            'bill_date'             => $request->bill_date,
            'job_id'                => $request->job_id ?: null,
            'quantity_remark'       => $request->quantity_remark,
            'opc_iv_bc_ic'          => $request->opc_iv_bc_ic,
            'hs_code'               => $request->hs_code,
            'remarks'               => $request->remarks,
            'sub_total'             => $subTotal,
            'billing_case'          => filled($request->billing_case) ? trim((string) $request->billing_case) : null,
            'commission_on'         => $commOn,
            'commission_rate'       => $commRate ?: null,
            'commission_amount'     => $commAmt,
            'vat_rate'              => $request->filled('vat_rate') ? $vatRate : null,
            'vat_amount'            => $vatAmount,
            'total_payable'         => $totalPayable,
            'less_customs_duty_tax' => $lessDuty,
            'income_tax_cnf_com'    => $incomeTax,
            'net_payable'           => $netPayable,
            'advance_amount'        => $advance,
            'due_amount'            => $dueAmount,
            'status'                => 'Active',
            'branch_id'             => $branchId,
        ] + $roundOffData + $bankData;
    }

    private function saveItems(ChevronBill $bill, array $rows): void
    {

        foreach ($rows as $row) {
            $bill->items()->create([
                'expense_category_id' => ($row['expense_category_id'] ?? null) ?: null,
                'expense_head_id'     => ($row['expense_head_id'] ?? null) ?: null,
                'note'                => $row['note'] ?? null,
                'amount'              => $this->rowAmount($row),
                'apply_vat'           => $this->rowHasVat($row),
                // The Less E-Payment row is not sent by the form, so it is saved empty
                'receiptable'         => ($row['receiptable'] ?? null) ?: null,
            ]);
        }

    }

    /**
     * Totals of every bill the list filters match, not only the page on screen.
     *
     * @return array{net_payable: string, advance_amount: string, received_amount: string, settled_amount: string, due_amount: string}
     */
    private function listTotals(Builder $filtered): array
    {
        $columns = ['net_payable', 'advance_amount', 'due_amount', 'received_amount', 'received_ait', 'received_vat', 'settled_amount'];
        $sumSql = [
            ...array_map(fn (string $column) => "SUM({$column}) as {$column}", $columns),
            'SUM('.ChevronBill::COVERED_SQL.') as covered',
        ];

        // The filtered query still has the list's order and page offset.
        $row = (clone $filtered)->toBase()->reorder()->offset(0)
            ->selectRaw(implode(', ', $sumSql))
            ->first();

        $sums = array_map(fn ($sum) => (float) $sum, (array) $row);

        return [
            'net_payable'     => number_format($sums['net_payable'], 2),
            'advance_amount'  => number_format($sums['advance_amount'], 2),
            // Money with its AIT and VAT lines, as a row's cell shows it.
            'received_amount' => CollectionCell::received(new ChevronBill(Arr::only($sums, ['received_amount', 'received_ait', 'received_vat'])), false),
            'settled_amount'  => number_format($sums['settled_amount'], 2),
            'due_amount'      => number_format(round($sums['due_amount'] - $sums['covered'], 2), 2),
        ];
    }

    /**
     * The list's Voucher column: the posted voucher number, "Not posted" when it can be posted, a dash otherwise.
     */
    private function voucherCell(ChevronBill $bill): string
    {
        $voucher = $bill->postedVoucher;

        if (! $voucher) {
            return $bill->canBePosted()
            ? '<span class="badge bg-light text-dark border">Not posted</span>'
            : '<span class="text-muted">—</span>';
        }

        $number = e($voucher->voucher_no);
        $url = e(route('chevron.cnf.bills.voucher.view', $bill->id));

        return '<button type="button" class="btn btn-link btn-sm p-0 btn-view-voucher" data-url="'.$url.'" title="View voucher" aria-label="View voucher '.$number.'"><span class="badge bg-success"><i class="fa fa-check me-1" aria-hidden="true"></i>'.$number.'</span></button>';
    }

    /**
     * The list's Party Name filter: the customer's name, or the job's party name on a bill with no customer. Stored
     * names can hold runs of spaces, which the screen shows as one, so the typed words are matched in order.
     */
    private function filterByPartyName(Builder $query, string $keyword): void
    {
        $like = '%'.Str::of($keyword)->squish()->replace(' ', '%').'%';

        $query->whereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like))
            ->orWhere(fn (Builder $noCustomer) => $noCustomer->whereNull('customer_id')
                ->whereHas('job', fn (Builder $job) => $job->where('party_name', 'like', $like)));
    }

    /**
     * The list's Party Name sort, by the same name the column shows.
     */
    private function orderByPartyName(Builder $query, string $direction): void
    {
        $query->orderByRaw('COALESCE(
            (SELECT name FROM chevron_customers WHERE chevron_customers.id = chevron_bills.customer_id),
            (SELECT party_name FROM chevron_jobs WHERE chevron_jobs.id = chevron_bills.job_id)
        ) '.($direction === 'asc' ? 'asc' : 'desc'));
    }

    /**
     * The list's filter on a value of the job, as the column shows it: the job's own, else on a partial job the main
     * job's (context/plans/131).
     */
    private function filterByJobValue(Builder $query, string $column, string $keyword): void
    {
        $like = "%{$keyword}%";

        $query->whereHas('job', fn (Builder $job) => $job
            ->where($column, 'like', $like)
            ->orWhere(fn (Builder $partial) => $partial
                ->where(fn (Builder $own) => $own->whereNull($column)->orWhere($column, ''))
                ->whereHas('parent', fn (Builder $parent) => $parent->where($column, 'like', $like))));
    }

    /**
     * The list's sort on a value of the job, by the same value the column shows.
     */
    private function orderByJobValue(Builder $query, string $column, string $direction): void
    {
        $query->orderByRaw("(
            SELECT COALESCE(NULLIF(own_job.{$column}, ''), main_job.{$column})
            FROM chevron_jobs own_job
            LEFT JOIN chevron_jobs main_job ON main_job.id = own_job.parent_job_id
            WHERE own_job.id = chevron_bills.job_id
        ) ".($direction === 'asc' ? 'asc' : 'desc'));
    }

    /**
     * The list's Voucher filter. Any other keyword (the table's global search) matches nothing here.
     */
    private function filterByVoucher(Builder $query, string $keyword): void
    {
        match ($keyword) {
            'posted'   => $query->whereHas('postedVoucher'),
            'unposted' => $query->whereDoesntHave('postedVoucher')
                ->where('total_payable', '>', 0)
                ->where(fn (Builder $type) => $type->whereNull('bill_type')->orWhere('bill_type', '!=', ChevronBill::TYPE_ADVANCE)),
            default    => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * The list's Payment Status column. Only money receipts count, not the bill's advance (context/plans/138).
     * A settled bill is Paid. A dash when nothing is due and nothing was collected.
     */
    private function paymentStatusBadge(ChevronBill $bill): string
    {
        $collected = $bill->coveredAmount() > 0;

        [$label, $class] = match (true) {
            $bill->balance > 0               => $collected ? ['Partial', 'bg-warning text-dark'] : ['Not Collected', 'bg-danger'],
            (float) $bill->excess_amount > 0 => ['Excess '.number_format((float) $bill->excess_amount, 2), 'bg-primary'],
            $collected                       => ['Paid', 'bg-success'],
            default                          => [null, null],
        };

        return $label === null ? '<span class="text-muted">—</span>' : '<span class="badge '.$class.'">'.$label.'</span>';
    }

    private function actionButtons(ChevronBill $bill, User $user): string
    {
        $number = e($bill->bill_no);
        $html = '<a href="'.route('chevron.cnf.bills.show', $bill->id).'" class="btn btn-sm btn-outline-info py-0 px-1" title="View" aria-label="View bill '.$number.'"><i class="fa fa-eye" aria-hidden="true"></i></a> ';

        if ($user->hasPermission('cnf.bill.print')) {
            $html .= '<a href="'.route('chevron.cnf.bills.print', $bill->id).'" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-1" title="Print" aria-label="Print bill '.$number.'"><i class="fa fa-print" aria-hidden="true"></i></a> ';
        }

        $activeBranchId = (int) session('active_branch_id');

        if (! $bill->isOpenToBranch($activeBranchId)) {
            return $html;
        }

        // On another branch's bill the main branch edits only: posting and delete stay with that branch.
        $isOwnBranch = $bill->belongsToBranch($activeBranchId);

        if ($isOwnBranch && $bill->canBePosted() && $user->hasPermission('cnf.bill.post-voucher')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-success py-0 px-1 btn-post-voucher" data-url="'.route('chevron.cnf.bills.voucher.preview', $bill->id).'" title="Post voucher" aria-label="Post voucher for bill '.$number.'"><i class="fa fa-book" aria-hidden="true"></i></button> ';
        }

        $lockReason = $bill->lockReason();

        if ($lockReason !== null) {
            return $html.'<span class="text-muted ms-1" title="'.e($lockReason).'"><i class="fa fa-lock" aria-hidden="true"></i><span class="visually-hidden">Locked: '.e($lockReason).'</span></span>';
        }

        if ($user->hasPermission('cnf.bill.edit')) {
            $html .= '<a href="'.route('chevron.cnf.bills.edit', $bill->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit" aria-label="Edit bill '.$number.'"><i class="fa fa-edit" aria-hidden="true"></i></a> ';
        }

        if ($isOwnBranch && $user->hasPermission('cnf.bill.delete')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('chevron.cnf.bills.destroy', $bill->id).'" data-name="'.$number.'" title="Delete" aria-label="Delete bill '.$number.'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
        }

        return $html;
    }
}
