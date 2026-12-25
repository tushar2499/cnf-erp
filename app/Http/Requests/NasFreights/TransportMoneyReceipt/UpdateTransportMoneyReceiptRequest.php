<?php

namespace App\Http\Requests\NasFreights\TransportMoneyReceipt;

class UpdateTransportMoneyReceiptRequest extends StoreTransportMoneyReceiptRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.money-receipt.edit');
    }
}
