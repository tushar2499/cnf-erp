<?php

namespace App\Http\Requests\NasFreights\ImportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class EditImportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.import-money-receipt.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
