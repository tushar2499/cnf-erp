<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;

class ChevronExpenseHead extends Model
{
    use HasAuditUsers;

    protected $fillable = ['name', 'expense_category_id', 'is_bill', 'is_job', 'type', 'amount', 'is_active', 'is_customs_duty', 'is_less_e_payment'];

    protected function casts(): array
    {
        return [
            'is_bill'           => 'boolean',
            'is_job'            => 'boolean',
            'is_active'         => 'boolean',
            'is_customs_duty'   => 'boolean',
            'is_less_e_payment' => 'boolean',
            'amount'            => 'decimal:2',
        ];
    }

    /**
     * The one head marked as Customs Duty, or null while none is marked.
     */
    public static function customsDutyId(): ?int
    {
        return static::query()->where('is_customs_duty', true)->value('id');
    }

    /**
     * Whether the Beximco rule counts a row of this head as Customs Duty: the marked head, and any head named as
     * customs duty, so the Less E-Payment row comes whichever of those the biller picks (context/plans/052).
     */
    public function isCustomsDuty(): bool
    {
        return ! $this->is_less_e_payment
            && ($this->is_customs_duty || preg_match('/^\s*CUSTOMS?\s+DUTY/i', (string) $this->name) === 1);
    }

    /**
     * @return array<int, int>
     */
    public static function customsDutyIds(): array
    {
        return static::query()
            ->where(fn ($query) => $query->where('is_customs_duty', true)->orWhere('name', 'like', '%CUSTOM%'))
            ->get(['id', 'name', 'is_customs_duty', 'is_less_e_payment'])
            ->filter->isCustomsDuty()
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * The one head marked as Less E-Payment, or null while none is marked.
     */
    public static function lessEPayment(): ?self
    {
        return static::query()->where('is_less_e_payment', true)->first();
    }

    protected static function booted(): void
    {
        static::creating(function (ChevronExpenseHead $head) {
            $head->applyCategoryApplicability();
        });
    }

    /**
     * Derive the bill/job flags from the linked category when they are not
     * explicitly provided (e.g. imports and API-created heads).
     */
    public function applyCategoryApplicability(): void
    {
        if ($this->is_bill !== null || $this->is_job !== null) {
            return;
        }

        $category = $this->expenseCategory;

        if (! $category || (! $category->is_bill && ! $category->is_job)) {
            return;
        }

        $this->is_bill = $category->is_bill;
        $this->is_job = $category->is_job;
    }

    public function applicabilityBadge(): string
    {
        if ($this->is_bill && $this->is_job) {
            return '<span class="badge bg-info text-white">Bill & Job</span>';
        }
        if ($this->is_bill) {
            return '<span class="badge text-white" style="background-color:#0891b2">Bill</span>';
        }
        if ($this->is_job) {
            return '<span class="badge bg-primary">Job</span>';
        }

        return '<span class="badge bg-secondary">None</span>';
    }

    public function expenseCategory()
    {
        return $this->belongsTo(ChevronExpenseCategory::class, 'expense_category_id');
    }

    public function employees()
    {
        return $this->belongsToMany(Employee::class, 'chevron_expense_head_employees', 'expense_head_id', 'employee_id');
    }
}
