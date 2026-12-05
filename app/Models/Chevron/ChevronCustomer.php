<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ChevronCustomer extends Model
{
    use HasAuditUsers;

    protected $fillable = [
        'id_prefix', 'customer_id', 'name', 'branch_id', 'owner_name',
        'address', 'phone', 'fax', 'mobile', 'email', 'sales_person',
        'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid',
        'contact_person_details', 'country', 'division', 'district',
        'city', 'region', 'customer_id_reference', 'postal_code',
        'pay_type', 'portal_password', 'status', 'taxscope',
        'discount', 'commission', 'credit_limit', 'limit_days',
        'security_deposit', 'maturity_days', 'prefix',
    ];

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
     * Recalculate the stored `advance_balance` (total advance across all branches: Advance receipts minus
     * "Advance Adjustment" rows used on Bill receipts and advance applied directly on bills). The column is maintained by the system only, so it is
     * deliberately not mass assignable. Call inside the transaction that changed the receipts.
     */
    public static function refreshAdvanceBalance(int $customerId): float
    {
        $received = (float) ChevronMoneyReceipt::where('party_id', $customerId)
            ->where('receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE)
            ->sum('total_amount');

        $adjusted = (float) ChevronMoneyReceiptItem::where('payment_type', ChevronMoneyReceipt::ADVANCE_ADJUSTMENT)
            ->whereHas('receipt', fn ($q) => $q->where('party_id', $customerId)->where('receipt_type', ChevronMoneyReceipt::TYPE_BILL))
            ->sum('amount');

        $appliedOnBills = (float) ChevronBill::where('customer_id', $customerId)->sum('advance_amount');

        $balance = round($received - $adjusted - $appliedOnBills, 2);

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
