<?php

namespace App\Models\Chevron;

use App\Models\Accounting\AccFund;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment line of a money refund: how much left which account (context/plans/139).
 */
class ChevronMoneyRefundItem extends Model
{
    protected $fillable = [
        'refund_id', 'payment_type', 'fund_id', 'cheque_card_holder', 'cheque_card_no', 'amount', 'cheque_date',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'cheque_date' => 'date'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AccFund::class, 'fund_id');
    }
}
