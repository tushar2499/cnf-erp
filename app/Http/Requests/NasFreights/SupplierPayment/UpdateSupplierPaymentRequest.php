<?php

namespace App\Http\Requests\NasFreights\SupplierPayment;

class UpdateSupplierPaymentRequest extends StoreSupplierPaymentRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.supplier-payment.edit');
    }
}
