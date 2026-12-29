{{-- Booking jobs made from an import RFQ, and the button that makes one more (Win RFQs only). --}}
        @if($rfq->type === 'import')
        <div class="section-card">
            <div class="form-header"><i class="fa fa-ship me-1"></i> Booking Jobs</div>
            <div class="section-body">
                @forelse($rfq->freightBookings as $job)
                <div class="d-flex align-items-center mb-1 {{ ($wide ?? false) ? 'flex-wrap gap-3' : 'justify-content-between' }}" style="font-size:.8rem;">
                    <a href="{{ route('nas-freights.freight-import-bookings.show', $job->id) }}" class="fw-bold">{{ $job->freight_booking_no }}</a>
                    <span class="text-body-secondary">{{ $job->booking_date?->format('d M Y') }} · {{ $job->service_type }} · {{ $job->status }}</span>
                </div>
                @empty
                <p class="mb-2 text-body-secondary" style="font-size:.75rem;">No booking job has been made from this RFQ yet.</p>
                @endforelse

                @if($rfq->status === 'Win')
                {{-- Only opens the filled create job page: the job is made when the user confirms there. --}}
                <a href="{{ route('nas-freights.rfqs.booking-jobs.create', $rfq->id) }}" class="btn btn-sm btn-success mt-2 {{ ($wide ?? false) ? '' : 'w-100' }}">
                    <i class="fa fa-plus me-1" aria-hidden="true"></i> Create Booking Job
                </a>
                @else
                <p class="mt-2 mb-0 text-body-secondary" style="font-size:.72rem;">A booking job can be made when the RFQ status is Win.</p>
                @endif
            </div>
        </div>
        @endif
