<?php

namespace App\Models\Chevron;

use App\Models\Accounting\AccVoucher;
use App\Models\Concerns\HasAuditUsers;
use Database\Factories\Chevron\ChevronMoneyRefundFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * Unused customer advance paid back from a fund account: the reverse of an Advance money receipt (context/plans/133).
 */
class ChevronMoneyRefund extends Model
{
    use HasAuditUsers;

    /** @use HasFactory<ChevronMoneyRefundFactory> */
    use HasFactory;

    /** Key of this document on its vouchers. */
    public const ACCOUNTING_SOURCE = 'chevron.money_refund';

    protected $fillable = [
        'refund_no', 'branch_id', 'refund_date', 'customer_id', 'customer_name', 'pay_type', 'amount', 'note',
    ];

    protected function casts(): array
    {
        return ['refund_date' => 'date', 'amount' => 'decimal:2'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ChevronBranch::class, 'branch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ChevronMoneyRefundItem::class, 'refund_id')->orderBy('id');
    }

    /**
     * Payment methods of a refund: those of a money receipt, without advance adjustment.
     *
     * @return list<string>
     */
    public static function payTypes(): array
    {
        return array_values(array_diff(ChevronMoneyReceipt::payTypes(), [ChevronMoneyReceipt::ADVANCE_ADJUSTMENT]));
    }

    /**
     * The posted accounting voucher of this refund.
     */
    public function postedVoucher(): HasOne
    {
        return $this->hasOne(AccVoucher::class, 'source_id')
            ->where('source_type', self::ACCOUNTING_SOURCE)
            ->posted();
    }

    /**
     * Only the refund's own branch may edit, delete or post it, also when the active branch is the main branch.
     */
    public function belongsToBranch(int $branchId): bool
    {
        return (int) $this->branch_id === $branchId;
    }

    /**
     * Whether the branch may read the refund: its own, or every refund for the main branch.
     */
    public function isOpenToBranch(int $branchId): bool
    {
        return $this->belongsToBranch($branchId) || ChevronBranch::isMain($branchId);
    }

    /**
     * Why the refund can no longer be changed, or null when it can.
     */
    public function lockReason(): ?string
    {
        return $this->postedVoucher
            ? "Voucher {$this->postedVoucher->voucher_no} is posted. Cancel it in Accounting to change this refund."
            : null;
    }

    public static function generateRefundNo(): string
    {
        return DB::transaction(function () {
            $max = DB::table('chevron_money_refunds')->lockForUpdate()->max('refund_no');
            $next = $max ? (int) substr($max, 2) + 1 : 1;

            return 'RF'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
        });
    }
}
