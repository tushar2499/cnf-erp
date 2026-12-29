@extends('nas-freights.layouts.app')

@section('title', 'RFQ — ' . $rfq->rfq_no)

@push('styles')
@include('nas-freights.partials._detail-tokens')
<style>
.status-Draft   { background:var(--nf-neutral-bg); color:var(--nf-neutral-text); }
.status-Pending { background:var(--nf-warning-bg); color:var(--nf-warning-text); }
.status-Win     { background:var(--nf-success-bg); color:var(--nf-success-text); }
.status-Lose    { background:var(--nf-danger-bg); color:var(--nf-danger-text); }
</style>
@endpush

@section('content')

<div class="d-flex align-items-center justify-content-between mb-3">
    <div></div>
    <div class="fw-bold" style="font-size:.95rem; color:var(--nf-brand);">
        RFQ Detail &nbsp;<span class="badge bg-light text-dark border fs-6">{{ $rfq->rfq_no }}</span>
        &nbsp;<span class="status-pill status-{{ $rfq->status }}">{{ $rfq->status }}</span>
        @if($rfq->status === 'Lose' && $rfq->lost_reason)
        <div class="info-sub text-center fw-normal">Reason: {{ $rfq->lost_reason }}</div>
        @endif
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('nas-freights.rfqs.edit', $rfq->id) }}" class="btn btn-sm btn-outline-primary">
            <i class="fa fa-edit me-1"></i> Edit
        </a>
        <a href="{{ route('nas-freights.rfqs.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

@if(session('success'))
<div class="alert alert-success alert-dismissible fade show py-2 mb-2">
    {{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif
@if(session('error'))
<div class="alert alert-danger alert-dismissible fade show py-2 mb-2">
    {{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

@php
    $selectedStatus = old('status', $rfq->status);
    $selectedReason = old('lost_reason', $rfq->lost_reason);
@endphp

<div class="section-card">
    <div class="section-body">
        <form method="POST" action="{{ route('nas-freights.rfqs.update-status', $rfq->id) }}" class="d-flex flex-wrap align-items-center gap-3">
            @csrf @method('PATCH')

            <div class="d-flex flex-wrap align-items-center gap-3" role="radiogroup" aria-labelledby="statusBarLabel">
                <span class="info-label mb-0" id="statusBarLabel">Set Status</span>
                @foreach(['Draft' => ['secondary', null], 'Pending' => ['warning text-dark', 'Sent to Client'], 'Win' => ['success', null], 'Lose' => ['danger', null]] as $val => [$color, $note])
                <div class="form-check mb-0">
                    <input class="form-check-input" type="radio" name="status" id="status_{{ $val }}" value="{{ $val }}"
                        {{ $selectedStatus === $val ? 'checked' : '' }}
                        onchange="document.getElementById('lostReasonWrap').style.display = (this.value==='Lose') ? '' : 'none'">
                    <label class="form-check-label" for="status_{{ $val }}">
                        <span class="badge bg-{{ $color }}">{{ $val }}</span>
                        @if($note)
                        <span class="info-sub">{{ $note }}</span>
                        @endif
                    </label>
                </div>
                @endforeach
            </div>

            {{-- No Bootstrap display class here: it would override the inline display:none. --}}
            <div id="lostReasonWrap" style="{{ $selectedStatus === 'Lose' ? '' : 'display:none' }}">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <label class="info-label mb-0" for="lost_reason">Lost Reason <span class="text-danger">*</span></label>
                    <select name="lost_reason" id="lost_reason" class="form-select form-select-sm w-auto @error('lost_reason') is-invalid @enderror">
                        <option value="">-- Select lost reason --</option>
                        @foreach($lostReasons as $reason)
                        <option value="{{ $reason }}" {{ $selectedReason === $reason ? 'selected' : '' }}>{{ $reason }}</option>
                        @endforeach
                    </select>
                    @error('lost_reason')
                    <span class="text-danger small" role="alert">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <button type="submit" class="btn btn-sm btn-primary">
                <i class="fa fa-check me-1" aria-hidden="true"></i> Update Status
            </button>
        </form>
    </div>
</div>

@include('nas-freights.rfqs._booking-jobs', ['wide' => true])

    <div class="section-card">
        <div class="form-header"><i class="fa fa-file-signature me-1"></i> RFQ Information</div>
        <div class="section-body">
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <div class="info-label">RFQ No</div>
                    <div class="info-value fw-bold">{{ $rfq->rfq_no }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">RFQ Date</div>
                    <div class="info-value">{{ $rfq->rfq_date?->format('d M Y') ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Valid Until</div>
                    <div class="info-value">{{ $rfq->valid_until?->format('d M Y') ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Salesperson</div>
                    <div class="info-value">{{ $rfq->salesperson?->name ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="info-label">Customer</div>
                    <div class="info-value fw-semibold">{{ $rfq->customer?->name ?? '—' }}</div>
                    @if($rfq->customer?->customer_id)
                    <div class="info-sub">{{ $rfq->customer->customer_id }}</div>
                    @endif
                </div>
                <div class="col-6 col-md-4">
                    <div class="info-label">Overseas Agent</div>
                    <div class="info-value">
                        @if($rfq->overseasAgent)
                            <span class="fw-semibold">{{ $rfq->overseasAgent->name }}</span>
                            <div class="info-sub">{{ $rfq->overseasAgent->agent_code }}@if($rfq->overseasAgent->country) &nbsp;·&nbsp;{{ $rfq->overseasAgent->country }}@endif</div>
                        @else
                            —
                        @endif
                    </div>
                </div>
                @if($rfq->type !== 'import')
                <div class="col-6 col-md-4">
                    <div class="info-label">Shipping Carrier</div>
                    <div class="info-value">
                        @if($rfq->shippingCarrier)
                            <span class="fw-semibold">{{ $rfq->shippingCarrier->name }}</span>
                            <div class="info-sub">{{ $rfq->shippingCarrier->carrier_code }}@if($rfq->shippingCarrier->scac_code) &nbsp;·&nbsp;SCAC: {{ $rfq->shippingCarrier->scac_code }}@endif</div>
                        @else
                            —
                        @endif
                    </div>
                </div>
                @endif
                <div class="col-6 col-md-2">
                    <div class="info-label">Type</div>
                    <div class="info-value">
                        @if($rfq->type === 'import')
                            <span class="badge bg-info text-dark">Import</span>
                        @else
                            <span class="badge bg-warning text-dark">Export</span>
                        @endif
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">MOD/Service Type</div>
                    <div class="info-value">{{ $rfq->service_type ?? '—' }}</div>
                </div>
                @if($rfq->type === 'import')
                <div class="col-6 col-md-3">
                    <div class="info-label">Cargo Service Type</div>
                    <div class="info-value">{{ $rfq->cargo_service_type ?? '—' }}</div>
                </div>
                @endif
                <div class="col-6 col-md-3">
                    <div class="info-label">Incoterms</div>
                    <div class="info-value">{{ $rfq->incoterms ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Currency</div>
                    <div class="info-value">{{ $rfq->currency ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Port of Loading (POL)</div>
                    <div class="info-value">{{ $rfq->pol ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Port of Discharge (POD)</div>
                    <div class="info-value">{{ $rfq->pod ?? '—' }}</div>
                </div>
                @if($rfq->commodity_description)
                <div class="col-md-6">
                    <div class="info-label">Commodity Description</div>
                    <div class="info-value">{{ $rfq->commodity_description }}</div>
                </div>
                @endif
                @if($rfq->remarks)
                <div class="col-md-6">
                    <div class="info-label">Remarks</div>
                    <div class="info-value">{{ $rfq->remarks }}</div>
                </div>
                @endif
            </div>
        </div>
    </div>

    <div class="section-card">
        <div class="form-header"><i class="fa fa-boxes me-1"></i> Cargo / Shipment Details</div>
        <div class="section-body p-0">
            @if($rfq->items->isEmpty())
            <div class="text-center text-muted py-3" style="font-size:.8rem;"><i class="fa fa-inbox me-1"></i> No cargo items.</div>
            @else
            <div style="overflow-x:auto;">
                <table class="table table-bordered table-hover mb-0 cargo-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Type</th>
                            <th>Size / Package</th>
                            <th>HS Code</th>
                            <th>Commodity</th>
                            <th>Qty</th>
                            <th>Weight</th>
                            <th>CBM</th>
                            @if($rfq->type !== 'import')
                            <th>Origin</th>
                            @endif
                            <th>DG</th>
                            <th>Special</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rfq->items as $i => $item)
                        <tr>
                            <td class="text-center fw-bold">{{ $i + 1 }}</td>
                            <td>
                                @if($item->item_type === 'container')
                                    <span class="badge bg-primary bg-opacity-75">Container</span>
                                @else
                                    <span class="badge bg-secondary">Package</span>
                                @endif
                            </td>
                            <td>{{ $item->container_size ?? $item->package_type ?? '—' }}</td>
                            <td>{{ $item->hs_code ?? '—' }}</td>
                            <td>{{ $item->commodity ?? '—' }}</td>
                            <td class="text-center">{{ $item->quantity }}</td>
                            <td class="text-end text-nowrap">
                                {{ $item->gross_weight ? number_format($item->gross_weight, 2).' '.$item->weight_unit : '—' }}
                            </td>
                            <td class="text-end">{{ $item->volume_cbm ? number_format($item->volume_cbm, 3) : '—' }}</td>
                            @if($rfq->type !== 'import')
                            <td>{{ $item->country_of_origin ?? '—' }}</td>
                            @endif
                            <td class="text-center">
                                @if($item->is_dangerous_goods)
                                    <span class="badge bg-danger">DG</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>{{ $item->special_handling ?? '—' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>

    @if ($rfq->type === 'import')
        @include('nas-freights.rfqs._booking-information')
    @endif

@include('shared.audit._info', ['record' => $rfq])
@endsection
