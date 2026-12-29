@extends('nas-freights.layouts.app')

@section('title', 'Expense — ' . $exportBooking->export_booking_no)

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-receipt me-2 text-success"></i> Expense —
            <span class="text-muted fw-normal">{{ $exportBooking->export_booking_no }}</span>
        </h4>
        <a href="{{ route('nas-freights.freight-export-bookings.show', $exportBooking->id) }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1"></i> Back to Booking/Job
        </a>
    </div>

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show py-2 mb-2">
            {{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Booking Summary --}}
    <div class="booking-card">
        <div class="section-bar" style="background:#0a4f3c"><i class="fa fa-ship me-2"></i>Export Booking/Job Information</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-2">
                    <div class="info-label">Booking/Job No</div>
                    <div class="info-value fw-bold">{{ $exportBooking->export_booking_no }}</div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="info-label">Date</div>
                    <div class="info-value">{{ $exportBooking->booking_date?->format('d M Y') ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="info-label">Status</div>
                    <div class="info-value">
                        <span class="badge
                            @if($exportBooking->status === 'Confirmed') bg-success
                            @elseif($exportBooking->status === 'In-Transit') bg-info text-dark
                            @elseif($exportBooking->status === 'Delivered') bg-primary
                            @elseif($exportBooking->status === 'Cancelled') bg-danger
                            @else bg-secondary
                            @endif">{{ $exportBooking->status }}</span>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Customer</div>
                    <div class="info-value fw-semibold">{{ $exportBooking->customer?->name ?? '—' }}</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="info-label">Service / Route</div>
                    <div class="info-value">{{ $exportBooking->service_type ?? '—' }}
                        @if($exportBooking->pol || $exportBooking->pod)
                            &nbsp;<span class="text-muted">·</span>&nbsp;{{ $exportBooking->pol ?? '—' }} → {{ $exportBooking->pod ?? '—' }}
                        @endif
                    </div>
                </div>
                @if($exportBooking->documentNumbers('export_bl') !== '')
                    <div class="col-6 col-md-2">
                        <div class="info-label">Export B/L No</div>
                        <div class="info-value">{{ $exportBooking->documentNumbers('export_bl') }}</div>
                    </div>
                @endif
                @if($exportBooking->documentNumbers('shipping_bill') !== '')
                    <div class="col-6 col-md-2">
                        <div class="info-label">S.B. No</div>
                        <div class="info-value">{{ $exportBooking->documentNumbers('shipping_bill') }}</div>
                    </div>
                @endif
                @if($exportBooking->salesperson)
                    <div class="col-6 col-md-2">
                        <div class="info-label">Salesperson</div>
                        <div class="info-value">{{ $exportBooking->salesperson->name }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @include('nas-freights.freight-export-bookings._expense-form', [
        'formAction' => route('nas-freights.freight-export-bookings.expense.update', $exportBooking->id),
        'backUrl' => route('nas-freights.freight-export-bookings.show', $exportBooking->id),
    ])
@endsection
