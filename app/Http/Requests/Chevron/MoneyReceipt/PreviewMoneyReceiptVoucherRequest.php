<?php

namespace App\Http\Requests\Chevron\MoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class PreviewMoneyReceiptVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.money-receipt.post-voucher');
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to post money receipt vouchers.');
    }
}
