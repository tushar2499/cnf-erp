<?php

namespace App\Http\Requests\NasFreights\ExportMoneyReceipt;

class UpdateExportMoneyReceiptRequest extends StoreExportMoneyReceiptRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.export-money-receipt.edit');
    }
}
