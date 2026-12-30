<?php

namespace App\Http\Requests\NasFreights\CustomerBill;

use Illuminate\Foundation\Http\FormRequest;

class LoadItemsCustomerBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.customer-bill.create');
    }

    public function rules(): array
    {
        return [
            'from_date'   => ['required', 'date'],
            'to_date'     => ['required', 'date'],
            // The rows already on screen, as JSON: their current booking amounts are sent back.
            'rows'        => ['nullable', 'string'],
            'customer_id' => ['required'],
            'capacity'    => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create customer bills.');
    }
}
