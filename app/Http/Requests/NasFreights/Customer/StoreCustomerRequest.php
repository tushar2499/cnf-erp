<?php

namespace App\Http\Requests\NasFreights\Customer;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCustomerRequest extends FormRequest
{
    use ChecksCustomerName;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.customer.create');
    }

    public function rules(): array
    {
        return [
            'business_type'        => ['required', Rule::enum(CustomerBusinessTypeEnum::class)],
            'id_prefix'            => ['required', 'string', 'max:20'],
            'name'                 => ['required', 'string', 'max:255'],
            'mushak_customer_name' => ['nullable', 'string', 'max:255'],
            'mushak_address'       => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['business_type.required' => 'Select a business type.'];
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

                $this->rejectTakenName(
                    $validator,
                    session('nas_freights_branch_id'),
                    CustomerBusinessTypeEnum::from($this->input('business_type')),
                );
            },
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create customers.');
    }
}
