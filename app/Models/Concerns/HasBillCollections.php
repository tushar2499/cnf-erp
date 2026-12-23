<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * A bill that money receipts collect against (context/plans/067 and 068). The model gives allocations() and
 * collectableAmount(), and has the columns received_amount, received_ait, received_vat, settled_amount and
 * excess_amount. received_amount is money only.
 */
trait HasBillCollections
{
    /** What receipts have covered of a bill, as SQL. Money above the bill is not part of it. */
    public const COVERED_SQL = 'received_amount + received_ait + received_vat + settled_amount - excess_amount';

    abstract public function collectableAmount(): float;

    public function coveredAmount(): float
    {
        return round(
            (float) $this->received_amount + (float) $this->received_ait + (float) $this->received_vat
            + (float) $this->settled_amount - (float) $this->excess_amount,
            2
        );
    }

    /** Still collectable on this bill. */
    protected function balance(): Attribute
    {
        return Attribute::get(fn () => round($this->collectableAmount() - $this->coveredAmount(), 2));
    }

    /** "Excess", "Partial", "Settled", "Paid", or null while nothing is collected. */
    public function collectionState(): ?string
    {
        if ((float) $this->excess_amount > 0) {
            return 'Excess';
        }

        $covered = $this->coveredAmount();

        if ($this->balance > 0) {
            return $covered > 0 ? 'Partial' : null;
        }

        if ((float) $this->settled_amount > 0) {
            return 'Settled';
        }

        return $covered > 0 ? 'Paid' : null;
    }

    /**
     * Why a bill with money receipts cannot be saved with this currency and total, as [input, message], or null.
     * Call inside the transaction that saves the bill, on a locked bill.
     *
     * @return array{0: string, 1: string}|null
     */
    public function receiptedChangeProblem(string $currency, float $newTotal): ?array
    {
        if (! $this->allocations()->exists()) {
            return null;
        }

        if ($currency !== $this->currency) {
            return ['currency', 'This bill has money receipts, so its currency cannot change.'];
        }

        if (round($newTotal - $this->coveredAmount(), 2) < 0) {
            return ['items', 'The bill total cannot be lower than '.number_format($this->coveredAmount(), 2).', already collected through money receipts.'];
        }

        return null;
    }

    /** Recalculate the cached collected amounts from the receipt allocations, the source of truth. */
    public function syncReceivedAmount(): void
    {
        $sums = (array) $this->allocations()->toBase()->selectRaw(
            'SUM(amount) as received_amount, SUM(ait_amount) as received_ait, SUM(vat_amount) as received_vat, '
            .'SUM(settled_amount) as settled_amount, SUM(excess_amount) as excess_amount'
        )->first();

        // A collection does not change the bill itself. Keeping updated_at stops a posted bill from showing as changed.
        static::withoutTimestamps(fn () => $this->forceFill(array_map(fn ($sum) => round((float) $sum, 2), $sums))->save());
    }
}
