<?php

namespace App\Http\Requests\Admin\Accounting\Mapping;

use App\Models\Company;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PartyLedgerCustomerRequest extends FormRequest
{
    /** The list permission of each company's Customers module. */
    private const CUSTOMER_PERMISSIONS = [
        'chevron-lines' => 'cnf.customer.list',
        'nas-freights'  => 'freight.customer.list',
    ];

    /**
     * The preview shows customer details, so the company's own Customers list permission is needed as well.
     */
    public static function allows(?object $user, string $companySlug): bool
    {
        $permission = self::CUSTOMER_PERMISSIONS[$companySlug] ?? null;

        return $user && $permission && $user->hasPermission('admin.accounting.mapping.list') && $user->hasPermission($permission);
    }

    public function authorize(): bool
    {
        return self::allows($this->user(), (string) Company::whereKey($this->route('ledger')->company_id)->value('slug'));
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
