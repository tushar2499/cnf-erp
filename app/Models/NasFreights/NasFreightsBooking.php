<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class NasFreightsBooking extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_freights_bookings';

    protected $fillable = [
        'job_no', 'booking_prefix', 'sales_type',
        'sales_person_id', 'sales_person_name',
        'job_date', 'goods_name',
        'customer_id', 'customer_name', 'delivery_address',
        'lc_no', 'invoice_no', 'delivery_date', 'po_number',
        'cover_van_no', 'note',
        'qty', 'qty_unit', 'net_weight', 'weight_unit',
        'tds_section', 'tds_percent', 'tds_amount',
        'vat_percent', 'vat_amount',
        'ait_percent', 'ait_amount',
        'total_amount', 'discount', 'forfeited_amount',
        'status', 'delivery_status', 'entry_by', 'branch_id',
    ];

    protected $casts = [
        'job_date'      => 'date',
        'delivery_date' => 'date',
    ];

    public function branch()
    {
        return $this->belongsTo(NasFreightsBranch::class, 'branch_id');
    }

    public function items()
    {
        return $this->hasMany(NasFreightsBookingItem::class, 'booking_id');
    }

    public function products()
    {
        return $this->hasMany(NasFreightsBookingProduct::class, 'booking_id');
    }

    /**
     * Show-page URL for a bill row; null when this user cannot open the booking
     */
    public function openUrl(): ?string
    {
        $canOpen = (int) $this->branch_id === (int) session('nas_freights_branch_id')
            && auth()->user()?->hasPermission('freight.booking.view');

        return $canOpen ? route('nas-freights.bookings.show', $this) : null;
    }

    public static function generateJobNo(int $branchId): string
    {
        $branch = NasFreightsBranch::find($branchId);
        $code = $branch?->code ?? 'XX';
        $year = now()->year;
        $prefix = "TMS-{$code}-{$year}-";

        $max = static::where('job_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->max(DB::raw('CAST(SUBSTRING(job_no, '.(strlen($prefix) + 1).') AS UNSIGNED)'));

        return $prefix.str_pad(($max ?? 0) + 1, 7, '0', STR_PAD_LEFT);
    }

    public static function bookingPrefixes(): array
    {
        return ['CORPORATE_SALES', 'SPECIAL_SALES'];
    }

    public static function salesTypes(): array
    {
        return ['DISTRIBUTION', 'EXPORT', 'IMPORT', 'LOCAL'];
    }

    public static function qtyUnits(): array
    {
        return ['PCS', 'BOX', 'BAG', 'KG', 'TON', 'LITER', 'DRUM', 'CARTON', 'PALLET', 'BALES'];
    }

    public static function weightUnits(): array
    {
        return ['KG', 'TON', 'MT', 'LB', 'PALLET', 'BALES'];
    }

    public static function deliveryStatuses(): array
    {
        return ['Pending', 'Partially Delivered', 'Fully Delivered'];
    }
}
