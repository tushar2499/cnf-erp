<?php

namespace App\Http\Requests\NasFreights\Customer;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * A customer name is unique inside its business type. The customer forms and the quick add share this.
 */
trait ChecksCustomerName
{
    /**
     * Stored names carry single spaces, so "ABC  Ltd" cannot sit beside "ABC Ltd".
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    private function rejectTakenName(Validator $validator, ?int $branchId, ?CustomerBusinessTypeEnum $type, bool $withUntyped = true, ?int $exceptId = null): void
    {
        $holder = NasFreightsCustomer::findByName((string) $this->input('name'), $branchId, $type, $withUntyped, $exceptId);

        if ($holder) {
            $validator->errors()->add('name', $holder->business_type
                ? "{$holder->customer_id} already has this name in {$holder->business_type->label()}."
                : "{$holder->customer_id} already has this name and no business type. Edit that customer and set its type.");
        }
    }
}
