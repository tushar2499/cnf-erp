<?php

namespace App\Http\Requests\Chevron\Bill;

use App\Models\Chevron\ChevronBill;
use Illuminate\Validation\Rules\Unique;

/**
 * Same rules as creating a bill, with the edit permission.
 */
class UpdateBillRequest extends StoreBillRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.bill.edit');
    }

    /**
     * A bill already saved at 0 without rows, as the statement import saves a net amount of 0, can be saved again.
     */
    protected function mayHaveNoAmount(): bool
    {
        $bill = $this->route('bill');

        return $bill instanceof ChevronBill && (float) $bill->sub_total === 0.0 && $bill->items()->doesntExist();
    }

    /**
     * The saved job and type stay allowed: some bills imported from paper share them.
     *
     * @return list<Unique>
     */
    protected function oneBillPerJobType(): array
    {
        $bill = $this->route('bill');

        if ($bill instanceof ChevronBill && (int) $this->input('job_id') === (int) $bill->job_id && $this->input('bill_type') === $bill->bill_type) {
            return [];
        }

        return parent::oneBillPerJobType();
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit bills.');
    }
}
