{{-- ═══ JOB SOURCE: an RFQ job came from its RFQ, a CFQ job was typed by hand ═══ --}}
<div class="section-card booking-info" id="fbJobSourceCard">
    <div class="form-header"><i class="fa fa-link me-1" aria-hidden="true"></i> Job Source</div>
    <div class="section-body">
        <div class="d-flex flex-wrap gap-3 align-items-center small">
            <span><span class="fb-label d-inline">Booking Job Type:</span>
                <span class="badge bg-light text-dark border">{{ \App\Enums\NasFreights\FreightJobSourceEnum::tryFrom($jobSource)?->label() }}</span></span>
            @if ($freightBooking->rfq_id)
                <span><span class="fb-label d-inline">From RFQ:</span>
                    <a href="{{ route('nas-freights.rfqs.show', $freightBooking->rfq_id) }}">{{ $freightBooking->rfq_no }}</a></span>
            @endif
            {{-- What the RFQ holds and the job form has no input for. --}}
            @if ($isNewJob)
                @foreach ([
                    'RFQ Date'          => $rfq->rfq_date?->format('d M Y'),
                    'Valid Until'       => $rfq->valid_until?->format('d M Y'),
                    'Place of Receipt'  => $rfq->place_of_receipt,
                    'Place of Delivery' => $rfq->place_of_delivery,
                ] as $label => $value)
                    <span><span class="fb-label d-inline">{{ $label }}:</span> {{ $value ?: '—' }}</span>
                @endforeach
            @endif
        </div>
    </div>
</div>
