{{-- Partial job panel. Var: $freightBooking (parent + partials loaded) --}}
@if ($freightBooking->isPartial())
    @if ($freightBooking->parent)
        <div class="section-card" id="partial-jobs">
            <div class="section-body small">
                <i class="fa fa-code-branch me-1" aria-hidden="true"></i> This is a partial job of
                <a href="{{ route('nas-freights.freight-import-bookings.show', $freightBooking->parent_booking_id) }}"
                    class="fw-semibold text-nowrap">{{ $freightBooking->parent->freight_booking_no }}</a>.
                <span class="badge bg-warning text-dark ms-1 text-nowrap">Partial #{{ $freightBooking->partial_seq }}</span>
            </div>
        </div>
    @endif
@else
    <div class="section-card" id="partial-jobs">
        <div class="form-header">
            <i class="fa fa-code-branch me-1" aria-hidden="true"></i> Partial Jobs
            <span class="badge bg-light text-dark ms-1">{{ $freightBooking->partials->count() }}</span>
        </div>
        @if ($freightBooking->partials->isEmpty())
            <p class="text-muted small mb-0 p-3">No partial jobs yet.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small text-nowrap">
                    <thead class="table-light">
                        <tr>
                            <th>Booking/Job No</th>
                            <th>Booking Date</th>
                            <th>Status</th>
                            <th class="text-end"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($freightBooking->partials as $partial)
                            <tr>
                                <td class="fw-semibold">{{ $partial->freight_booking_no }}</td>
                                <td>{{ $partial->booking_date?->format('d M Y') ?? '—' }}</td>
                                <td>{{ $partial->status }}</td>
                                <td class="text-end">
                                    @if (auth()->user()?->hasPermission('freight.import-booking.view'))
                                        <a href="{{ route('nas-freights.freight-import-bookings.show', $partial->id) }}"
                                            class="btn btn-sm btn-outline-info py-0 px-1" title="View"
                                            aria-label="View {{ $partial->freight_booking_no }}"><i class="fa fa-eye" aria-hidden="true"></i></a>
                                    @endif
                                    @if (auth()->user()?->hasPermission('freight.import-booking.edit'))
                                        <a href="{{ route('nas-freights.freight-import-bookings.edit', $partial->id) }}"
                                            class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit"
                                            aria-label="Edit {{ $partial->freight_booking_no }}"><i class="fa fa-edit" aria-hidden="true"></i></a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
