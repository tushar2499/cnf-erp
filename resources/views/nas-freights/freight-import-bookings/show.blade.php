@extends('nas-freights.layouts.app')

@section('title', 'Freight Import Booking/Job — ' . $freightBooking->freight_booking_no)

@push('styles')
<style>
.info-label  { font-size:.68rem; font-weight:700; color:#5b6882; text-transform:uppercase; letter-spacing:.04em; margin-bottom:.1rem; }
.info-value  { font-size:.82rem; color:#1e293b; overflow-wrap:anywhere; }
.section-card { border:1px solid #dee2e6; border-radius:.35rem; margin-bottom:.9rem; }
.form-header  { background:linear-gradient(135deg,#0a4f3c,#14b8a6); color:#fff; padding:.45rem .9rem; border-radius:.35rem .35rem 0 0; font-weight:600; font-size:.78rem; }
.section-body { padding:.65rem .85rem; }
.cargo-head { padding:.35rem .85rem; border-top:1px solid #dee2e6; font-size:.75rem; font-weight:700; color:#0a4f3c; background:#f4faf8; }
.cargo-table th { background:#f1f3f5; font-size:.68rem; font-weight:700; padding:.25rem .5rem; white-space:nowrap; }
.cargo-table td { font-size:.75rem; padding:.3rem .5rem; vertical-align:middle; }
.status-pill  { font-size:.85rem; padding:.35rem .85rem; border-radius:2rem; font-weight:700; display:inline-block; }
.status-Draft      { background:#e2e8f0; color:#475569; }
.status-Confirmed  { background:#dcfce7; color:#166534; }
.status-In-Transit { background:#dbeafe; color:#1e40af; }
.status-Delivered  { background:#ede9fe; color:#5b21b6; }
.status-Cancelled  { background:#fee2e2; color:#991b1b; }

.info-sub { font-size:.7rem; color:#6b7280; margin-top:.05rem; }

/* ── Financial Summary card ── */
.fin-summary-card { width:100%; max-width:480px; border:1px solid #dee2e6; border-radius:.35rem; }
.fin-summary-body { padding:.45rem .65rem .55rem; }

.fin-meta-bar {
    display:flex; align-items:center; gap:.45rem;
    background:#f4faf8; border:1px solid #c8e6de; border-radius:.25rem;
    padding:.3rem .6rem; margin-bottom:.45rem;
}
.fin-cur-chip {
    font-size:.72rem; font-weight:700; color:#fff;
    background:#0a4f3c; border-radius:.2rem;
    padding:.1rem .45rem; letter-spacing:.03em; flex-shrink:0;
}
.fin-meta-divider { color:#adb5bd; font-size:.75rem; }
.fin-meta-txt { font-size:.73rem; color:#374151; line-height:1.3; }
.fin-meta-txt strong { color:#0a4f3c; }

.fin-table { border-collapse:collapse; width:100%; }
.fin-table thead th {
    font-size:.65rem; font-weight:700; color:#6c757d;
    padding:0 .35rem .22rem; border-bottom:1px solid #dee2e6; white-space:nowrap;
}
.fin-table tbody td, .fin-table tbody th { padding:.28rem .35rem; vertical-align:middle; }
.fin-table tbody tr:not(:last-child) td, .fin-table tbody tr:not(:last-child) th { border-bottom:1px solid #f0f0f0; }
.fin-table tbody th { font-size:.7rem; font-weight:600; color:#495057; overflow-wrap:anywhere; }
.fin-cur-badge {
    font-size:.6rem; font-weight:700; color:#0a4f3c;
    background:#e8f5f1; border-radius:.2rem; padding:.05rem .25rem; margin-left:.2rem;
}
.fin-amount-val { font-size:.78rem; font-weight:600; color:#1e293b; }
.fin-bdt-val { font-size:.78rem; font-weight:700; color:#0a4f3c; }
.fin-table tbody .fin-row-profit th, .fin-table tbody .fin-row-profit td { color:#166534; }
.fin-table tbody .fin-row-loss th, .fin-table tbody .fin-row-loss td { color:#991b1b; }
</style>
@endpush

@section('content')
@php
    $money = fn ($value) => $value !== null ? number_format((float) $value, 3) : '—';
    $date = fn ($value) => $value?->format('d M Y') ?? '—';
    $rateText = fn ($value) => $value !== null ? rtrim(rtrim(number_format((float) $value, 6), '0'), '.') : '—';
    $cargoColumns = $freightBooking->cargoColumnsToShow();
    $profitAndLoss = $freightBooking->profitAndLoss();
    $currency = $freightBooking->currency ?? 'BDT';
    $isLocal = $currency === 'BDT';
    $modeIcon = ['Sea' => 'fa-ship', 'Air' => 'fa-plane', 'Road' => 'fa-truck'][$freightBooking->service_type] ?? 'fa-boxes';

    $commonFields = [
        'Booking/Job Date'    => $date($freightBooking->booking_date),
        'Salesperson'         => $freightBooking->salesperson?->name,
        'Cargo Service Type'  => $freightBooking->cargo_service_type,
        'Incoterms'           => $freightBooking->incoterms,
        'Port of Loading (POL)'   => $freightBooking->pol,
        'Port of Discharge (POD)' => $freightBooking->pod,
        \App\Models\NasFreights\NasFreightsFreightBooking::etdLabel($freightBooking->service_type) => $date($freightBooking->etd),
        'Arrival Date / ETA'  => $date($freightBooking->eta),
        'RFQ/Tender No'       => $freightBooking->rfq_tender_no,
        'LC / TT / CAD No'    => $freightBooking->lc_tt_cad_no,
        'Customer Invoice No'   => $freightBooking->customer_invoice_no,
        'Customer Invoice Date' => $date($freightBooking->customer_invoice_date),
        'Agent Invoice No'    => $freightBooking->agent_invoice_no,
        'Country of Origin'   => $freightBooking->country_of_origin,
    ];

    // Entered on older bookings only; shown when they hold a value.
    $commonFields += array_filter([
        'Place of Receipt'  => $freightBooking->place_of_receipt,
        'Place of Delivery' => $freightBooking->place_of_delivery,
        'IGM No'            => $freightBooking->igm_no,
        'Delivery Order No' => $freightBooking->delivery_order_no,
    ]);
@endphp

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div></div>
    <div class="fw-bold" style="font-size:.95rem; color:#0a4f3c;">
        Freight Import Booking/Job &nbsp;<span class="badge bg-light text-dark border fs-6">{{ $freightBooking->freight_booking_no }}</span>
        &nbsp;<span class="status-pill status-{{ str_replace(' ', '-', $freightBooking->status) }}">{{ $freightBooking->status }}</span>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('nas-freights.freight-import-bookings.edit', $freightBooking->id) }}" class="btn btn-sm btn-outline-primary">
            <i class="fa fa-edit me-1"></i> Edit
        </a>
        <a href="{{ route('nas-freights.freight-import-bookings.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show py-2 mb-2">
    {{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

<div class="row g-3">
    <div class="col-lg-8">

        <div class="section-card">
            <div class="form-header"><i class="fa fa-clipboard-list me-1" aria-hidden="true"></i> Common Details</div>
            <div class="section-body">
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <div class="info-label">Customer (Importer)</div>
                        <div class="info-value fw-semibold">{{ $freightBooking->customer?->name ?? '—' }}</div>
                        @if($freightBooking->customer?->customer_id)
                        <div class="info-sub">{{ $freightBooking->customer->customer_id }}</div>
                        @endif
                    </div>
                    <div class="col-12 col-sm-6">
                        <div class="info-label">Overseas Agent</div>
                        @if($freightBooking->overseasAgent)
                        <div class="info-value fw-semibold">{{ $freightBooking->overseasAgent->name }}</div>
                        <div class="info-sub">{{ $freightBooking->overseasAgent->agent_code }}@if($freightBooking->overseasAgent->country) &nbsp;·&nbsp; {{ $freightBooking->overseasAgent->country }}@endif</div>
                        @else
                        <div class="info-value">—</div>
                        @endif
                    </div>

                    @foreach($commonFields as $label => $value)
                    <div class="col-6 col-md-3">
                        <div class="info-label">{{ $label }}</div>
                        <div class="info-value">{{ filled($value) ? $value : '—' }}</div>
                    </div>
                    @endforeach

                    <div class="col-6 col-md-3">
                        <div class="info-label">Booking Job Type</div>
                        <div class="info-value">{{ \App\Enums\NasFreights\FreightJobSourceEnum::tryFrom((string) $freightBooking->job_source)?->label() ?? '—' }}</div>
                    </div>

                    @if($freightBooking->rfq_no)
                    <div class="col-6 col-md-3">
                        <div class="info-label">From RFQ</div>
                        <div class="info-value"><a href="{{ route('nas-freights.rfqs.show', $freightBooking->rfq_id) }}">{{ $freightBooking->rfq_no }}</a></div>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="section-card">
            <div class="form-header"><i class="fa {{ $modeIcon }} me-1" aria-hidden="true"></i> {{ $freightBooking->service_type }} Details</div>
            <div class="section-body">
                <div class="row g-2">
                    @foreach($freightBooking->modeFieldsToShow() as $field => $label)
                    <div class="col-6 col-md-3">
                        <div class="info-label">{{ $label }}</div>
                        @if($field === 'shipping_carrier_id')
                            @if($freightBooking->shippingCarrier)
                            <div class="info-value fw-semibold">{{ $freightBooking->shippingCarrier->name }}</div>
                            <div class="info-sub">{{ $freightBooking->shippingCarrier->carrier_code }}@if($freightBooking->shippingCarrier->scac_code) &nbsp;·&nbsp; SCAC: {{ $freightBooking->shippingCarrier->scac_code }}@endif</div>
                            @else
                            <div class="info-value">—</div>
                            @endif
                        @elseif(str_ends_with($field, '_date'))
                            <div class="info-value">{{ $date($freightBooking->{$field}) }}</div>
                        @else
                            <div class="info-value">{{ filled($freightBooking->{$field}) ? $freightBooking->{$field} : '—' }}</div>
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="cargo-head"><i class="fa fa-boxes me-1" aria-hidden="true"></i> Cargo / Shipment Details</div>
            @if($freightBooking->items->isEmpty())
            <div class="text-center text-muted py-3" style="font-size:.8rem;"><i class="fa fa-inbox me-1"></i> No cargo items.</div>
            @else
            <div style="overflow-x:auto;">
                <table class="table table-bordered table-hover mb-0 cargo-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            @foreach($cargoColumns as $column => $heading)
                            <th>{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($freightBooking->items as $i => $item)
                        @php $isContainer = $item->item_type === 'container'; @endphp
                        <tr>
                            <td class="text-center fw-bold">{{ $i + 1 }}</td>
                            @foreach($cargoColumns as $column => $heading)
                                @switch($column)
                                    @case('item_type')
                                        <td><span class="badge {{ $isContainer ? 'bg-primary' : 'bg-secondary' }}">{{ $isContainer ? 'Container' : 'Package' }}</span></td>
                                        @break
                                    @case('size')
                                        <td>{{ ($isContainer ? $item->container_size : $item->package_type) ?? '—' }}</td>
                                        @break
                                    @case('package_type')
                                        <td>{{ $item->package_type ?? '—' }}</td>
                                        @break
                                    @case('package_unit')
                                        <td>{{ ($isContainer ? $item->package_type : null) ?? '—' }}</td>
                                        @break
                                    @case('package_qty')
                                        <td class="text-end">{{ $item->package_qty ? number_format($item->package_qty) : '—' }}</td>
                                        @break
                                    @case('quantity')
                                        <td class="text-center">{{ $item->quantity }}</td>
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
                                        <td class="text-center text-nowrap">
                                            @if($item->is_dangerous_goods) <span class="badge bg-danger">DG</span>
                                            @else Non-DG @endif
                                        </td>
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
            @endif
        </div>

    </div>

    <div class="col-lg-4">

        <div class="section-card">
            <div class="form-header"><i class="fa fa-tasks me-1"></i> Status</div>
            <div class="section-body text-center py-3">
                <div class="status-pill status-{{ str_replace(' ', '-', $freightBooking->status) }}">{{ $freightBooking->status }}</div>
            </div>
        </div>

        @if($freightBooking->commodity_description || $freightBooking->hs_codes || $freightBooking->remarks)
        <div class="section-card">
            <div class="form-header"><i class="fa fa-sticky-note me-1"></i> Notes</div>
            <div class="section-body">
                @if($freightBooking->commodity_description)
                <div class="mb-2">
                    <div class="info-label">Commodity</div>
                    <div class="info-value">{{ $freightBooking->commodity_description }}</div>
                </div>
                @endif
                @if($freightBooking->hs_codes)
                <div class="mb-2">
                    <div class="info-label">HS Code</div>
                    <div class="info-value d-flex flex-wrap gap-1">
                        @foreach($freightBooking->hs_codes as $hsCode)
                        <span class="badge bg-light text-dark border">{{ $hsCode }}</span>
                        @endforeach
                    </div>
                </div>
                @endif
                @if($freightBooking->remarks)
                <div>
                    <div class="info-label">Remarks</div>
                    <div class="info-value">{{ $freightBooking->remarks }}</div>
                </div>
                @endif
            </div>
        </div>
        @endif

        <div class="section-card">
            <div class="form-header"><i class="fa fa-info-circle me-1"></i> Record Info</div>
            <div class="section-body">
                <div class="mb-1">
                    <span class="info-label">Created</span>
                    <div class="info-value">{{ $freightBooking->created_at->format('d M Y, h:i A') }}</div>
                </div>
                <div>
                    <span class="info-label">Last Updated</span>
                    <div class="info-value">{{ $freightBooking->updated_at->format('d M Y, h:i A') }}</div>
                </div>
            </div>
        </div>

    </div>
</div>

@include('nas-freights.freight-import-bookings._expense', ['freightBooking' => $freightBooking])

@include('nas-freights.freight-import-bookings._bills', ['freightBooking' => $freightBooking])

<div class="d-flex justify-content-end mt-1 mb-3">
    <div class="fin-summary-card">
        <div class="form-header py-1"><i class="fa fa-exchange-alt me-1"></i> Financial Summary</div>
        <div class="fin-summary-body">

            <div class="fin-meta-bar">
                <span class="fin-cur-chip">{{ $currency }}</span>
                <span class="fin-meta-divider">·</span>
                <span class="fin-meta-txt">
                    Exchange Rate:&nbsp;
                    <strong>1 {{ $currency }} = {{ $isLocal ? '1' : $rateText($freightBooking->exchange_rate) }} BDT</strong>
                </span>
            </div>

            <table class="fin-table">
                <thead>
                    <tr>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-end">Amount <span class="fin-cur-badge">{{ $currency }}</span></th>
                        <th scope="col" class="text-end">BDT</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <th scope="row">Buying Rate</th>
                        <td class="text-end fin-amount-val">{{ $money($freightBooking->buy_amount) }}</td>
                        <td class="text-end fin-bdt-val">{{ $money($freightBooking->buy_bdt_amount) }}</td>
                    </tr>
                    <tr>
                        <th scope="row">Selling Rate</th>
                        <td class="text-end fin-amount-val">{{ $money($freightBooking->sell_amount) }}</td>
                        <td class="text-end fin-bdt-val">{{ $money($freightBooking->sell_bdt_amount) }}</td>
                    </tr>
                    <tr>
                        <th scope="row">
                            Commission
                            @if(! $isLocal && $freightBooking->commission_amount !== null)
                            <div class="info-sub">Rate {{ $rateText($freightBooking->commission_exchange_rate) }}</div>
                            @endif
                        </th>
                        <td class="text-end fin-amount-val">{{ $money($freightBooking->commission_amount) }}</td>
                        <td class="text-end fin-bdt-val">{{ $money($freightBooking->commission_bdt_amount) }}</td>
                    </tr>
                    <tr>
                        <th scope="row">D/O Charges</th>
                        <td></td>
                        <td class="text-end fin-bdt-val">{{ $money($freightBooking->do_charge_bdt) }}</td>
                    </tr>
                    @foreach($freightBooking->otherCosts as $cost)
                    <tr>
                        <th scope="row">{{ $cost->description }}</th>
                        <td></td>
                        <td class="text-end fin-bdt-val">{{ $money($cost->amount_bdt) }}</td>
                    </tr>
                    @endforeach
                    <tr class="fin-row-profit">
                        <th scope="row">Profit</th>
                        <td class="text-end fin-amount-val">{{ $money($profitAndLoss['profit'] ?? null) }}</td>
                        <td class="text-end fin-bdt-val">{{ $money($profitAndLoss['profit_bdt'] ?? null) }}</td>
                    </tr>
                    <tr class="fin-row-loss">
                        <th scope="row">Loss</th>
                        <td class="text-end fin-amount-val">{{ $money($profitAndLoss['loss'] ?? null) }}</td>
                        <td class="text-end fin-bdt-val">{{ $money($profitAndLoss['loss_bdt'] ?? null) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('shared.audit._info', ['record' => $freightBooking])
@endsection
