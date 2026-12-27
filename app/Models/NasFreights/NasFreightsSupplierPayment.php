<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A payment to a transport supplier, with its payment rows and bill or job rows (context/plans/083).
 * bill_id, bill_no, bill_amount, payment_mode and reference_no are filled on old rows only.
 */
class NasFreightsSupplierPayment extends Model
{
    use HasAuditUsers;

    public const TYPE_ADVANCE = 'Advance';

    public const TYPE_BILL = 'Bill';

    public const ADVANCE_ADJUSTMENT = 'Advance Adjustment';

    /** Payment types whose money leaves a bank. */
    public const BANK_PAY_TYPES = ['Cheque', 'Bank Transfer', 'Card'];

    public const NUMBER_PREFIX = 'SP-';

    protected $table = 'nas_freights_supplier_payments';

    protected $fillable = [
        'branch_id', 'payment_no', 'hard_copy_no', 'payment_date', 'payment_for', 'supplier_id', 'supplier_name',
        'supplier_mr_no', 'supplier_mr_date', 'bill_id', 'bill_no', 'bill_amount', 'amount_paid',
        'payment_mode', 'reference_no', 'note', 'entry_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date'     => 'date',
            'supplier_mr_date' => 'date',
            'amount_paid'      => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(NasFreightsSupplierPaymentItem::class, 'payment_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(NasFreightsSupplierPaymentAllocation::class, 'payment_id');
    }

    /**
     * @return list<string>
     */
    public static function paymentTypes(): array
    {
        return [self::TYPE_ADVANCE, self::TYPE_BILL];
    }

    /**
     * @return list<string>
     */
    public static function rowPayTypes(): array
    {
        return ['Cash', 'Cheque', 'Bank Transfer', 'Mobile Banking', 'Card'];
    }

    /** The next payment number. Call inside the transaction that saves the payment. */
    public static function generatePaymentNo(): string
    {
        $max = self::lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTR(payment_no, 4) AS UNSIGNED)) as max_no')
            ->value('max_no') ?? 0;

        return self::NUMBER_PREFIX.str_pad((string) ((int) $max + 1), 6, '0', STR_PAD_LEFT);
    }
}
