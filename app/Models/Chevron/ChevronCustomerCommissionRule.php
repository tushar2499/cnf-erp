<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a customer's commission (context/plans/026): for a condition (case; blank means every bill) and a
 * base value, the bill whose value is up to `up_to` (blank: no limit) gets a rate % or a fixed amount, never both.
 * The lines of one condition are the bands of one rule. They are read by `up_to`, not by `sort_order`.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $sort_order
 * @property ?string $case_label
 * @property string $base INVOICE VALUE or ASSESSABLE
 * @property ?string $up_to
 * @property ?string $rate
 * @property ?string $fixed_amount
 * @property ?string $min_amount Raises a rate result to at least this amount.
 * @property bool $is_sliced The rates of the bands of this condition apply to the part of the value inside each band.
 */
class ChevronCustomerCommissionRule extends Model
{
    use HasAuditUsers;

    protected $fillable = ['customer_id', 'sort_order', 'case_label', 'base', 'up_to', 'rate', 'fixed_amount', 'min_amount', 'is_sliced'];

    /** The customer's edit form needs the line only. */
    protected $hidden = ['customer_id', 'sort_order', 'created_by', 'updated_by', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['is_sliced' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(ChevronCustomer::class, 'customer_id');
    }
}
