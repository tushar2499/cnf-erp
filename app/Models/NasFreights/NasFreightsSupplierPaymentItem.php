<?php

namespace App\Models\NasFreights;

use App\Models\Accounting\AccFund;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NasFreightsSupplierPaymentItem extends Model
{
    protected $table = 'nas_freights_supplier_payment_items';

    protected $fillable = [
        'payment_id', 'payment_type', 'fund_id', 'cheque_card_holder', 'cheque_card_no', 'amount', 'cheque_date',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'cheque_date' => 'date'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(NasFreightsSupplierPayment::class, 'payment_id');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(AccFund::class, 'fund_id');
    }
}
