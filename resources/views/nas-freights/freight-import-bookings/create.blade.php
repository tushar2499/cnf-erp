@extends('nas-freights.layouts.app')

@section('title', $freightBooking ? 'Edit Freight Import Booking/Job' : 'New Freight Import Booking/Job')

@push('styles')
    @include('nas-freights.freight-import-bookings._styles')
@endpush

@section('content')
    <div class="d-flex align-items-center justify-content-between mb-2">
        <div></div>
        <div class="fw-bold" style="font-size:.9rem; color:#0a4f3c;">
            Freight Import Booking/Job Entry
            @if ($freightBooking)
                <span class="ms-2 badge bg-light text-dark border">{{ $freightBooking->freight_booking_no }}</span>
            @endif
        </div>
        <div>
            <a href="{{ route('nas-freights.freight-import-bookings.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1"></i> Back To List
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
        action="{{ $freightBooking ? route('nas-freights.freight-import-bookings.update', $freightBooking->id) : route('nas-freights.freight-import-bookings.store') }}">
        @csrf
        @if ($freightBooking)
            @method('PUT')
        @endif

        @include('nas-freights.freight-import-bookings._common')
        @include('nas-freights.freight-import-bookings._modes')
        @include('nas-freights.freight-import-bookings._financial')

        <div class="d-flex justify-content-end gap-2 mt-3 mb-4">
            <a href="{{ route('nas-freights.freight-import-bookings.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-times me-1"></i> Cancel
            </a>
            <button type="submit" class="btn btn-sm btn-success px-4" id="fbSubmit">
                <i class="fa fa-save me-1"></i> {{ $freightBooking ? 'Update' : 'Save' }}
            </button>
        </div>
    </form>

    @include('nas-freights.freight-import-bookings._quick-add')
@endsection

@push('scripts')
    @include('nas-freights.freight-import-bookings._script')
    @include('nas-freights.freight-import-bookings._quick-add-script')
@endpush
