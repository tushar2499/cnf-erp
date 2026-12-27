@extends('chevron.layouts.app')

@section('title', $expense ? 'Edit Job Expense' : 'Job Expense Entry')

@push('styles')
<style>
.form-label { font-size: .78rem; font-weight: 600; color: #374151; margin-bottom: .18rem; }
.req { color: #dc2626; }
.ro-field { background: #f1f5f9 !important; color: #6b7280; }
#rowsTable th { background: #1e293b; color: #e2e8f0; font-size: .78rem; font-weight: 600; padding: .45rem .5rem; white-space: nowrap; }
#rowsTable td { padding: .25rem .4rem; vertical-align: middle; }
#rowsTable tbody tr:nth-child(even) { background: #f8fafc; }
</style>
@endpush

@section('content')

@php
    // What was typed wins over what is saved, so a refused save keeps the rows.
    $rows = collect(old('rows'))->values()->map(fn ($row) => (array) $row + ['hint' => null]);

    if ($rows->isEmpty()) {
        // One Amount per row. A saved row shows its approved amount, or the expense amount when nothing was approved.
        $rows = collect($expense?->items ?? [])->map(function ($item) {
            $claimed = (float) $item->expense_amount;
            $approved = (float) $item->approved_amount;

            return [
                'expense_head_id' => $item->expense_head_id,
                'receiptable'     => $item->receiptable,
                'expense_amount'  => number_format($approved > 0 ? $approved : $claimed, 2, '.', ''),
                'expense_date'    => $item->expense_date?->format('Y-m-d'),
                'note'            => $item->note,
                'hint'            => $claimed === $approved ? null
                    : 'Claimed '.number_format($claimed, 2).', approved '.number_format($approved, 2).'. Saving sets both to this amount.',
            ];
        });
    }

    if ($rows->isEmpty()) {
        $rows = collect([['hint' => null]]); // one empty row on create
    }

    $totalAmount = $rows->sum(fn ($row) => (float) ($row['expense_amount'] ?? 0));

    // A line without its own date starts from the header Date.
    $headerDate = old('date', $expense?->date?->format('Y-m-d') ?? $today);
@endphp

@include('chevron.cnf._page-hdr-styles')

<div class="page-hdr">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <i class="fa fa-file-alt text-primary" aria-hidden="true"></i>
        <h6 class="mb-0 fw-bold">
            @if ($expense)
                Edit Job Expense &mdash; <span class="text-primary">{{ $expense->expense_no }}</span>
            @else
                Job Expense Entry
            @endif
        </h6>
        @if ($expense)
            <span class="badge bg-primary ms-1">{{ $expense->expense_no }}</span>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-bs-toggle="modal" data-bs-target="#changeNumberModal">
                <i class="fa fa-pencil-alt me-1" aria-hidden="true"></i>Change No
            </button>
        @endif
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('chevron.cnf.job-expenses.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back to List
        </a>
    </div>
</div>

@if($otherBranch ?? null)
<div class="alert alert-info d-flex align-items-start gap-2 py-2" role="note">
    <i class="fa fa-code-branch mt-1" aria-hidden="true"></i>
    <div>Editing a {{ $otherBranch }} branch expense. It stays in that branch.</div>
</div>
@endif

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show py-2">
    <ul class="mb-0 small">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

<form id="expenseForm" method="POST"
      action="{{ $expense ? route('chevron.cnf.job-expenses.update', $expense->id) : route('chevron.cnf.job-expenses.store') }}">
    @csrf
    @if($expense) @method('PUT') @endif

    {{-- Hidden fields --}}
    <input type="hidden" name="job_id"      id="jobId"      value="{{ old('job_id', $expense?->job_id) }}">
    <input type="hidden" name="employee_id" id="employeeId" value="{{ old('employee_id', $expense?->employee_id) }}">

    {{-- Header fields --}}
    <div class="card mb-3">
        <div class="card-body py-3">
            <div class="row g-3">
                {{-- Left col --}}
                <div class="col-md-6">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label">Job No <span class="req">*</span></label>
                            <select id="jobSelect" class="form-select form-select-sm w-100">
                                @if($selectedJob)
                                    <option value="{{ $selectedJob->id }}" selected>{{ $selectedJob->job_no }}</option>
                                @endif
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">B/E No</label>
                            <input type="text" name="be_no" id="beNo" class="form-control form-control-sm ro-field" readonly value="{{ old('be_no', $expense?->be_no) }}" placeholder="Auto-filled from job">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Invoice No</label>
                            <input type="text" name="invoice_no" id="invoiceNo" class="form-control form-control-sm ro-field" readonly value="{{ old('invoice_no', $expense?->invoice_no) }}" placeholder="Auto-filled from job">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="totalAmountDisplay">Total Amount</label>
                            <input type="text" id="totalAmountDisplay" class="form-control form-control-sm ro-field" readonly value="{{ number_format($totalAmount, 2) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" class="form-control form-control-sm" rows="2" placeholder="Remarks">{{ old('remarks', $expense?->remarks) }}</textarea>
                        </div>
                    </div>
                </div>
                {{-- Right col --}}
                <div class="col-md-6">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label">Employee Name <span class="req">*</span></label>
                            <select id="employeeSelect" name="_employee_display" class="form-select form-select-sm w-100">
                                <option value="">-- Select Employee --</option>
                                @foreach($employees as $emp)
                                    <option value="{{ $emp->id }}"
                                        {{ old('employee_id', $expense?->employee_id) == $emp->id ? 'selected' : '' }}>
                                        {{ $emp->code }} — {{ $emp->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="expenseDate">Date <span class="req">*</span></label>
                            <input type="date" name="date" id="expenseDate" class="form-control form-control-sm" value="{{ $headerDate }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Invoice Value (USD)</label>
                            <input type="text" name="invoice_value_usd" id="invoiceValueUsd" class="form-control form-control-sm ro-field" readonly value="{{ old('invoice_value_usd', $expense?->invoice_value_usd) }}" placeholder="Auto-filled from job">
                        </div>
                        <div class="col-12">
                            <label class="form-label">B/L NO</label>
                            <input type="text" name="bl_no" id="blNo" class="form-control form-control-sm ro-field" readonly value="{{ old('bl_no', $expense?->bl_no) }}" placeholder="Auto-filled from job">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Rows table --}}
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center py-2">
            <span class="fw-600 small"><i class="fa fa-list-ul me-1"></i> Expense Lines</span>
            <button type="button" id="btnAddRow" class="btn btn-sm btn-danger">
                <i class="fa fa-plus me-1"></i> Add Row
            </button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="rowsTable" class="table table-bordered mb-0 w-100">
                    <thead>
                        <tr>
                            <th style="width:40px;">SL</th>
                            <th style="width:36px;"></th>
                            <th>Expense Head</th>
                            <th style="width:100px;">Receiptable</th>
                            <th style="width:180px;">Amount</th>
                            <th style="width:130px;">Expense Date</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody id="rowsBody">
                        @foreach($rows as $i => $row)
                        <tr class="expense-row">
                            <td class="text-center sl-num">{{ $i + 1 }}</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-danger btn-remove-row p-0 px-1"><i class="fa fa-times"></i></button>
                            </td>
                            <td>
                                <select name="rows[{{ $i }}][expense_head_id]" class="form-select form-select-sm expense-head-select">
                                    <option value="">-- Select --</option>
                                    @foreach($expenseHeads as $head)
                                        <option value="{{ $head->id }}" data-amount="{{ $head->amount ?? '' }}" {{ ($row['expense_head_id'] ?? null) == $head->id ? 'selected' : '' }}>{{ $head->name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <select name="rows[{{ $i }}][receiptable]" class="form-select form-select-sm">
                                    <option value="No"  {{ ($row['receiptable'] ?? 'No') !== 'Yes' ? 'selected' : '' }}>No</option>
                                    <option value="Yes" {{ ($row['receiptable'] ?? 'No') === 'Yes' ? 'selected' : '' }}>Yes</option>
                                </select>
                            </td>
                            <td>
                                <input type="number" name="rows[{{ $i }}][expense_amount]" class="form-control form-control-sm expense-amt text-end" step="0.01" min="0" value="{{ $row['expense_amount'] ?? 0 }}" aria-label="Amount">
                                @if($row['hint'])
                                    <div class="small text-warning-emphasis mt-1">{{ $row['hint'] }}</div>
                                @endif
                            </td>
                            @php $lineDate = $row['expense_date'] ?? $headerDate; @endphp
                            <td><input type="date" name="rows[{{ $i }}][expense_date]" class="form-control form-control-sm item-date" value="{{ $lineDate }}" aria-label="Expense date" {{ ! $expense && $lineDate === $headerDate ? 'data-auto' : '' }}></td>
                            <td><input type="text" name="rows[{{ $i }}][note]" class="form-control form-control-sm" value="{{ $row['note'] ?? '' }}" maxlength="255" placeholder="Note"></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Submit bar --}}
    <div class="d-flex justify-content-end gap-2 mt-3 mb-4">
        <a href="{{ route('chevron.cnf.job-expenses.index') }}" class="btn btn-outline-secondary btn-sm px-4">
            <i class="fa fa-times me-1"></i> Cancel
        </a>
        <button type="submit" class="btn btn-sm px-5 text-white fw-600" style="background:#0d9488; border-color:#0d9488;">
            <i class="fa fa-save me-1"></i> {{ $expense ? 'Update' : 'Submit' }}
        </button>
    </div>
</form>

{{-- Row template (hidden) --}}
<template id="rowTemplate">
    <tr class="expense-row">
        <td class="text-center sl-num"></td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-danger btn-remove-row p-0 px-1"><i class="fa fa-times"></i></button>
        </td>
        <td>
            <select name="" class="form-select form-select-sm expense-head-select">
                <option value="">-- Select --</option>
                @foreach($expenseHeads as $head)
                    <option value="{{ $head->id }}" data-amount="{{ $head->amount ?? '' }}">{{ $head->name }}</option>
                @endforeach
            </select>
        </td>
        <td>
            <select name="" class="form-select form-select-sm">
                <option value="No">No</option>
                <option value="Yes">Yes</option>
            </select>
        </td>
        <td><input type="number" name="" class="form-control form-control-sm expense-amt text-end" step="0.01" min="0" value="0" aria-label="Amount"></td>
        <td><input type="date" name="" class="form-control form-control-sm item-date" aria-label="Expense date" data-auto></td>
        <td><input type="text" name="" class="form-control form-control-sm" maxlength="255" placeholder="Note"></td>
    </tr>
</template>
    @include('chevron.cnf._quick-expense-head', [
        'categories' => $headCategories,
        'storeUrl'   => route('chevron.cnf.job-expenses.expense-head.quick-store'),
    ])
    @if ($expense)
        @include('chevron.cnf.job-expenses._change-number')
    @endif
@endsection

@push('scripts')
<script>
var SEARCH_JOBS = @json(route('chevron.cnf.job-expenses.search-jobs', $expense ? ['expense_id' => $expense->id] : []));
var TODAY       = '{{ $today }}';

function initExpenseHeadSelect($sel) {
    QuickExpenseHead.init($sel, { theme: 'bootstrap-5', width: '100%', placeholder: '-- Select --' }, function () {
        return null; // a row has no category: the popup starts on General
    }, addQuickHead);
}

// A head just added: offered in every row and in new rows, and selected where it was added
function addQuickHead(head, $select) {
    var template = document.getElementById('rowTemplate').content.querySelector('.expense-head-select');

    $('.expense-head-select').add(template).each(function () {
        if ($(this).children('option[value="' + head.id + '"]').length) return;

        var option = new Option(head.name, head.id);
        option.dataset.amount = head.amount || '';
        this.add(option);
    });

    $select.val(head.id).trigger('change');
}

$(function () {

    // Init Select2 on existing expense head selects
    $('.expense-head-select').each(function () { initExpenseHeadSelect($(this)); });

    // ── Job No Select2 ──
    $('#jobSelect').select2({
        theme: 'bootstrap-5', width: '100%',
        placeholder: 'Enter minimum 3 characters',
        allowClear: true,
        minimumInputLength: 1,
        language: { noResults: () => @json($noJobText) },
        ajax: {
            url: SEARCH_JOBS, dataType: 'json', delay: 250,
            data: p => ({ q: p.term }),
            processResults: d => ({ results: d }),
        },
    }).on('select2:select', function (e) {
        var d = e.params.data;
        $('#jobId').val(d.id);
        $('#beNo').val(d.be_no || '');
        $('#invoiceNo').val(d.invoice_no || '');
        $('#invoiceValueUsd').val(d.invoice_value_usd || '');
        $('#blNo').val(d.bl_no || '');
    }).on('select2:clear', function () {
        $('#jobId').val('');
        $('#beNo, #invoiceNo, #invoiceValueUsd, #blNo').val('');
    });

    // ── Employee Select2 (static list, branch-filtered) ──
    $('#employeeSelect').select2({
        theme: 'bootstrap-5', width: '100%',
        placeholder: '-- Select Employee --',
        allowClear: true,
    }).on('select2:select', function (e) {
        $('#employeeId').val(e.params.data.id);
    }).on('select2:clear', function () {
        $('#employeeId').val('');
    });

    // Sync hidden field on load (edit mode)
    if ($('#employeeSelect').val()) {
        $('#employeeId').val($('#employeeSelect').val());
    }

    // ── Add Row ──
    $('#btnAddRow').on('click', function () {
        var idx    = $('#rowsBody .expense-row').length;
        var tpl    = document.getElementById('rowTemplate').content.cloneNode(true);
        var $tr    = $(tpl).find('tr');

        // Fix field names with current index
        $tr.find('[name]').each(function () {
            var n = $(this).attr('name');
            if (n === '') {
                // set name based on position
            }
        });

        // Easier: build names directly
        $tr.find('select').eq(0).attr('name', 'rows[' + idx + '][expense_head_id]');
        $tr.find('select').eq(1).attr('name', 'rows[' + idx + '][receiptable]');
        $tr.find('input').eq(0).attr('name', 'rows[' + idx + '][expense_amount]');
        $tr.find('input').eq(1).attr('name', 'rows[' + idx + '][expense_date]');
        $tr.find('input').eq(2).attr('name', 'rows[' + idx + '][note]');
        $tr.find('.item-date').val($('#expenseDate').val());

        $('#rowsBody').append($tr);
        reindex();
        initExpenseHeadSelect($tr.find('.expense-head-select'));
    });

    // ── Line dates ──
    // Lines still on the default follow the header Date.
    $('#expenseDate').on('change', function () {
        if (this.value) {
            $('#rowsBody .item-date[data-auto]').val(this.value);
        }
    });

    // A date set by hand stays.
    $(document).on('input change', '#rowsBody .item-date', function () {
        $(this).removeAttr('data-auto');
    });

    // ── Remove Row ──
    $(document).on('click', '.btn-remove-row', function () {
        if ($('#rowsBody .expense-row').length <= 1) {
            Swal.fire({ icon: 'warning', title: 'At least one row required.', timer: 1500, showConfirmButton: false });
            return;
        }
        $(this).closest('tr').remove();
        reindex();
        recalcTotals();
    });

    function reindex() {
        $('#rowsBody .expense-row').each(function (i) {
            $(this).find('.sl-num').text(i + 1);
            $(this).find('select').eq(0).attr('name', 'rows[' + i + '][expense_head_id]');
            $(this).find('select').eq(1).attr('name', 'rows[' + i + '][receiptable]');
            $(this).find('input').eq(0).attr('name', 'rows[' + i + '][expense_amount]');
            $(this).find('input').eq(1).attr('name', 'rows[' + i + '][expense_date]');
            $(this).find('input').eq(2).attr('name', 'rows[' + i + '][note]');
        });
    }

    // ── Totals ──
    function recalcTotals() {
        var total = 0;
        $('#rowsBody .expense-amt').each(function () {
            total += parseFloat($(this).val()) || 0;
        });
        $('#totalAmountDisplay').val(total.toFixed(2));
    }

    // ── Auto-fill expense amount from head ──
    $(document).on('change', '.expense-head-select', function () {
        var amount = $(this).find(':selected').data('amount');
        var $row   = $(this).closest('tr');
        if (amount !== '' && amount !== undefined && amount !== null) {
            $row.find('.expense-amt').val(parseFloat(amount));
            recalcTotals();
        }
    });

    $(document).on('input', '.expense-amt', recalcTotals);

    reindex();
    recalcTotals();
});
</script>
@endpush
