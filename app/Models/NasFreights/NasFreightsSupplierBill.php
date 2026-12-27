<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use App\Models\Concerns\HasBillCollections;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The collected columns of HasBillCollections hold what we have paid to the supplier (context/plans/083).
 */
class NasFreightsSupplierBill extends Model
{
    use HasAuditUsers;
    use HasBillCollections {
        syncReceivedAmount as syncPaidAmounts;
    }

    protected $table = 'nas_freights_supplier_bills';

    protected $fillable = [
        'pay_order_no', 'from_date', 'to_date',
        'supplier_id', 'supplier_name',
        'bill_date', 'invoice_no', 'payment_date', 'money_receipt_no', 'money_receipt_date',
        'bill_by', 'note',
        'branch_id', 'total_amount', 'status', 'entry_by',
    ];

    protected $casts = [
        'from_date'          => 'date',
        'to_date'            => 'date',
        'bill_date'          => 'date',
        'payment_date'       => 'date',
        'money_receipt_date' => 'date',
    ];

    public function items()
    {
        return $this->hasMany(NasFreightsSupplierBillItem::class, 'bill_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(NasFreightsSupplierPaymentAllocation::class, 'bill_id');
    }

    /**
     * The payments made on this bill, oldest first
     *
     * @return Collection<int, NasFreightsSupplierPayment>
     */
    public function payments(): Collection
    {
        return $this->allocations->pluck('payment')->filter()->unique('id')->sortBy('id')->values();
    }

    public function collectableAmount(): float
    {
        return round((float) $this->total_amount, 2);
    }

    /** Supplier bills are in Taka only. */
    protected function currency(): Attribute
    {
        return Attribute::get(fn () => 'BDT');
    }

    /** The first job number of the bill's rows, with "+N" for the other jobs. */
    public function jobRefNo(): ?string
    {
        $numbers = $this->items->map(fn (NasFreightsSupplierBillItem $item) => $item->booking?->job_no)->filter()->unique()->values();

        if ($numbers->isEmpty()) {
            return null;
        }

        return $numbers->count() > 1 ? $numbers->first().' +'.($numbers->count() - 1) : $numbers->first();
    }

    /** A confirmed bill is "Paid" while nothing is left to pay on it, and "Approved" otherwise. */
    public function syncReceivedAmount(): void
    {
        $this->syncPaidAmounts();

        if (in_array($this->status, ['Approved', 'Paid'], true)) {
            $status = $this->coveredAmount() > 0 && $this->balance <= 0 ? 'Paid' : 'Approved';

            if ($status === $this->status) {
                return;
            }

            // The user is stamped; updated_at stays, so a posted bill does not show as changed.
            static::withoutTimestamps(fn () => $this->forceFill(['status' => $status, 'updated_by' => auth()->id() ?? $this->updated_by])->save());
        }
    }

    public static function generatePayOrderNo(): string
    {
        $max = static::lockForUpdate()->max(
            DB::raw('CAST(SUBSTRING(pay_order_no, 5) AS UNSIGNED)')
        );

        return 'SPO-'.str_pad(($max ?? 0) + 1, 6, '0', STR_PAD_LEFT);
    }
}
