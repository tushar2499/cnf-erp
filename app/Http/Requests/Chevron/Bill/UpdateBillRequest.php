<?php

namespace App\Http\Requests\Chevron\Bill;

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

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit bills.');
    }
}
