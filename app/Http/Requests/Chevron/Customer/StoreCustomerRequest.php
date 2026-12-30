<?php

namespace App\Http\Requests\Chevron\Customer;

use App\Models\Chevron\ChevronBill;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    use ValidatesBillFormat;
    use ValidatesBillingRules;
    use ValidatesBillRules {
        prepareForValidation as prepareBillRulesForValidation;
    }
    use ValidatesCustomerPrefix;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.customer.create');
    }

    protected function prepareForValidation(): void
    {
        $this->prepareBillRulesForValidation();
        $this->prepareBillingRulesForValidation();
        $this->prepareCustomerPrefixForValidation();
        $this->prepareBillFormatForValidation();
    }

    public function rules(): array
    {
        return [
            'id_prefix'               => ['required', 'string', 'max:20'],
            ...$this->customerPrefixRules(),
            'name'                    => ['required', 'string', 'max:255'],
            ...$this->billFormatRules(),
            'round_bill_types'        => ['sometimes', 'nullable', 'array'],
            'round_bill_types.*'      => ['distinct', Rule::in(ChevronBill::billTypes())],
            'portal_password'         => ['nullable', 'string', 'min:6'],
            'portal_password_confirm' => ['nullable', 'same:portal_password'],
            'branch_id'               => ['nullable', 'exists:chevron_branches,id'],
            'status'                  => ['nullable', 'string'],
            ...$this->billRuleRules(),
            ...$this->billingRuleRules(),
        ];
    }

    public function messages(): array
    {
        return [...$this->billRuleMessages(), ...$this->billingRuleMessages(), ...$this->customerPrefixMessages(), ...$this->billFormatMessages()];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create customers.');
    }
}
