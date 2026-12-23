<?php

namespace App\Http\Requests\NasFreights\Rfq;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Requests\NasFreights\Concerns\ValidatesShipmentForm;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsRfq;

/**
 * The rules the RFQ create and edit forms share. An import RFQ also carries the shipment form
 * (plan 058); an export RFQ keeps its short form.
 */
trait ValidatesRfq
{
    use ValidatesShipmentForm;

    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];

        $rules = [
            'rfq_date'    => ['required', 'date'],
            'type'        => ['required', 'in:import,export'],
            // The customer follows the RFQ's own type.
            'customer_id' => ['nullable', 'integer', NasFreightsCustomer::existsForBusiness($this->customerBusinessType())],
        ];

        if (! $this->usesShipmentForm()) {
            return $rules;
        }

        return $rules + $this->shipmentRules() + [
            'valid_until'       => ['nullable', 'date'],
            'place_of_receipt'  => $text,
            'place_of_delivery' => $text,
        ];
    }

    public function messages(): array
    {
        return ['customer_id.exists' => 'The selected customer does not belong to '.$this->customerBusinessType()->label().'.'];
    }

    public function attributes(): array
    {
        return $this->shipmentAttributes();
    }

    protected function usesShipmentForm(): bool
    {
        return $this->rfqType() === 'import';
    }

    private function customerBusinessType(): CustomerBusinessTypeEnum
    {
        return $this->rfqType() === 'export' ? CustomerBusinessTypeEnum::EXPORT : CustomerBusinessTypeEnum::IMPORT;
    }

    /**
     * The type of a saved RFQ never changes, so the saved one wins over the posted one.
     */
    private function rfqType(): ?string
    {
        $rfq = $this->route('rfq');

        return $rfq instanceof NasFreightsRfq ? $rfq->type : $this->input('type');
    }
}
