<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsFreightReceiptAllocation extends Model
{
    protected $table = 'nas_freights_freight_receipt_allocations';

    protected $fillable = [
        'receipt_id', 'export_bill_id', 'import_bill_id', 'export_booking_id', 'import_booking_id',
        'amount', 'ait_amount', 'vat_amount', 'settled_amount', 'excess_amount', 'is_settled',
    ];

    protected function casts(): array
    {
        return [
            'amount'         => 'decimal:2',
            'ait_amount'     => 'decimal:2',
            'vat_amount'     => 'decimal:2',
            'settled_amount' => 'decimal:2',
            'excess_amount'  => 'decimal:2',
            'is_settled'     => 'boolean',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightReceipt::class, 'receipt_id');
    }

    public function exportBill(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightExportBookingBill::class, 'export_bill_id');
    }

    public function importBill(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightImportBookingBill::class, 'import_bill_id');
    }

    public function exportBooking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightExportBooking::class, 'export_booking_id');
    }

    public function importBooking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightBooking::class, 'import_booking_id');
    }
}
