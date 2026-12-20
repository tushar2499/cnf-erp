<?php

namespace App\Http\Requests\NasFreights\FreightImportBooking;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The rules the create and edit forms share.
 */
trait ValidatesFreightImportBooking
{
    /** The largest value a decimal(15,2) column holds. */
    private const MAX_BDT = 9999999999999.99;

    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $date = ['nullable', 'date'];
        $money = ['nullable', 'numeric', 'min:0', 'max:99999999999.99'];
        $rate = ['nullable', 'numeric', 'gt:0', 'max:9999999.999999'];
        $weight = ['nullable', 'numeric', 'min:0', 'max:9999999.999'];

        return [
            'booking_date'          => ['required', 'date'],
            'service_type'          => ['required', Rule::in(NasFreightsFreightBooking::shipmentModes())],
            'cargo_service_type'    => ['nullable', Rule::in(NasFreightsFreightBooking::cargoServiceTypes())],
            'status'                => ['nullable', Rule::in(NasFreightsFreightBooking::statuses())],
            'customer_id'           => ['required', 'integer', NasFreightsCustomer::existsForBusiness(CustomerBusinessTypeEnum::IMPORT)],
            'salesperson_id'        => ['nullable', 'integer', 'exists:employees,id'],
            'overseas_agent_id'     => ['nullable', 'integer', 'exists:nas_freights_overseas_agents,id'],
            'incoterms'             => ['nullable', Rule::in(NasFreightsFreightBooking::incoterms())],
            'pol'                   => $text,
            'pod'                   => $text,
            'etd'                   => $date,
            'eta'                   => $date,
            'rfq_tender_no'         => $text,
            'lc_no'                 => $text,
            'tt_no'                 => $text,
            'cad_no'                => $text,
            'customer_invoice_no'   => $text,
            'customer_invoice_date' => $date,
            'agent_invoice_no'      => $text,
            'country_of_origin'     => $text,
            'commodity_description' => ['nullable', 'string', 'max:5000'],
            'remarks'               => ['nullable', 'string', 'max:5000'],
            'hs_codes'              => ['nullable', 'array', 'max:50'],
            'hs_codes.*'            => ['nullable', 'string', 'max:50'],

            // Shipment mode tabs.
            'shipping_carrier_id'   => ['nullable', 'integer', 'exists:nas_freights_shipping_carriers,id'],
            'mbl_mawb_no'           => $text,
            'mbl_mawb_date'         => $date,
            'hbl_hawb_no'           => $text,
            'hbl_hawb_date'         => $date,
            'vessel_name'           => $text,
            'voyage_no'             => $text,
            'move_type'             => ['nullable', Rule::in(NasFreightsFreightBooking::moveTypes())],
            'bl_no'                 => $text,
            'flight_no'             => $text,
            'flight_date'           => $date,
            'consignment_note_no'   => $text,
            'consignment_note_date' => $date,

            // Cargo rows.
            'items'                      => ['nullable', 'array', 'max:200'],
            'items.*.item_type'          => ['nullable', Rule::in(['container', 'package'])],
            'items.*.quantity'           => ['nullable', 'integer', 'min:1', 'max:9999999'],
            'items.*.container_size'     => $text,
            'items.*.package_type'       => $text,
            'items.*.package_unit'       => ['nullable', 'string', 'max:100'],
            'items.*.package_qty'        => ['nullable', 'integer', 'min:1', 'max:9999999'],
            'items.*.container_no'       => $text,
            'items.*.seal_no'            => $text,
            'items.*.vehicle_size'       => ['nullable', 'string', 'max:100'],
            'items.*.net_weight'         => $weight,
            'items.*.gross_weight'       => $weight,
            'items.*.chargeable_weight'  => $weight,
            'items.*.weight_unit'        => ['nullable', Rule::in(NasFreightsFreightBooking::weightUnits())],
            'items.*.volume_cbm'         => $weight,
            'items.*.is_dangerous_goods' => ['nullable', 'boolean'],
            'items.*.special_handling'   => $text,

            // Financial summary.
            'currency'                  => ['nullable', Rule::in(NasFreightsFreightBooking::currencies())],
            'exchange_rate'             => [Rule::requiredIf(fn () => $this->needsExchangeRate()), ...$rate],
            'buy_amount'                => $money,
            'sell_amount'               => $money,
            'commission_amount'         => $money,
            'commission_exchange_rate'  => $rate,
            'do_charge_bdt'             => $money,
            'other_costs'               => ['nullable', 'array', 'max:50'],
            'other_costs.*.description' => ['nullable', 'required_with:other_costs.*.amount_bdt', 'string', 'max:255'],
            'other_costs.*.amount_bdt'  => ['required_with:other_costs.*.description', ...$money],
        ];
    }

    public function messages(): array
    {
        return ['customer_id.exists' => 'The selected customer does not belong to Import.'];
    }

    public function attributes(): array
    {
        return [
            'customer_id'               => 'customer',
            'service_type'              => 'shipment mode',
            'salesperson_id'            => 'salesperson',
            'overseas_agent_id'         => 'overseas agent',
            'shipping_carrier_id'       => 'carrier',
            'mbl_mawb_no'               => 'MBL / MAWB no',
            'mbl_mawb_date'             => 'MBL / MAWB date',
            'hbl_hawb_no'               => 'HBL / HAWB no',
            'hbl_hawb_date'             => 'HBL / HAWB date',
            'buy_amount'                => 'buying rate',
            'sell_amount'               => 'selling rate',
            'do_charge_bdt'             => 'D/O charges',
            'items.*.quantity'          => 'cargo quantity',
            'items.*.package_qty'       => 'package quantity',
            'items.*.net_weight'        => 'net weight',
            'items.*.gross_weight'      => 'gross weight',
            'items.*.chargeable_weight' => 'chargeable weight',
            'items.*.volume_cbm'        => 'CBM',
            'other_costs.*.description' => 'other cost description',
            'other_costs.*.amount_bdt'  => 'other cost amount',
            'hs_codes.*'                => 'HS code',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $isForeign = $this->isForeignCurrency();
                $rate = $isForeign ? (float) $this->input('exchange_rate') : 1.0;
                $commissionRate = $isForeign ? (float) ($this->input('commission_exchange_rate') ?: $rate) : 1.0;

                foreach (['buy_amount' => $rate, 'sell_amount' => $rate, 'commission_amount' => $commissionRate] as $field => $fieldRate) {
                    if ((float) $this->input($field) * $fieldRate > self::MAX_BDT) {
                        $validator->errors()->add($field, 'The BDT value of this amount is too large.');
                    }
                }
            },
        ];
    }

    private function isForeignCurrency(): bool
    {
        return ($this->input('currency') ?: 'BDT') !== 'BDT';
    }

    /**
     * A foreign amount cannot become BDT without a rate. The commission may carry its own.
     */
    private function needsExchangeRate(): bool
    {
        return $this->isForeignCurrency() && (
            $this->filled('buy_amount')
            || $this->filled('sell_amount')
            || ($this->filled('commission_amount') && ! $this->filled('commission_exchange_rate'))
        );
    }
}
