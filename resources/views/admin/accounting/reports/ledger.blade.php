@extends('admin.layouts.app')

@section('title', 'Ledger')

@include('admin.accounting.partials.print-styles')

@section('content')
<div class="page-header no-print">
    <h4><i class="fa fa-book me-2 text-success"></i> Ledger</h4>
</div>

@component('admin.accounting.reports._filters', ['fields' => ['period'], 'requiredPeriod' => true, 'companies' => $companies, 'companyId' => $companyId, 'from' => $from, 'to' => $to])
    <div class="col-md-3">
        <label class="form-label" for="account_id">Account</label>
        <select name="account_id" id="account_id" class="form-select form-select-sm" style="width:100%">
            <option value=""></option>
            @if($account)
                <option value="{{ $account->id }}" selected>{{ $account->labelWithGroup() }}</option>
            @endif
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label" for="party_type">Party type</label>
        <select name="party_type" id="party_type" class="form-select form-select-sm">
            <option value="">All parties</option>
            @foreach($partyTypes as $key => $label)
                <option value="{{ $key }}" @selected(request('party_type') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label" for="party_id">Party</label>
        <select name="party_id" id="party_id" class="form-select form-select-sm" style="width:100%">
            @if(request('party_id'))
                <option value="{{ request('party_id') }}" selected>{{ $partyName ?? '#'.request('party_id') }}</option>
            @endif
        </select>
    </div>
    @if($account && ! $account->is_group)
        <div class="col-md-auto">
            <div class="form-check form-switch mb-1">
                <input class="form-check-input" type="checkbox" role="switch" id="both" name="both" value="1" @checked($bothSides)>
                <label class="form-check-label small" for="both">Show both sides</label>
            </div>
        </div>
    @endif
@endcomponent

@if($account && $account->is_group)
    <div class="alert alert-warning">{{ $account->code }} {{ $account->name }} is a group. Select a ledger account.</div>
@else
    @if($allEntriesUrl)
        @include('admin.accounting.reports._outside-period', ['hasRows' => (bool) ($ledger['rows'] ?? []), 'allAccounts' => ! $account])
    @endif
    <div class="card report-card">
        <div class="card-body">
            <div class="report-title">
                <h5>{{ $companyName }}</h5>
                <div class="fw-semibold">Ledger — {{ $account ? ($account->parent ? $account->parent->name.' › ' : '').$account->code.' '.$account->name : 'All accounts' }}</div>
                <div class="period">{{ \Illuminate\Support\Carbon::parse($from)->format('d-m-Y') }} to {{ \Illuminate\Support\Carbon::parse($to)->format('d-m-Y') }}</div>
            </div>

            @if($account)
                @include('admin.accounting.reports._ledger-table', ['book' => $ledger, 'bothSides' => $bothSides])
            @else
                @include('admin.accounting.reports._ledger-list')
            @endif
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
$(function () {
    $('#account_id').select2({
        theme: 'bootstrap-5', placeholder: 'All accounts', allowClear: true,
        ajax: { url: '{{ route('admin.accounting.accounts.ledgers') }}', delay: 300, data: p => ({ q: p.term, report: 1 }), processResults: d => d },
    });
    $('#party_id').select2({
        theme: 'bootstrap-5', placeholder: 'Any party', allowClear: true,
        ajax: {
            url: '{{ route('admin.accounting.vouchers.parties') }}', delay: 300,
            data: p => ({ q: p.term, company_id: $('#company_id').val(), type: $('#party_type').val() }),
            processResults: d => d,
        },
    });
    $('#party_type, #company_id').on('change', function () { $('#party_id').val(null).trigger('change'); });
    $('#both').on('change', function () { this.form.submit(); });
});
</script>
@endpush
