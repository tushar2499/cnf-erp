@extends($panel['layout'])
@section('title', $panel['title'])

@php
    $permission = $panel['permission'];
    $canCreate = ! $permission || auth()->user()->hasPermission($permission.'.create');
    $color = $panel['color'];
    $noun = $panel['noun'];
@endphp

@push('styles')
    <style>
        #fundsTable th,
        #fundsTable td { white-space: nowrap; font-size: .75rem; padding: .3rem .5rem; }
        #fundsTable thead tr:last-child th { font-weight: normal; }
        #fundsTable thead .form-control,
        #fundsTable thead .form-select { min-width: 110px; font-size: .75rem; padding: .25rem .4rem; }
    </style>
@endpush

@section('content')
<div class="page-header">
    <h4><i class="fa fa-university me-2 text-{{ $color }}" aria-hidden="true"></i> {{ $panel['title'] }}</h4>
    @if ($canCreate)
        <button type="button" class="btn btn-sm btn-{{ $color }}" id="btnAdd">
            <i class="fa fa-plus me-1" aria-hidden="true"></i> Add {{ $noun }}
        </button>
    @endif
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fa fa-list me-2" aria-hidden="true"></i> All {{ $noun }}s</span>
        <div class="dropdown">
            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa fa-download me-1" aria-hidden="true"></i> Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><button type="button" class="dropdown-item btn-export" data-export="csv"><i class="fa fa-file-csv me-2 text-secondary" aria-hidden="true"></i>CSV</button></li>
                <li><button type="button" class="dropdown-item btn-export" data-export="excel"><i class="fa fa-file-excel me-2 text-success" aria-hidden="true"></i>Excel</button></li>
                <li><button type="button" class="dropdown-item btn-export" data-export="pdf"><i class="fa fa-file-pdf me-2 text-danger" aria-hidden="true"></i>PDF</button></li>
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item btn-export" data-export="print"><i class="fa fa-print me-2" aria-hidden="true"></i>Print</button></li>
            </ul>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table id="fundsTable" class="table table-hover table-striped table-bordered mb-0 w-100">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Action</th>
                        <th>Fund Type</th>
                        <th>Account Name</th>
                        <th>Account No</th>
                        <th>Bank and Branch</th>
                        <th>Status</th>
                    </tr>
                    <tr>
                        <th></th>
                        <th></th>
                        <th>
                            <select id="filterType" class="form-select form-select-sm" aria-label="Filter by fund type">
                                <option value="">All fund types</option>
                                @foreach ($types as $type)
                                    <option value="{{ $type }}">{{ $type }}</option>
                                @endforeach
                            </select>
                        </th>
                        <th><input type="text" class="form-control form-control-sm" data-column="3" placeholder="Search name" aria-label="Search account name"></th>
                        <th><input type="text" class="form-control form-control-sm" data-column="4" placeholder="Search number" aria-label="Search account number"></th>
                        <th><input type="text" class="form-control form-control-sm" data-column="5" placeholder="Search bank" aria-label="Search bank and branch"></th>
                        <th>
                            <select id="filterStatus" class="form-select form-select-sm" aria-label="Filter by status">
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="fundModal" tabindex="-1" aria-labelledby="fundModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-600" id="fundModalTitle">Add {{ $noun }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="fundForm" novalidate>
                <input type="hidden" id="fundId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="fund_type">Fund Type <span class="text-danger">*</span></label>
                            <select id="fund_type" name="fund_type" class="form-select form-select-sm">
                                @foreach ($types as $type)
                                    <option value="{{ $type }}">{{ $type }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback" data-error="fund_type"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="account_name">Account Name @unless ($permission === null)<span class="text-danger">*</span>@endunless</label>
                            <input type="text" id="account_name" name="account_name" class="form-control form-control-sm" placeholder="e.g. NAS Freights Ltd." maxlength="255">
                            <div class="invalid-feedback" data-error="account_name"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="account_no">Account No @unless ($permission === null)<span class="text-danger">*</span>@endunless</label>
                            <input type="text" id="account_no" name="account_no" class="form-control form-control-sm" placeholder="e.g. 1361-122406-000" maxlength="255">
                            <div class="invalid-feedback" data-error="account_no"></div>
                        </div>
                        <div class="col-md-6 fund-field" data-types="Bank,Mobile Banking,Others">
                            <label class="form-label" for="bank_name">Bank Name @if ($permission !== 'cnf.account')<span class="text-danger fund-bank-only">*</span>@endif</label>
                            <input type="text" id="bank_name" name="bank_name" class="form-control form-control-sm" placeholder="e.g. Dutch-Bangla Bank PLC" maxlength="255">
                            <div class="invalid-feedback" data-error="bank_name"></div>
                        </div>
                        <div class="col-md-6 fund-field" data-types="Bank,Mobile Banking,Others">
                            <label class="form-label" for="branch_name">Branch Name</label>
                            <input type="text" id="branch_name" name="branch_name" class="form-control form-control-sm" placeholder="e.g. Agrabad Branch" maxlength="255">
                            <div class="invalid-feedback" data-error="branch_name"></div>
                        </div>
                        <div class="col-12 fund-field" data-types="Bank">
                            <label class="form-label" for="bank_address">Bank Address</label>
                            <input type="text" id="bank_address" name="bank_address" class="form-control form-control-sm" placeholder="e.g. 72 Malibagh, Dhaka 1219, Bangladesh" maxlength="255">
                            <div class="invalid-feedback" data-error="bank_address"></div>
                        </div>
                        <div class="col-md-6 fund-field" data-types="Bank">
                            <label class="form-label" for="account_category">Account Category @if ($permission === 'freight.bank')<span class="text-danger">*</span>@endif</label>
                            <input type="text" id="account_category" name="account_category" class="form-control form-control-sm" placeholder="e.g. CD BDT" maxlength="50">
                            <div class="invalid-feedback" data-error="account_category"></div>
                        </div>
                        <div class="col-md-6 fund-field" data-types="Bank">
                            <label class="form-label" for="routing_number">Routing No</label>
                            <input type="text" id="routing_number" name="routing_number" class="form-control form-control-sm" placeholder="e.g. 125261234" maxlength="50">
                            <div class="invalid-feedback" data-error="routing_number"></div>
                        </div>
                        <div class="col-md-6 fund-field" data-types="Bank">
                            <label class="form-label" for="swift_code">SWIFT Code</label>
                            <input type="text" id="swift_code" name="swift_code" class="form-control form-control-sm" placeholder="e.g. DBBLBDDH" maxlength="20">
                            <div class="invalid-feedback" data-error="swift_code"></div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="is_active" checked>
                                <label class="form-check-label" for="is_active">Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-{{ $color }} btn-sm" id="btnSave"><i class="fa fa-save me-1" aria-hidden="true"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const csrf = $('meta[name="csrf-token"]').attr('content');
    const textFields = ['account_name', 'account_no', 'bank_name', 'branch_name', 'bank_address', 'account_category', 'routing_number', 'swift_code'];
    const modal = new bootstrap.Modal('#fundModal');

    const table = $('#fundsTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        orderCellsTop: true,
        pageLength: 15,
        order: [],
        lengthMenu: [10, 15, 25, 50, 100, 200],
        ajax: {
            url: @json(route($panel['route'].'.index')),
            data: function (data) {
                data.fund_type = $('#filterType').val();
                data.status = $('#filterStatus').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
            { data: 'action', orderable: false, searchable: false, className: 'text-center' },
            { data: 'fund_type', name: 'fund_type' },
            { data: 'account_name', name: 'account_name' },
            { data: 'account_no', name: 'account_no', defaultContent: '' },
            { data: 'bank', name: 'bank', orderable: false },
            { data: 'status_badge', orderable: false, searchable: false, className: 'text-center' }
        ],
        dom: "<'row mb-1'<'col-sm-6'l>><'row'<'col-12'tr>><'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
        buttons: [{ extend: 'csv' }, { extend: 'excel' }, { extend: 'pdf' }, { extend: 'print' }],
        language: { emptyTable: @json("No {$noun} yet. Add the first one.") }
    });

    let timer;
    $('#fundsTable thead input[data-column]').on('input', function () {
        const input = this;
        clearTimeout(timer);
        timer = setTimeout(function () { table.column($(input).data('column')).search(input.value).draw(); }, 400);
    });
    $('#filterType, #filterStatus').on('change', function () { table.ajax.reload(); });
    $('.btn-export').on('click', function () { table.button('.buttons-' + $(this).data('export')).trigger(); });

    function showFields() {
        const type = $('#fund_type').val();
        $('.fund-field').each(function () {
            $(this).toggleClass('d-none', $(this).data('types').split(',').indexOf(type) === -1);
        });
        $('.fund-bank-only').toggleClass('d-none', type !== 'Bank');
    }

    function clearErrors() {
        $('#fundForm .is-invalid').removeClass('is-invalid');
        $('#fundForm [data-error]').text('');
    }

    function openForm(fund) {
        clearErrors();
        $('#fundForm')[0].reset();
        $('#fundId').val(fund.id || '');
        $('#fundModalTitle').text((fund.id ? 'Edit ' : 'Add ') + @json($noun));
        if (fund.id) {
            $('#fund_type').val(fund.fund_type);
            textFields.forEach(function (field) { $('#' + field).val(fund[field] ?? ''); });
            $('#is_active').prop('checked', fund.is_active == 1);
        }
        showFields();
        modal.show();
    }

    $('#fund_type').on('change', showFields);
    $('#btnAdd').on('click', function () { openForm({}); });
    $(document).on('click', '.btn-edit', function () { openForm($(this).data('fund')); });
    $('#fundModal').on('shown.bs.modal', function () { $('#fund_type').trigger('focus'); });

    $(document).on('click', '.btn-delete', function () {
        const url = $(this).data('url'), name = $(this).data('name');
        Swal.fire({ title: 'Delete "' + name + '"?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Delete' })
            .then(function (result) {
                if (! result.isConfirmed) {
                    return;
                }
                $.ajax({ url: url, method: 'DELETE', data: { _token: csrf } })
                    .done(function (response) {
                        Swal.fire({ icon: 'success', title: response.message, timer: 1500, showConfirmButton: false });
                        table.ajax.reload(null, false);
                    })
                    .fail(function (xhr) { Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Delete failed.' }); });
            });
    });

    $('#fundForm').on('submit', function (event) {
        event.preventDefault();
        clearErrors();

        const id = $('#fundId').val();
        const data = { _token: csrf, fund_type: $('#fund_type').val(), is_active: $('#is_active').is(':checked') ? 1 : 0 };
        textFields.forEach(function (field) { data[field] = $('#' + field).val(); });

        $('#btnSave').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Saving');

        $.ajax({
            url: id ? @json(url(route($panel['route'].'.index', [], false))) + '/' + id : @json(route($panel['route'].'.store')),
            method: id ? 'PUT' : 'POST',
            data: data
        })
            .done(function (response) {
                modal.hide();
                Swal.fire({ icon: 'success', title: response.message, timer: 1500, showConfirmButton: false });
                table.ajax.reload(null, false);
            })
            .fail(function (xhr) {
                const errors = xhr.responseJSON?.errors;
                if (! errors) {
                    Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Could not save.' });
                    return;
                }
                $.each(errors, function (field, messages) {
                    $('#' + field).addClass('is-invalid');
                    $('[data-error="' + field + '"]').text(messages[0]);
                });
                $('#fundForm .is-invalid').first().trigger('focus');
            })
            .always(function () { $('#btnSave').prop('disabled', false).html('<i class="fa fa-save me-1" aria-hidden="true"></i> Save'); });
    });
});
</script>
@endpush
