@extends('chevron.layouts.app')

@section('title', 'Expense Heads')

@push('styles')
    <style>
        #expenseHeadsTable th,
        #expenseHeadsTable td {
            font-size: .73rem;
            padding: .35rem .5rem;
            vertical-align: middle;
        }

        #expenseHeadsTable th {
            white-space: nowrap;
        }

        #expenseHeadsTable td {
            white-space: nowrap;
        }

        #expenseHeadsTable td.col-employees {
            white-space: normal !important;
            min-width: 250px;
            max-width: 450px;
            word-break: break-word;
        }

        #expenseHeadsTable thead th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            z-index: 2;
            top: 0;
        }

        #expenseHeadsTable thead tr:last-child th {
            background: #f8f9fa;
        }

        #expenseHeadsTable thead tr:last-child th input.form-control {
            min-width: 60px;
            width: 100%;
            box-sizing: border-box;
        }

        .expense-heads-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .expense-heads-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .expense-heads-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .expense-heads-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #expenseHeadsTable_wrapper>.row:last-child {
            position: sticky;
            bottom: 0;
            background: #fff;
            z-index: 3;
            border-top: 1px solid #dee2e6;
            margin: 0;
            padding: 6px 12px;
        }
    </style>
@endpush

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-money-bill me-2 text-success"></i> Expense Heads</h4>
        <div class="d-flex gap-2 flex-wrap">
            @if (auth()->user()->hasPermission('cnf.expense-head.create'))
                <a href="{{ route('chevron.settings.expense-heads.sample') }}" class="btn btn-sm btn-outline-success">
                    <i class="fa fa-file-excel me-1"></i> Sample File
                </a>
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="fa fa-file-upload me-1"></i> Import Excel
                </button>
                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#expenseHeadModal"
                    id="btnAdd">
                    <i class="fa fa-plus me-1"></i> Add Expense Head
                </button>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa fa-list me-2"></i> All Expense Heads</span>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                    aria-expanded="false">
                    <i class="fa fa-download me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button class="dropdown-item"
                            onclick="$('#expenseHeadsTable').DataTable().button('.buttons-csv').trigger()"><i
                                class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#expenseHeadsTable').DataTable().button('.buttons-excel').trigger()"><i
                                class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#expenseHeadsTable').DataTable().button('.buttons-pdf').trigger()"><i
                                class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li><button class="dropdown-item"
                            onclick="$('#expenseHeadsTable').DataTable().button('.buttons-print').trigger()"><i
                                class="fa fa-print me-2"></i>Print</button></li>
                </ul>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="expense-heads-table-wrapper">
                <table id="expenseHeadsTable" class="table table-hover table-striped table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Category</th>
                            <th>Applicable To</th>
                            <th>Amount</th>
                            <th>Employees</th>
                            <th>Status</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Add/Edit Modal --}}
    <div class="modal fade" id="expenseHeadModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-600" id="modalTitle"><i class="fa fa-plus me-2"></i>Add Expense Head</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="expenseHeadForm">
                    @csrf
                    <input type="hidden" id="headId">
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Name <span class="text-danger">*</span></label>
                                <input type="text" id="headName" class="form-control"
                                    placeholder="e.g. Port Handling Fee">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Type <span class="text-danger">*</span></label>
                                <select id="headType" class="form-select select2">
                                    <option value="">-- Select Type --</option>
                                    <option value="External">External</option>
                                    <option value="Internal">Internal</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Category <span class="text-danger">*</span></label>
                                <select id="headCategory" class="form-select select2">
                                    <option value="">-- Select Category --</option>
                                    @foreach ($categories as $cat)
                                        <option value="{{ $cat->id }}" data-is-bill="{{ (int) $cat->is_bill }}"
                                            data-is-job="{{ (int) $cat->is_job }}">{{ $cat->name }}
                                            ({{ $cat->is_bill && $cat->is_job ? 'Bill & Job' : ($cat->is_bill ? 'Bill' : 'Job') }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12" id="headApplicableWrap" style="display:none">
                                <label class="form-label">Applicable To <span class="text-danger">*</span></label>
                                <div class="d-flex gap-4 mt-1">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="headIsBill" checked>
                                        <label class="form-check-label" for="headIsBill">
                                            <span class="badge text-white" style="background-color:#0891b2">Bill</span>
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="headIsJob">
                                        <label class="form-check-label" for="headIsJob">
                                            <span class="badge bg-primary">Job</span>
                                        </label>
                                    </div>
                                </div>
                                <div class="text-muted mt-1" style="font-size:11px">
                                    This category supports both. Choose whether this head is used for Bill, Job, or both.
                                </div>
                                <div class="invalid-feedback d-block d-none" id="headApplicabilityError"></div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Amount</label>
                                <input type="number" id="headAmount" class="form-control" placeholder="0.00"
                                    min="0" step="0.01">
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label mb-0">
                                        Employees
                                        <span class="ms-1 text-muted"
                                            style="font-size:.7rem;font-weight:400;">(optional)</span>
                                    </label>
                                    <div class="d-flex gap-1">
                                        <button type="button" id="btnSelectAllEmployees"
                                            style="font-size:.7rem;padding:2px 9px;border-radius:4px;border:1px solid #0369A1;color:#0369A1;background:#EFF6FF;cursor:pointer;font-weight:600;transition:all .15s;">
                                            <i class="fa fa-check me-1"></i>Select All
                                        </button>
                                        <button type="button" id="btnClearEmployees"
                                            style="font-size:.7rem;padding:2px 9px;border-radius:4px;border:1px solid #dc2626;color:#dc2626;background:#FFF5F5;cursor:pointer;font-weight:600;transition:all .15s;">
                                            <i class="fa fa-times me-1"></i>Clear
                                        </button>
                                    </div>
                                </div>
                                <div id="headEmployeesLoading" style="display:none" class="mb-1">
                                    <span class="spinner-border spinner-border-sm text-secondary me-1"></span>
                                    <span class="text-muted" style="font-size:12px">Loading assigned employees...</span>
                                </div>
                                <select id="headEmployees" class="form-select select2-head-employees" multiple
                                    style="width:100%" aria-label="Assign employees to this expense head">
                                    @foreach ($employees as $emp)
                                        <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->code }}) —
                                            {{ $emp->designation?->name ?? 'N/A' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12" id="headCustomsDutyWrap" style="display:none">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="headIsCustomsDuty">
                                    <label class="form-check-label" for="headIsCustomsDuty">Customs Duty</label>
                                </div>
                            </div>
                            <div class="col-12" id="headLessEPaymentWrap" style="display:none">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="headIsLessEPayment">
                                    <label class="form-check-label" for="headIsLessEPayment">Less E-Payment</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="headActive" checked>
                                    <label class="form-check-label" for="headActive">Active</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm"
                            data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success btn-sm" id="btnSave">
                            <i class="fa fa-save me-1"></i> Save
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Import Modal --}}
    <div class="modal fade" id="importModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-600"><i class="fa fa-file-upload me-2"></i>Import Expense Heads</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                    {{-- Step 1: Upload --}}
                    <div id="importStep1">
                        <div class="alert alert-info d-flex gap-2 align-items-start" style="font-size:12px">
                            <i class="fa fa-info-circle mt-1"></i>
                            <div>
                                Upload an Excel file (.xlsx / .xls) with columns:
                                <strong>Name</strong>, <strong>Category</strong>, <strong>Type</strong> (Internal/External),
                                <strong>Amount</strong>, <strong>Status</strong> (Active/Inactive),
                                <strong>Applicable To</strong> (Bill / Job / Both, optional).
                                When omitted, the head inherits its category's applicability.<br>
                                Category must match an existing category name exactly (case-insensitive).<br>
                                <a href="{{ route('chevron.settings.expense-heads.sample') }}" class="fw-semibold">
                                    <i class="fa fa-download me-1"></i>Download sample file
                                </a>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Select Excel File</label>
                            <input type="file" id="importFile" class="form-control" accept=".xlsx,.xls,.csv">
                            <div class="invalid-feedback" id="importFileError"></div>
                        </div>
                        <button class="btn btn-primary btn-sm" id="btnPreview">
                            <i class="fa fa-eye me-1"></i> Preview
                        </button>
                    </div>

                    {{-- Step 2: Preview --}}
                    <div id="importStep2" style="display:none">
                        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                            <div>
                                <span class="badge bg-success me-1" id="newCount">0 New</span>
                                <span class="badge bg-warning text-dark me-1" id="existCount">0 Already Exist</span>
                                <span class="badge bg-danger" id="warnCount" style="display:none">0 Warnings</span>
                            </div>
                            <button class="btn btn-sm btn-outline-secondary" id="btnBackToUpload">
                                <i class="fa fa-arrow-left me-1"></i> Back
                            </button>
                        </div>
                        <div class="table-responsive" style="max-height:420px;overflow-y:auto">
                            <table class="table table-sm table-bordered" style="font-size:12px">
                                <thead class="table-dark sticky-top">
                                    <tr>
                                        <th style="width:4%">#</th>
                                        <th>Name</th>
                                        <th>Category</th>
                                        <th style="width:10%">Type</th>
                                        <th style="width:9%">Amount</th>
                                        <th style="width:8%">Status</th>
                                        <th style="width:11%">Applicable To</th>
                                        <th style="width:13%">Result</th>
                                    </tr>
                                </thead>
                                <tbody id="previewBody"></tbody>
                            </table>
                        </div>
                        <div class="mt-2 text-muted" style="font-size:11px">
                            Only <strong>New</strong> rows will be imported. Existing rows are skipped.
                            Rows with <span class="badge bg-danger" style="font-size:10px">Warning</span> have unmatched
                            category or invalid type — they will still import with null category / default type.
                        </div>
                    </div>

                </div>
                <div class="modal-footer d-none" id="importFooter">
                    <button type="button" class="btn btn-outline-secondary btn-sm"
                        data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success btn-sm" id="btnConfirmImport">
                        <i class="fa fa-check me-1"></i> Confirm Import
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        var table;
        var previewRows = [];

        $(function() {
            $('#headCategory').select2({
                theme: 'bootstrap-5',
                placeholder: '-- Select Category --',
                allowClear: true,
                dropdownParent: $('#expenseHeadModal'),
            });

            $('#headType').select2({
                theme: 'bootstrap-5',
                placeholder: '-- Select Type --',
                allowClear: true,
                dropdownParent: $('#expenseHeadModal'),
            });

            $('.select2-head-employees').select2({
                theme: 'bootstrap-5',
                placeholder: '-- Select Employees --',
                allowClear: true,
                dropdownParent: $('#expenseHeadModal'),
            });

            $('#btnSelectAllEmployees').on('click', function() {
                $('#headEmployees option').prop('selected', true);
                $('#headEmployees').trigger('change');
            });
            $('#btnClearEmployees').on('click', function() {
                $('#headEmployees').val([]).trigger('change');
            });

            function applyCategoryApplicability(keepExisting) {
                const $opt = $('#headCategory option:selected');
                const hasCategory = !!$opt.val();
                const catIsBill = $opt.data('is-bill') == 1;
                const catIsJob = $opt.data('is-job') == 1;

                if (!hasCategory) {
                    $('#headApplicableWrap').hide();
                    return;
                }

                if (catIsBill && catIsJob) {
                    $('#headApplicableWrap').show();
                    if (!keepExisting) {
                        $('#headIsBill').prop('checked', true);
                        $('#headIsJob').prop('checked', true);
                    }
                } else {
                    $('#headApplicableWrap').hide();
                    $('#headIsBill').prop('checked', catIsBill);
                    $('#headIsJob').prop('checked', catIsJob);
                }
            }

            $('#headCategory').on('change', function() {
                applyCategoryApplicability(false);
                $('#headApplicabilityError').addClass('d-none').text('');
            });

            // ── DataTable ────────────────────────────────────────────────────────────
            table = $('#expenseHeadsTable').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                pageLength: 15,
                order: [],
                orderCellsTop: true,
                lengthMenu: [
                    [15, 25, 50, 100, 200, 500, 1000],
                    [15, 25, 50, 100, 200, 500, 1000]
                ],
                ajax: '{{ route('chevron.settings.expense-heads.index') }}',
                columns: [{
                        data: 'DT_RowIndex',
                        name: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '45px',
                        className: 'text-center'
                    },
                    {
                        data: 'action',
                        name: 'action',
                        orderable: false,
                        searchable: false,
                        width: '80px',
                        className: 'text-center'
                    },
                    {
                        data: 'name',
                        name: 'name'
                    },
                    {
                        data: 'type',
                        name: 'type',
                        width: '75px',
                        className: 'text-center'
                    },
                    {
                        data: 'category_name',
                        name: 'expenseCategory.name'
                    },
                    {
                        data: 'applicable_badge',
                        name: 'applicable_badge',
                        orderable: false,
                        width: '100px',
                        className: 'text-center'
                    },
                    {
                        data: 'amount',
                        name: 'amount',
                        width: '80px',
                        className: 'text-end'
                    },
                    {
                        data: 'employees_list',
                        name: 'employees_list',
                        orderable: false,
                        className: 'col-employees'
                    },
                    {
                        data: 'status_badge',
                        name: 'status_badge',
                        width: '75px',
                        className: 'text-center'
                    },
                ],
                dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'f>>" +
                    "<'row'<'col-12'tr>>" +
                    "<'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
                buttons: [{
                    extend: 'csv'
                }, {
                    extend: 'excel'
                }, {
                    extend: 'pdf'
                }, {
                    extend: 'print'
                }],
                initComplete: function() {
                    const firstRowH = $('#expenseHeadsTable thead tr:first-child').outerHeight();
                    $('#expenseHeadsTable thead tr:last-child th').css('top', firstRowH + 'px');

                    var self = this.api();
                    self.columns().every(function(i) {
                        var col = this;
                        var $in = $('thead tr:eq(1) th:eq(' + i + ') input', self.table()
                            .container());
                        if ($in.length) {
                            $in.on('click mousedown keydown', function(e) {
                                e.stopPropagation();
                            });
                            var timer;
                            $in.on('input', function() {
                                clearTimeout(timer);
                                timer = setTimeout(function() {
                                    col.search($in.val()).draw();
                                }, 400);
                            });
                        }
                    });
                },
                language: {
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No expense heads yet.</div>'
                },
            });

            // ── Add/Edit modal ───────────────────────────────────────────────────────
            let customsDutyShown = false;
            let lessEPaymentShown = false;

            // Only one head can hold each mark: once one is marked, only that head shows the checkbox.
            function toggleHeadMarks(headId, isCustomsDuty, isLessEPayment) {
                const list = table.ajax.json();
                customsDutyShown = !list?.customs_duty_head_id || list.customs_duty_head_id == headId;
                lessEPaymentShown = !list?.less_e_payment_head_id || list.less_e_payment_head_id == headId;
                $('#headCustomsDutyWrap').toggle(customsDutyShown);
                $('#headIsCustomsDuty').prop('checked', isCustomsDuty);
                $('#headLessEPaymentWrap').toggle(lessEPaymentShown);
                $('#headIsLessEPayment').prop('checked', isLessEPayment);
            }

            // A head is one or the other
            $('#headIsCustomsDuty').on('change', function() {
                if (this.checked) $('#headIsLessEPayment').prop('checked', false);
            });
            $('#headIsLessEPayment').on('change', function() {
                if (this.checked) $('#headIsCustomsDuty').prop('checked', false);
            });

            $('#btnAdd').on('click', function() {
                $('#modalTitle').html('<i class="fa fa-plus me-2"></i>Add Expense Head');
                $('#headId').val('');
                $('#headName').val('').removeClass('is-invalid');
                $('#headCategory').val('').trigger('change').removeClass('is-invalid');
                $('#headType').val('').trigger('change').removeClass('is-invalid');
                $('#headIsBill').prop('checked', true);
                $('#headIsJob').prop('checked', false);
                $('#headApplicableWrap').hide();
                $('#headApplicabilityError').addClass('d-none').text('');
                $('#headAmount').val('').removeClass('is-invalid');
                $('#headEmployees').val(null).trigger('change');
                $('#headActive').prop('checked', true);
                toggleHeadMarks('', false, false);
                $('.invalid-feedback').not('#headApplicabilityError').remove();
            });

            $(document).on('click', '.btn-edit', function() {
                const d = $(this).data();
                $('#modalTitle').html('<i class="fa fa-edit me-2"></i>Edit Expense Head');
                $('#headId').val(d.id);
                $('#headName').val(d.name).removeClass('is-invalid');
                $('#headCategory').val(d.expense_category_id).trigger('change').removeClass('is-invalid');
                $('#headIsBill').prop('checked', d.is_bill == 1);
                $('#headIsJob').prop('checked', d.is_job == 1);
                applyCategoryApplicability(true);
                $('#headApplicabilityError').addClass('d-none').text('');
                $('#headType').val(d.type).trigger('change').removeClass('is-invalid');
                $('#headAmount').val(d.amount).removeClass('is-invalid');
                $('#headEmployees').val(null).trigger('change');
                $('#headActive').prop('checked', d.is_active == 1);
                toggleHeadMarks(d.id, d.is_customs_duty == 1, d.is_less_e_payment == 1);
                $('.invalid-feedback').not('#headApplicabilityError').remove();
                $('#expenseHeadModal').modal('show');

                $('#headEmployeesLoading').show();
                $.get('{{ url('chevron/settings/expense-heads') }}/' + d.id + '/employees')
                    .done(function(r) {
                        const ids = r.employees.map(emp => String(emp.id));
                        $('#headEmployees').val(ids).trigger('change');
                    })
                    .always(function() {
                        $('#headEmployeesLoading').hide();
                    });
            });

            $(document).on('click', '.btn-delete', function() {
                const url = $(this).data('url');
                const name = $(this).data('name');
                Swal.fire({
                    title: 'Delete "' + name + '"?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Yes, delete',
                }).then(function(res) {
                    if (res.isConfirmed) {
                        $.ajax({
                                url: url,
                                method: 'DELETE',
                                data: {
                                    _token: $('meta[name="csrf-token"]').attr('content')
                                }
                            })
                            .done(function(r) {
                                Swal.fire({
                                    icon: 'success',
                                    title: r.message,
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                                table.ajax.reload();
                            })
                            .fail(function() {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Delete failed.'
                                });
                            });
                    }
                });
            });

            function showFieldError($field, msg) {
                $field.addClass('is-invalid');
                const $after = $field.hasClass('select2') ? $field.next('.select2-container') : $field;
                $after.after('<div class="invalid-feedback d-block">' + msg + '</div>');
            }

            $('#expenseHeadForm').on('submit', function(e) {
                e.preventDefault();
                $('.is-invalid').removeClass('is-invalid');
                $('.invalid-feedback').not('#headApplicabilityError').remove();
                $('#headApplicabilityError').addClass('d-none').text('');

                let valid = true;
                if (!$('#headName').val().trim()) {
                    showFieldError($('#headName'), 'Name is required.');
                    valid = false;
                }
                if (!$('#headCategory').val()) {
                    showFieldError($('#headCategory'), 'Category is required.');
                    valid = false;
                }
                if (!$('#headType').val()) {
                    showFieldError($('#headType'), 'Type is required.');
                    valid = false;
                }

                const $catOpt = $('#headCategory option:selected');
                const catIsBill = $catOpt.data('is-bill') == 1;
                const catIsJob = $catOpt.data('is-job') == 1;
                const isBill = $('#headIsBill').is(':checked');
                const isJob = $('#headIsJob').is(':checked');

                if (catIsBill && catIsJob && !isBill && !isJob) {
                    $('#headApplicabilityError').text('Select at least one: Bill or Job (or both).').removeClass('d-none');
                    valid = false;
                }
                if (!valid) return;

                const id = $('#headId').val();
                const url = id ?
                    '{{ url('chevron/settings/expense-heads') }}/' + id :
                    '{{ route('chevron.settings.expense-heads.store') }}';

                $('#btnSave').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                const data = {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    name: $('#headName').val(),
                    expense_category_id: $('#headCategory').val(),
                    is_bill: isBill ? 1 : 0,
                    is_job: isJob ? 1 : 0,
                    type: $('#headType').val(),
                    amount: $('#headAmount').val(),
                    is_active: $('#headActive').is(':checked') ? 1 : 0,
                    employee_ids: $('#headEmployees').val() || [],
                };
                if (customsDutyShown) {
                    data.is_customs_duty = $('#headIsCustomsDuty').is(':checked') ? 1 : 0;
                }
                if (lessEPaymentShown) {
                    data.is_less_e_payment = $('#headIsLessEPayment').is(':checked') ? 1 : 0;
                }

                $.ajax({
                        url: url,
                        method: id ? 'PUT' : 'POST',
                        data: data,
                    })
                    .done(function(r) {
                        $('#expenseHeadModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: r.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        table.ajax.reload();
                    })
                    .fail(function(xhr) {
                        if (xhr.status === 422) {
                            const errors = xhr.responseJSON.errors;
                            if (errors.name) {
                                showFieldError($('#headName'), errors.name[0]);
                            }
                            if (errors.expense_category_id) {
                                showFieldError($('#headCategory'), errors.expense_category_id[0]);
                            }
                            if (errors.type) {
                                showFieldError($('#headType'), errors.type[0]);
                            }
                            if (errors.amount) {
                                showFieldError($('#headAmount'), errors.amount[0]);
                            }
                            if (errors.applicability) {
                                $('#headApplicabilityError').text(errors.applicability[0]).removeClass('d-none');
                            }
                            if (errors.is_customs_duty) {
                                showFieldError($('#headIsCustomsDuty').closest('.form-check'), errors.is_customs_duty[0]);
                            }
                            if (errors.is_less_e_payment) {
                                showFieldError($('#headIsLessEPayment').closest('.form-check'), errors.is_less_e_payment[0]);
                            }
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: xhr.responseJSON?.message || 'Something went wrong.'
                            });
                        }
                    })
                    .always(function() {
                        $('#btnSave').prop('disabled', false).html(
                            '<i class="fa fa-save me-1"></i> Save');
                    });
            });

            // ── Import modal ─────────────────────────────────────────────────────────
            $('#importModal').on('hidden.bs.modal', resetImport);

            function resetImport() {
                previewRows = [];
                $('#importFile').val('').removeClass('is-invalid');
                $('#importFileError').text('');
                $('#importStep1').show();
                $('#importStep2').hide();
                $('#importFooter').addClass('d-none');
                $('#previewBody').empty();
            }

            $('#btnBackToUpload').on('click', function() {
                $('#importStep2').hide();
                $('#importStep1').show();
                $('#importFooter').addClass('d-none');
            });

            $('#btnPreview').on('click', function() {
                const file = $('#importFile')[0].files[0];
                if (!file) {
                    $('#importFile').addClass('is-invalid');
                    $('#importFileError').text('Please select an Excel file.');
                    return;
                }
                $('#importFile').removeClass('is-invalid');

                const fd = new FormData();
                fd.append('file', file);
                fd.append('_token', $('meta[name="csrf-token"]').attr('content'));

                $('#btnPreview').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Loading...');

                $.ajax({
                        url: '{{ route('chevron.settings.expense-heads.import.preview') }}',
                        method: 'POST',
                        data: fd,
                        processData: false,
                        contentType: false,
                    })
                    .done(function(r) {
                        previewRows = r.rows;
                        renderPreview(previewRows);
                        $('#importStep1').hide();
                        $('#importStep2').show();
                        $('#importFooter').removeClass('d-none');
                    })
                    .fail(function(xhr) {
                        Swal.fire({
                            icon: 'error',
                            title: xhr.responseJSON?.message || 'Failed to parse file.'
                        });
                    })
                    .always(function() {
                        $('#btnPreview').prop('disabled', false).html(
                            '<i class="fa fa-eye me-1"></i> Preview');
                    });
            });

            function applicabilityBadge(row) {
                if (row.is_bill && row.is_job) {
                    return '<span class="badge bg-info text-white">Bill & Job</span>';
                }
                if (row.is_bill) {
                    return '<span class="badge text-white" style="background-color:#0891b2">Bill</span>';
                }
                if (row.is_job) {
                    return '<span class="badge bg-primary">Job</span>';
                }
                return '<span class="badge bg-secondary">None</span>';
            }

            function renderPreview(rows) {
                let html = '',
                    newCnt = 0,
                    existCnt = 0,
                    warnCnt = 0;

                rows.forEach(function(row, i) {
                    const hasWarn = !row.category_found || !row.type_valid;

                    if (row.exists) {
                        existCnt++;
                        html += `<tr class="table-warning">
                    <td class="text-center">${i+1}</td>
                    <td>${h(row.name)}</td>
                    <td>${h(row.category_name)}</td>
                    <td class="text-center">${h(row.type)}</td>
                    <td class="text-end">${row.amount ?? ''}</td>
                    <td class="text-center"><span class="badge bg-secondary">${h(row.status)}</span></td>
                    <td class="text-center">${applicabilityBadge(row)}</td>
                    <td class="text-center"><span class="badge bg-warning text-dark"><i class="fa fa-clock me-1"></i>Exists</span></td>
                </tr>`;
                    } else {
                        newCnt++;
                        if (hasWarn) warnCnt++;
                        const rowClass = hasWarn ? 'table-danger' : '';
                        const warns = [];
                        if (!row.category_found && row.category_name) warns.push('Category not found');
                        if (!row.type_valid) warns.push('Invalid type');
                        const warnBadge = hasWarn ?
                            `<span class="badge bg-danger ms-1" title="${warns.join(', ')}"><i class="fa fa-exclamation-triangle me-1"></i>Warning</span>` :
                            '';
                        html += `<tr class="${rowClass}">
                    <td class="text-center">${i+1}</td>
                    <td>${h(row.name)}</td>
                    <td>${h(row.category_name)}${!row.category_found && row.category_name ? ' <span class="text-danger small">(not found)</span>' : ''}</td>
                    <td class="text-center">${h(row.type)}${!row.type_valid ? ' <span class="text-danger small">(?)</span>' : ''}</td>
                    <td class="text-end">${row.amount ?? ''}</td>
                    <td class="text-center"><span class="badge ${row.status==='Active'?'bg-success':'bg-danger'}">${h(row.status)}</span></td>
                    <td class="text-center">${applicabilityBadge(row)}</td>
                    <td class="text-center">
                        <span class="badge bg-success"><i class="fa fa-plus me-1"></i>New</span>${warnBadge}
                    </td>
                </tr>`;
                    }
                });

                if (rows.length === 0) {
                    html =
                        '<tr><td colspan="8" class="text-center text-muted py-3">No valid rows found in file.</td></tr>';
                }

                $('#previewBody').html(html);
                $('#newCount').text(newCnt + ' New');
                $('#existCount').text(existCnt + ' Already Exist');

                if (warnCnt > 0) {
                    $('#warnCount').text(warnCnt + ' Warnings').show();
                } else {
                    $('#warnCount').hide();
                }

                $('#btnConfirmImport').prop('disabled', newCnt === 0);
            }

            $('#btnConfirmImport').on('click', function() {
                const newRows = previewRows.filter(r => !r.exists);
                if (!newRows.length) return;

                $('#btnConfirmImport').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Importing...');

                $.ajax({
                        url: '{{ route('chevron.settings.expense-heads.import') }}',
                        method: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify({
                            _token: $('meta[name="csrf-token"]').attr('content'),
                            rows: newRows
                        }),
                    })
                    .done(function(r) {
                        $('#importModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: r.message,
                            timer: 2000,
                            showConfirmButton: false
                        });
                        table.ajax.reload();
                    })
                    .fail(function(xhr) {
                        Swal.fire({
                            icon: 'error',
                            title: xhr.responseJSON?.message || 'Import failed.'
                        });
                    })
                    .always(function() {
                        $('#btnConfirmImport').prop('disabled', false).html(
                            '<i class="fa fa-check me-1"></i> Confirm Import');
                    });
            });

            function h(s) {
                return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(
                    /"/g, '&quot;');
            }
        });
    </script>
@endpush
