<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsFreightBookingOtherCost extends Model
{
    protected $table = 'nas_freights_freight_booking_other_costs';

    protected $fillable = ['freight_booking_id', 'description', 'amount_bdt'];

    protected function casts(): array
    {
        return ['amount_bdt' => 'decimal:2'];
    }

    public function freightBooking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightBooking::class, 'freight_booking_id');
    }
}
