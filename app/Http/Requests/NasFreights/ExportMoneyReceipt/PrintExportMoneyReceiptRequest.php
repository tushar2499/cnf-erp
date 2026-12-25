<?php

namespace App\Http\Requests\NasFreights\ExportMoneyReceipt;

use Illuminate\Foundation\Http\FormRequest;

class PrintExportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.export-money-receipt.print');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
