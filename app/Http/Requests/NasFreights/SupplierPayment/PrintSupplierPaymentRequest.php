<?php

namespace App\Http\Requests\NasFreights\SupplierPayment;

use Illuminate\Foundation\Http\FormRequest;

class PrintSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.supplier-payment.print');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
