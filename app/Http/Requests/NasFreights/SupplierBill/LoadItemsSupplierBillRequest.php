<?php

namespace App\Http\Requests\NasFreights\SupplierBill;

use Illuminate\Foundation\Http\FormRequest;

class LoadItemsSupplierBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.supplier-bill.create');
    }

    public function rules(): array
    {
        return [
            'from_date' => ['required', 'date'],
            'to_date'   => ['required', 'date'],
            // The rows already on screen, as JSON: their current booking amounts are sent back.
            'rows'      => ['nullable', 'string'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create supplier bills.');
    }
}
