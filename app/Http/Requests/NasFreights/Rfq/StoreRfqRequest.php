<?php

namespace App\Http\Requests\NasFreights\Rfq;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use Illuminate\Foundation\Http\FormRequest;

class StoreRfqRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.rfq.create');
    }

    public function rules(): array
    {
        return [
            'rfq_date'    => ['required', 'date'],
            'type'        => ['required', 'in:import,export'],
            // The customer follows the RFQ's own type.
            'customer_id' => ['nullable', 'integer', NasFreightsCustomer::existsForBusiness($this->customerBusinessType())],
        ];
    }

    public function messages(): array
    {
        return ['customer_id.exists' => 'The selected customer does not belong to '.$this->customerBusinessType()->label().'.'];
    }

    private function customerBusinessType(): CustomerBusinessTypeEnum
    {
        return $this->input('type') === 'export' ? CustomerBusinessTypeEnum::EXPORT : CustomerBusinessTypeEnum::IMPORT;
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create RFQs.');
    }
}
