<?php

namespace App\Http\Requests\Shared\Fund;

use App\Models\Accounting\AccFund;
use App\Models\Company;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Store and update. Each panel keeps the required fields it had before the three tables became one.
 */
class SaveFundRequest extends FundRequest
{
    /** Columns a fund type shows. A column that is not shown keeps its saved value. */
    private const FIELDS = [
        AccFund::TYPE_BANK => ['account_name', 'account_no', 'bank_name', 'branch_name', 'bank_address', 'account_category', 'routing_number', 'swift_code'],
        AccFund::TYPE_CASH => ['account_name', 'account_no'],
        'Mobile Banking'   => ['account_name', 'account_no', 'bank_name', 'branch_name'],
        'Others'           => ['account_name', 'account_no', 'bank_name', 'branch_name'],
    ];

    protected function ability(): string
    {
        return $this->route('fund') ? 'edit' : 'create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['fund_type' => $this->input('fund_type') ?: ($this->route('fund')?->fund_type ?? AccFund::TYPE_BANK)]);

        // NAS Trading only ever required the bank's name, so it also names the account.
        if ($this->companySlug() === 'nas-trading' && blank($this->input('account_name'))) {
            $this->merge(['account_name' => $this->input('bank_name')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $fund = $this->ownFund();
        $slug = $this->companySlug();
        $isBank = $this->input('fund_type') === AccFund::TYPE_BANK;

        $unique = Rule::unique('acc_funds', 'account_no')
            ->where('company_id', Company::where('slug', $slug)->value('id'))
            ->ignore($fund?->id);

        return [
            'fund_type'        => ['required', Rule::in(AccFund::TYPES)],
            'account_name'     => ['required', 'string', 'max:255'],
            'account_no'       => [$slug === 'nas-trading' ? 'nullable' : 'required', 'string', 'max:255', $unique],
            'account_category' => [$slug === 'nas-freights' && $isBank ? 'required' : 'nullable', 'string', 'max:50'],
            'bank_name'        => [$slug !== 'chevron-lines' && $isBank ? 'required' : 'nullable', 'string', 'max:255'],
            'branch_name'      => ['nullable', 'string', 'max:255'],
            'bank_address'     => ['nullable', 'string', 'max:255'],
            'routing_number'   => ['nullable', 'string', 'max:50'],
            'swift_code'       => ['nullable', 'string', 'max:20'],
            'is_active'        => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_name.required'     => 'Account name is required.',
            'account_no.required'       => 'Account number is required.',
            'account_no.unique'         => 'This account number already exists.',
            'account_category.required' => 'Account category is required.',
            'bank_name.required'        => 'Bank name is required.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $fund = $this->route('fund');
            $type = $this->input('fund_type');
            if (! $fund || $type === $fund->fund_type || $validator->errors()->has('fund_type')) {
                return;
            }

            $blocker = $fund->company ? app(PartyLedgerService::class)->fundTypeChangeBlocker($fund->company, $fund, $type) : null;
            if ($blocker) {
                $validator->errors()->add('fund_type', $blocker);
            }
        }];
    }

    /**
     * The columns to write: only those the fund type shows.
     *
     * @return array<string, mixed>
     */
    public function fundData(): array
    {
        $data = ['fund_type' => $this->validated('fund_type'), 'is_active' => $this->boolean('is_active', true)];

        foreach (self::FIELDS[$data['fund_type']] as $field) {
            $value = trim((string) $this->validated($field));
            $data[$field] = $value === '' ? null : $value;
        }

        return $data;
    }
}
