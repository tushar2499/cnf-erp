<?php

namespace App\Http\Requests\NasFreights\Customer;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCustomerRequest extends FormRequest
{
    use ChecksCustomerName;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.customer.edit');
    }

    public function rules(): array
    {
        return [
            // An old customer may stay without a type. A type that is set cannot be taken away.
            'business_type'        => [
                ...($this->route('customer')->business_type ? ['sometimes', 'required'] : ['nullable']),
                Rule::enum(CustomerBusinessTypeEnum::class),
            ],
            'name'                 => ['required', 'string', 'max:255'],
            'mushak_customer_name' => ['nullable', 'string', 'max:255'],
            'mushak_address'       => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['business_type.required' => 'The business type cannot be removed once it is set.'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['name', 'business_type'])) {
                    return;
                }

                /** @var NasFreightsCustomer $customer */
                $customer = $this->route('customer');
                $type = CustomerBusinessTypeEnum::tryFrom((string) $this->input('business_type')) ?? $customer->business_type;
                $typeChanged = $type !== $customer->business_type;
                $nameChanged = NasFreightsCustomer::normalizedName($this->input('name')) !== NasFreightsCustomer::normalizedName($customer->name);

                if ($typeChanged) {
                    $this->rejectTypeThatLeavesRecordsBehind($validator, $customer, $type);
                }

                // Old duplicate names stay editable: the name is looked up only when it or the type changes.
                // A type change alone looks in the new type only, so two old rows with one name can be told apart.
                if ($nameChanged || $typeChanged) {
                    $this->rejectTakenName($validator, $customer->branch_id, $type, $nameChanged, $customer->id);
                }
            },
        ];
    }

    private function rejectTypeThatLeavesRecordsBehind(Validator $validator, NasFreightsCustomer $customer, CustomerBusinessTypeEnum $type): void
    {
        $inUse = $customer->businessTypesInUse();

        if (array_filter($inUse, fn (CustomerBusinessTypeEnum $used) => $used !== $type) === []) {
            return;
        }

        $names = collect($inUse)->map->label()->join(', ', ' and ');

        $validator->errors()->add('business_type', "This customer has {$names} records, so the business type cannot be {$type->label()}.");
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit customers.');
    }
}
