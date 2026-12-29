{{-- What the status popup of the RFQ list shows about one RFQ. Loaded into the popup, so no layout. --}}
@php
    $isImport = $rfq->type === 'import';
    $date = fn ($value) => $value?->format('d M Y') ?? '—';
    $details = [
        'RFQ Date'              => $date($rfq->rfq_date),
        'Valid Until'           => $date($rfq->valid_until),
        'Customer'              => $rfq->customer ? $rfq->customer->customer_id.' — '.$rfq->customer->name : null,
        'Type'                  => $isImport ? 'Import' : 'Export',
        'POL → POD'             => ($rfq->pol ?? '—').' → '.($rfq->pod ?? '—'),
        'Salesperson'           => $rfq->salesperson?->name,
        'Overseas Agent'        => $rfq->overseasAgent?->name,
        'Incoterms'             => $rfq->incoterms,
        'Currency'              => $rfq->currency,
    ];
    // An import RFQ's mode and tender number are in its booking information below.
    $details += $isImport
        ? ['Cargo Service Type' => $rfq->cargo_service_type]
        : ['Service Type' => $rfq->service_type, 'Shipping Carrier' => $rfq->shippingCarrier?->name];
    $details += ['Commodity Description' => $rfq->commodity_description, 'Remarks' => $rfq->remarks];
    $canCreateJob = $isImport
        && auth()->user()->hasPermission('freight.import-booking.create')
        && auth()->user()->hasPermission('freight.rfq.convert');
@endphp

<div class="rfq-status-info" data-status="{{ $rfq->status }}" data-lost-reason="{{ $rfq->lost_reason }}"
    data-job-url="{{ $canCreateJob ? route('nas-freights.rfqs.booking-jobs.create', $rfq->id) : '' }}">
    <div class="section-card">
        <div class="section-body">
            <div class="row g-2">
                @foreach ($details as $label => $value)
                    <div class="col-6 col-md-3">
                        <div class="info-label">{{ $label }}</div>
                        <div class="info-value">{{ filled($value) ? $value : '—' }}</div>
                    </div>
                @endforeach
                @if ($rfq->status === 'Lose')
                    <div class="col-6 col-md-3">
                        <div class="info-label">Lost Reason</div>
                        <div class="info-value text-danger fw-semibold">{{ $rfq->lost_reason ?? '—' }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($isImport)
        @include('nas-freights.rfqs._booking-information')

        <div class="section-card mb-0">
            <div class="form-header"><i class="fa fa-ship me-1" aria-hidden="true"></i> Booking Jobs</div>
            <div class="section-body">
                @forelse ($rfq->freightBookings as $job)
                    <div class="info-value">
                        <a href="{{ route('nas-freights.freight-import-bookings.show', $job->id) }}" class="fw-bold">{{ $job->freight_booking_no }}</a>
                        · {{ $job->booking_date?->format('d M Y') }} · {{ $job->service_type }} · {{ $job->status }}
                    </div>
                @empty
                    <div class="info-sub">No booking job has been made from this RFQ yet.</div>
                @endforelse
            </div>
        </div>
    @else
        <div class="section-card mb-0">
            <div class="form-header"><i class="fa fa-boxes me-1" aria-hidden="true"></i> Cargo / Shipment Details</div>
            @if ($rfq->items->isEmpty())
                <div class="section-body info-sub">No cargo items.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-bordered table-sm cargo-table mb-0">
                        <thead>
                            <tr>
                                <th>#</th><th>Type</th><th>Size / Package</th><th>HS Code</th><th>Commodity</th><th>Qty</th><th>Weight</th><th>CBM</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rfq->items as $i => $item)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>{{ $item->item_type === 'container' ? 'Container' : 'Package' }}</td>
                                    <td>{{ $item->container_size ?? $item->package_type ?? '—' }}</td>
                                    <td>{{ $item->hs_code ?? '—' }}</td>
                                    <td>{{ $item->commodity ?? '—' }}</td>
                                    <td>{{ $item->quantity }}</td>
                                    <td class="text-end text-nowrap">{{ $item->gross_weight ? number_format($item->gross_weight, 2).' '.$item->weight_unit : '—' }}</td>
                                    <td class="text-end">{{ $item->volume_cbm ? number_format($item->volume_cbm, 3) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
