<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use App\Services\Chevron\CustomerPrefix;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ChevronCustomer extends Model
{
    use HasAuditUsers;

    protected $fillable = [
        'id_prefix', 'customer_id', 'code', 'bill_format', 'name', 'branch_id', 'owner_name',
        'address', 'phone', 'fax', 'mobile', 'email', 'sales_person',
        'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid',
        'contact_person_details', 'country', 'division', 'district',
        'city', 'region', 'customer_id_reference', 'postal_code',
        'pay_type', 'portal_password', 'status', 'taxscope',
        'discount', 'commission', 'credit_limit', 'limit_days',
        'security_deposit', 'maturity_days', 'prefix', 'round_bill_types',
    ];

    protected function casts(): array
    {
        return [
            'round_bill_types' => 'array',
        ];
    }

    /**
     * Every customer has a prefix of its own (context/plans/048). The customer form asks for it; the imports that make
     * customers get it here.
     */
    protected static function booted(): void
    {
        static::creating(function (self $customer): void {
            $customer->prefix = CustomerPrefix::orMake($customer->prefix, (string) $customer->name);
        });
    }

    public function branch()
    {
        return $this->belongsTo(ChevronBranch::class, 'branch_id');
    }

    /**
     * The customer's billing notes in the order the user set. They are a guide on the bill page, nothing is enforced.
     *
     * @return HasMany<ChevronCustomerBillRule, $this>
     */
    public function billRules(): HasMany
    {
        return $this->hasMany(ChevronCustomerBillRule::class, 'customer_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Make the saved rules match the posted list, in its order. A row with an id is that rule, a row without one is new,
     * and a saved rule that is not posted is deleted. A rule whose text did not change is not written, so its
     * "updated by" keeps naming the last real edit. Call inside the transaction that saves the customer.
     *
     * @param  list<array{id?: int|string|null, charge?: ?string, applies_when?: ?string, instruction?: ?string}>  $rows
     * @return bool Whether any rule was added, changed, moved or deleted.
     */
    public function syncBillRules(array $rows): bool
    {
        $saved = $this->billRules()->get()->keyBy('id');
        $kept = [];
        $changed = false;

        foreach (array_values($rows) as $position => $row) {
            $rule = $saved->get((int) ($row['id'] ?? 0)) ?? new ChevronCustomerBillRule(['customer_id' => $this->id]);
            $isNew = ! $rule->exists;

            $rule->saveWithAudit([
                'sort_order'   => $position,
                'charge'       => filled($row['charge'] ?? null) ? trim($row['charge']) : null,
                'applies_when' => filled($row['applies_when'] ?? null) ? trim($row['applies_when']) : null,
                'instruction'  => trim((string) ($row['instruction'] ?? '')),
            ]);

            $changed = $changed || $isNew || $rule->wasChanged();
            $kept[] = $rule->id;
        }

        $removed = $saved->keys()->diff($kept);

        if ($removed->isNotEmpty()) {
            $this->billRules()->whereIn('id', $removed->all())->delete();
            $changed = true;
        }

        return $changed;
    }

    /**
     * The customer's commission lines in the order the user set (context/plans/026).
     *
     * @return HasMany<ChevronCustomerCommissionRule, $this>
     */
    public function commissionRules(): HasMany
    {
        return $this->hasMany(ChevronCustomerCommissionRule::class, 'customer_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The customer's fixed amounts per bill expense head in the order the user set (context/plans/025).
     *
     * @return HasMany<ChevronCustomerHeadAmount, $this>
     */
    public function headAmounts(): HasMany
    {
        return $this->hasMany(ChevronCustomerHeadAmount::class, 'customer_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Make the saved commission lines match the posted list, in its order, the way syncBillRules does for notes.
     * A row with an id is that line of this customer, a row without one (or with an id of another customer's line)
     * is new, and a saved line that is not posted is deleted. Call inside the transaction that saves the customer.
     *
     * @param  list<array{id?: int|string|null, case_label?: ?string, base?: ?string, up_to?: mixed, rate?: mixed, fixed_amount?: mixed, min_amount?: mixed, is_sliced?: mixed}>  $rows
     * @return bool Whether any line was added, changed, moved or deleted.
     */
    public function syncCommissionRules(array $rows): bool
    {
        return $this->syncRowsById(
            $this->commissionRules(),
            $rows,
            fn (array $row, int $position): array => [
                'sort_order'   => $position,
                'case_label'   => $this->textOrNull($row['case_label'] ?? null),
                'base'         => (string) ($row['base'] ?? ''),
                'up_to'        => $this->amountOrNull($row['up_to'] ?? null),
                'rate'         => $this->amountOrNull($row['rate'] ?? null),
                'fixed_amount' => $this->amountOrNull($row['fixed_amount'] ?? null),
                'min_amount'   => $this->amountOrNull($row['min_amount'] ?? null),
                'is_sliced'    => filter_var($row['is_sliced'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ],
        );
    }

    /**
     * Make the saved fixed head amounts match the posted list, in its order, the way syncBillRules does for notes.
     *
     * @param  list<array{id?: int|string|null, expense_head_id?: int|string|null, case_label?: ?string, amount?: mixed, charge_basis?: ?string, free_containers?: mixed, vat_rate?: mixed, note?: ?string}>  $rows
     * @return bool Whether any amount was added, changed, moved or deleted.
     */
    public function syncHeadAmounts(array $rows): bool
    {
        return $this->syncRowsById(
            $this->headAmounts(),
            $rows,
            function (array $row, int $position): array {
                $perContainer = ($row['charge_basis'] ?? null) === ChevronCustomerHeadAmount::BASIS_CONTAINER;

                return [
                    'sort_order'      => $position,
                    'expense_head_id' => (int) ($row['expense_head_id'] ?? 0),
                    'case_label'      => $this->textOrNull($row['case_label'] ?? null),
                    'amount'          => $this->amountOrNull($row['amount'] ?? null) ?? 0,
                    'charge_basis'    => $perContainer ? ChevronCustomerHeadAmount::BASIS_CONTAINER : ChevronCustomerHeadAmount::BASIS_CONSIGNMENT,
                    // Free containers only mean something for a charge counted by container
                    'free_containers' => $perContainer ? (int) ($row['free_containers'] ?? 0) : 0,
                    'vat_rate'        => $this->amountOrNull($row['vat_rate'] ?? null) ?: null,
                    'note'            => $this->textOrNull($row['note'] ?? null),
                ];
            },
        );
    }

    /**
     * Sync one set of child rows by id. Only rows of the relation are looked up, so an id that belongs to another
     * parent is a new row. An unchanged row is not written, so its "updated by" keeps naming the last real edit.
     *
     * @param  HasMany<Model, Model>  $relation
     * @param  list<array<string, mixed>>  $rows
     * @param  Closure(array<string, mixed>, int): array<string, mixed>  $values  Columns of a posted row at a position.
     * @return bool Whether any row was added, changed, moved or deleted.
     */
    private function syncRowsById(HasMany $relation, array $rows, Closure $values): bool
    {
        $saved = $relation->get()->keyBy('id');
        $kept = [];
        $changed = false;

        foreach (array_values($rows) as $position => $row) {
            $model = $saved->get((int) ($row['id'] ?? 0)) ?? $relation->make();
            $isNew = ! $model->exists;

            $model->saveWithAudit($values($row, $position));

            $changed = $changed || $isNew || $model->wasChanged();
            $kept[] = $model->getKey();
        }

        $removed = $saved->keys()->diff($kept);

        if ($removed->isNotEmpty()) {
            $relation->getRelated()->newQuery()->whereKey($removed->all())->delete();
            $changed = true;
        }

        return $changed;
    }

    private function textOrNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return filled($value) ? (string) $value : null;
    }

    private function amountOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    /**
     * Recalculate the stored `advance_balance` (total advance across all branches: Advance receipts minus
     * "Advance Adjustment" rows used on Bill receipts, advance applied directly on bills and money refunds). The column is maintained by the system only, so it is
     * deliberately not mass assignable. Call inside the transaction that changed the receipts.
     */
    public static function refreshAdvanceBalance(int $customerId): float
    {
        $received = (float) ChevronMoneyReceipt::where('party_id', $customerId)
            ->where('receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE)
            ->sum('total_amount');

        $received += (float) ChevronMoneyReceiptAllocation::whereHas('receipt', fn ($q) => $q->where('party_id', $customerId)->where('receipt_type', ChevronMoneyReceipt::TYPE_BILL))
            ->sum('excess_amount');

        $adjusted = (float) ChevronMoneyReceiptItem::where('payment_type', ChevronMoneyReceipt::ADVANCE_ADJUSTMENT)
            ->whereHas('receipt', fn ($q) => $q->where('party_id', $customerId)->where('receipt_type', ChevronMoneyReceipt::TYPE_BILL))
            ->sum('amount');

        $appliedOnBills = (float) ChevronBill::where('customer_id', $customerId)->sum('advance_amount');

        $refunded = (float) ChevronMoneyRefund::where('customer_id', $customerId)->sum('amount');

        $balance = round($received - $adjusted - $appliedOnBills - $refunded, 2);

        // A recalculation is not an edit: updated_at and updated_by must keep naming the last one.
        static::whereKey($customerId)->toBase()->update(['advance_balance' => $balance]);

        return $balance;
    }

    public static function generateCustomerId(string $prefix): string
    {
        $last = static::where('id_prefix', $prefix)->lockForUpdate()->max(
            DB::raw('CAST(SUBSTRING(customer_id, '.(strlen($prefix) + 1).') AS UNSIGNED)')
        );

        return $prefix.str_pad(($last ?? 0) + 1, 6, '0', STR_PAD_LEFT);
    }
}
