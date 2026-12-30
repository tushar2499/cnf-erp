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
     * Every value is optional: the page falls back to the first enabled company, its first business and the
     * receivable role.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company'  => ['nullable', 'string', Rule::in(PartyLedgerService::companySlugs('customer'))],
            'business' => ['nullable', 'string', Rule::in(array_keys(PartyLedgerService::businessTypes((string) $this->input('company'))))],
            'role'     => ['nullable', 'string', Rule::in(array_keys(AccPartyControlHead::ROLES))],
        ];
    }

    public function companySlug(): string
    {
        return (string) ($this->validated('company') ?? PartyLedgerService::companySlugs('customer')[0]);
    }

    /**
     * '' for a company that is not split into businesses.
     */
    public function businessType(): string
    {
        return (string) ($this->validated('business') ?? array_key_first(PartyLedgerService::businessTypes($this->companySlug())));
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
