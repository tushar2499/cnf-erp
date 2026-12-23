@extends('nas-freights.layouts.app')

@section('title', 'Expense — ' . $freightBooking->freight_booking_no)

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-receipt me-2 text-success"></i> Expense —
            <span class="text-muted fw-normal">{{ $freightBooking->freight_booking_no }}</span>
        </h4>
        <a href="{{ route('nas-freights.freight-import-bookings.show', $freightBooking->id) }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1"></i> Back to Booking/Job
        </a>
    </div>

    <div class="booking-card">
        <div class="section-bar" style="background:#0a4f3c"><i class="fa fa-ship me-2"></i>Import Booking/Job Information</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-2">
                    <div class="info-label">Booking/Job No</div>
                    <div class="info-value fw-bold">{{ $freightBooking->freight_booking_no }}</div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="info-label">Date</div>
                    <div class="info-value">{{ $freightBooking->booking_date?->format('d M Y') ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="info-label">Status</div>
                    <div class="info-value">{{ $freightBooking->status }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Customer</div>
                    <div class="info-value fw-semibold">{{ $freightBooking->customer?->name ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Service / Route</div>
                    <div class="info-value">{{ $freightBooking->service_type ?? '—' }}
                        @if ($freightBooking->pol || $freightBooking->pod)
                            &nbsp;<span class="text-muted">·</span>&nbsp;{{ $freightBooking->pol ?? '—' }} → {{ $freightBooking->pod ?? '—' }}
                        @endif
                    </div>
                </div>
                @foreach ([
                    'MBL / MAWB No' => $freightBooking->mbl_mawb_no ?: $freightBooking->bl_no,
                    'HBL / HAWB No' => $freightBooking->hbl_hawb_no,
                    'Customer Invoice No' => $freightBooking->customer_invoice_no,
                    'Salesperson' => $freightBooking->salesperson?->name,
                ] as $label => $value)
                    @if (filled($value))
                        <div class="col-6 col-md-2">
                            <div class="info-label">{{ $label }}</div>
                            <div class="info-value">{{ $value }}</div>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    @if ($otherExpenses->isNotEmpty())
        <div class="alert alert-warning py-2 small" role="alert">
            This job has more than one expense record. This page edits {{ $expense->expense_no }}. Also recorded:
            @foreach ($otherExpenses as $other)
                <a href="{{ route('nas-freights.freight-import-bookings.expense.edit', ['freightBooking' => $freightBooking->id, 'expense' => $other->id]) }}" class="alert-link">{{ $other->expense_no }}</a>{{ $loop->last ? '.' : ',' }}
            @endforeach
        </div>
    @endif

    @include('nas-freights.freight-booking-expenses._job-form', [
        'formAction' => route('nas-freights.freight-import-bookings.expense.update', array_filter([
            'freightBooking' => $freightBooking->id,
            'expense' => $otherExpenses->isNotEmpty() ? $expense->id : null,
        ])),
        'backUrl' => route('nas-freights.freight-import-bookings.show', $freightBooking->id),
    ])
@endsection
