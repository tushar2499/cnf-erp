<?php

namespace App\Http\Requests\NasFreights\ExportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class CreateExportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.export-money-receipt.create');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
