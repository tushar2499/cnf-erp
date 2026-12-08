@extends('chevron.layouts.app')

@section('title', 'Job Expenses')

@push('styles')
    <style>
        #expTable th,
        #expTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #expTable td.je-customer {
            white-space: normal;
            min-width: 16rem;
            max-width: 16rem;
        }

        #expTable thead th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            z-index: 2;
            top: 0;
        }

        #expTable thead tr:last-child th {
            background: #f8f9fa;
        }

        #expTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        #expTable thead tr:last-child th select.form-select {
            min-width: 110px;
            font-size: .73rem;
        }

        .exp-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .exp-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .exp-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .exp-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #expTable_wrapper>.row:last-child {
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
        <h4><i class="fa fa-money-check-alt me-2 text-warning"></i> Job Expenses</h4>
        @if (auth()->user()->hasPermission('cnf.job-expense.create'))
            <a href="{{ route('chevron.cnf.job-expenses.create') }}" class="btn btn-sm btn-warning text-white">
                <i class="fa fa-plus me-1"></i> New Expense
            </a>
        @endif
    </div>


    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa fa-list me-2"></i> All Job Expenses</span>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                    aria-expanded="false">
                    <i class="fa fa-download me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button class="dropdown-item"
                            onclick="$('#expTable').DataTable().button('.buttons-csv').trigger()"><i
                                class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#expTable').DataTable().button('.buttons-excel').trigger()"><i
                                class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#expTable').DataTable().button('.buttons-pdf').trigger()"><i
                                class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li><button class="dropdown-item"
                            onclick="$('#expTable').DataTable().button('.buttons-print').trigger()"><i
                                class="fa fa-print me-2"></i>Print</button></li>
                </ul>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="exp-table-wrapper">
                <table id="expTable" class="table table-hover table-striped table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Voucher</th>
                            <th>Expense No</th>
                            <th>Job No</th>
                            <th>Customer</th>
                            <th>Employee</th>
                            <th>Date</th>
                            <th>B/E No</th>
                            <th>Invoice No</th>
                            <th>Invoice Val (USD)</th>
                            <th>B/L No</th>
                            <th>Total Expense</th>
                            <th>Total Approved</th>
                            <th>Remarks</th>
                            <th>Status</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th></th>
                            <th>
                                <select class="form-select form-select-sm" aria-label="Filter by voucher">
                                    <option value="">All</option>
                                    <option value="unposted">Not posted</option>
                                    <option value="posted">Posted</option>
                                </select>
                            </th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search customer"></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th>
                                <select class="form-select form-select-sm" aria-label="Filter by status">
                                    <option value="">All</option>
                                    <option value="Draft">Draft</option>
                                    <option value="Approved">Approved</option>
                                </select>
                            </th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white d-flex align-items-center justify-content-end gap-2 py-2 px-3">
            <span class="text-secondary" style="font-size:.8rem;white-space:nowrap">Go to page</span>
            <div class="input-group input-group-sm" style="width:auto">
                <input type="number" id="expGoToPage" min="1"
                    class="form-control text-center" style="width:64px"
                    aria-label="Go to page number">
                <span id="expPageTotal" class="input-group-text text-muted">/ --</span>
                <button id="expGoToPageBtn" class="btn btn-outline-secondary" type="button">Go</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            var table = $('#expTable').DataTable({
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
                ajax: '{{ route('chevron.cnf.job-expenses.index') }}',
                columns: [{
                        data: 'DT_RowIndex',
                        name: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '40px',
                        className: 'text-center'
                    },
                    {
                        data: 'action',
                        name: 'action',
                        orderable: false,
                        searchable: false,
                        width: '150px',
                        className: 'text-center'
                    },
                    {
                        data: 'voucher',
                        name: 'voucher',
                        orderable: false,
                        searchable: true,
                        className: 'text-center'
                    },
                    {
                        data: 'expense_no',
                        name: 'expense_no'
                    },
                    {
                        data: 'job_no',
                        name: 'job_no'
                    },
                    {
                        data: 'customer_name',
                        name: 'customer_name',
                        orderable: false,
                        className: 'je-customer'
                    },
                    {
                        data: 'employee_name',
                        name: 'employee_name'
                    },
                    {
                        data: 'date',
                        name: 'date'
                    },
                    {
                        data: 'be_no',
                        name: 'be_no'
                    },
                    {
                        data: 'invoice_no',
                        name: 'invoice_no'
                    },
                    {
                        data: 'invoice_value_usd_fmt',
                        name: 'invoice_value_usd',
                        className: 'text-end'
                    },
                    {
                        data: 'bl_no',
                        name: 'bl_no'
                    },
                    {
                        data: 'total_expense_amount_fmt',
                        name: 'total_expense_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'total_approved_amount_fmt',
                        name: 'total_approved_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'remarks',
                        name: 'remarks'
                    },
                    {
                        data: 'status_badge',
                        name: 'status',
                        orderable: false,
                        searchable: true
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
                language: {
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No expenses yet.</div>'
                },
                initComplete: function() {
                    const firstRowH = $('#expTable thead tr:first-child').outerHeight();
                    $('#expTable thead tr:last-child th').css('top', firstRowH + 'px');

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
                        $('thead tr:eq(1) th:eq(' + i + ') select', self.table().container())
                            .on('click mousedown keydown', function(e) {
                                e.stopPropagation();
                            })
                            .on('change', function() {
                                col.search(this.value).draw();
                            });
                    });
                },
            });

            $(document).on('voucher:posted expense:approved', () => table.ajax.reload(null, false));

            table.on('draw', function() {
                var info = table.page.info();
                $('#expPageTotal').text('/ ' + info.pages);
                $('#expGoToPage').attr('max', info.pages);
            });

            $('#expGoToPageBtn').on('click', function() {
                var page = parseInt($('#expGoToPage').val(), 10);
                var info = table.page.info();
                if (!isNaN(page) && page >= 1 && page <= info.pages) {
                    table.page(page - 1).draw('page');
                }
            });

            $('#expGoToPage').on('keydown', function(e) {
                if (e.key === 'Enter') $('#expGoToPageBtn').trigger('click');
            });

            $(document).on('click', '.btn-delete', function() {
                const url = $(this).data('url'),
                    name = $(this).data('name');
                Swal.fire({
                        title: 'Delete "' + name + '"?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#dc3545',
                        confirmButtonText: 'Yes, delete'
                    })
                    .then(r => {
                        if (r.isConfirmed) {
                            $.ajax({
                                    url,
                                    method: 'DELETE',
                                    data: {
                                        _token: $('meta[name="csrf-token"]').attr('content')
                                    }
                                })
                                .done(d => {
                                    Swal.fire({
                                        icon: 'success',
                                        title: d.message,
                                        timer: 1500,
                                        showConfirmButton: false
                                    });
                                    table.ajax.reload();
                                })
                                .fail(xhr => Swal.fire({
                                    icon: 'error',
                                    titleText: (xhr.responseJSON && xhr.responseJSON.message) || 'Delete failed.'
                                }));
                        }
                    });
            });
        });
    </script>
    @include('shared.accounting.post-voucher-script')
    @include('shared.accounting.view-voucher-script')
    @include('chevron.cnf.job-expenses._approve-script')
@endpush
