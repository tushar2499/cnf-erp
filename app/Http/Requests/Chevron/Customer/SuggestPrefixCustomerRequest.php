<?php

namespace App\Http\Requests\Chevron\Customer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The customer form asks for a prefix made from the name, on a new customer and on an edit.
 */
class SuggestPrefixCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->hasPermission('cnf.customer.create') || $user->hasPermission('cnf.customer.edit'));
    }

    public function rules(): array
    {
        return [
            'name'   => ['required', 'string', 'max:255'],
            'except' => ['nullable', 'integer'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create or edit customers.');
    }
}
