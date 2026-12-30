<?php

namespace App\Http\Requests\Chevron\MoneyRefund;

use Illuminate\Foundation\Http\FormRequest;

class ViewMoneyRefundVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.money-refund.list');
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view money refunds.');
    }
}
