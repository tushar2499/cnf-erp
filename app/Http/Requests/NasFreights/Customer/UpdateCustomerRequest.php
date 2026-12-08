<?php

namespace App\Http\Requests\NasFreights\Customer;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.customer.edit');
    }

    public function rules(): array
    {
        return [
            'name'                 => ['required', 'string', 'max:255'],
            'mushak_customer_name' => ['nullable', 'string', 'max:255'],
            'mushak_address'       => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit customers.');
    }
}
