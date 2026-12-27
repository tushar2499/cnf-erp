<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use App\Models\Concerns\HasBillCollections;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NasFreightsCustomerBill extends Model
{
    use HasAuditUsers;
    use HasBillCollections {
        syncReceivedAmount as syncCollectedAmounts;
    }

    protected $table = 'nas_freights_customer_bills';

    /** Bill list tabs: URL value => stored statuses (null = every status). */
    public const LIST_TABS = [
        'all'       => null,
        'pending'   => ['Draft', 'Submitted'],
        'confirmed' => ['Approved'],
        'collected' => ['Paid'],
    ];

    protected $fillable = [
        'bill_no', 'from_date', 'to_date',
        'customer_id', 'customer_name', 'customer_address',
        'bill_date', 'delivery_no', 'challan_no', 'delivery_type',
        'tds_percent', 'tds_amount',
        'ait_percent', 'ait_amount',
        'vat_percent', 'vat_amount', 'vat_on_ait',
        'bill_type', 'bill_by', 'print_format', 'note',
        'branch_id', 'sub_total', 'total_amount', 'status', 'entry_by',
    ];

    protected $casts = [
        'from_date'  => 'date',
        'to_date'    => 'date',
        'bill_date'  => 'date',
        'vat_on_ait' => 'boolean',
    ];

    public function items()
    {
        return $this->hasMany(NasFreightsCustomerBillItem::class, 'bill_id')->orderBy('delivery_date', 'asc');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(NasFreightsTransportMoneyReceiptAllocation::class, 'bill_id');
    }

    /**
     * The money receipts that collected on this bill, oldest first
     *
     * @return Collection<int, NasFreightsTransportMoneyReceipt>
     */
    public function moneyReceipts(): Collection
    {
        return $this->allocations->pluck('receipt')->filter()->unique('id')->sortBy('id')->values();
    }

    public function collectableAmount(): float
    {
        return round((float) $this->total_amount, 2);
    }

    /** Transport bills are in Taka only; the collection rules ask a bill for its currency. */
    protected function currency(): Attribute
    {
        return Attribute::get(fn () => 'BDT');
    }

    /** The first job number of the bill's rows, with "+N" for the other jobs. */
    public function jobRefNo(): ?string
    {
        $numbers = $this->items->map(fn (NasFreightsCustomerBillItem $item) => $item->booking?->job_no)->filter()->unique()->values();

        if ($numbers->isEmpty()) {
            return null;
        }

        return $numbers->count() > 1 ? $numbers->first().' +'.($numbers->count() - 1) : $numbers->first();
    }

    /** A confirmed bill is "Paid" while nothing is left to collect on it, and "Approved" otherwise. */
    public function syncReceivedAmount(): void
    {
        $this->syncCollectedAmounts();

        if (in_array($this->status, ['Approved', 'Paid'], true)) {
            $status = $this->coveredAmount() > 0 && $this->balance <= 0 ? 'Paid' : 'Approved';

            if ($status === $this->status) {
                return;
            }

            // The user is stamped; updated_at stays, so a posted bill does not show as changed.
            static::withoutTimestamps(fn () => $this->forceFill(['status' => $status, 'updated_by' => auth()->id() ?? $this->updated_by])->save());
        }
    }

    /**
     * Bill amount before VAT (price base + AIT), demurrage excluded
     *
     * Bills with per-row VAT hold it inside `sub_total`. Older and imported bills have no row VAT
     * and already store `sub_total` before VAT, so only the row VAT is taken out here. Never take
     * out the bill's own `vat_amount`: that would subtract VAT twice on those bills.
     */
    public function getNetAmountAttribute(): float
    {
        return round((float) $this->sub_total - (float) $this->items->sum('vat_amount'), 2);
    }

    /**
     * Demurrage of all rows
     */
    public function getDemurrageTotalAttribute(): float
    {
        return round((float) $this->items->sum('demurrage_amount'), 2);
    }

    public static function generateBillNo(int $branchId, string $deliveryType): string
    {
        $branch = NasFreightsBranch::find($branchId);
        $branchCode = $branch?->code ?? 'XX';
        $typeCode = match ($deliveryType) {
            'EXPORT'       => 'EX',
            'IMPORT'       => 'IM',
            'DISTRIBUTION' => 'DS',
            'LOCAL'        => 'LC',
            default        => 'DS',
        };
        $year = now()->year;
        $prefix = "NAS-L-{$branchCode}-{$typeCode}-{$year}-";

        // Shared sequence across all delivery types for this branch+year — match any
        // 2-char type code so LC/IM/EX/DS all draw from the same running number.
        $patterns = [
            "NAS-L-{$branchCode}-__-{$year}-",
            "NAS-F-{$branchCode}-__-{$year}-",
            "NASF-{$branchCode}-__-{$year}-",
            "BILL-{$branchCode}-__-{$year}-",
        ];

        $max = 0;
        foreach ($patterns as $p) {
            $n = static::where('bill_no', 'like', $p.'%')
                ->lockForUpdate()
                ->max(DB::raw('CAST(SUBSTRING(bill_no, '.(strlen($p) + 1).') AS UNSIGNED)'));
            $max = max($max, (int) $n);
        }

        return $prefix.str_pad($max + 1, 7, '0', STR_PAD_LEFT);
    }

    public static function deliveryTypes(): array
    {
        return ['DISTRIBUTION', 'EXPORT', 'IMPORT', 'LOCAL'];
    }

    public static function billTypes(): array
    {
        return ['COVER VAN', 'PICKUP', 'SE COVERED VAN', 'TRUCK'];
    }

    public const DEFAULT_PRINT_FORMAT = 'general';

    /**
     * Print formats a bill can be issued in, keyed by slug
     *
     * Each slug maps to the Blade view `nas-freights.customer-bills.print-{slug}`.
     * To add a format: add it here and create that view.
     *
     * @return array<string, string>
     */
    public static function printFormats(): array
    {
        return [
            'general' => 'General',
            'renata'  => 'Renata',
        ];
    }

    /**
     * Blade view that prints this bill
     *
     * Falls back to the default format when the stored slug is unknown or its view is missing.
     */
    public function printViewName(): string
    {
        $view = 'nas-freights.customer-bills.print-'.$this->print_format;

        if (array_key_exists((string) $this->print_format, static::printFormats()) && view()->exists($view)) {
            return $view;
        }

        return 'nas-freights.customer-bills.print-'.static::DEFAULT_PRINT_FORMAT;
    }
}
