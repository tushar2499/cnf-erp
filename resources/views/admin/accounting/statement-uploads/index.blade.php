@extends('admin.layouts.app')

@section('title', 'Statement Upload')

@php($canUpload = auth()->user()->hasPermission('admin.accounting.statement.upload'))

@push('styles')
<style>
.statement-table { width: 100%; }
.statement-table th, .statement-table td { font-size: .8rem; padding: .35rem .5rem; vertical-align: top; }
.statement-table thead th { background: #e9ecef; font-weight: 600; white-space: nowrap; }
.statement-table .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.statement-progress { min-width: 6rem; }
</style>
@endpush

@section('content')
<div class="page-header">
    <h4><i class="fa fa-file-arrow-up me-2 text-success" aria-hidden="true"></i> Statement Upload</h4>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.accounting.statement-uploads.sample') }}" class="btn btn-sm btn-outline-success">
            <i class="fa fa-download me-1" aria-hidden="true"></i> Download sample
        </a>
        @if($canUpload)
            <a href="{{ route('admin.accounting.statement-uploads.create') }}" class="btn btn-sm btn-success">
                <i class="fa fa-plus me-1" aria-hidden="true"></i> New statement upload
            </a>
        @endif
    </div>
</div>


<div class="card">
    <div class="card-header">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <span class="fw-semibold">Statements</span>
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="fDiscarded">
                <label class="form-check-label small" for="fDiscarded">Show discarded</label>
            </div>
        </div>
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1" for="fFund">Fund</label>
                <select id="fFund" class="form-select form-select-sm">
                    <option value="">All funds</option>
                    @foreach($funds as $row)
                        <option value="{{ $row['fund']->id }}">{{ \App\Services\Accounting\BankStatementImporter::fundLabel($row['fund']) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1" for="fStage">Stage</label>
                <select id="fStage" class="form-select form-select-sm">
                    <option value="">All stages</option>
                    <option value="draft">Draft</option>
                    <option value="checked">Checked</option>
                    <option value="part_settled">Part settled</option>
                    <option value="settled">Settled</option>
                    <option value="discarded">Discarded</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1" for="fFrom">Period from</label>
                <input type="date" id="fFrom" class="form-control form-control-sm" placeholder="dd-mm-yyyy">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1" for="fTo">Period to</label>
                <input type="date" id="fTo" class="form-control form-control-sm" placeholder="dd-mm-yyyy">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1" for="fSearch">Search</label>
                <input type="search" id="fSearch" class="form-control form-control-sm" placeholder="STM0007, file name or STM0007-R0010" autocomplete="off">
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm statement-table" id="statementsTable">
                <thead><tr>
                    <th>Statement</th><th>Chevron fund</th><th>File</th><th>From</th><th>To</th>
                    <th class="num">Lines</th><th>Settled</th><th class="num">Pending</th><th>Stage</th><th>Uploaded</th><th>Action</th>
                </tr></thead>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const csrf = $('meta[name="csrf-token"]').attr('content');

    const statements = $('#statementsTable').DataTable({
        processing: true,
        serverSide: true,
        searching: false,
        autoWidth: false,
        order: [],
        pageLength: 10,
        ajax: {
            url: '{{ route('admin.accounting.statement-uploads.index') }}',
            data: function (data) {
                data.chevron_account_id = $('#fFund').val();
                data.stage = $('#fStage').val();
                data.from = $('#fFrom').val();
                data.to = $('#fTo').val();
                data.q = $('#fSearch').val();
                data.show_discarded = $('#fDiscarded').is(':checked') ? 1 : 0;
            },
        },
        columns: [
            { data: 'number', name: 'acc_statements.id', className: 'text-nowrap' },
            { data: 'fund_label', orderable: false },
            { data: 'file_name', name: 'acc_statements.file_name' },
            { data: 'from_date', name: 'acc_statements.from_date', className: 'text-nowrap' },
            { data: 'to_date', name: 'acc_statements.to_date', className: 'text-nowrap' },
            { data: 'lines_total', name: 'acc_statements.lines_total', className: 'num' },
            { data: 'settled_bar', orderable: false, className: 'statement-progress' },
            { data: 'pending', orderable: false, searchable: false, className: 'num' },
            { data: 'stage_badge', orderable: false },
            { data: 'uploaded', name: 'acc_statements.created_at' },
            { data: 'action', orderable: false, className: 'text-nowrap' },
        ],
        language: { emptyTable: @json($canUpload ? 'No statement has been uploaded yet. Choose New statement upload.' : 'No statement has been uploaded yet.') },
    });

    let typing;
    $('#fFund, #fStage, #fFrom, #fTo, #fDiscarded').on('change', () => statements.ajax.reload());
    $('#fSearch').on('input', () => { clearTimeout(typing); typing = setTimeout(() => statements.ajax.reload(), 350); });

    $(document).on('click', '.btn-discard', function () {
        const url = $(this).data('url');
        const number = $(this).data('number');

        Swal.fire({
            title: 'Discard ' + number + '?',
            text: 'Its lines are deleted. Nothing was posted from it. The history stays.',
            icon: 'warning',
            input: 'text',
            inputLabel: 'Reason',
            inputPlaceholder: 'File of the wrong month',
            inputAttributes: { maxlength: 255 },
            inputValidator: value => !value.trim() && 'Give a reason.',
            showCancelButton: true,
            reverseButtons: true,
            focusCancel: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Discard ' + number,
            showLoaderOnConfirm: true,
            allowOutsideClick: () => !Swal.isLoading(),
            preConfirm: reason => $.ajax({ url: url, method: 'POST', data: { _method: 'DELETE', _token: csrf, reason: reason } })
                .then(response => response, xhr => {
                    Swal.showValidationMessage($('<div>').text(xhr.responseJSON?.message || 'Discard failed. Try again.').html());
                    return false;
                }),
        }).then(function (result) {
            if (!result.isConfirmed) { return; }
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: result.value.message, showConfirmButton: false, timer: 2500 });
            statements.ajax.reload(null, false);
        });
    });

});
</script>
@endpush
