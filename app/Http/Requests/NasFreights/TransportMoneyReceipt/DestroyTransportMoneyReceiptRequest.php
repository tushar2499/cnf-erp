<?php

namespace App\Http\Requests\NasFreights\TransportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class DestroyTransportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.money-receipt.delete');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
