<?php

namespace App\Http\Requests\Chevron\Customer;

use App\Models\Chevron\ChevronCustomer;
use Illuminate\Validation\Rule;

/**
 * The customer code of the customer form (context/plans/034). A "/" must never pass: it separates the parts of
 * a bill number.
 */
trait ValidatesCustomerCode
{
    protected function prepareCustomerCodeForValidation(): void
    {
        if (is_string($code = $this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($code))]);
        }
    }

    /**
     * @param  ChevronCustomer|null  $customer  The customer being edited, whose own code does not count as taken.
     * @return array<string, list<mixed>>
     */
    protected function customerCodeRules(?ChevronCustomer $customer = null): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/', Rule::unique('chevron_customers', 'code')->ignore($customer?->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function customerCodeMessages(): array
    {
        return [
            'code.required' => 'Customer code is required.',
            'code.regex'    => 'Use letters and numbers only.',
            'code.unique'   => 'Another customer already uses this code.',
        ];
    }
}
