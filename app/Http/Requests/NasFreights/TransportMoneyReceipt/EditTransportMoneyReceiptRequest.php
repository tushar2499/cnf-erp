<?php

namespace App\Http\Requests\NasFreights\TransportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class EditTransportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.money-receipt.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
