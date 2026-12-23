<?php

namespace App\Models\NasFreights;

use App\Enums\NasFreights\FreightReceiptDirectionEnum;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A money receipt of a freight export or import job (context/plans/068). One receipt has one currency, and a
 * party's advance is kept per direction, branch and currency.
 */
class NasFreightsFreightReceipt extends Model
{
    use HasAuditUsers;

    public const TYPE_ADVANCE = 'Advance';

    public const TYPE_BILL = 'Bill';

    public const ADVANCE_ADJUSTMENT = 'Advance Adjustment';

    public const PARTY_CUSTOMER = 'Customer';

    public const PARTY_AGENT = 'Overseas Agent';

    /** Payment types whose money arrives in a bank. */
    public const BANK_PAY_TYPES = ['Cheque', 'Bank Transfer', 'Card'];

    protected $table = 'nas_freights_freight_receipts';

    protected $fillable = [
        'direction', 'receipt_no', 'branch_id', 'receipt_date', 'receipt_type', 'party_type', 'customer_id',
        'overseas_agent_id', 'party_name', 'currency', 'exchange_rate', 'total_amount', 'description',
    ];

    protected function casts(): array
    {
        return [
            'direction'     => FreightReceiptDirectionEnum::class,
            'receipt_date'  => 'date',
            'exchange_rate' => 'decimal:4',
            'total_amount'  => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(NasFreightsFreightReceiptItem::class, 'receipt_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(NasFreightsFreightReceiptAllocation::class, 'receipt_id');
    }

    public function partyId(): int
    {
        return (int) ($this->party_type === self::PARTY_AGENT ? $this->overseas_agent_id : $this->customer_id);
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

    public static function partyColumn(string $partyType): string
    {
        return $partyType === self::PARTY_AGENT ? 'overseas_agent_id' : 'customer_id';
    }

    /** The next number of the direction. Call inside the transaction that saves the receipt. */
    public static function generateReceiptNo(FreightReceiptDirectionEnum $direction): string
    {
        $prefix = $direction->numberPrefix();
        $last = static::lockForUpdate()->where('receipt_no', 'like', $prefix.'%')->max('receipt_no');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Receipts that make up one advance: a party's, in one direction, branch and currency.
     *
     * @param  array{direction: FreightReceiptDirectionEnum, branch_id: int, party_type: string, party_id: int, currency: string}  $pot
     * @return Builder<static>
     */
    private static function potQuery(array $pot, string $receiptType, ?int $exceptReceiptId): Builder
    {
        return static::query()
            ->where('direction', $pot['direction']->value)
            ->where('branch_id', $pot['branch_id'])
            ->where('party_type', $pot['party_type'])
            ->where(self::partyColumn($pot['party_type']), $pot['party_id'])
            ->where('currency', $pot['currency'])
            ->where('receipt_type', $receiptType)
            ->when($exceptReceiptId, fn (Builder $query) => $query->where('id', '!=', $exceptReceiptId));
    }

    /**
     * Money the party has in advance: its Advance receipts and what its Bill receipts collected above the bills.
     *
     * @param  array{direction: FreightReceiptDirectionEnum, branch_id: int, party_type: string, party_id: int, currency: string}  $pot
     */
    public static function advanceReceived(array $pot, ?int $exceptReceiptId = null): float
    {
        $advances = (float) self::potQuery($pot, self::TYPE_ADVANCE, $exceptReceiptId)->sum('total_amount');
        $excess = (float) NasFreightsFreightReceiptAllocation::query()
            ->whereIn('receipt_id', self::potQuery($pot, self::TYPE_BILL, $exceptReceiptId)->select('id'))
            ->sum('excess_amount');

        return round($advances + $excess, 2);
    }

    /**
     * @param  array{direction: FreightReceiptDirectionEnum, branch_id: int, party_type: string, party_id: int, currency: string}  $pot
     */
    public static function advanceAdjusted(array $pot, ?int $exceptReceiptId = null): float
    {
        return round((float) NasFreightsFreightReceiptItem::query()
            ->where('payment_type', self::ADVANCE_ADJUSTMENT)
            ->whereIn('receipt_id', self::potQuery($pot, self::TYPE_BILL, $exceptReceiptId)->select('id'))
            ->sum('amount'), 2);
    }

    /**
     * @param  array{direction: FreightReceiptDirectionEnum, branch_id: int, party_type: string, party_id: int, currency: string}  $pot
     */
    public static function advanceBalance(array $pot, ?int $exceptReceiptId = null): float
    {
        return round(self::advanceReceived($pot, $exceptReceiptId) - self::advanceAdjusted($pot, $exceptReceiptId), 2);
    }

    /**
     * @return array{direction: FreightReceiptDirectionEnum, branch_id: int, party_type: string, party_id: int, currency: string}
     */
    public function pot(): array
    {
        return [
            'direction'  => $this->direction,
            'branch_id'  => (int) $this->branch_id,
            'party_type' => (string) $this->party_type,
            'party_id'   => $this->partyId(),
            'currency'   => (string) $this->currency,
        ];
    }
}
