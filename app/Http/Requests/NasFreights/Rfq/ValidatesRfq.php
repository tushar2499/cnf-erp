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

    /**
     * A side with company rates has no single rate of its own.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->usesShipmentForm()) {
            return;
        }

        foreach (['buy_rates' => 'buy_amount', 'quote_rates' => 'quote_amount'] as $list => $single) {
            if ($this->hasCompanyRates($list)) {
                $this->merge([$single => null]);
            }
        }
    }

    public function rules(): array
    {
        $rules = [
            'rfq_date'    => ['required', 'date'],
            // A new RFQ is an import one (plan 117); a saved export RFQ is still edited.
            'type'        => ['required', $this->route('rfq') ? 'in:import,export' : 'in:import'],
            // The customer follows the RFQ's own type.
            'customer_id' => ['nullable', 'integer', NasFreightsCustomer::existsForBusiness($this->customerBusinessType())],
        ];

        if (! $this->usesShipmentForm()) {
            return $rules;
        }

        $rules += $this->shipmentRules() + $this->rateRules() + [
            'valid_until' => ['nullable', 'date'],
        ];

        // Any foreign rate needs the exchange rate, a company's and the single Quote Rate too.
        if ($this->isForeignCurrency() && ($this->hasCompanyRates('buy_rates') || $this->hasCompanyRates('quote_rates') || $this->filled('quote_amount'))) {
            $rules['exchange_rate'] = ['required', 'numeric', 'gt:0', 'max:9999999.999999'];
        }

        return $rules;
    }

    private function hasCompanyRates(string $list): bool
    {
        return collect($this->input($list))->contains(
            fn ($row) => filled($row['company_name'] ?? null) || filled($row['amount'] ?? null)
        );
    }

    /**
     * The single Quote Rate and the company rows. A company row needs both its name and amount.
     *
     * @return array<string, mixed>
     */
    private function rateRules(): array
    {
        $money = ['numeric', 'min:0', 'max:99999999999.999'];
        $rules = ['quote_amount' => ['nullable', ...$money]];

        foreach (['buy_rates', 'quote_rates'] as $list) {
            $rules += [
                $list                   => ['nullable', 'array', 'max:50'],
                $list.'.*.company_name' => ['nullable', 'required_with:'.$list.'.*.amount', 'string', 'max:255'],
                $list.'.*.amount'       => ['nullable', 'required_with:'.$list.'.*.company_name', ...$money],
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['customer_id.exists' => 'The selected customer does not belong to '.$this->customerBusinessType()->label().'.'];
    }

    public function attributes(): array
    {
        return $this->shipmentAttributes() + [
            'buy_rates.*.company_name'   => 'buying rate company',
            'buy_rates.*.amount'         => 'buying rate',
            'quote_rates.*.company_name' => 'quote rate company',
            'quote_rates.*.amount'       => 'quote rate',
            'quote_amount'               => 'quote rate',
        ];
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
