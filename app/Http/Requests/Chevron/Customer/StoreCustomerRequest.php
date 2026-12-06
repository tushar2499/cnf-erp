<?php

namespace App\Http\Requests\Chevron\Customer;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerRequest extends FormRequest
{
    use ValidatesBillingRules;
    use ValidatesBillRules {
        prepareForValidation as prepareBillRulesForValidation;
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.customer.create');
    }

    protected function prepareForValidation(): void
    {
        $this->prepareBillRulesForValidation();
        $this->prepareBillingRulesForValidation();
    }

    public function rules(): array
    {
        return [
            'id_prefix'               => ['required', 'string', 'max:20'],
            'name'                    => ['required', 'string', 'max:255'],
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
        return [...$this->billRuleMessages(), ...$this->billingRuleMessages()];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create customers.');
    }
}
