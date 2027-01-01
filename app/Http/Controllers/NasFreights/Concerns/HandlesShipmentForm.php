<?php

namespace App\Http\Controllers\NasFreights\Concerns;

use App\Models\Employee;
use App\Models\NasFreights\NasFreightsCargoServiceType;
use App\Models\NasFreights\NasFreightsContainerType;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\NasFreights\NasFreightsPackageType;
use App\Models\NasFreights\NasFreightsPaymentRef;
use App\Models\NasFreights\NasFreightsShippingCarrier;
use Illuminate\Database\Eloquent\Model;

/**
 * The shipment form of a freight import booking job and of an import RFQ: both show the same
 * sections (common details, mode tabs, cargo rows, financial summary) and save them the same way.
 * The record is a job, an RFQ, or a job not saved yet that was filled from an RFQ.
 */
trait HandlesShipmentForm
{
    /**
     * Everything the shipment form shows. After a validation error the submitted values
     * win over the saved ones, so nothing typed is lost.
     *
     * @return array<string, mixed>
     */
    private function shipmentFormData(?Model $record): array
    {
        $submitted = session()->hasOldInput();
        $selected = fn (string $field): mixed => $submitted ? old($field) : $record?->{$field};
        $find = fn (string $model, mixed $id) => is_numeric($id) ? $model::find($id) : null;
        $mode = old('service_type', $record?->service_type);
        $activeMode = in_array($mode, NasFreightsFreightBooking::shipmentModes(), true) ? $mode : 'Sea';
        $modes = collect(NasFreightsFreightBooking::shipmentModes());

        return [
            'freightBooking'      => $record,
            'activeMode'          => $activeMode,
            // Saved as Handling or Other, which have no tab: its values are offered on every tab.
            'isRetiredMode'       => $record !== null && $record->service_type !== null && ! $modes->contains($record->service_type),
            'etdLabels'           => $modes->mapWithKeys(fn (string $m) => [$m => NasFreightsFreightBooking::etdLabel($m)]),
            // A saved value that was switched off stays on the list, so saving does not clear it.
            'cargoServiceTypes'   => NasFreightsCargoServiceType::active()->pluck('name')
                ->push($selected('cargo_service_type'))->filter()->unique()->values(),
            'customerGroups'      => NasFreightsCustomer::customerGroups(),
            'moveTypes'           => NasFreightsFreightBooking::moveTypes(),
            'statuses'            => NasFreightsFreightBooking::statuses(),
            'incoterms'           => NasFreightsFreightBooking::incoterms(),
            'currencies'          => NasFreightsFreightBooking::currencies(),
            'weightUnits'         => NasFreightsFreightBooking::weightUnits(),
            'containerSizes'      => NasFreightsContainerType::active()->pluck('name'),
            'packageTypes'        => NasFreightsPackageType::active()->pluck('name'),
            'today'               => now()->format('Y-m-d'),
            'selectedCustomer'    => $find(NasFreightsCustomer::class, $selected('customer_id')),
            'selectedSalesperson' => $find(Employee::class, $selected('salesperson_id')),
            'selectedAgent'       => $find(NasFreightsOverseasAgent::class, $selected('overseas_agent_id')),
            'selectedCarrier'     => $find(NasFreightsShippingCarrier::class, $selected('shipping_carrier_id')),
            'formHsCodes'         => array_values((array) old('hs_codes', $record?->hs_codes ?? [])),
            'paymentRefTypes'     => NasFreightsPaymentRef::types(),
            'formPaymentRefs'     => $submitted
                ? array_values((array) old('payment_refs', []))
                : ($record?->paymentRefs->map->only(['type', 'ref_no'])->all() ?? []),
            'formRows'            => $submitted ? array_values((array) old('items', [])) : $this->shipmentItemRows($record),
            'formOtherCosts'      => $submitted
                ? array_values((array) old('other_costs', []))
                : ($record?->otherCosts->map->only(['description', 'amount_bdt'])->all() ?? []),
        ];
    }

    /**
     * The saved cargo rows under the form's input names.
     *
     * @return list<array<string, mixed>>
     */
    private function shipmentItemRows(?Model $record): array
    {
        if (! $record) {
            return [];
        }

        $isAir = $record->service_type === 'Air';

        return $record->items->map(fn ($i) => [
            'item_type'          => $i->item_type,
            'container_size'     => $i->container_size,
            'vehicle_size'       => $i->vehicle_size,
            'container_no'       => $i->container_no,
            'seal_no'            => $i->seal_no,
            'package_type'       => $isAir || $i->item_type === 'package' ? $i->package_type : null,
            'package_qty'        => $i->item_type === 'container' ? $i->package_qty : null,
            'package_unit'       => $i->item_type === 'container' ? $i->package_type : null,
            'quantity'           => $i->quantity,
            'net_weight'         => $i->net_weight,
            'gross_weight'       => $i->gross_weight,
            'chargeable_weight'  => $i->chargeable_weight,
            'weight_unit'        => $i->weight_unit,
            'volume_cbm'         => $i->volume_cbm,
            'is_dangerous_goods' => $i->is_dangerous_goods ? '1' : '0',
            'special_handling'   => $i->special_handling,
        ])->values()->all();
    }

    /**
     * The columns of the shipment form that a job and an RFQ share. A tab's header columns are
     * written for the chosen mode only: the others are left as stored, and cleared when the mode changes.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function shipmentHeaderData(array $input, ?Model $existing = null): array
    {
        $mode = $input['service_type'];

        $data = [
            'service_type' => $mode,
            'hs_codes'     => $this->normalizeHsCodes($input['hs_codes'] ?? []),
        ];

        $commonFields = [
            'cargo_service_type', 'salesperson_id', 'overseas_agent_id', 'incoterms', 'pol', 'pod', 'etd', 'eta',
            'rfq_tender_no', 'customer_invoice_no', 'customer_invoice_date',
            'agent_invoice_no', 'country_of_origin', 'commodity_description', 'remarks',
        ];

        foreach ($commonFields as $field) {
            $data[$field] = $input[$field] ?? null;
        }

        $data['lc_tt_cad_no'] = NasFreightsPaymentRef::joined($input['payment_refs'] ?? []);

        $modeFields = NasFreightsFreightBooking::modeFieldLabels($mode);
        // A booking saved as Handling or Other keeps what it holds when it is given a real mode.
        $modeChanged = ! $existing || ($existing->service_type !== $mode
            && in_array($existing->service_type, NasFreightsFreightBooking::shipmentModes(), true));

        foreach (NasFreightsFreightBooking::allModeFields() as $field) {
            if (isset($modeFields[$field])) {
                $data[$field] = $input[$field] ?? null;
            } elseif ($modeChanged) {
                $data[$field] = null;
            }
        }

        return $data + $this->financialData($input);
    }

    /**
     * Every BDT value is worked out here; what the page shows while typing is only a preview.
     * A BDT booking has rate 1. Amounts keep 3 decimals.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function financialData(array $input): array
    {
        $currency = ($input['currency'] ?? null) ?: 'BDT';
        $isLocal = $currency === 'BDT';
        $rate = $isLocal ? 1 : ($input['exchange_rate'] ?? null);
        $buy = $input['buy_amount'] ?? null;
        $sell = $input['sell_amount'] ?? null;
        $commission = $input['commission_amount'] ?? null;
        $commissionRate = match (true) {
            $commission === null => null,
            $isLocal             => 1,
            default              => $input['commission_exchange_rate'] ?? $rate,
        };
        $toBdt = fn (mixed $amount, mixed $amountRate): ?float => $amount === null || $amountRate === null
            ? null
            : round((float) $amount * (float) $amountRate, 3);

        return [
            'currency'                 => $currency,
            'exchange_rate'            => $rate,
            'buy_amount'               => $buy,
            'buy_bdt_amount'           => $toBdt($buy, $rate),
            'sell_amount'              => $sell,
            'sell_bdt_amount'          => $toBdt($sell, $rate),
            'commission_amount'        => $commission,
            'commission_exchange_rate' => $commissionRate,
            'commission_bdt_amount'    => $toBdt($commission, $commissionRate),
            'do_charge_bdt'            => $input['do_charge_bdt'] ?? null,
        ];
    }

    /**
     * @param  array<int, mixed>  $codes
     * @return array<int, string>|null
     */
    private function normalizeHsCodes(array $codes): ?array
    {
        $clean = collect($codes)
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $clean ?: null;
    }

    /**
     * A row keeps only what its mode's tab shows. Air cargo is always packages.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function saveShipmentItems(Model $record, array $items): void
    {
        $columns = NasFreightsFreightBooking::cargoColumns($record->service_type);
        $isAir = $record->service_type === 'Air';

        foreach ($items as $item) {
            if (empty($item['item_type'])) {
                continue;
            }

            $itemType = $isAir ? 'package' : $item['item_type'];
            $isContainer = $itemType === 'container';
            $number = fn (string $field): mixed => is_numeric($item[$field] ?? null) ? $item[$field] : null;
            $shown = fn (string $column, mixed $value): mixed => isset($columns[$column]) ? $value : null;

            $record->items()->create([
                'item_type'          => $itemType,
                'quantity'           => max(1, (int) ($item['quantity'] ?? 1)),
                'container_size'     => $isContainer ? ($item['container_size'] ?? null) : null,
                'package_type'       => ($isContainer ? ($item['package_unit'] ?? null) : ($item['package_type'] ?? null)) ?: null,
                'package_qty'        => $isContainer && is_numeric($item['package_qty'] ?? null) ? max(1, (int) $item['package_qty']) : null,
                'container_no'       => $isContainer ? $shown('container_no', $item['container_no'] ?? null) : null,
                'seal_no'            => $isContainer ? $shown('seal_no', $item['seal_no'] ?? null) : null,
                'vehicle_size'       => $shown('vehicle_size', $item['vehicle_size'] ?? null),
                'net_weight'         => $number('net_weight'),
                'gross_weight'       => $number('gross_weight'),
                'chargeable_weight'  => $shown('chargeable_weight', $number('chargeable_weight')),
                'weight_unit'        => ($item['weight_unit'] ?? null) ?: 'KG',
                'volume_cbm'         => $number('volume_cbm'),
                'is_dangerous_goods' => ! empty($item['is_dangerous_goods']),
                'special_handling'   => $item['special_handling'] ?? null,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $refs
     */
    private function savePaymentRefs(Model $record, array $refs): void
    {
        foreach ($refs as $ref) {
            if (isset($ref['type'], $ref['ref_no'])) {
                $record->paymentRefs()->create(['type' => $ref['type'], 'ref_no' => $ref['ref_no']]);
            }
        }
    }

    /**
     * A row without an amount is a blank row and is not kept.
     *
     * @param  array<int, array<string, mixed>>  $rates
     */
    private function saveRates(Model $record, string $type, array $rates): void
    {
        foreach ($rates as $rate) {
            if (isset($rate['amount'])) {
                $record->rates()->create([
                    'type'         => $type,
                    'company_name' => $rate['company_name'] ?? null,
                    'amount'       => $rate['amount'],
                ]);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $costs
     */
    private function saveOtherCosts(Model $record, array $costs): void
    {
        foreach ($costs as $cost) {
            if (isset($cost['description'], $cost['amount_bdt'])) {
                $record->otherCosts()->create([
                    'description' => $cost['description'],
                    'amount_bdt'  => $cost['amount_bdt'],
                ]);
            }
        }
    }
}
