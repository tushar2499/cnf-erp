<?php

namespace App\Http\Requests\NasFreights\ImportMoneyReceipt;

class UpdateImportMoneyReceiptRequest extends StoreImportMoneyReceiptRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.import-money-receipt.edit');
    }
}
