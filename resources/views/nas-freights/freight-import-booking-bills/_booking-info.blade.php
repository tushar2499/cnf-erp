{{-- Partial: booking/job summary for the import booking bill form and view.
     Optional $openInNewTab (default true): form pages keep the unsaved bill intact; the read-only view page navigates in place. --}}
<div class="row g-2">
    @if(auth()->user()->hasPermission('freight.import-booking.view'))
    @php $openInNewTab = $openInNewTab ?? true; @endphp
    <div class="col-12">
        <a href="{{ route('nas-freights.freight-import-bookings.show', $booking->id) }}"
           @if($openInNewTab) target="_blank" rel="noopener" @endif
           class="btn btn-sm btn-outline-info w-100 d-inline-flex align-items-center justify-content-center gap-2"
           style="min-height:32px;">
            <i class="fa fa-ship" aria-hidden="true"></i> Go to Booking/Job Page
            @if($openInNewTab)
                <i class="fa fa-arrow-up-right-from-square small" aria-hidden="true"></i>
                <span class="visually-hidden">(opens in a new tab)</span>
            @endif
        </a>
    </div>
    @endif
    <div class="col-6">
        <div class="info-label">Booking/Job No</div>
        <div class="info-value fw-bold text-success">{{ $booking->freight_booking_no }}</div>
    </div>
    <div class="col-6">
        <div class="info-label">Booking/Job Date</div>
        <div class="info-value">{{ $booking->booking_date?->format('d M Y') ?? '—' }}</div>
    </div>
    <div class="col-12">
        <div class="info-label">Customer (Importer)</div>
        <div class="info-value fw-semibold">{{ $booking->customer?->name ?? '—' }}</div>
        @if($booking->customer?->customer_id)
            <div style="font-size:.68rem; color:#6b7280;">{{ $booking->customer->customer_id }}</div>
        @endif
    </div>
    <div class="col-12">
        <div class="info-label">Overseas Agent</div>
        <div class="info-value">
            @if($booking->overseasAgent)
                <span class="fw-semibold">{{ $booking->overseasAgent->name }}</span>
                @if($booking->overseasAgent->country)
                    <span style="font-size:.68rem; color:#6b7280;"> — {{ $booking->overseasAgent->country }}</span>
                @endif
            @else
                —
            @endif
        </div>
    </div>
    <div class="col-6">
        <div class="info-label">Service Type</div>
        <div class="info-value">{{ implode(' · ', array_filter([$booking->service_type, $booking->cargo_service_type])) ?: '—' }}</div>
    </div>
    <div class="col-6">
        <div class="info-label">Incoterms</div>
        <div class="info-value">{{ $booking->incoterms ?? '—' }}</div>
    </div>
    <div class="col-6">
        <div class="info-label">POL</div>
        <div class="info-value">{{ $booking->pol ?? '—' }}</div>
    </div>
    <div class="col-6">
        <div class="info-label">POD</div>
        <div class="info-value">{{ $booking->pod ?? '—' }}</div>
    </div>
    @foreach(['mbl_mawb_no' => 'MBL/MAWB No', 'hbl_hawb_no' => 'HBL/HAWB No', 'consignment_note_no' => 'Consignment Note No', 'lc_tt_cad_no' => 'LC/TT/CAD No', 'customer_invoice_no' => 'Customer Invoice No'] as $field => $label)
        @if(filled($booking->{$field}))
        <div class="col-6">
            <div class="info-label">{{ $label }}</div>
            <div class="info-value fw-semibold">{{ $booking->{$field} }}</div>
        </div>
        @endif
    @endforeach
    @if($booking->currency)
    <div class="col-6">
        <div class="info-label">Booking/Job Currency</div>
        <div class="info-value">{{ $booking->currency }}</div>
    </div>
    @endif
    @if($booking->exchange_rate !== null && $booking->currency && $booking->currency !== 'BDT')
    <div class="col-6">
        <div class="info-label">Booking/Job Exchange Rate</div>
        <div class="info-value">1 {{ $booking->currency }} = {{ number_format((float) $booking->exchange_rate, 3) }} BDT</div>
    </div>
    @endif
    <div class="col-12">
        <div class="info-label">Status</div>
        <div class="info-value"><span class="badge bg-secondary">{{ $booking->status }}</span></div>
    </div>

    {{-- Existing bills on this booking/job --}}
    @php $existingBills = $booking->bills ?? collect(); @endphp
    @if($existingBills->count())
    <div class="col-12 mt-1">
        <div class="info-label mb-1">Bills on This Booking/Job</div>
        @foreach($existingBills as $eb)
        <div class="d-flex align-items-center justify-content-between p-1 rounded mb-1" style="background:#f1f5f9; font-size:.76rem;">
            <span>
                {{ $eb->billRefNo() }}
                @unless($eb->isPlain())<span class="badge bg-warning text-dark ms-1">Partial</span>@endunless
            </span>
            <span class="text-muted">{{ number_format($eb->total_bdt_amount, 2) }} BDT</span>
        </div>
        @endforeach
    </div>
    @endif

    {{-- Read by the bill form JS: the partial bill prefix inputs, and the quantity a new row starts with --}}
    <span id="bookingPrefixData" class="d-none"
        data-job-qty="{{ $booking->billQuantity() }}"
        data-job-bills="{{ $existingBills->count() }}"
        data-job-plain-bills="{{ $existingBills->filter->isPlain()->count() }}"></span>
</div>
