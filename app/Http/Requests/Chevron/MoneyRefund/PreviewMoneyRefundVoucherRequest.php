<?php

namespace App\Http\Requests\Chevron\MoneyRefund;

use Illuminate\Foundation\Http\FormRequest;

class PreviewMoneyRefundVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.money-refund.post-voucher');
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to post money refund vouchers.');
    }
}
