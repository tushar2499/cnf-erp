{{-- Booking jobs made from an import RFQ, and the button that makes one more (Win RFQs only). --}}
        @if($rfq->type === 'import')
        <div class="section-card">
            <div class="form-header"><i class="fa fa-ship me-1"></i> Booking Jobs</div>
            <div class="section-body">
                @forelse($rfq->freightBookings as $job)
                <div class="d-flex justify-content-between align-items-center mb-1" style="font-size:.8rem;">
                    <a href="{{ route('nas-freights.freight-import-bookings.show', $job->id) }}" class="fw-bold">{{ $job->freight_booking_no }}</a>
                    <span class="text-muted">{{ $job->booking_date?->format('d M Y') }} · {{ $job->service_type }} · {{ $job->status }}</span>
                </div>
                @empty
                <p class="mb-2" style="font-size:.75rem; color:#6b7280;">No booking job has been made from this RFQ yet.</p>
                @endforelse

                @if($rfq->status === 'Win')
                {{-- Only opens the filled create job page: the job is made when the user confirms there. --}}
                <a href="{{ route('nas-freights.rfqs.booking-jobs.create', $rfq->id) }}" class="btn btn-sm btn-success w-100 mt-2">
                    <i class="fa fa-plus me-1" aria-hidden="true"></i> Create Booking Job
                </a>
                @else
                <p class="mt-2 mb-0" style="font-size:.72rem; color:#6b7280;">A booking job can be made when the RFQ status is Win.</p>
                @endif
            </div>
        </div>
        @endif
