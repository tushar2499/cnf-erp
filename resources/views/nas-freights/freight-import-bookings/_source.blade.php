{{-- ═══ JOB SOURCE: an RFQ job came from its RFQ, a CFR job was typed by hand ═══ --}}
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
                    'RFQ Date'    => $rfq->rfq_date?->format('d M Y'),
                    'Valid Until' => $rfq->valid_until?->format('d M Y'),
                ] as $label => $value)
                    <span><span class="fb-label d-inline">{{ $label }}:</span> {{ $value ?: '—' }}</span>
                @endforeach
            @endif
        </div>
        {{-- A saved job may be linked to an RFQ, moved to another one, or unlinked (plan 141). --}}
        @unless ($isNewJob)
            <div class="row g-2 mt-1">
                <div class="col-12 col-lg-4">
                    <label class="fb-label" for="fbRfq">RFQ</label>
                    <select name="rfq_id" id="fbRfq" class="form-select fb-input" style="width:100%">
                        {{-- The empty option is what a cleared box sends, which removes the link. --}}
                        <option value=""></option>
                        @if ($selectedRfq)
                            <option value="{{ $selectedRfq['id'] }}" selected>{{ $selectedRfq['text'] }}</option>
                        @endif
                    </select>
                </div>
            </div>
        @endunless
    </div>
</div>
