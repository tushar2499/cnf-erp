<?php

namespace App\Http\Requests\Admin\Accounting\Mapping;

use App\Models\Accounting\AccPartyControlHead;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FundLedgersRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.mapping.list');
    }

    /**
     * Both values are optional: the page falls back to all companies and the cash role.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company' => ['nullable', 'string', Rule::in(PartyLedgerService::companySlugs(AccPartyControlHead::TYPE_FUND))],
            'role'    => ['nullable', 'string', Rule::in(array_keys(AccPartyControlHead::FUND_ROLES + AccPartyControlHead::CONTRA_ROLES))],
        ];
    }

    /**
     * Null means all companies.
     */
    public function companySlug(): ?string
    {
        return $this->validated('company') ?: null;
    }

    public function roleKey(): string
    {
        return (string) ($this->validated('role') ?? AccPartyControlHead::ROLE_CASH);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view transaction mappings.');
    }
}
