<?php

namespace App\Http\Requests\Admin\Accounting\Mapping;

use App\Models\Accounting\AccPartyControlHead;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartyLedgersRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.mapping.list');
    }

    /**
     * Both values are optional: the page falls back to the first enabled company and the receivable role.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company' => ['nullable', 'string', Rule::in(PartyLedgerService::companySlugs('customer'))],
            'role'    => ['nullable', 'string', Rule::in(array_keys(AccPartyControlHead::ROLES))],
        ];
    }

    public function companySlug(): string
    {
        return (string) ($this->validated('company') ?? PartyLedgerService::companySlugs('customer')[0]);
    }

    public function roleKey(): string
    {
        return (string) ($this->validated('role') ?? AccPartyControlHead::ROLE_RECEIVABLE);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view transaction mappings.');
    }
}
