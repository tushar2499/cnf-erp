<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The fixed amount a customer is billed for one bill expense head (context/plans/025), for one case or, with a
 * blank case, always.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $sort_order
 * @property int $expense_head_id
 * @property ?string $case_label
 * @property string $amount
 * @property ?string $note
 */
class ChevronCustomerHeadAmount extends Model
{
    use HasAuditUsers;

    protected $fillable = ['customer_id', 'sort_order', 'expense_head_id', 'case_label', 'amount', 'note'];

    /** The customer's edit form needs the row and the name of its head only. */
    protected $hidden = ['customer_id', 'sort_order', 'created_by', 'updated_by', 'created_at', 'updated_at'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(ChevronCustomer::class, 'customer_id');
    }

    public function expenseHead(): BelongsTo
    {
        return $this->belongsTo(ChevronExpenseHead::class, 'expense_head_id');
    }
}
