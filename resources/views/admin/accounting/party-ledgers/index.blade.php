@extends('admin.layouts.app')

@section('title', 'Customer Ledgers')

@push('styles')
<style>
#partyLedgerTable th, #partyLedgerTable td { font-size: .8rem; padding: .4rem .55rem; vertical-align: middle; }
#partyLedgerTable thead th { background: #e9ecef; font-weight: 600; }
.ledger-stat { border: 1px solid #dee2e6; border-radius: 6px; padding: .55rem .8rem; background: #fff; height: 100%; }
.ledger-stat .label { font-size: .72rem; color: #6c757d; text-transform: uppercase; letter-spacing: .03em; }
.ledger-stat .value { font-size: 1rem; font-weight: 600; word-break: break-word; }
.ledger-tabs .nav-link { color: #198754; }
.ledger-tabs .nav-link.active { background: #198754; color: #fff; }
.ledger-tabs .nav-link:focus-visible { outline: 2px solid #198754; outline-offset: 2px; }
.business-tabs .nav-link { border: 1px solid #198754; font-weight: 600; }
</style>
@endpush

@section('content')
@php
    $info = $overview['roles'][$role];
    $head = $info['head'];
    $meta = $roles[$role];
    $listUrl = fn (string $business, string $key) => route('admin.accounting.party-ledgers.index', array_filter(['company' => $company->slug, 'business' => $business]) + ['role' => $key]);
    // Back to the tab this list was opened from.
    $mappingUrl = route('admin.accounting.mappings.index').'#'.trim("{$company->slug}-{$businessType}", '-');
@endphp

<div class="page-header">
    <h4>
        <i class="fa fa-users me-2 text-success"></i> Customer ledgers
        <small class="text-muted fs-6 ms-1">{{ $setupName }}</small>
    </h4>
    <a href="{{ $mappingUrl }}" class="btn btn-sm btn-outline-secondary">
        <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back to Transaction Mapping
    </a>
</div>

@if($businesses)
    <nav aria-label="{{ $company->name }} business">
        <ul class="nav nav-pills ledger-tabs business-tabs gap-2 mb-3">
            @foreach($businesses as $key => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $key === $businessType ? 'active' : '' }}" @if($key === $businessType) aria-current="page" @endif href="{{ $listUrl($key, $role) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif

<nav aria-label="Ledger group">
    <ul class="nav nav-pills ledger-tabs gap-1 mb-3">
        @foreach($roles as $key => $roleMeta)
            <li class="nav-item">
                <a class="nav-link {{ $key === $role ? 'active' : '' }}" @if($key === $role) aria-current="page" @endif
                    href="{{ $listUrl($businessType, $key) }}">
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
        <a href="{{ $mappingUrl }}">Transaction Mapping</a> first; the customer ledgers are listed here once it is saved.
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
                <div class="label">Customers</div>
                <div class="value">{{ number_format($overview['total']) }}@if($info['missing'] > 0) <span class="small fw-normal text-body-secondary">({{ number_format($info['missing']) }} without a ledger)</span>@endif</div>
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
                <table id="partyLedgerTable" class="table table-sm table-bordered table-hover mb-0 w-100">
                    <caption class="visually-hidden">{{ $meta['label'] }} ledgers created for the customers of {{ $setupName }}</caption>
                    <thead>
                        <tr>
                            <th scope="col" style="width:4rem">#</th>
                            <th scope="col">Code</th>
                            <th scope="col">Ledger name</th>
                            <th scope="col">Customer ID</th>
                            <th scope="col" style="width:7.5rem">Status</th>
                            @if($canViewCustomer)
                                <th scope="col" style="width:6.5rem">Customer</th>
                            @endif
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    @if($canViewCustomer)
        {{-- Customer preview: slide-over panel, the list behind it keeps its search, page and sort --}}
        <div class="offcanvas offcanvas-end" tabindex="-1" id="customerPanel" aria-labelledby="customerPanelLabel" style="--bs-offcanvas-width: 30rem">
            <div class="offcanvas-header border-bottom align-items-start">
                <div class="me-2" style="min-width:0">
                    <h5 class="offcanvas-title text-break mb-0" id="customerPanelLabel">Customer</h5>
                    <div class="small text-muted" id="customerPanelRef"></div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <span id="customerPanelStatus"></span>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close customer preview"></button>
                </div>
            </div>
            <div class="offcanvas-body">
                <div id="customerPanelLoading" class="text-muted d-none" role="status">
                    <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span> Loading customer…
                </div>
                <div id="customerPanelError" class="alert alert-danger d-none" role="alert">
                    <div id="customerPanelErrorText" class="mb-2"></div>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="customerPanelRetry"><i class="fa fa-rotate-right me-1" aria-hidden="true"></i> Try again</button>
                </div>
                <div id="customerPanelBody" class="d-none"></div>
            </div>
        </div>
    @endif
@endif
@endsection

@if($head)
@push('scripts')
<script>
$(function () {
    const esc = function (text) { return $('<div>').text(text).html(); };
    const canViewCustomer = @json($canViewCustomer);

    $('#partyLedgerTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        pageLength: 25,
        lengthMenu: [[25, 50, 100], [25, 50, 100]],
        order: [[1, 'asc']],
        ajax: {
            url: '{{ route('admin.accounting.party-ledgers.index') }}',
            data: function (d) { d.company = '{{ $company->slug }}'; d.business = '{{ $businessType }}'; d.role = '{{ $role }}'; },
        },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'code', name: 'code', render: function (value, type) { return type === 'display' ? '<span class="font-monospace">' + esc(value) + '</span>' : value; } },
            { data: 'name', name: 'name' },
            { data: 'customer_ref', name: 'customer_ref', defaultContent: '' },
            { data: 'status_badge', name: 'status_badge', searchable: false },
        ].concat(canViewCustomer ? [{ data: 'action', name: 'action', orderable: false, searchable: false }] : []),
        language: {
            search: 'Search:',
            searchPlaceholder: 'Code, name or customer ID',
            processing: 'Loading ledgers…',
            emptyTable: 'No ledgers yet. They are created when a customer is added.',
            zeroRecords: 'No ledger matches your search. Try the code or the customer name.',
        },
    });

    if (!canViewCustomer) { return; }

    const panelEl = document.getElementById('customerPanel');
    const panel = bootstrap.Offcanvas.getOrCreateInstance(panelEl);
    let opener = null;
    let currentUrl = null;

    function setState(state) {
        $('#customerPanelLoading').toggleClass('d-none', state !== 'loading');
        $('#customerPanelError').toggleClass('d-none', state !== 'error');
        $('#customerPanelBody').toggleClass('d-none', state !== 'ready');
    }

    function heading(text) {
        return $('<h6 class="text-uppercase small text-muted border-bottom pb-1 mb-2">').text(text);
    }

    function render(data) {
        const $body = $('#customerPanelBody').empty();

        if (data.customer) {
            const customer = data.customer;
            const active = customer.status === 'Active';
            $('#customerPanelLabel').text(customer.name);
            $('#customerPanelRef').text(customer.reference || '');
            $('#customerPanelStatus').empty().append(
                $('<span class="badge border">')
                    .addClass(active ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis')
                    .append($('<i class="fa me-1" aria-hidden="true">').addClass(active ? 'fa-circle-check' : 'fa-ban'))
                    .append(document.createTextNode(customer.status || ''))
            );

            customer.sections.forEach(function (section) {
                const $list = $('<dl class="row g-1 small mb-0">');
                section.rows.forEach(function (row) {
                    $list.append(
                        $('<dt class="col-5 fw-normal text-muted">').text(row.label),
                        $('<dd class="col-7 mb-1 text-break">').text(row.value === null ? '—' : row.value)
                    );
                });
                $body.append($('<section class="mb-3">').append(heading(section.title), $list));
            });
        } else {
            $('#customerPanelRef').text('');
            $('#customerPanelStatus').empty();
            $body.append($('<div class="alert alert-warning small" role="status">').text('This customer no longer exists. The ledger is kept because it already has entries.'));
        }

        const $accounts = $('<section class="mb-2">').append(heading('Accounts'));
        if (!data.ledgers.length) {
            $accounts.append($('<p class="small text-muted mb-0">').text('No ledgers.'));
        }
        data.ledgers.forEach(function (ledger) {
            $accounts.append(
                $('<div class="border rounded p-2 mb-2 small">').append(
                    $('<div class="fw-semibold">').text(ledger.role),
                    $('<div class="text-break">').append(
                        $('<span class="font-monospace">').text(ledger.code),
                        document.createTextNode(' · ' + ledger.name + (ledger.active ? '' : ' (inactive)'))
                    )
                )
            );
        });
        $body.append($accounts);
        setState('ready');
    }

    function load(url) {
        setState('loading');
        $.getJSON(url).done(render).fail(function (xhr) {
            const messages = { 403: 'You do not have permission to view this customer.', 404: 'This ledger was not found.' };
            $('#customerPanelErrorText').text(messages[xhr.status] || 'The customer could not be loaded.');
            setState('error');
        });
    }

    $('#partyLedgerTable').on('click', '.btn-customer-view', function () {
        opener = this;
        currentUrl = $(this).data('url');
        $('#customerPanelLabel').text($(this).data('name'));
        $('#customerPanelRef').text('');
        $('#customerPanelStatus').empty();
        panel.show();
        load(currentUrl);
    });

    $('#customerPanelRetry').on('click', function () { load(currentUrl); });

    panelEl.addEventListener('hidden.bs.offcanvas', function () {
        if (opener) { $(opener).trigger('focus'); }
    });
});
</script>
@endpush
@endif
