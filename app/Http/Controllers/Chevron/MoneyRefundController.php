<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\MoneyRefundActivityEnum;
use App\Helpers\NumberHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\MoneyRefund\CreateMoneyRefundRequest;
use App\Http\Requests\Chevron\MoneyRefund\DestroyMoneyRefundRequest;
use App\Http\Requests\Chevron\MoneyRefund\EditMoneyRefundRequest;
use App\Http\Requests\Chevron\MoneyRefund\IndexMoneyRefundRequest;
use App\Http\Requests\Chevron\MoneyRefund\PrintMoneyRefundRequest;
use App\Http\Requests\Chevron\MoneyRefund\StoreMoneyRefundRequest;
use App\Http\Requests\Chevron\MoneyRefund\UpdateMoneyRefundRequest;
use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Chevron\ChevronMoneyRefund;
use App\Models\Chevron\ChevronMoneyRefundItem;
use App\Models\Company;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/**
 * Money refunds pay a customer's unused advance back from a fund account (context/plans/133).
 */
class MoneyRefundController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexMoneyRefundRequest $request)
    {
        $activeBranchId = (int) session('active_branch_id');
        $isMainBranch = ChevronBranch::isMain($activeBranchId);

        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            // The main branch sees every branch's refunds and may pick one; any other branch lists its own.
            $branchId = $isMainBranch ? $request->integer('branch_id') : $activeBranchId;

            $query = ChevronMoneyRefund::with([
                'items.account:id,account_no,account_name',
                'postedVoucher:id,source_id,voucher_no',
                'branch:id,name',
            ])
                ->when(! $isMainBranch || $branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->when($fromDate, fn ($q) => $q->whereDate('refund_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('refund_date', '<=', $toDate))
                ->orderByDesc('id');

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('refund_date', fn ($r) => $r->refund_date?->format('d-M-Y'))
                ->editColumn('amount', fn ($r) => number_format((float) $r->amount, 2))
                ->addColumn('account_label', fn ($r) => $r->items->map(fn ($item) => $this->accountLabel($item->account))->unique()->implode(', '))
                ->filterColumn('account_label', function ($query, $keyword) {
                    $query->whereHas('items.account', fn ($account) => $account->where(fn ($match) => $match
                        ->where('account_no', 'like', "%{$keyword}%")
                        ->orWhere('account_name', 'like', "%{$keyword}%")));
                })
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '—')
                ->addColumn('voucher', fn ($r) => $this->voucherCell($r))
                ->addColumn('action', fn ($r) => $this->actionButtons($r, $request->user(), $activeBranchId))
                ->removeColumn('branch', 'items')
                ->rawColumns(['voucher', 'action'])
                ->make(true);
        }

        return view('chevron.cnf.money-refunds.index', [
            'branches' => $isMainBranch ? ChevronBranch::orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    public function create(CreateMoneyRefundRequest $request)
    {
        return view('chevron.cnf.money-refunds.form', $this->formData());
    }

    public function store(StoreMoneyRefundRequest $request)
    {
        $refund = $this->persist($request);

        return redirect()->route('chevron.cnf.money-refunds.index')
            ->with('success', "Money refund {$refund->refund_no} saved.");
    }

    public function edit(EditMoneyRefundRequest $request, ChevronMoneyRefund $moneyRefund)
    {
        $this->guardEditable($moneyRefund);

        return view('chevron.cnf.money-refunds.form', $this->formData($moneyRefund));
    }

    public function update(UpdateMoneyRefundRequest $request, ChevronMoneyRefund $moneyRefund)
    {
        $refund = $this->persist($request, $moneyRefund);

        return redirect()->route('chevron.cnf.money-refunds.index')
            ->with('success', "Money refund {$refund->refund_no} updated.");
    }

    public function destroy(DestroyMoneyRefundRequest $request, ChevronMoneyRefund $moneyRefund): JsonResponse
    {
        $this->guardBranch($moneyRefund);

        try {
            DB::transaction(function () use ($moneyRefund) {
                // Voucher posting takes the same row lock, so the refund cannot be posted meanwhile.
                $moneyRefund = ChevronMoneyRefund::lockForUpdate()->findOrFail($moneyRefund->id);
                ChevronCustomer::whereKey($moneyRefund->customer_id)->lockForUpdate()->first();

                $lockReason = $moneyRefund->lockReason();
                if ($lockReason !== null) {
                    throw ValidationException::withMessages(['refund' => $lockReason]);
                }

                $this->logActivity($moneyRefund, MoneyRefundActivityEnum::DELETE, ['old' => $this->activitySnapshot($moneyRefund)]);

                $moneyRefund->items()->delete();
                $moneyRefund->delete();

                ChevronCustomer::refreshAdvanceBalance((int) $moneyRefund->customer_id);
            });
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        return response()->json(['message' => 'Money refund deleted.']);
    }

    public function printView(PrintMoneyRefundRequest $request, ChevronMoneyRefund $moneyRefund)
    {
        abort_unless($moneyRefund->isOpenToBranch((int) session('active_branch_id')), 404);

        return view('chevron.cnf.money-refunds.print', [
            'moneyRefund'   => $moneyRefund->load(['branch', 'items.account']),
            'amountInWords' => NumberHelper::amountInWords((float) $moneyRefund->amount),
            'company'       => Company::where('slug', 'chevron-lines')->first(),
        ]);
    }

    public function searchParties(IndexMoneyRefundRequest $request): JsonResponse
    {
        $term = (string) $request->q;

        return response()->json([
            'results' => ChevronCustomer::where('name', 'like', "%{$term}%")
                ->orderBy('name')
                ->limit(20)
                ->get(['id', 'name'])
                ->map(fn (ChevronCustomer $customer) => ['id' => $customer->id, 'text' => $customer->name]),
        ]);
    }

    /**
     * Advance a customer can be refunded in the active branch. When editing, `refund_id` leaves that refund out,
     * so its own amount counts as available again.
     */
    public function partyAdvance(IndexMoneyRefundRequest $request): JsonResponse
    {
        $customerId = $request->integer('customer_id');

        if (! $customerId) {
            return response()->json(['balance' => 0, 'statement_url' => null]);
        }

        return response()->json([
            'balance' => ChevronMoneyReceipt::advanceBalance(
                (int) session('active_branch_id'), $customerId, exceptRefundId: $request->integer('refund_id') ?: null
            ),
            // The statement belongs to the money receipt screens.
            'statement_url' => $request->user()->hasPermission('cnf.money-receipt.list')
                ? route('chevron.cnf.advance-balances.show', $customerId)
                : null,
        ]);
    }

    /**
     * Create or update a refund. The amount has no limit: the money may be in the bank while its receipt is not
     * entered yet, so the customer's advance balance may go below zero (context/plans/137).
     */
    private function persist(StoreMoneyRefundRequest $request, ?ChevronMoneyRefund $refund = null): ChevronMoneyRefund
    {
        return DB::transaction(function () use ($request, $refund) {
            $data = $request->validated();
            $branchId = (int) session('active_branch_id');
            $customerId = (int) $data['customer_id'];
            $items = collect($data['items'])->values()->map(fn (array $item) => [
                'payment_type'       => $item['payment_type'],
                'fund_id'            => (int) $item['fund_id'],
                'cheque_card_holder' => $item['cheque_card_holder'] ?? null,
                'cheque_card_no'     => $item['cheque_card_no'] ?? null,
                'amount'             => round((float) $item['amount'], 2),
                'cheque_date'        => $item['cheque_date'] ?? null,
            ]);

            if ($refund) {
                $refund = ChevronMoneyRefund::lockForUpdate()->findOrFail($refund->id);
            }

            // Customer rows are the lock that serialises every change to a customer's advance balance.
            $customerIds = collect([$refund?->customer_id, $customerId])->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values();
            $customers = ChevronCustomer::whereIn('id', $customerIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $before = null;
            if ($refund) {
                $this->guardEditable($refund);
                $before = $this->activitySnapshot($refund);
            }

            $attributes = [
                'refund_date'   => $data['refund_date'],
                'customer_id'   => $customerId,
                'customer_name' => $customers[$customerId]->name,
                'pay_type'      => $data['pay_type'],
                'amount'        => round((float) $items->sum('amount'), 2),
                'note'          => $data['note'] ?? null,
            ];

            if ($refund) {
                // Payment lines may be all that changed: the "last updated" stamp must still move.
                $refund->saveWithAudit($attributes)->forceFill(['updated_by' => auth()->id()])->touch();
                $refund->items()->delete();
            } else {
                $refund = (new ChevronMoneyRefund)->saveWithAudit($attributes + [
                    'refund_no' => ChevronMoneyRefund::generateRefundNo(),
                    'branch_id' => $branchId,
                ]);
            }

            $refund->items()->createMany($items->all());

            $customerIds->each(fn (int $id) => ChevronCustomer::refreshAdvanceBalance($id));

            $before === null
                ? $this->logActivity($refund, MoneyRefundActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($refund)])
                : $this->logActivity($refund, MoneyRefundActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($refund)));

            return $refund;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?ChevronMoneyRefund $refund = null): array
    {
        $customerId = (int) old('customer_id', $refund?->customer_id);

        return [
            'refund'        => $refund,
            'customerId'    => $customerId ?: null,
            'customerName'  => $customerId ? ChevronCustomer::whereKey($customerId)->value('name') : null,
            'payTypes'      => ChevronMoneyRefund::payTypes(),
            'rowPayTypes'   => ChevronMoneyReceipt::rowPayTypes(),
            'existingItems' => array_values((array) old('items', $refund
                ? $refund->items->map(fn (ChevronMoneyRefundItem $item) => [
                    'payment_type'       => $item->payment_type,
                    'fund_id'            => $item->fund_id,
                    'cheque_card_holder' => $item->cheque_card_holder,
                    'cheque_card_no'     => $item->cheque_card_no,
                    'amount'             => $item->amount,
                    'cheque_date'        => $item->cheque_date?->format('Y-m-d'),
                ])->all()
                : [])),
            'accounts' => AccFund::forSlug('chevron-lines')->where('is_active', true)
                ->orderBy('account_no')
                ->get(['id', 'account_no', 'account_name', 'fund_type']),
        ];
    }

    private function accountLabel(?AccFund $account): string
    {
        return $account
            ? trim($account->account_no.($account->account_name ? ' — '.$account->account_name : ''))
            : '—';
    }

    private function actionButtons(ChevronMoneyRefund $refund, $user, int $activeBranchId): string
    {
        $number = e($refund->refund_no);
        $html = '<a href="'.route('chevron.cnf.money-refunds.print', $refund->id).'" target="_blank" class="btn btn-sm btn-outline-dark py-0 px-1" title="Print" aria-label="Print refund '.$number.'"><i class="fa fa-print"></i></a> ';

        // Another branch's refund, seen by the main branch, is read only.
        if (! $refund->belongsToBranch($activeBranchId)) {
            return $html;
        }

        if (! $refund->postedVoucher && $user->hasPermission('cnf.money-refund.post-voucher')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-success py-0 px-1 btn-post-voucher" data-url="'.route('chevron.cnf.money-refunds.voucher.preview', $refund->id).'" title="Post voucher" aria-label="Post voucher for refund '.$number.'"><i class="fa fa-book"></i></button> ';
        }

        $lockReason = $refund->lockReason();
        if ($lockReason !== null) {
            return $html.'<span class="text-muted ms-1" title="'.e($lockReason).'"><i class="fa fa-lock" aria-hidden="true"></i><span class="visually-hidden">Locked: '.e($lockReason).'</span></span>';
        }

        if ($user->hasPermission('cnf.money-refund.edit')) {
            $html .= '<a href="'.route('chevron.cnf.money-refunds.edit', $refund->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit" aria-label="Edit refund '.$number.'"><i class="fa fa-edit"></i></a> ';
        }

        if ($user->hasPermission('cnf.money-refund.delete')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('chevron.cnf.money-refunds.destroy', $refund->id).'" data-name="'.$number.'" title="Delete" aria-label="Delete refund '.$number.'"><i class="fa fa-trash"></i></button>';
        }

        return $html;
    }

    private function voucherCell(ChevronMoneyRefund $refund): string
    {
        $voucher = $refund->postedVoucher;

        if (! $voucher) {
            return '<span class="badge bg-light text-dark border">Not posted</span>';
        }

        $number = e($voucher->voucher_no);
        $url = e(route('chevron.cnf.money-refunds.voucher.view', $refund->id));

        return '<button type="button" class="btn btn-link btn-sm p-0 btn-view-voucher" data-url="'.$url.'" title="View voucher" aria-label="View voucher '.$number.'"><span class="badge bg-success"><i class="fa fa-check me-1" aria-hidden="true"></i>'.$number.'</span></button>';
    }

    /**
     * The saved refund with its payment lines in words, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(ChevronMoneyRefund $refund): array
    {
        $refund = $refund->fresh('items.account');

        return $this->activityLogService->values($refund) + [
            'payments' => $refund->items->map(fn (ChevronMoneyRefundItem $item) => implode(' · ', array_filter([
                $item->payment_type, $this->accountLabel($item->account), $item->cheque_card_no, number_format((float) $item->amount, 2),
            ])))->implode('; '),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(ChevronMoneyRefund $refund, MoneyRefundActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_MONEY_REFUND,
            description: $event->value.': '.$refund->refund_no,
            subject: $refund,
            additionalProperties: $properties,
            event: $event->name,
        );
    }

    private function guardBranch(ChevronMoneyRefund $refund): void
    {
        abort_unless($refund->belongsToBranch((int) session('active_branch_id')), 404);
    }

    private function guardEditable(ChevronMoneyRefund $refund): void
    {
        $this->guardBranch($refund);

        $lockReason = $refund->lockReason();
        abort_if($lockReason !== null, 403, (string) $lockReason);
    }
}
