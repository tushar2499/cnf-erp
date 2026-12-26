<?php

namespace App\Models\Chevron;

use App\Models\Accounting\AccFund;
use Illuminate\Database\Eloquent\Model;

class ChevronMoneyReceiptItem extends Model
{
    protected $fillable = [
        'receipt_id', 'payment_type', 'fund_id', 'account_no',
        'cheque_card_holder', 'cheque_card_no', 'amount', 'cheque_date',
    ];

    protected function casts(): array
    {
        return ['cheque_date' => 'date'];
    }

    public function account()
    {
        return $this->belongsTo(AccFund::class, 'fund_id');
    }

    public function receipt()
    {
        return $this->belongsTo(ChevronMoneyReceipt::class, 'receipt_id');
    }
}
