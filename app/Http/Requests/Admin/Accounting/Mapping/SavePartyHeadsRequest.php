<?php

namespace App\Http\Requests\Admin\Accounting\Mapping;

use App\Models\Accounting\AccPartyControlHead;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePartyHeadsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.mapping.edit');
    }

    /**
     * The kind of party the heads are for. Customer heads are the default.
     */
    public function partyType(): string
    {
        $type = (string) $this->input('party_type');

        return AccPartyControlHead::isFundType($type) ? $type : AccPartyControlHead::TYPE_CUSTOMER;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'party_type' => ['nullable', 'string', Rule::in([AccPartyControlHead::TYPE_CUSTOMER, AccPartyControlHead::TYPE_FUND, AccPartyControlHead::TYPE_FUND_CONTRA])],
            'company'    => ['required', 'string', Rule::in(array_keys(PartyLedgerService::ENABLED))],
            'heads'      => ['required', 'array'],
        ];

        foreach (array_keys(AccPartyControlHead::rolesFor($this->partyType())) as $role) {
            $rules["heads.{$role}.group_account_id"] = ['required', 'integer', Rule::exists('acc_accounts', 'id')->where('is_group', 1)];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'heads.receivable.group_account_id' => 'Accounts Receivable group',
            'heads.advance.group_account_id'    => 'Advance Receipts group',
            'heads.cash.group_account_id'       => 'Cash at Office group',
            'heads.bank.group_account_id'       => 'Cash At Bank group',
            'heads.contra.group_account_id'     => 'Contra Assets group',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit transaction mappings.');
    }
}
