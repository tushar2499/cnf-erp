<?php

namespace App\Http\Requests\Chevron\Customer;

use App\Services\Chevron\BillFormats;
use Illuminate\Validation\Rule;

/**
 * The bill print format of the customer form (context/plans/035). Empty means the General print.
 */
trait ValidatesBillFormat
{
    protected function prepareBillFormatForValidation(): void
    {
        if (is_string($format = $this->input('bill_format'))) {
            $this->merge(['bill_format' => trim($format) === '' ? null : trim($format)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function billFormatRules(): array
    {
        return [
            'bill_format' => ['nullable', 'string', Rule::in(array_keys(BillFormats::assignable()))],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function billFormatMessages(): array
    {
        return [
            'bill_format.in' => 'Choose one of the bill formats in the list.',
        ];
    }
}
