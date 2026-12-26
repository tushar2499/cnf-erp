@extends('admin.layouts.app')

@section('title', 'Fund Ledgers')

@push('styles')
<style>
#fundLedgerTable th, #fundLedgerTable td { font-size: .8rem; padding: .4rem .55rem; vertical-align: middle; }
#fundLedgerTable thead th { background: #e9ecef; font-weight: 600; }
.ledger-stat { border: 1px solid #dee2e6; border-radius: 6px; padding: .55rem .8rem; background: #fff; height: 100%; }
.ledger-stat .label { font-size: .72rem; color: #6c757d; text-transform: uppercase; letter-spacing: .03em; }
.ledger-stat .value { font-size: 1rem; font-weight: 600; word-break: break-word; }
.ledger-tabs .nav-link { color: #198754; }
.ledger-tabs .nav-link.active { background: #198754; color: #fff; }
.ledger-tabs .nav-link:focus-visible { outline: 2px solid #198754; outline-offset: 2px; }
</style>
@endpush

@section('content')
@php
    $info = $overview['roles'][$role];
    $head = $info['head'];
    $meta = $roles[$role];
@endphp

<div class="page-header">
    <h4>
        <i class="fa fa-building-columns me-2 text-success" aria-hidden="true"></i> Fund ledgers
        <small class="text-muted fs-6 ms-1">{{ $company?->name ?? 'All Companies' }}</small>
    </h4>
    <a href="{{ route('admin.accounting.mappings.index') }}" class="btn btn-sm btn-outline-secondary">
        <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back to Transaction Mapping
    </a>
</div>

<div class="d-flex align-items-center gap-2 mb-2">
    <label for="companyFilter" class="small text-muted mb-0">Company</label>
    <select id="companyFilter" class="form-select form-select-sm w-auto"
        onchange="window.location = this.value">
        <option value="{{ route('admin.accounting.fund-ledgers.index', ['role' => $role]) }}" @selected(! $company)>All Companies</option>
        @foreach($companies as $option)
            <option value="{{ route('admin.accounting.fund-ledgers.index', ['company' => $option->slug, 'role' => $role]) }}" @selected($company?->id === $option->id)>{{ $option->name }}</option>
        @endforeach
    </select>
</div>

<nav aria-label="Ledger group">
    <ul class="nav nav-pills ledger-tabs gap-1 mb-3">
        @foreach($roles as $key => $roleMeta)
            <li class="nav-item">
                <a class="nav-link {{ $key === $role ? 'active' : '' }}" @if($key === $role) aria-current="page" @endif
                    href="{{ route('admin.accounting.fund-ledgers.index', ['company' => $company?->slug, 'role' => $key]) }}">
                    {{ $roleMeta['label'] }}
                    <span class="badge text-bg-light border ms-1">{{ number_format($overview['roles'][$key]['linked']) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>

@if(! $head)
    <div class="alert alert-warning mb-0" role="status">
        <i class="fa fa-triangle-exclamation me-1" aria-hidden="true"></i>
        The group for <b>{{ $meta['label'] }}</b> is not set yet. Set it on
        <a href="{{ route('admin.accounting.mappings.index') }}">Transaction Mapping</a> first; the ledgers are listed here once it is saved.
    </div>
@else
    <div class="row g-2 mb-3">
        <div class="col-6 col-lg-4">
            <div class="ledger-stat">
                <div class="label">Group</div>
                <div class="value">{{ $head->group->code }} – {{ $head->group->name }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <div class="ledger-stat">
                <div class="label">Ledgers</div>
                <div class="value">{{ number_format($info['linked']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="ledger-stat">
                <div class="label">{{ $meta['for'] }}</div>
                <div class="value">{{ number_format($info['linked'] + $info['missing']) }}@if($info['missing'] > 0) <span class="small fw-normal text-body-secondary">({{ number_format($info['missing']) }} without a ledger)</span>@endif</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="ledger-stat">
                <div class="label">Next code</div>
                <div class="value font-monospace">{{ $info['next_code'] }}</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-2 p-md-3">
            <div class="table-responsive">
                <table id="fundLedgerTable" class="table table-sm table-bordered table-hover mb-0 w-100">
                    <caption class="visually-hidden">{{ $meta['label'] }} ledgers of the accounts of {{ $company?->name ?? 'all companies' }}</caption>
                    <thead>
                        <tr>
                            <th scope="col" style="width:4rem">#</th>
                            <th scope="col">Company</th>
                            <th scope="col">Code</th>
                            <th scope="col">Ledger name</th>
                            <th scope="col">Account</th>
                            <th scope="col" style="width:7.5rem">Status</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
@endif
@endsection

@if($head)
@push('scripts')
<script>
$(function () {
    const esc = function (text) { return $('<div>').text(text).html(); };

    $('#fundLedgerTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        pageLength: 25,
        lengthMenu: [[25, 50, 100], [25, 50, 100]],
        order: [[2, 'asc']],
        ajax: {
            url: '{{ route('admin.accounting.fund-ledgers.index') }}',
            data: function (d) { d.company = '{{ $company?->slug }}'; d.role = '{{ $role }}'; },
        },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'company', name: 'company' },
            { data: 'code', name: 'code', render: function (value, type) { return type === 'display' ? '<span class="font-monospace">' + esc(value) + '</span>' : value; } },
            { data: 'name', name: 'name' },
            { data: 'account', name: 'account' },
            { data: 'status_badge', name: 'status_badge', searchable: false },
        ],
        language: {
            search: 'Search:',
            searchPlaceholder: 'Code, ledger name or account',
            processing: 'Loading ledgers…',
            emptyTable: 'No ledgers yet. They are created when a {{ $meta['fund_type'] ?? 'Cash or Bank' }} account is added.',
            zeroRecords: 'No ledger matches your search. Try the code or the account name.',
        },
    });
});
</script>
@endpush
@endif
