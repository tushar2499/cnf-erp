<?php

namespace App\Http\Requests\Admin\Accounting\Mapping;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PartyLedgerCustomerRequest extends FormRequest
{
    /**
     * The preview shows customer details, so the Customers module's own list permission is needed as well.
     */
    public static function allows(?object $user): bool
    {
        return $user && $user->hasPermission('admin.accounting.mapping.list') && $user->hasPermission('cnf.customer.list');
    }

    public function authorize(): bool
    {
        return self::allows($this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view customers.');
    }
}
