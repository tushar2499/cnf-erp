<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One billing note of a customer: Charge, When, Then. Free text, shown on the bill page as a guide.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $sort_order
 * @property ?string $charge
 * @property ?string $applies_when
 * @property string $instruction
 */
class ChevronCustomerBillRule extends Model
{
    use HasAuditUsers;

    protected $fillable = ['customer_id', 'sort_order', 'charge', 'applies_when', 'instruction'];

    /** The customer's edit form and the bill page need the id and the three texts only. */
    protected $hidden = ['customer_id', 'sort_order', 'created_by', 'updated_by', 'created_at', 'updated_at'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(ChevronCustomer::class, 'customer_id');
    }
}
