<?php

namespace App\Http\Requests\NasFreights\ImportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class DestroyImportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.import-money-receipt.delete');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
