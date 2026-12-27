<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsSupplierPaymentAllocation extends Model
{
    protected $table = 'nas_freights_supplier_payment_allocations';

    protected $fillable = [
        'payment_id', 'bill_id', 'booking_id', 'amount', 'ait_amount', 'vat_amount', 'settled_amount', 'excess_amount', 'is_settled',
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(NasFreightsSupplierPayment::class, 'payment_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(NasFreightsSupplierBill::class, 'bill_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsBooking::class, 'booking_id');
    }
}
