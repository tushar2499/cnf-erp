<?php

namespace App\Models\NasFreights;

use App\Models\Accounting\AccFund;
use App\Models\Concerns\HasAuditUsers;
use App\Models\Concerns\HasBillCollections;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A bill of a freight import booking/job. A job can have several: only one may be without a
 * Bill Ref and a Job No prefix, every other one carries at least one of them.
 */
class NasFreightsFreightImportBookingBill extends Model
{
    use HasAuditUsers;
    use HasBillCollections;

    /** What the form puts in an extra bill's Bill Ref and Job No. The user can change both. */
    public const EXTRA_BILL_PREFIX_REF = '_PB';

    public const EXTRA_BILL_PREFIX_JOB = '_PJ';

    protected $table = 'nas_freights_freight_import_booking_bills';

    protected $fillable = [
        'bill_no', 'freight_booking_id', 'branch_id', 'bill_prefix_ref', 'bill_prefix_job',
        'bill_date', 'attention', 'designation', 'fund_id', 'currency', 'exchange_rate',
        'total_amount', 'total_bdt_amount', 'vat_title', 'vat_amount', 'vat_amount_bdt', 'status', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'bill_date'        => 'date',
            'exchange_rate'    => 'decimal:4',
            'total_amount'     => 'decimal:2',
            'total_bdt_amount' => 'decimal:2',
            'vat_amount'       => 'decimal:2',
            'vat_amount_bdt'   => 'decimal:2',
        ];
    }

    /** Money receipt rows collected against this bill (context/plans/068). */
    public function allocations(): HasMany
    {
        return $this->hasMany(NasFreightsImportMoneyReceiptAllocation::class, 'bill_id');
    }

    public function collectableAmount(): float
    {
        return $this->totalWithVat();
    }

    /** Bill total including VAT, in the bill currency. */
    public function totalWithVat(): float
    {
        return round((float) $this->total_amount + (float) $this->vat_amount, 2);
    }

    /** Bill total including VAT, in BDT. */
    public function totalWithVatBdt(): float
    {
        return round((float) $this->total_bdt_amount + (float) $this->vat_amount_bdt, 2);
    }

    public function freightBooking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightBooking::class, 'freight_booking_id');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(AccFund::class, 'fund_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(NasFreightsBranch::class, 'branch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NasFreightsFreightImportBookingBillItem::class, 'bill_id')->orderBy('sort_order');
    }

    /** No Bill Ref and no Job No prefix: the job's one bill that is not a partial bill. */
    public function isPlain(): bool
    {
        return blank($this->bill_prefix_ref) && blank($this->bill_prefix_job);
    }

    /** The bill number as printed: with this bill's own Bill Ref prefix. */
    public function billRefNo(): string
    {
        return $this->bill_no.$this->bill_prefix_ref;
    }

    /** The job number with this bill's own Job prefix. Null when the bill has no job. */
    public function jobRefNo(): ?string
    {
        $jobNo = $this->freightBooking?->freight_booking_no;

        return $jobNo === null ? null : $jobNo.$this->bill_prefix_job;
    }

    public static function generateBillNo(): string
    {
        $prefix = 'FIB-BILL-'.now()->format('Y').'-';
        $last = static::lockForUpdate()
            ->where('bill_no', 'like', $prefix.'%')
            ->max(DB::raw('CAST(SUBSTRING(bill_no, '.(strlen($prefix) + 1).') AS UNSIGNED)'));

        return $prefix.str_pad(($last ?? 0) + 1, 4, '0', STR_PAD_LEFT);
    }
}
