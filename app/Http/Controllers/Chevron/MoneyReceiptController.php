<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\MoneyReceiptActivityEnum;
use App\Helpers\NumberHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\MoneyReceipt\CreateMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\DestroyMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\EditMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\IndexMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\PrintMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\ShowMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\StoreMoneyReceiptRequest;
use App\Http\Requests\Chevron\MoneyReceipt\UpdateMoneyReceiptRequest;
use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Company;
use App\Services\ActivityLogService;
use App\Services\MoneyReceipt\CollectionSplit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class MoneyReceiptController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexMoneyReceiptRequest $request)
    {
        $activeBranchId = (int) session('active_branch_id');
        $isMainBranch = ChevronBranch::isMain($activeBranchId);

        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            $receiptType = $request->input('receipt_type');
            // The main branch sees every branch's receipts and may pick one (no or an empty branch_id means all).
            // Any other branch lists its own, whatever it sends.
            $branchId = $isMainBranch ? $request->integer('branch_id') : $activeBranchId;

            $query = ChevronMoneyReceipt::with([
                'allocations.bill:id,bill_no',
                'allocations.job:id,job_no',
                'postedVoucher:id,source_id,voucher_no',
                'branch:id,name',
            ])
                ->when(! $isMainBranch || $branchId, fn ($q) => $q->where('branch_id', $branchId))
                // Anything but a receipt type, such as "All Types", lists every receipt.
                ->when(in_array($receiptType, ChevronMoneyReceipt::receiptTypes(), true), fn ($q) => $q->where('receipt_type', $receiptType))
                ->when($fromDate, fn ($q) => $q->whereDate('receipt_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('receipt_date', '<=', $toDate))
                ->orderByDesc('id');

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('receipt_date', fn ($r) => $r->receipt_date?->format('d-M-Y'))
                ->editColumn('total_amount', fn ($r) => number_format($r->total_amount, 2))
                ->editColumn('payable_amount', fn ($r) => number_format($r->payable_amount, 2))
                ->addColumn('type_badge', fn ($r) => match ($r->receipt_type) {
                    ChevronMoneyReceipt::TYPE_ADVANCE => '<span class="badge bg-info text-dark">Advance</span>',
                    ChevronMoneyReceipt::TYPE_BILL    => '<span class="badge bg-success">Bill</span>',
                    default                           => '<span class="badge bg-secondary">Legacy</span>',
                })
                ->addColumn('reference', fn ($r) => e($this->referenceLabel($r)))
                ->filterColumn('reference', function ($query, $keyword) {
                    $query->whereHas('allocations', function ($allocation) use ($keyword) {
                        $allocation->where(function ($match) use ($keyword) {
                            $match->whereHas('bill', fn ($bill) => $bill->where('bill_no', 'like', "%{$keyword}%"))
                                ->orWhereHas('job', fn ($job) => $job->where('job_no', 'like', "%{$keyword}%"));
                        });
                    });
                })
                ->addColumn('status_badge', function ($r) {
                    return match ($r->status) {
                        'Approved'  => '<span class="badge bg-success">Approved</span>',
                        'Submitted' => '<span class="badge bg-warning text-dark">Submitted</span>',
                        default     => '<span class="badge bg-primary">Active</span>',
                    };
                })
                ->addColumn('action', function ($r) use ($request, $activeBranchId) {
                    $html = '<a href="'.route('chevron.cnf.money-receipts.show', $r->id).'" class="btn btn-sm btn-outline-info py-0 px-1" title="View" aria-label="View receipt '.e($r->receipt_no).'"><i class="fa fa-eye"></i></a> '
                        .'<a href="'.route('chevron.cnf.money-receipts.print', $r->id).'" target="_blank" class="btn btn-sm btn-outline-dark py-0 px-1" title="Print" aria-label="Print receipt '.e($r->receipt_no).'"><i class="fa fa-print"></i></a> ';

                    // Another branch's receipt, seen by the main branch, is read only.
                    if (! $r->belongsToBranch($activeBranchId)) {
                        return $html;
                    }

                    if ($this->canBePosted($r) && $request->user()->hasPermission('cnf.money-receipt.post-voucher')) {
                        $html .= '<button type="button" class="btn btn-sm btn-outline-success py-0 px-1 btn-post-voucher" data-url="'.route('chevron.cnf.money-receipts.voucher.preview', $r->id).'" title="Post voucher" aria-label="Post voucher for receipt '.e($r->receipt_no).'"><i class="fa fa-book"></i></button> ';
                    }

                    $lockReason = $r->lockReason();
                    if ($lockReason !== null) {
                        return $html.'<span class="text-muted ms-1" title="'.e($lockReason).'"><i class="fa fa-lock" aria-hidden="true"></i><span class="visually-hidden">Locked: '.e($lockReason).'</span></span>';
                    }

                    if ($request->user()->hasPermission('cnf.money-receipt.edit')) {
                        $html .= '<a href="'.route('chevron.cnf.money-receipts.edit', $r->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit" aria-label="Edit receipt '.e($r->receipt_no).'"><i class="fa fa-edit"></i></a> ';
                    }
                    if ($request->user()->hasPermission('cnf.money-receipt.delete')) {
                        $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('chevron.cnf.money-receipts.destroy', $r->id).'" data-name="'.e($r->receipt_no).'" title="Delete" aria-label="Delete receipt '.e($r->receipt_no).'"><i class="fa fa-trash"></i></button>';
                    }

                    return $html;
                })
                ->addColumn('voucher', fn ($r) => $this->voucherCell($r))
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '—')
                ->removeColumn('branch')
                ->rawColumns(['type_badge', 'status_badge', 'voucher', 'action'])
                ->make(true);
        }

        return view('chevron.cnf.money-receipts.index', [
            'branches' => $isMainBranch ? ChevronBranch::orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    public function create(CreateMoneyReceiptRequest $request)
    {
        return view('chevron.cnf.money-receipts.create', array_merge($this->formData(), [
            'existingItems' => old('items', []),
        ]));
    }

    public function store(StoreMoneyReceiptRequest $request)
    {
        $this->persist($request);

        return redirect()->route('chevron.cnf.money-receipts.index')
            ->with('success', 'Money receipt created successfully.');
    }

    public function edit(EditMoneyReceiptRequest $request, ChevronMoneyReceipt $moneyReceipt)
    {
        $this->guardEditable($moneyReceipt);

        $moneyReceipt->load(['items', 'allocations.job:id,job_no,party_name']);

        $existingItems = $moneyReceipt->items->map(fn ($i) => [
            'payment_type'       => $i->payment_type,
            'fund_id'            => $i->fund_id,
            'account_no'         => $i->account_no,
            'cheque_card_holder' => $i->cheque_card_holder,
            'cheque_card_no'     => $i->cheque_card_no,
            'amount'             => $i->amount,
            'cheque_date'        => $i->cheque_date?->format('Y-m-d'),
        ])->values()->toArray();

        $existingAllocations = $moneyReceipt->allocations
            ->whereNotNull('bill_id')
            ->map(fn ($a) => [
                'bill_id' => $a->bill_id,
                'amount'  => (float) $a->amount,
                'ait'     => (float) $a->ait_amount,
                'vat'     => (float) $a->vat_amount,
                'settle'  => (bool) $a->is_settled,
            ])
            ->values()
            ->all();

        $existingJobAllocations = $moneyReceipt->allocations
            ->whereNull('bill_id')
            ->whereNotNull('job_id')
            ->map(fn ($a) => ['job_id' => $a->job_id, 'job_no' => $a->job?->job_no, 'amount' => (float) $a->amount])
            ->values()
            ->all();

        return view('chevron.cnf.money-receipts.create', array_merge(
            $this->formData(),
            [
                'receipt'                => $moneyReceipt,
                'existingItems'          => old('items', $existingItems),
                'existingAllocations'    => old('allocations') ? array_values(old('allocations')) : $existingAllocations,
                'existingJobAllocations' => old('job_allocations') ? $this->withJobNumbers(old('job_allocations')) : $existingJobAllocations,
            ]
        ));
    }

    public function update(UpdateMoneyReceiptRequest $request, ChevronMoneyReceipt $moneyReceipt)
    {
        $this->persist($request, $moneyReceipt);

        return redirect()->route('chevron.cnf.money-receipts.index')
            ->with('success', 'Money receipt updated successfully.');
    }

    public function destroy(DestroyMoneyReceiptRequest $request, ChevronMoneyReceipt $moneyReceipt): JsonResponse
    {
        $this->guardBranch($moneyReceipt);

        try {
            DB::transaction(function () use ($moneyReceipt) {
                // Locking reads come first, so the plain reads below see all that was committed before the locks
                // were granted. Voucher posting takes the same receipt row lock.
                $moneyReceipt = ChevronMoneyReceipt::lockForUpdate()->findOrFail($moneyReceipt->id);

                if ($moneyReceipt->party_id) {
                    ChevronCustomer::whereKey($moneyReceipt->party_id)->lockForUpdate()->first();
                }

                $lockReason = $moneyReceipt->lockReason();
                if ($lockReason !== null) {
                    throw ValidationException::withMessages(['receipt' => $lockReason]);
                }

                $billIds = $moneyReceipt->allocations()->whereNotNull('bill_id')->pluck('bill_id')->unique()->sort()->values();
                $bills = ChevronBill::whereIn('id', $billIds)->orderBy('id')->lockForUpdate()->get();

                $unusedBefore = $moneyReceipt->party_id
                    ? ChevronMoneyReceipt::advanceUnusedOnBills((int) session('active_branch_id'), (int) $moneyReceipt->party_id)
                    : 0.0;

                $this->logActivity($moneyReceipt, MoneyReceiptActivityEnum::DELETE, ['old' => $this->activitySnapshot($moneyReceipt)]);

                $moneyReceipt->allocations()->delete();
                $moneyReceipt->delete();

                $bills->each->syncReceivedAmount();

                if ($moneyReceipt->party_id) {
                    $unused = ChevronMoneyReceipt::advanceUnusedOnBills((int) session('active_branch_id'), (int) $moneyReceipt->party_id);

                    // Bills may already be below zero (context/plans/135): only a delete that takes them further down
                    // is refused. Refunds have no limit, so they do not count (context/plans/137).
                    if ($unused < -0.004 && $unused < $unusedBefore - 0.004) {
                        throw ValidationException::withMessages([
                            'receipt' => 'Part of this advance is already adjusted against bills, so the receipt cannot be deleted.',
                        ]);
                    }

                    ChevronCustomer::refreshAdvanceBalance((int) $moneyReceipt->party_id);
                }
            });
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        return response()->json(['message' => 'Money receipt deleted.']);
    }

    public function show(ShowMoneyReceiptRequest $request, ChevronMoneyReceipt $moneyReceipt)
    {
        $moneyReceipt = $this->loadForDisplay($moneyReceipt);
        $user = $request->user();
        $voucher = $moneyReceipt->postedVoucher;
        $isOwnBranch = $moneyReceipt->belongsToBranch((int) session('active_branch_id'));

        return view('chevron.cnf.money-receipts.show', [
            'moneyReceipt'   => $moneyReceipt,
            'amountInWords'  => NumberHelper::amountInWords((float) $moneyReceipt->total_amount),
            'isOwnBranch'    => $isOwnBranch,
            'canEdit'        => $isOwnBranch && $moneyReceipt->isEditable() && (bool) $user?->hasPermission('cnf.money-receipt.edit'),
            'voucher'        => $voucher?->load(['lines.account', 'creator']),
            'canPostVoucher' => $isOwnBranch && $this->canBePosted($moneyReceipt) && (bool) $user?->hasPermission('cnf.money-receipt.post-voucher'),
            'canViewVoucher' => (bool) $user?->hasPermission('admin.accounting.voucher.view'),
        ]);
    }

    public function printView(PrintMoneyReceiptRequest $request, ChevronMoneyReceipt $moneyReceipt)
    {
        $moneyReceipt = $this->loadForDisplay($moneyReceipt);

        return view('chevron.cnf.money-receipts.print', [
            'moneyReceipt'  => $moneyReceipt,
            'amountInWords' => NumberHelper::amountInWords((float) $moneyReceipt->total_amount),
            'company'       => Company::where('slug', 'chevron-lines')->first(),
        ]);
    }

    public function searchParties(IndexMoneyReceiptRequest $request)
    {
        $term = $request->q ?? '';
        $results = ChevronCustomer::where('name', 'like', "%{$term}%")
            ->limit(20)
            ->get(['id', 'name'])
            ->map(fn ($c) => ['id' => $c->id, 'text' => $c->name]);

        return response()->json(['results' => $results]);
    }

    /**
     * Outstanding bills of a party. When editing, `receipt_id` adds that receipt's own
     * allocation back so its earlier payment does not reduce what it may collect.
     * `received_amount` is what other receipts have covered: money, AIT, VAT and settled amounts.
     */
    public function partyBills(IndexMoneyReceiptRequest $request): JsonResponse
    {
        $own = collect();

        if ($request->filled('receipt_id')) {
            $receipt = ChevronMoneyReceipt::where('branch_id', session('active_branch_id'))->find($request->integer('receipt_id'));
            $own = $receipt
                ? $receipt->allocations()->whereNotNull('bill_id')->get()->mapWithKeys(fn ($a) => [
                    $a->bill_id => (float) $a->amount + (float) $a->ait_amount + (float) $a->vat_amount
                        + (float) $a->settled_amount - (float) $a->excess_amount,
                ])
                : collect();
        }

        $activeBranchId = (int) session('active_branch_id');

        $bills = $this->partyBillsQuery($request->integer('party_id') ?: null, (string) $request->party_name)
            ->with(['job:id,job_no', 'branch:id,name'])
            ->orderBy('bill_date')
            ->orderBy('id')
            ->get()
            ->map(function (ChevronBill $bill) use ($own, $activeBranchId) {
                $ownAmount = (float) ($own[$bill->id] ?? 0);

                return [
                    'id'              => $bill->id,
                    'bill_no'         => $bill->bill_no,
                    // Named only on another branch's bill, which only the main branch is offered.
                    'branch'          => $bill->belongsToBranch($activeBranchId) ? null : $bill->branch?->name,
                    'bill_date'       => $bill->bill_date?->format('d-M-Y'),
                    'job_no'          => $bill->job_no,
                    'due_amount'      => (float) $bill->due_amount,
                    'received_amount' => round($bill->coveredAmount() - $ownAmount, 2),
                    'balance'         => round($bill->balance + $ownAmount, 2),
                ];
            })
            ->filter(fn ($row) => $row['balance'] > 0)
            ->values();

        return response()->json(['bills' => $bills]);
    }

    /**
     * Advance balance of a customer in the active branch. When editing, `receipt_id` leaves that receipt
     * out, so the amount it already adjusted counts as available again, and `balance` is never less than that.
     */
    public function partyAdvance(IndexMoneyReceiptRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id');

        if (! $partyId) {
            return response()->json(['received' => 0, 'adjusted' => 0, 'refunded' => 0, 'balance' => 0, 'statement_url' => null]);
        }

        $branchId = (int) session('active_branch_id');
        $except = $request->integer('receipt_id') ?: null;
        $held = $except ? (ChevronMoneyReceipt::where('branch_id', $branchId)->find($except)?->advanceHeld($partyId) ?? 0.0) : 0.0;
        $balance = ChevronMoneyReceipt::advanceBalance($branchId, $partyId, $except);

        return response()->json([
            'received'      => ChevronMoneyReceipt::advanceReceived($branchId, $partyId, $except),
            'adjusted'      => ChevronMoneyReceipt::advanceAdjusted($branchId, $partyId, $except),
            'refunded'      => ChevronMoneyReceipt::advanceRefunded($branchId, $partyId),
            'balance'       => $held > 0 ? max($balance, $held) : $balance,
            'statement_url' => route('chevron.cnf.advance-balances.show', $partyId),
        ]);
    }

    public function partyJobs(IndexMoneyReceiptRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id') ?: null;
        $partyName = (string) $request->party_name;
        $term = trim((string) $request->q);
        $page = max(1, $request->integer('page', 1));
        $perPage = 30;

        $activeBranchId = (int) session('active_branch_id');

        $jobs = $this->partyJobsQuery($partyId, $partyName)
            ->with('branch:id,name')
            ->when($term !== '', fn (Builder $q) => $q->where('job_no', 'like', "%{$term}%"))
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get(['id', 'job_no', 'branch_id']);

        return response()->json([
            'results' => $jobs->take($perPage)->map(fn (ChevronJob $j) => [
                'id'   => $j->id,
                'text' => $j->belongsToBranch($activeBranchId) ? $j->job_no : $j->job_no.' — '.$j->branch?->name,
            ])->values(),
            'pagination' => ['more' => $jobs->count() > $perPage],
        ]);
    }

    /**
     * Create or update a receipt together with its payment rows and allocations. A bill row may collect part of
     * the balance, settle it, or take more than it; what is above the balance becomes the customer's advance.
     */
    private function persist(StoreMoneyReceiptRequest $request, ?ChevronMoneyReceipt $receipt = null): ChevronMoneyReceipt
    {
        return DB::transaction(function () use ($request, $receipt) {
            $type = $request->receipt_type;
            $partyId = $request->party_id ? (int) $request->party_id : null;
            $items = collect($request->items ?? []);
            $totalAmount = round((float) $items->sum('amount'), 2);
            $allocations = collect($request->allocations ?? []);

            $branchId = (int) session('active_branch_id');
            $adjustmentTotal = round((float) $items
                ->filter(fn ($item) => ($item['payment_type'] ?? '') === ChevronMoneyReceipt::ADVANCE_ADJUSTMENT)
                ->sum('amount'), 2);

            if ($receipt) {
                $receipt = ChevronMoneyReceipt::lockForUpdate()->findOrFail($receipt->id);
            }

            // Customer rows are the lock that serialises every change to a customer's advance balance.
            $partyIds = collect([$receipt?->party_id, $partyId])->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values();
            ChevronCustomer::whereIn('id', $partyIds)->orderBy('id')->lockForUpdate()->get();

            // Plain reads start only after both locks, so they see all that was committed before them.
            $previousBillIds = [];
            $before = null;
            if ($receipt) {
                $this->guardEditable($receipt);
                $before = $this->activitySnapshot($receipt);
                $previousBillIds = $receipt->allocations()->whereNotNull('bill_id')->pluck('bill_id')->all();
            }

            $unusedBefore = $partyIds->mapWithKeys(fn (int $id) => [$id => ChevronMoneyReceipt::advanceUnusedOnBills($branchId, $id)]);

            if ($adjustmentTotal > 0) {
                if ($type !== ChevronMoneyReceipt::TYPE_BILL) {
                    throw ValidationException::withMessages(['items' => 'Advance adjustment can only be used when collecting against bills.']);
                }

                if (! $partyId) {
                    throw ValidationException::withMessages(['party_name' => 'Select the party from the list to use its advance balance.']);
                }

                // What the receipt already adjusts stays usable, also after a refund took the balance below zero.
                $available = max(ChevronMoneyReceipt::advanceBalance($branchId, $partyId, $receipt?->id), $receipt?->advanceHeld($partyId) ?? 0.0);

                if (round($adjustmentTotal - $available, 2) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Advance adjustment ('.number_format($adjustmentTotal, 2).') exceeds the available advance balance ('.number_format(max($available, 0), 2).').',
                    ]);
                }
            }

            $requestedBillIds = $type === ChevronMoneyReceipt::TYPE_BILL
                ? $allocations->pluck('bill_id')->map(fn ($id) => (int) $id)->all()
                : [];

            $lockIds = collect($previousBillIds)->merge($requestedBillIds)->unique()->sort()->values();
            $bills = ChevronBill::whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($receipt) {
                $receipt->allocations()->delete();
                $bills->each->syncReceivedAmount();
            }

            $payableAmount = 0.0;
            $allocationRows = [];

            if ($type === ChevronMoneyReceipt::TYPE_BILL) {
                $allowedBillIds = $this->partyBillsQuery($partyId, $request->party_name)
                    ->whereIn('id', $requestedBillIds)
                    ->pluck('id')
                    ->flip();

                $allocatedTotal = 0.0;
                $excessTotal = 0.0;
                $listedCustomer = $partyId && ChevronCustomer::whereKey($partyId)->exists();

                foreach ($allocations as $key => $row) {
                    $bill = $bills->get((int) $row['bill_id']);

                    if (! $bill || ! $allowedBillIds->has($bill->id)) {
                        throw ValidationException::withMessages([
                            "allocations.{$key}.bill_id" => 'This bill is not available for the selected party.',
                        ]);
                    }

                    $balance = $bill->balance;
                    $split = CollectionSplit::make($balance, (float) ($row['amount'] ?? 0), (float) ($row['ait'] ?? 0), (float) ($row['vat'] ?? 0), ! empty($row['settle']));
                    $problem = CollectionSplit::problem($balance, $split);

                    if (! $problem && $split['excess_amount'] > 0 && ! $listedCustomer) {
                        $problem = ['amount', 'To collect more than the balance, select the party from the list.'];
                    }

                    if ($problem) {
                        throw ValidationException::withMessages(["allocations.{$key}.{$problem[0]}" => $bill->bill_no.': '.$problem[1]]);
                    }

                    $allocatedTotal += $split['amount'];
                    $excessTotal += $split['excess_amount'];
                    $payableAmount += $balance;
                    $allocationRows[] = ['bill_id' => $bill->id, 'job_id' => $bill->job_id] + $split;
                }

                // Only money can go above a bill: an advance cannot be turned into a new advance.
                if (round($excessTotal - ($totalAmount - $adjustmentTotal), 2) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Advance adjustment cannot be more than what the bills still need.',
                    ]);
                }

                if (round($allocatedTotal - $totalAmount, 2) !== 0.0) {
                    throw ValidationException::withMessages([
                        'allocations' => 'Collected total ('.number_format($totalAmount, 2).') must equal the amount allocated to bills ('.number_format($allocatedTotal, 2).').',
                    ]);
                }
            } else {
                $jobAllocations = $request->advance_mode === 'general'
                    ? collect()
                    : collect($request->job_allocations ?? []);
                $requestedJobIds = $jobAllocations->pluck('job_id')->map(fn ($id) => (int) $id)->all();
                $allowedJobIds = $this->partyJobsQuery($partyId, $request->party_name)
                    ->whereIn('id', $requestedJobIds)
                    ->pluck('id')
                    ->flip();

                $assignedTotal = 0.0;

                foreach ($jobAllocations as $key => $row) {
                    if (! $allowedJobIds->has((int) $row['job_id'])) {
                        throw ValidationException::withMessages([
                            "job_allocations.{$key}.job_id" => 'This job is not available for the selected party.',
                        ]);
                    }

                    $amount = round((float) $row['amount'], 2);
                    $assignedTotal += $amount;
                    $allocationRows[] = ['bill_id' => null, 'job_id' => (int) $row['job_id'], 'amount' => $amount];
                }

                $unassigned = round($totalAmount - $assignedTotal, 2);

                if ($unassigned < 0) {
                    throw ValidationException::withMessages([
                        'job_allocations' => 'Job-wise advance ('.number_format($assignedTotal, 2).') cannot exceed the collected total ('.number_format($totalAmount, 2).').',
                    ]);
                }

                if ($unassigned > 0) {
                    $allocationRows[] = ['bill_id' => null, 'job_id' => null, 'amount' => $unassigned];
                }
            }

            $attributes = [
                'receipt_date'   => $request->receipt_date,
                'receipt_type'   => $type,
                'party_id'       => $partyId,
                'party_name'     => $request->party_name,
                // The column is not nullable; a receipt without payment rows moved no money.
                'pay_type'       => $request->pay_type ?: 'No Payment',
                'payable_amount' => round($payableAmount, 2),
                'total_amount'   => $totalAmount,
                'description'    => $request->description,
            ];

            if ($receipt) {
                $receipt->update($attributes + ['updated_by' => auth()->id()]);
                // Rows or lists may be all that changed: the shown "last updated" date must still move.
                $receipt->touch();
                $receipt->items()->delete();
            } else {
                $receipt = ChevronMoneyReceipt::create($attributes + [
                    'receipt_no' => ChevronMoneyReceipt::generateReceiptNo(),
                    'branch_id'  => session('active_branch_id'),
                    'status'     => 'Active',
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                ]);
            }

            foreach ($items as $item) {
                $isAdjustment = $item['payment_type'] === ChevronMoneyReceipt::ADVANCE_ADJUSTMENT;

                $receipt->items()->create([
                    'payment_type'       => $item['payment_type'],
                    'fund_id'            => $isAdjustment ? null : ($item['fund_id'] ?? null),
                    'account_no'         => $isAdjustment ? null : ($item['account_no'] ?? null),
                    'cheque_card_holder' => $isAdjustment ? null : ($item['cheque_card_holder'] ?? null),
                    'cheque_card_no'     => $isAdjustment ? null : ($item['cheque_card_no'] ?? null),
                    'amount'             => $item['amount'],
                    'cheque_date'        => $isAdjustment ? null : ($item['cheque_date'] ?? null),
                ]);
            }

            $receipt->allocations()->createMany($allocationRows);

            $bills->each->syncReceivedAmount();

            foreach ($partyIds as $affectedPartyId) {
                $unused = ChevronMoneyReceipt::advanceUnusedOnBills($branchId, $affectedPartyId);

                // Below zero is allowed (context/plans/135): a late advance that covers only part of it must save.
                // Refunds have no limit, so they do not count (context/plans/137).
                if ($unused < -0.004 && $unused < $unusedBefore[$affectedPartyId] - 0.004) {
                    throw ValidationException::withMessages([
                        'items' => 'This change would leave bills using '.number_format(-$unused, 2).' more advance than was received. Part of the advance is already adjusted against bills.',
                    ]);
                }

                ChevronCustomer::refreshAdvanceBalance($affectedPartyId);
            }

            $before === null
                ? $this->logActivity($receipt, MoneyReceiptActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($receipt)])
                : $this->logActivity($receipt, MoneyReceiptActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($receipt)));

            return $receipt;
        });
    }

    /**
     * Bills the active branch may collect that belong to the party: linked to one of its jobs, or billed under its
     * name (the customer's name, or the job's party name on a bill with no customer). The main branch collects every
     * branch's bills, any other branch only its own.
     *
     * @return Builder<ChevronBill>
     */
    private function partyBillsQuery(?int $partyId, string $partyName): Builder
    {
        $activeBranchId = (int) session('active_branch_id');

        return ChevronBill::query()
            ->when(! ChevronBranch::isMain($activeBranchId), fn (Builder $q) => $q->where('branch_id', $activeBranchId))
            ->where(function (Builder $q) use ($partyId, $partyName) {
                $q->whereHas('customer', fn (Builder $customer) => $customer->where('name', $partyName))
                    ->orWhere(fn (Builder $noCustomer) => $noCustomer->whereNull('customer_id')
                        ->whereHas('job', fn (Builder $job) => $job->where('party_name', $partyName)));

                if ($partyId) {
                    $q->orWhereIn('job_id', ChevronJob::where('customer_id', $partyId)->select('id'));
                }
            });
    }

    /**
     * Jobs of the party an advance may be taken against: every branch's for the main branch, else the branch's own.
     *
     * @return Builder<ChevronJob>
     */
    private function partyJobsQuery(?int $partyId, string $partyName): Builder
    {
        return ChevronJob::query()
            ->openToBranch((int) session('active_branch_id'))
            ->where(function (Builder $q) use ($partyId, $partyName) {
                $q->where('party_name', $partyName);

                if ($partyId) {
                    $q->orWhere('customer_id', $partyId);
                }
            });
    }

    private function referenceLabel(ChevronMoneyReceipt $receipt): string
    {
        if ($receipt->receipt_type === ChevronMoneyReceipt::TYPE_BILL) {
            return $receipt->allocations
                ->filter(fn ($a) => $a->bill?->bill_no)
                ->map(fn ($a) => $a->bill->bill_no.($a->job?->job_no ? ' ('.$a->job->job_no.')' : ''))
                ->implode(', ');
        }

        if ($receipt->receipt_type === ChevronMoneyReceipt::TYPE_ADVANCE) {
            $jobNos = $receipt->allocations->pluck('job.job_no')->filter()->implode(', ');

            if ($jobNos === '') {
                return 'General advance';
            }

            return $receipt->allocations->contains(fn ($a) => $a->job_id === null) ? $jobNos.' + General' : $jobNos;
        }

        return '—';
    }

    /**
     * Attach job numbers to submitted job allocation rows so the form can redraw them after a validation error.
     *
     * @param  array<int|string, array{job_id?: mixed, amount?: mixed}>  $rows
     * @return array<int, array{job_id: int, job_no: string|null, amount: mixed}>
     */
    private function withJobNumbers(array $rows): array
    {
        $jobNos = ChevronJob::whereIn('id', collect($rows)->pluck('job_id')->filter())->pluck('job_no', 'id');

        return collect($rows)
            ->map(fn ($row) => [
                'job_id' => (int) ($row['job_id'] ?? 0),
                'job_no' => $jobNos[(int) ($row['job_id'] ?? 0)] ?? null,
                'amount' => $row['amount'] ?? '',
            ])
            ->values()
            ->all();
    }

    private function loadForDisplay(ChevronMoneyReceipt $receipt): ChevronMoneyReceipt
    {
        abort_unless($receipt->isOpenToBranch((int) session('active_branch_id')), 404);

        return $receipt->load(['branch', 'items.account', 'allocations.bill', 'allocations.job']);
    }

    /**
     * The saved receipt with its payments and allocations, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(ChevronMoneyReceipt $receipt): array
    {
        $receipt = $receipt->fresh(['items.account', 'allocations.bill', 'allocations.job']);

        return $this->activityLogService->values($receipt) + [
            'payments' => $receipt->items
                ->map(fn ($item) => $item->payment_type.($item->account ? " ({$item->account->account_name})" : '').': '.number_format((float) $item->amount, 2))
                ->implode('; '),
            'allocations' => $receipt->allocations
                ->map(fn ($row) => ($row->bill?->bill_no ?? $row->job?->job_no ?? 'Unassigned').': '.number_format((float) $row->amount, 2)
                    .collect(['AIT' => $row->ait_amount, 'VAT' => $row->vat_amount, 'Settled' => $row->settled_amount, 'Excess' => $row->excess_amount])
                        ->filter(fn ($value) => (float) $value > 0)
                        ->map(fn ($value, $label) => ", {$label} ".number_format((float) $value, 2))
                        ->implode(''))
                ->implode('; '),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(ChevronMoneyReceipt $document, MoneyReceiptActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_MONEY_RECEIPT,
            description: $event->value.': '.$document->receipt_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }

    private function guardBranch(ChevronMoneyReceipt $receipt): void
    {
        abort_unless($receipt->belongsToBranch((int) session('active_branch_id')), 404);
    }

    private function guardEditable(ChevronMoneyReceipt $receipt): void
    {
        $this->guardBranch($receipt);

        $lockReason = $receipt->lockReason();
        abort_if($lockReason !== null, 403, (string) $lockReason);
    }

    /**
     * Only an Advance receipt without a posted voucher gets the "Post voucher" button.
     */
    private function canBePosted(ChevronMoneyReceipt $receipt): bool
    {
        return $receipt->receipt_type === ChevronMoneyReceipt::TYPE_ADVANCE && ! $receipt->postedVoucher;
    }

    /**
     * The list's Voucher column: the posted voucher number, "Not posted" for an advance, a dash otherwise.
     */
    private function voucherCell(ChevronMoneyReceipt $receipt): string
    {
        $voucher = $receipt->postedVoucher;

        if (! $voucher) {
            return $this->canBePosted($receipt)
                ? '<span class="badge bg-light text-dark border">Not posted</span>'
                : '<span class="text-muted">—</span>';
        }

        $number = e($voucher->voucher_no);
        $url = e(route('chevron.cnf.money-receipts.voucher.view', $receipt->id));

        return '<button type="button" class="btn btn-link btn-sm p-0 btn-view-voucher" data-url="'.$url.'" title="View voucher" aria-label="View voucher '.$number.'"><span class="badge bg-success"><i class="fa fa-check me-1" aria-hidden="true"></i>'.$number.'</span></button>';
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        $accounts = AccFund::forSlug('chevron-lines')->where('is_active', true)
            ->orderBy('account_no')
            ->get(['id', 'account_no', 'account_name', 'fund_type'])
            ->toArray();

        return [
            'payTypes'               => ChevronMoneyReceipt::payTypes(),
            'rowPayTypes'            => ChevronMoneyReceipt::rowPayTypes(),
            'receiptTypes'           => ChevronMoneyReceipt::receiptTypes(),
            'accounts'               => $accounts,
            'existingItems'          => [],
            'existingAllocations'    => old('allocations') ? array_values(old('allocations')) : [],
            'existingJobAllocations' => old('job_allocations') ? $this->withJobNumbers(old('job_allocations')) : [],
            'receipt'                => null,
        ];
    }
}
