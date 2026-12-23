<?php

namespace App\Http\Requests\NasFreights\FreightImportBooking;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Requests\NasFreights\Concerns\ValidatesShipmentForm;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use Illuminate\Validation\Rule;

/**
 * The rules the create and edit forms share: the shipment form's, plus the job's own fields.
 */
trait ValidatesFreightImportBooking
{
    use ValidatesShipmentForm;

    public function rules(): array
    {
        return $this->shipmentRules() + [
            'booking_date' => ['required', 'date'],
            'status'       => ['nullable', Rule::in(NasFreightsFreightBooking::statuses())],
            'customer_id'  => ['required', 'integer', NasFreightsCustomer::existsForBusiness(CustomerBusinessTypeEnum::IMPORT)],
        ];
    }

    public function messages(): array
    {
        return ['customer_id.exists' => 'The selected customer does not belong to Import.'];
    }

    public function attributes(): array
    {
        return $this->shipmentAttributes();
    }
}
