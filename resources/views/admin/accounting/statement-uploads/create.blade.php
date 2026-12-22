@extends('admin.layouts.app')

@section('title', 'New Statement Upload')

@push('styles')
<style>
#statementForm .select2-selection__rendered { margin-right: 2.75rem; }
</style>
@endpush

@section('content')
<div class="page-header">
    <h4><i class="fa fa-file-arrow-up me-2 text-success" aria-hidden="true"></i> New Statement Upload</h4>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.accounting.statement-uploads.sample') }}" class="btn btn-sm btn-outline-success">
            <i class="fa fa-download me-1" aria-hidden="true"></i> Download sample
        </a>
        @if(auth()->user()->hasPermission('admin.accounting.statement.list'))
            <a href="{{ route('admin.accounting.statement-uploads.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back to list
            </a>
        @endif
    </div>
</div>

@include('admin.accounting.statement-uploads._steps', ['current' => 1])

<div class="card mb-3">
    <div class="card-body">
        <form id="statementForm" novalidate>
            @csrf
            <div class="row g-3">
                <div class="col-lg-6">
                    <label class="form-label" for="chevron_account_id">Chevron fund <span class="text-danger">*</span></label>
                    <select name="chevron_account_id" id="chevron_account_id" class="form-select" style="width:100%" required aria-describedby="fundError fundFacts">
                        <option value=""></option>
                        @foreach($funds as $row)
                            <option value="{{ $row['fund']->id }}"
                                data-type="{{ strtolower($row['fund']->account_type) }}"
                                data-ledger="{{ $row['ledger']?->code }}"
                                data-contra="{{ $row['contra']?->code }}"
                                data-balance="{{ number_format($row['balance'], 2) }}">{{ \App\Services\Accounting\BankStatementImporter::fundLabel($row['fund']) }}</option>
                        @endforeach
                    </select>
                    <div class="invalid-feedback d-block" id="fundError" role="alert"></div>
                    <div class="form-text" id="fundFacts" aria-live="polite"></div>
                </div>
                <div class="col-lg-6">
                    <label class="form-label" for="file">Statement file <span class="text-danger">*</span></label>
                    <input type="file" name="file" id="file" class="form-control" accept=".xlsx" required aria-describedby="fileHelp fileError" placeholder="Choose statement Excel file (.xlsx)">
                    <div class="invalid-feedback d-block" id="fileError" role="alert"></div>
                    <div class="form-text" id="fileHelp">Choose statement Excel file (.xlsx), up to 10 MB. If it holds several accounts, only the selected fund's rows are read.</div>
                </div>
            </div>
            <div class="d-flex justify-content-end align-items-center gap-3 mt-3">
                <span class="small text-muted" id="parkReason">Select a fund and a file.</span>
                <button type="submit" class="btn btn-primary" id="parkButton" disabled>
                    <i class="fa fa-box-archive me-1" aria-hidden="true"></i> Park file
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    $('#chevron_account_id').select2({ theme: 'bootstrap-5', placeholder: 'Select cash or bank fund', allowClear: true });

    function fundOption() {
        return $('#chevron_account_id option:selected');
    }

    function refreshForm() {
        const option = fundOption();
        const hasFund = !!$('#chevron_account_id').val();
        const hasLedger = hasFund && !!option.data('ledger');
        const hasFile = !!$('#file')[0].files.length;

        $('#fundError').text(hasFund && !hasLedger ? 'This fund has no ' + option.data('type') + ' ledger. Set it first.' : '');
        $('#chevron_account_id').toggleClass('is-invalid', hasFund && !hasLedger);
        $('#fundFacts').text(hasLedger
            ? 'Ledger ' + option.data('ledger') + ' · Contra ' + (option.data('contra') || 'not set') + ' · ERP balance ' + option.data('balance')
            : '');
        $('#parkButton').prop('disabled', !(hasLedger && hasFile));
        $('#parkReason').text(hasLedger && hasFile ? '' : 'Select a fund and a file.');
    }

    $('#chevron_account_id').on('change', refreshForm);
    $('#file').on('change', function () {
        $('#fileError').empty();
        $(this).removeClass('is-invalid');
        refreshForm();
    });

    function showErrors(xhr) {
        const errors = xhr.responseJSON?.errors || {};
        $('#fundError').text(errors.chevron_account_id?.[0] || '');
        $('#chevron_account_id').toggleClass('is-invalid', !!errors.chevron_account_id);
        $('#file').toggleClass('is-invalid', !!errors.file);

        const message = errors.file?.[0] || '';
        const link = xhr.responseJSON?.statement_url;
        $('#fileError').empty().append(document.createTextNode(message));
        if (link) {
            $('#fileError').append(' ').append($('<a>').attr('href', link).text('Open that statement'));
        }
        if (!errors.chevron_account_id && !errors.file) {
            Swal.fire({ icon: 'error', title: 'The file could not be parked', text: xhr.responseJSON?.message || 'Try again.' });
        }
    }

    $('#statementForm').on('submit', function (event) {
        event.preventDefault();
        const button = $('#parkButton');
        button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Reading the file…');
        $('#parkReason').text('');

        $.ajax({ url: '{{ route('admin.accounting.statement-uploads.store') }}', method: 'POST', data: new FormData(this), processData: false, contentType: false })
            .done(response => {
                button.html('<i class="fa fa-circle-check me-1" aria-hidden="true"></i> Parked');
                window.location.href = response.redirect;
            })
            .fail(xhr => {
                showErrors(xhr);
                button.html('<i class="fa fa-box-archive me-1" aria-hidden="true"></i> Park file');
                refreshForm();
            });
    });

    refreshForm();
});
</script>
@endpush
