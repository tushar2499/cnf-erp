<?php

namespace App\Models\Chevron;

use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccVoucher;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChevronMoneyReceipt extends Model
{
    use HasAuditUsers;

    public const TYPE_ADVANCE = 'Advance';

    public const TYPE_BILL = 'Bill';

    public const ADVANCE_ADJUSTMENT = 'Advance Adjustment';

    /** Payment type of an advance taken over from the old bill files (context/plans/046). The forms do not offer it. */
    public const OPENING_ADVANCE = 'Opening Advance';

    /** Key of this document in the accounting posting sources and on its vouchers. */
    public const ACCOUNTING_SOURCE = 'chevron.money_receipt';

    /**
     * Fund account types each payment row type can be received in. A type not listed here is not restricted.
     *
     * @var array<string, list<string>>
     */
    public const PAYMENT_ACCOUNT_TYPES = [
        'Cash'          => ['Cash'],
        'Cheque'        => ['Bank'],
        'Bank Transfer' => ['Bank'],
        'Card'          => ['Bank'],
    ];

    protected $fillable = [
        'receipt_no', 'branch_id', 'receipt_date', 'receipt_type', 'party_id', 'party_name',
        'pay_type', 'payable_amount', 'total_amount', 'description', 'status',
    ];

    protected function casts(): array
    {
        return ['receipt_date' => 'date'];
    }

    public function items()
    {
        return $this->hasMany(ChevronMoneyReceiptItem::class, 'receipt_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ChevronBranch::class, 'branch_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ChevronMoneyReceiptAllocation::class, 'receipt_id');
    }

    /**
     * @return array<int, string>
     */
    public static function receiptTypes(): array
    {
        return [self::TYPE_ADVANCE, self::TYPE_BILL];
    }

    /**
     * The posted accounting voucher of this receipt, whichever screen posted it.
     */
    public function postedVoucher(): HasOne
    {
        return $this->hasOne(AccVoucher::class, 'source_id')
            ->where('source_type', self::ACCOUNTING_SOURCE)
            ->posted();
    }

    /**
     * Only the receipt's own branch may edit, delete or post it, also when the active branch is the main branch.
     */
    public function belongsToBranch(int $branchId): bool
    {
        return (int) $this->branch_id === $branchId;
    }

    /**
     * Whether the branch may read the receipt: its own, or every receipt for the main branch (context/plans/055).
     */
    public function isOpenToBranch(int $branchId): bool
    {
        return $this->belongsToBranch($branchId) || ChevronBranch::isMain($branchId);
    }

    /**
     * Why the receipt can no longer be changed, or null when it can.
     */
    public function lockReason(): ?string
    {
        if ($this->postedVoucher) {
            return "Voucher {$this->postedVoucher->voucher_no} is posted. Cancel it in Accounting to change this receipt.";
        }

        return $this->status === 'Active' ? null : "{$this->status} receipts are locked.";
    }

    public function isEditable(): bool
    {
        return $this->lockReason() === null;
    }

    /**
     * The account an opening advance is held against until it is reconciled: "Cash In Hand" of the receipt's branch
     * (account CASH-<branch code>). Null when the branch has no such active Cash account.
     */
    public static function openingAdvanceFundId(int $branchId): ?int
    {
        $code = ChevronBranch::whereKey($branchId)->value('code');

        return $code
            ? AccFund::forSlug('chevron-lines')->where('fund_type', AccFund::TYPE_CASH)->where('account_no', 'CASH-'.$code)->where('is_active', true)->value('id')
            : null;
    }

    /**
     * Why money of this payment type cannot be received in the account, or null when it can.
     */
    public static function accountProblem(string $paymentType, ?AccFund $account): ?string
    {
        if (! $account) {
            return 'select the account the money was received in.';
        }

        $allowed = self::PAYMENT_ACCOUNT_TYPES[$paymentType] ?? null;

        return $allowed === null || in_array($account->fund_type, $allowed, true)
            ? null
            : "a {$paymentType} payment cannot be received in {$account->fund_type} account {$account->account_no}.";
    }

    public static function generateReceiptNo(): string
    {
        return DB::transaction(function () {
            $max = DB::table('chevron_money_receipts')->lockForUpdate()->max('receipt_no');
            $next = $max ? (int) substr($max, 2) + 1 : 1;

            return 'MR'.str_pad($next, 6, '0', STR_PAD_LEFT);
        });
    }

    public static function payTypes(): array
    {
        return ['Cash', 'Cheque', 'Bank Transfer', 'Mobile Banking', 'Card', 'Mixed', self::ADVANCE_ADJUSTMENT];
    }

    /**
     * Bill receipt rows of a branch that collected more than the bill. That money is the customer's advance.
     *
     * @return Builder<ChevronMoneyReceiptAllocation>
     */
    public static function excessAllocations(int $branchId): Builder
    {
        return ChevronMoneyReceiptAllocation::query()
            ->where('excess_amount', '>', 0)
            ->whereHas('receipt', fn ($q) => $q->where('branch_id', $branchId)->where('receipt_type', self::TYPE_BILL));
    }

    /**
     * Advance money received from a customer in a branch: Advance receipts plus what Bill receipts collected above
     * their bills, optionally ignoring one receipt.
     */
    public static function advanceReceived(int $branchId, int $partyId, ?int $exceptReceiptId = null): float
    {
        $advances = (float) static::query()
            ->where('branch_id', $branchId)
            ->where('party_id', $partyId)
            ->where('receipt_type', self::TYPE_ADVANCE)
            ->when($exceptReceiptId, fn ($q) => $q->where('id', '!=', $exceptReceiptId))
            ->sum('total_amount');

        $excess = (float) self::excessAllocations($branchId)
            ->whereHas('receipt', fn ($q) => $q->where('party_id', $partyId))
            ->when($exceptReceiptId, fn ($q) => $q->where('receipt_id', '!=', $exceptReceiptId))
            ->sum('excess_amount');

        return round($advances + $excess, 2);
    }

    /**
     * Advance already used to settle bills: "Advance Adjustment" payment rows of Bill receipts, plus the
     * advance applied directly on bills. Optionally ignores one receipt and/or one bill.
     */
    public static function advanceAdjusted(int $branchId, int $partyId, ?int $exceptReceiptId = null, ?int $exceptBillId = null): float
    {
        $viaReceipts = (float) ChevronMoneyReceiptItem::query()
            ->where('payment_type', self::ADVANCE_ADJUSTMENT)
            ->whereHas('receipt', fn ($q) => $q
                ->where('branch_id', $branchId)
                ->where('party_id', $partyId)
                ->where('receipt_type', self::TYPE_BILL)
                ->when($exceptReceiptId, fn ($q) => $q->where('id', '!=', $exceptReceiptId)))
            ->sum('amount');

        return round($viaReceipts + ChevronBill::advanceApplied($branchId, $partyId, $exceptBillId), 2);
    }

    /**
     * Advance paid back to a customer through money refunds (context/plans/133). Optionally ignores one refund.
     */
    public static function advanceRefunded(int $branchId, int $partyId, ?int $exceptRefundId = null): float
    {
        return round((float) ChevronMoneyRefund::query()
            ->where('branch_id', $branchId)
            ->where('customer_id', $partyId)
            ->when($exceptRefundId, fn ($q) => $q->where('id', '!=', $exceptRefundId))
            ->sum('amount'), 2);
    }

    /**
     * Advance still available for a customer: received minus adjusted against bills and refunded.
     */
    public static function advanceBalance(int $branchId, int $partyId, ?int $exceptReceiptId = null, ?int $exceptBillId = null, ?int $exceptRefundId = null): float
    {
        return round(
            static::advanceReceived($branchId, $partyId, $exceptReceiptId)
                - static::advanceAdjusted($branchId, $partyId, $exceptReceiptId, $exceptBillId)
                - static::advanceRefunded($branchId, $partyId, $exceptRefundId),
            2
        );
    }

    /**
     * Advance received and not yet used on a bill or a receipt. Refunds are left out: they have no limit
     * (context/plans/137), so they must not block a change to a receipt.
     */
    public static function advanceUnusedOnBills(int $branchId, int $partyId): float
    {
        return round(static::advanceReceived($branchId, $partyId) - static::advanceAdjusted($branchId, $partyId), 2);
    }

    /**
     * Advance of this customer that the receipt already adjusts. An edit may keep it, whatever the balance is now.
     */
    public function advanceHeld(int $partyId): float
    {
        if ($this->receipt_type !== self::TYPE_BILL || (int) $this->party_id !== $partyId) {
            return 0.0;
        }

        return round((float) $this->items()->where('payment_type', self::ADVANCE_ADJUSTMENT)->sum('amount'), 2);
    }

    /**
     * Advance collected through Advance receipts against one job (the job-wise part of the customer's advance),
     * one entry per receipt, oldest first.
     *
     * @return Collection<int, array{receipt_id: int, receipt_no: string, receipt_date: ?Carbon, amount: float}>
     */
    public static function advanceCollectionsForJob(int $branchId, int $partyId, int $jobId): Collection
    {
        return ChevronMoneyReceiptAllocation::query()
            ->with('receipt:id,receipt_no,receipt_date')
            ->whereNull('bill_id')
            ->where('job_id', $jobId)
            ->whereHas('receipt', fn ($q) => $q
                ->where('branch_id', $branchId)
                ->where('party_id', $partyId)
                ->where('receipt_type', self::TYPE_ADVANCE))
            ->get()
            ->groupBy('receipt_id')
            ->map(fn (Collection $rows) => [
                'receipt_id'   => (int) $rows->first()->receipt_id,
                'receipt_no'   => (string) $rows->first()->receipt->receipt_no,
                'receipt_date' => $rows->first()->receipt->receipt_date,
                'amount'       => round((float) $rows->sum('amount'), 2),
            ])
            ->sortBy(fn (array $row) => ($row['receipt_date']?->format('Y-m-d') ?? '').'-'.str_pad((string) $row['receipt_id'], 10, '0', STR_PAD_LEFT))
            ->values();
    }

    public static function rowPayTypes(): array
    {
        return ['Cash', 'Cheque', 'Bank Transfer', 'Mobile Banking', 'Card'];
    }
}
