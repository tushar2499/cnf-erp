<?php

namespace App\Models\NasFreights;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsTransportMoneyReceiptItem extends Model
{
    protected $table = 'nas_freights_transport_money_receipt_items';

    protected $fillable = [
        'receipt_id', 'payment_type', 'bank_id', 'cheque_card_holder', 'cheque_card_no', 'amount', 'cheque_date',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'cheque_date' => 'date'];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(NasFreightsTransportMoneyReceipt::class, 'receipt_id');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(NasFreightsBank::class, 'bank_id');
    }
}
