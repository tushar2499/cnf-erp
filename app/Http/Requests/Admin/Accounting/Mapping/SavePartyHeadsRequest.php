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
        $isOwnType = AccPartyControlHead::isFundType($type)
            || in_array($type, [AccPartyControlHead::TYPE_BRANCH, AccPartyControlHead::TYPE_JOB_COST], true);

        return $isOwnType ? $type : AccPartyControlHead::TYPE_CUSTOMER;
    }

    /**
     * The business the heads are for; '' for fund heads and for a company with one setup.
     */
    public function businessType(): string
    {
        return (string) $this->validated('business');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'party_type' => ['nullable', 'string', Rule::in([AccPartyControlHead::TYPE_CUSTOMER, AccPartyControlHead::TYPE_FUND, AccPartyControlHead::TYPE_FUND_CONTRA, AccPartyControlHead::TYPE_BRANCH, AccPartyControlHead::TYPE_JOB_COST])],
            // Fund heads are saved for all companies at once, so they name none.
            'company' => AccPartyControlHead::isFundType($this->partyType())
                ? ['nullable', 'string']
                : ['required', 'string', Rule::in(PartyLedgerService::companySlugs($this->partyType()))],
            'business'   => $this->businessRules(),
            'heads'      => ['required', 'array'],
        ];

        $isJobCost = $this->partyType() === AccPartyControlHead::TYPE_JOB_COST;

        foreach (array_keys(AccPartyControlHead::rolesFor($this->partyType())) as $role) {
            $group = ['integer', Rule::exists('acc_accounts', 'id')->where('is_group', 1)];

            // Job cost: an existing ledger may be picked; the group is only needed to create a missing one.
            if ($isJobCost) {
                $rules["heads.{$role}.account_id"] = ['nullable', 'integer', Rule::exists('acc_accounts', 'id')->where('is_group', 0)];
                $rules["heads.{$role}.group_account_id"] = ['nullable', ...$group];

                continue;
            }

            // Branch parking: instead of picking a group, the parking group can be created.
            if ($this->partyType() === AccPartyControlHead::TYPE_BRANCH) {
                $rules["heads.{$role}.create_group"] = ['nullable', 'boolean'];
                $rules["heads.{$role}.group_account_id"] = ["required_without:heads.{$role}.create_group", 'nullable', ...$group];

                continue;
            }

            $rules["heads.{$role}.group_account_id"] = ['required', ...$group];
        }

        return $rules;
    }

    /**
     * A company that is split into businesses has heads per business, so its cards must name one.
     *
     * @return array<mixed>
     */
    private function businessRules(): array
    {
        $businesses = AccPartyControlHead::isFundType($this->partyType()) ? [] : PartyLedgerService::businessTypes((string) $this->input('company'));

        return $businesses === [] ? ['prohibited'] : ['required', 'string', Rule::in(array_keys($businesses))];
    }

    public function attributes(): array
    {
        return [
            'heads.receivable.group_account_id' => 'Accounts Receivable group',
            'heads.advance.group_account_id'    => 'Advance Receipts group',
            'heads.cash.group_account_id'       => 'Cash at Office group',
            'heads.bank.group_account_id'       => 'Cash At Bank group',
            'heads.contra.group_account_id'     => 'Contra Assets group',
            'heads.parking.group_account_id'    => 'Job In Work in Process Parking group',

            'heads.wip.account_id'                         => 'Job In Work in Process ledger',
            'heads.wip.group_account_id'                   => 'Job In Work in Process group',
            'heads.coss_receiptable.account_id'            => 'COSS Receiptable ledger',
            'heads.coss_receiptable.group_account_id'      => 'COSS Receiptable group',
            'heads.coss_non_receiptable.account_id'        => 'COSS Non_Receiptable ledger',
            'heads.coss_non_receiptable.group_account_id'  => 'COSS Non_Receiptable group',
            'heads.sales.account_id'                       => 'Sales Accounts ledger',
            'heads.sales.group_account_id'                 => 'Sales Accounts group',        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit transaction mappings.');
    }
}
