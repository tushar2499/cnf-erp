<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsFreightImportBookingBillItem extends Model
{
    protected $table = 'nas_freights_freight_import_booking_bill_items';

    protected $fillable = ['bill_id', 'name', 'note', 'quantity', 'rate', 'amount', 'amount_bdt', 'sort_order'];

    protected function casts(): array
    {
        return [
            'quantity'   => 'decimal:3',
            'rate'       => 'decimal:2',
            'amount'     => 'decimal:2',
            'amount_bdt' => 'decimal:2',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightImportBookingBill::class, 'bill_id');
    }
}
