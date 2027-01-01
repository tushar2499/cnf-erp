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

    /**
     * With company rates, the job's Buying or Selling Rate is their total; the sent total is not used.
     */
    protected function prepareForValidation(): void
    {
        foreach (['buy_rates' => 'buy_amount', 'sell_rates' => 'sell_amount'] as $list => $total) {
            if ($this->hasCompanyRates($list)) {
                $this->merge([$total => round(collect($this->input($list))->sum(
                    fn ($row) => is_numeric($row['amount'] ?? null) ? (float) $row['amount'] : 0
                ), 3)]);
            }
        }
    }

    public function rules(): array
    {
        return $this->shipmentRules() + $this->companyRateRules(['buy_rates', 'sell_rates']) + [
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
        return $this->shipmentAttributes() + [
            'buy_rates.*.company_name'  => 'buying rate company',
            'buy_rates.*.amount'        => 'buying rate',
            'sell_rates.*.company_name' => 'selling rate company',
            'sell_rates.*.amount'       => 'selling rate',
        ];
    }
}
