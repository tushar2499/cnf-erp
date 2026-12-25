<?php

namespace App\Models\NasFreights;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A money receipt of freight export bills (context/plans/069).
 */
class NasFreightsExportMoneyReceipt extends Model
{
    use HasAuditUsers;

    public const TYPE_ADVANCE = 'Advance';

    public const TYPE_BILL = 'Bill';

    public const ADVANCE_ADJUSTMENT = 'Advance Adjustment';

    public const PARTY_CUSTOMER = 'Customer';

    public const PARTY_AGENT = 'Overseas Agent';

    /** Payment types whose money arrives in a bank. */
    public const BANK_PAY_TYPES = ['Cheque', 'Bank Transfer', 'Card'];

    public const NUMBER_PREFIX = 'FEMR-';

    protected $table = 'nas_freights_export_money_receipts';

    protected $fillable = [
        'receipt_no', 'branch_id', 'receipt_date', 'receipt_type', 'party_type', 'customer_id', 'overseas_agent_id', 'party_name', 'currency', 'exchange_rate', 'total_amount', 'description',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date'  => 'date',
            'exchange_rate' => 'decimal:4',
            'total_amount'  => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(NasFreightsExportMoneyReceiptItem::class, 'receipt_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(NasFreightsExportMoneyReceiptAllocation::class, 'receipt_id');
    }

    public function partyId(): int
    {
        return (int) ($this->party_type === self::PARTY_AGENT ? $this->overseas_agent_id : $this->customer_id);
    }

    public static function partyColumn(string $partyType): string
    {
        return $partyType === self::PARTY_AGENT ? 'overseas_agent_id' : 'customer_id';
    }

    public function totalBdt(): float
    {
        return round((float) $this->total_amount * (float) $this->exchange_rate, 2);
    }

    /**
     * @return list<string>
     */
    public static function receiptTypes(): array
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

    /** Whose customers this receipt can be for. */
    public static function businessType(): CustomerBusinessTypeEnum
    {
        return CustomerBusinessTypeEnum::EXPORT;
    }

    /** The next receipt number. Call inside the transaction that saves the receipt. */
    public static function generateReceiptNo(): string
    {
        $last = static::lockForUpdate()->where('receipt_no', 'like', self::NUMBER_PREFIX.'%')->max('receipt_no');

        return self::NUMBER_PREFIX.str_pad((string) ((int) substr((string) $last, strlen(self::NUMBER_PREFIX)) + 1), 6, '0', STR_PAD_LEFT);
    }
}
