@extends('nas-freights.layouts.app')

@section('title', $isNewJob ? 'New Freight Import Booking/Job' : 'Edit Freight Import Booking/Job')

@push('styles')
    @include('nas-freights.freight-import-bookings._styles')
@endpush

@section('content')
    @php
        // A job from an RFQ is new until the user confirms; leaving the page goes back to the RFQ.
        $fromRfq = $isNewJob && $rfq;
        $backUrl = $fromRfq ? route('nas-freights.rfqs.show', $rfq->id) : route('nas-freights.freight-import-bookings.index');
    @endphp

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div></div>
        <div class="fw-bold" style="font-size:.9rem; color:#0a4f3c;">
            Freight Import Booking/Job Entry
            @unless ($isNewJob)
                <span class="ms-2 badge bg-light text-dark border">{{ $freightBooking->freight_booking_no }}</span>
            @endunless
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            @unless ($isNewJob)
                @if ($freightBooking->parent)
                    <a href="{{ route('nas-freights.freight-import-bookings.show', $freightBooking->parent_booking_id) }}" class="badge bg-warning text-dark text-decoration-none">
                        <i class="fa fa-level-up-alt me-1" aria-hidden="true"></i>Parent {{ $freightBooking->parent->freight_booking_no }}
                    </a>
                @endif
                @include('nas-freights.freight-import-bookings._partial-job-button', ['freightBooking' => $freightBooking, 'isEditPage' => true])
            @endunless
            <a href="{{ $backUrl }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1"></i> {{ $fromRfq ? 'Back To RFQ' : 'Back To List' }}
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show py-2 mb-2" role="alert" tabindex="-1" id="fbErrorSummary">
            <ul class="mb-0 small">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <form method="POST" id="fbForm"
        action="{{ $fromRfq ? route('nas-freights.rfqs.booking-jobs.store', $rfq->id) : ($isNewJob ? route('nas-freights.freight-import-bookings.store') : route('nas-freights.freight-import-bookings.update', $freightBooking->id)) }}"
        @if ($fromRfq) data-confirm="Create a booking job from {{ $rfq->rfq_no }}?" @endif>
        @csrf
        @unless ($isNewJob)
            @method('PUT')
        @endunless

        {{-- A saved job and a job being made from an RFQ show where they came from. --}}
        @if ($freightBooking)
            @include('nas-freights.freight-import-bookings._source')
        @endif

        @include('nas-freights.freight-import-bookings._common')
        @include('nas-freights.freight-import-bookings._modes')
        @include('nas-freights.freight-import-bookings._financial')

        <div class="d-flex justify-content-end gap-2 mt-3 mb-4">
            <a href="{{ $backUrl }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-times me-1"></i> Cancel
            </a>
            <button type="submit" class="btn btn-sm btn-success px-4" id="fbSubmit">
                <i class="fa fa-save me-1"></i> {{ $fromRfq ? 'Confirm & Create Job' : ($isNewJob ? 'Save' : 'Update') }}
            </button>
        </div>
    </form>

    @if (! $isNewJob)
        @include('nas-freights.freight-import-bookings._expense', ['freightBooking' => $freightBooking])
        @include('nas-freights.freight-import-bookings._bills', ['freightBooking' => $freightBooking])
        @include('nas-freights.freight-import-bookings._partial-job-panel', ['freightBooking' => $freightBooking])
    @endif

    @include('nas-freights.freight-import-bookings._quick-add')
@endsection

@push('scripts')
    @include('nas-freights.partials._lookup-quick-add')
    @include('nas-freights.freight-import-bookings._rates-script')
    @include('nas-freights.freight-import-bookings._script')
    @include('nas-freights.freight-import-bookings._quick-add-script')
@endpush
