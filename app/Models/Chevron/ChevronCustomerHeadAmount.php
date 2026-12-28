<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The fixed amount a customer is billed for one bill expense head (context/plans/025), for one case or, with a
 * blank case, always. The amount is for the whole consignment or for each container after the free ones, and can
 * carry a VAT percentage (context/plans/093).
 *
 * @property int $id
 * @property int $customer_id
 * @property int $sort_order
 * @property int $expense_head_id
 * @property ?string $case_label
 * @property string $amount
 * @property string $charge_basis
 * @property int $free_containers
 * @property ?string $vat_rate
 * @property ?string $note
 */
class ChevronCustomerHeadAmount extends Model
{
    use HasAuditUsers;

    public const BASIS_CONSIGNMENT = 'consignment';

    public const BASIS_CONTAINER = 'container';

    public const BASES = [self::BASIS_CONSIGNMENT => 'Consignment', self::BASIS_CONTAINER => 'Container'];

    protected $fillable = [
        'customer_id', 'sort_order', 'expense_head_id', 'case_label', 'amount', 'charge_basis', 'free_containers',
        'vat_rate', 'note',
    ];

    protected $attributes = ['charge_basis' => self::BASIS_CONSIGNMENT, 'free_containers' => 0];

    /** The customer's edit form needs the row and the name of its head only. */
    protected $hidden = ['customer_id', 'sort_order', 'created_by', 'updated_by', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['free_containers' => 'integer', 'vat_rate' => 'decimal:2'];
    }

    public function isPerContainer(): bool
    {
        return $this->charge_basis === self::BASIS_CONTAINER;
    }

    /**
     * How the amount is counted, in words: "per container after 1". Null for a charge of the whole consignment.
     */
    public function basisText(): ?string
    {
        if (! $this->isPerContainer()) {
            return null;
        }

        return 'per container'.($this->free_containers > 0 ? ' after '.$this->free_containers : '');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(ChevronCustomer::class, 'customer_id');
    }

    public function expenseHead(): BelongsTo
    {
        return $this->belongsTo(ChevronExpenseHead::class, 'expense_head_id');
    }
}
