<?php

namespace App\Http\Requests\NasFreights\ExportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class EditExportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.export-money-receipt.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
