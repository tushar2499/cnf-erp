<?php

namespace App\Http\Requests\NasFreights\FreightExportBooking;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Requests\NasFreights\Customer\ChecksCustomerName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class QuickStoreCustomerRequest extends FormRequest
{
    use ChecksCustomerName;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.customer.create');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name'  => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $validator->errors()->has('name')) {
                    $this->rejectTakenName($validator, session('nas_freights_branch_id'), CustomerBusinessTypeEnum::EXPORT);
                }
            },
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create customers.');
    }
}
