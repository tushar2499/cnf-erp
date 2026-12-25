<?php

namespace App\Http\Requests\NasFreights\TransportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class LookupTransportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.money-receipt.list');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
