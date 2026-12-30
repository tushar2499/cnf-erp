<?php

namespace App\Http\Requests\Chevron\MoneyRefund;

class UpdateMoneyRefundRequest extends StoreMoneyRefundRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.money-refund.edit');
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit money refunds.');
    }
}
