<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;

class NasFreightsCustomerBillItem extends Model
{
    protected $table = 'nas_freights_customer_bill_items';

    protected $fillable = [
        'bill_id', 'booking_id', 'booking_item_id',
        'booking_date', 'delivery_date',
        'item_code', 'item_name', 'location',
        'b_qty', 'd_qty', 'due_qty', 'demurrage_day', 'demurrage_amount',
        'price', 'disc_percent', 'discount',
        'ait_percent', 'ait_amount', 'vat_amount', 'tds_amount',
        'line_amount', 'note',
    ];

    /**
     * Row amount before VAT (price base + AIT)
     *
     * `line_amount` already includes the row's VAT, so print formats that list VAT
     * separately in their summary must foot rows on this figure instead.
     */
    public function getNetAmountAttribute(): float
    {
        return round((float) $this->line_amount - (float) $this->vat_amount, 2);
    }

    /**
     * Row VAT, also for rows that do not store it
     *
     * Rows saved with per-row VAT hold it in `vat_amount`. Older and imported rows hold none,
     * so it is worked out from the bill's VAT %.
     */
    public function vatAmountAt(float $billVatPercent): float
    {
        $rowVat = (float) $this->vat_amount;

        return $rowVat > 0 ? $rowVat : round($this->net_amount * $billVatPercent / 100, 2);
    }

    public function bill()
    {
        return $this->belongsTo(NasFreightsCustomerBill::class, 'bill_id');
    }

    public function booking()
    {
        return $this->belongsTo(NasFreightsBooking::class, 'booking_id');
    }

    public function bookingItem()
    {
        return $this->belongsTo(NasFreightsBookingItem::class, 'booking_item_id');
    }
}
