<?php

namespace App\Http\Requests\Chevron\Customer;

use App\Models\Chevron\ChevronCustomer;
use App\Services\Chevron\CustomerPrefix;
use Illuminate\Validation\Rule;

/**
 * The prefix of the customer form (context/plans/048). A "/" must never pass: it separates the parts of a bill
 * number.
 */
trait ValidatesCustomerPrefix
{
    protected function prepareCustomerPrefixForValidation(): void
    {
        if (is_string($prefix = $this->input('prefix'))) {
            $this->merge(['prefix' => strtoupper(trim($prefix))]);
        }
    }

    /**
     * @param  ChevronCustomer|null  $customer  The customer being edited, whose own prefix does not count as taken.
     * @return array<string, list<mixed>>
     */
    protected function customerPrefixRules(?ChevronCustomer $customer = null): array
    {
        return [
            'prefix' => ['required', 'string', 'max:'.CustomerPrefix::LENGTH, 'regex:'.CustomerPrefix::PATTERN, Rule::unique('chevron_customers', 'prefix')->ignore($customer?->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function customerPrefixMessages(): array
    {
        return [
            'prefix.required' => 'Prefix is required.',
            'prefix.regex'    => 'Use letters and numbers only.',
            'prefix.unique'   => 'Another customer already uses this prefix.',
        ];
    }
}
