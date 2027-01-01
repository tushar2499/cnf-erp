@extends('nas-freights.layouts.app')

@section('title', $rfq ? 'Edit RFQ' : 'New RFQ')

@push('styles')
    @include('nas-freights.freight-import-bookings._styles')
@endpush

@section('content')
    <div class="d-flex align-items-center justify-content-between mb-2">
        <div></div>
        <div class="fw-bold" style="font-size:.9rem; color:#0a4f3c;">
            RFQ Entry
            @if ($rfq)
                <span class="ms-2 badge bg-light text-dark border">{{ $rfq->rfq_no }}</span>
            @endif
        </div>
        <div>
            <a href="{{ route('nas-freights.rfqs.index') }}" class="btn btn-sm btn-outline-secondary">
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

    @if ($rfq)
        <div class="row mb-2">
            <div class="col-lg-6">
                @include('nas-freights.rfqs._booking-jobs')
            </div>
        </div>
    @endif

    <form method="POST" id="fbForm"
        action="{{ $rfq ? route('nas-freights.rfqs.update', $rfq->id) : route('nas-freights.rfqs.store') }}">
        @csrf
        @if ($rfq)
            @method('PUT')
        @endif
        <input type="hidden" name="type" value="import">

        {{-- ═══ RFQ INFORMATION: what only an RFQ has ═══ --}}
        <div class="section-card booking-info">
            <div class="form-header"><i class="fa fa-file-signature me-1" aria-hidden="true"></i> RFQ Information</div>
            <div class="section-body">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="rfqNo">RFQ No</label>
                        <input type="text" id="rfqNo" class="form-control fb-input bg-light" value="{{ $rfq?->rfq_no ?? $nextRfqNo }}" readonly>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="rfqDate">RFQ Date <span class="text-danger">*</span></label>
                        <input type="date" id="rfqDate" name="rfq_date" class="form-control fb-input"
                            value="{{ old('rfq_date', $rfq?->rfq_date?->format('Y-m-d') ?? $today) }}" required>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="rfqValidUntil">Valid Until</label>
                        <input type="date" id="rfqValidUntil" name="valid_until" class="form-control fb-input"
                            value="{{ old('valid_until', $rfq?->valid_until?->format('Y-m-d') ?? $defaultValidUntil) }}">
                    </div>
                    @if ($rfq)
                        <div class="col-12 col-sm-6 col-lg-3">
                            <label class="fb-label" for="rfqStatus">Status</label>
                            <select name="status" id="rfqStatus" class="form-select fb-input fb-choice">
                                @foreach (['Draft', 'Pending', 'Win', 'Lose'] as $status)
                                    <option value="{{ $status }}" @selected(old('status', $rfq->status) === $status)>{{ $status }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3 {{ old('status', $rfq->status) === 'Lose' ? '' : 'd-none' }}" id="rfqLostReasonWrap">
                            <label class="fb-label" for="rfqLostReason">Lost Reason <span class="text-danger">*</span></label>
                            <select name="lost_reason" id="rfqLostReason" class="form-select fb-input fb-choice">
                                <option value="">Select lost reason</option>
                                @foreach ($lostReasons as $reason)
                                    <option value="{{ $reason }}" @selected(old('lost_reason', $rfq->lost_reason) === $reason)>{{ $reason }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @include('nas-freights.rfqs._common')
        @include('nas-freights.freight-import-bookings._modes', ['isRfqForm' => true])
        @include('nas-freights.freight-import-bookings._financial', ['isRfqForm' => true])

        <div class="d-flex justify-content-end gap-2 mt-3 mb-4">
            <a href="{{ route('nas-freights.rfqs.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-times me-1"></i> Cancel
            </a>
            <button type="submit" class="btn btn-sm btn-success px-4" id="fbSubmit">
                <i class="fa fa-save me-1"></i> {{ $rfq ? 'Update' : 'Save' }}
            </button>
        </div>
    </form>

    @include('nas-freights.freight-import-bookings._quick-add')
@endsection

@push('scripts')
    @include('nas-freights.partials._lookup-quick-add')
    @include('nas-freights.rfqs._rates-script')
    @include('nas-freights.freight-import-bookings._script', ['isRfqForm' => true])
    @include('nas-freights.freight-import-bookings._quick-add-script')
    <script>
        $(function() {
            // The lost reason is asked only when the RFQ is lost.
            $('#rfqStatus').on('change', function() {
                $('#rfqLostReasonWrap').toggleClass('d-none', this.value !== 'Lose');
            });
        });
    </script>
@endpush
