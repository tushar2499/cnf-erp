{{-- Booking information of an import RFQ, read only. A job made from this RFQ starts with these values. --}}
@php
    $job = $rfq->draftBookingJob();
    $money = fn ($value) => $value !== null ? number_format((float) $value, 3) : '—';
    $date = fn ($value) => $value?->format('d M Y') ?? '—';
    $cargoColumns = $job->cargoColumnsToShow();
    $profitAndLoss = $job->profitAndLoss();
    $currency = $job->currency ?? 'BDT';
    $details = [
        'Shipment Mode'       => $job->service_type,
        \App\Models\NasFreights\NasFreightsFreightBooking::etdLabel($job->service_type) => $date($job->etd),
        'Arrival Date / ETA'  => $date($job->eta),
        'RFQ/Tender No'       => $job->rfq_tender_no,
        'LC / TT / CAD No'    => $job->lc_tt_cad_no,
        'Customer Invoice No'   => $job->customer_invoice_no,
        'Customer Invoice Date' => $date($job->customer_invoice_date),
        'Agent Invoice No'    => $job->agent_invoice_no,
        'Country of Origin'   => $job->country_of_origin,
        'HS Codes'            => $job->hs_codes ? implode(', ', $job->hs_codes) : null,
    ];
    foreach ($job->modeFieldsToShow() as $field => $label) {
        $value = $job->{$field};
        $details[$label] = $field === 'shipping_carrier_id'
            ? $rfq->shippingCarrier?->name
            : ($value instanceof \Carbon\Carbon ? $date($value) : $value);
    }
@endphp

<div class="section-card">
    <div class="form-header"><i class="fa fa-clipboard-list me-1" aria-hidden="true"></i> Booking Information</div>
    <div class="section-body">
        <div class="row g-2">
            @foreach ($details as $label => $value)
                <div class="col-6 col-md-3">
                    <div class="info-label">{{ $label }}</div>
                    <div class="info-value">{{ filled($value) ? $value : '—' }}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>

@if ($job->items->isNotEmpty())
    <div class="section-card">
        <div class="form-header"><i class="fa fa-boxes me-1" aria-hidden="true"></i> Cargo / Shipment Details</div>
        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-0" style="font-size:.75rem;">
                <thead>
                    <tr>
                        <th>#</th>
                        @foreach ($cargoColumns as $heading)
                            <th>{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($job->items as $i => $item)
                        @php $isContainer = $item->item_type === 'container'; @endphp
                        <tr>
                            <td class="text-center fw-bold">{{ $i + 1 }}</td>
                            @foreach ($cargoColumns as $column => $heading)
                                @switch($column)
                                    @case('item_type')
                                        <td>{{ $isContainer ? 'Container' : 'Package' }}</td>
                                        @break
                                    @case('size')
                                        <td>{{ ($isContainer ? $item->container_size : $item->package_type) ?? '—' }}</td>
                                        @break
                                    @case('package_unit')
                                        <td>{{ ($isContainer ? $item->package_type : null) ?? '—' }}</td>
                                        @break
                                    @case('net_weight')
                                    @case('gross_weight')
                                    @case('chargeable_weight')
                                        <td class="text-end text-nowrap">{{ $item->{$column} ? number_format($item->{$column}, 2).' '.$item->weight_unit : '—' }}</td>
                                        @break
                                    @case('volume_cbm')
                                        <td class="text-end">{{ $item->volume_cbm ? number_format($item->volume_cbm, 3) : '—' }}</td>
                                        @break
                                    @case('cargo_type')
                                        <td>{{ $item->is_dangerous_goods ? 'DG' : 'Non-DG' }}</td>
                                        @break
                                    @default
                                        <td>{{ $item->{$column} ?? '—' }}</td>
                                @endswitch
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="section-card">
    <div class="form-header"><i class="fa fa-exchange-alt me-1" aria-hidden="true"></i> Financial Summary</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0" style="font-size:.78rem;">
            <thead>
                <tr>
                    <th scope="col">Description</th>
                    <th scope="col" class="text-end">Amount ({{ $currency }})</th>
                    <th scope="col" class="text-end">Rate</th>
                    <th scope="col" class="text-end">BDT</th>
                </tr>
            </thead>
            <tbody>
                <tr><th scope="row">Buying Rate</th><td class="text-end">{{ $money($job->buy_amount) }}</td><td class="text-end">{{ $job->exchange_rate !== null ? rtrim(rtrim(number_format((float) $job->exchange_rate, 6), '0'), '.') : '—' }}</td><td class="text-end">{{ $money($job->buy_bdt_amount) }}</td></tr>
                <tr><th scope="row">Selling Rate</th><td class="text-end">{{ $money($job->sell_amount) }}</td><td class="text-end">{{ $job->exchange_rate !== null ? rtrim(rtrim(number_format((float) $job->exchange_rate, 6), '0'), '.') : '—' }}</td><td class="text-end">{{ $money($job->sell_bdt_amount) }}</td></tr>
                <tr><th scope="row">Commission</th><td class="text-end">{{ $money($job->commission_amount) }}</td><td class="text-end">{{ $job->commission_exchange_rate !== null ? rtrim(rtrim(number_format((float) $job->commission_exchange_rate, 6), '0'), '.') : '—' }}</td><td class="text-end">{{ $money($job->commission_bdt_amount) }}</td></tr>
                <tr><th scope="row">D/O Charges (BDT)</th><td></td><td></td><td class="text-end">{{ $money($job->do_charge_bdt) }}</td></tr>
                @foreach ($job->otherCosts as $cost)
                    <tr><th scope="row">{{ $cost->description }}</th><td></td><td></td><td class="text-end">{{ $money($cost->amount_bdt) }}</td></tr>
                @endforeach
                <tr class="table-success"><th scope="row">Profit</th><td class="text-end">{{ $money($profitAndLoss['profit'] ?? null) }}</td><td></td><td class="text-end">{{ $money($profitAndLoss['profit_bdt'] ?? null) }}</td></tr>
                <tr class="table-danger"><th scope="row">Loss</th><td class="text-end">{{ $money($profitAndLoss['loss'] ?? null) }}</td><td></td><td class="text-end">{{ $money($profitAndLoss['loss_bdt'] ?? null) }}</td></tr>
            </tbody>
        </table>
    </div>
</div>
