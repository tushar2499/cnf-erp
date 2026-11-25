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
     * Both values are optional: the page falls back to the first company with fund ledgers and the cash role.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company' => ['nullable', 'string', Rule::in($this->fundCompanies())],
            'role'    => ['nullable', 'string', Rule::in(array_keys(AccPartyControlHead::FUND_ROLES + AccPartyControlHead::CONTRA_ROLES))],
        ];
    }

    public function companySlug(): string
    {
        return (string) ($this->validated('company') ?? $this->fundCompanies()[0]);
    }

    public function roleKey(): string
    {
        return (string) ($this->validated('role') ?? AccPartyControlHead::ROLE_CASH);
    }

    /**
     * @return list<string>
     */
    private function fundCompanies(): array
    {
        return array_keys(array_filter(PartyLedgerService::ENABLED, fn (array $types) => in_array(AccPartyControlHead::TYPE_FUND, $types, true)));
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view transaction mappings.');
    }
}
