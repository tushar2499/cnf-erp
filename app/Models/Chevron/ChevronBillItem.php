<?php

namespace App\Models\Chevron;

use App\Services\Chevron\BillReceiptable;
use Illuminate\Database\Eloquent\Model;

class ChevronBillItem extends Model
{
    protected $fillable = [
        'bill_id', 'expense_category_id', 'expense_head_id', 'amount', 'apply_vat', 'receiptable', 'note', 'rate', 'qty',
    ];

    /**
     * The saved value, else the rule of the bill format the item is shown in.
     */
    public function isReceiptable(?string $format): bool
    {
        $value = $this->receiptable
            ?: BillReceiptable::fromRule($format, $this->expenseHead?->name, $this->expenseCategory?->name);

        return $value === BillReceiptable::YES;
    }

    protected function casts(): array
    {
        return [
            'rate'      => 'decimal:2',
            'qty'       => 'decimal:3',
            'apply_vat' => 'boolean',
        ];
    }

    public function expenseCategory()
    {
        return $this->belongsTo(ChevronExpenseCategory::class, 'expense_category_id');
    }

    public function expenseHead()
    {
        return $this->belongsTo(ChevronExpenseHead::class, 'expense_head_id');
    }
}
