@extends('nas-freights.layouts.app')

@section('title', 'Freight Export Booking/Jobs')

@push('styles')
    <style>
        #exportBookingsTable th,
        #exportBookingsTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #exportBookingsTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        .export-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .export-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .export-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .export-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #exportBookingsTable_wrapper>.row:last-child {
            border-top: 1px solid #dee2e6;
            margin: 0;
            padding: 6px 12px;
        }

        .status-tab {
            cursor: pointer;
        }

        .status-tab.active {
            font-weight: 700;
        }
    </style>
@endpush

@section('content')
    @include('nas-freights._list-totals', ['table' => 'exportBookingsTable'])

    <div class="page-header">
        <h4><i class="fa fa-ship me-2 text-primary"></i> Freight Export Booking/Jobs</h4>
        <a href="{{ route('nas-freights.freight-export-bookings.create') }}" class="btn btn-sm btn-primary">
            <i class="fa fa-plus me-1"></i> New Booking/Job
        </a>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex gap-1 flex-wrap align-items-center">
                <span class="me-2 fw-semibold"><i class="fa fa-list me-1"></i> All Export Booking/Jobs</span>
                <button class="btn btn-sm btn-outline-secondary status-tab active" data-status="">All</button>
                <button class="btn btn-sm btn-outline-secondary status-tab" data-status="Draft">Draft</button>
                <button class="btn btn-sm btn-outline-success status-tab" data-status="Confirmed">Confirmed</button>
                <button class="btn btn-sm btn-outline-info status-tab" data-status="In-Transit">In-Transit</button>
                <button class="btn btn-sm btn-outline-primary status-tab" data-status="Delivered">Delivered</button>
                <button class="btn btn-sm btn-outline-danger status-tab" data-status="Cancelled">Cancelled</button>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <input type="date" id="fromDate" class="form-control form-control-sm" style="width:145px"
                    title="From Date">
                <span class="text-muted small fw-semibold">to</span>
                <input type="date" id="toDate" class="form-control form-control-sm" style="width:145px"
                    title="To Date">
                <button id="btnFilter" class="btn btn-sm btn-primary"><i class="fa fa-filter me-1"></i>Filter</button>
                <button id="btnReset" class="btn btn-sm btn-outline-secondary"><i
                        class="fa fa-times me-1"></i>Reset</button>
                <div class="vr"></div>
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
                        data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fa fa-download me-1"></i> Export
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><button class="dropdown-item"
                                onclick="$('#exportBookingsTable').DataTable().button('.buttons-csv').trigger()"><i
                                    class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#exportBookingsTable').DataTable().button('.buttons-excel').trigger()"><i
                                    class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#exportBookingsTable').DataTable().button('.buttons-pdf').trigger()"><i
                                    class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li><button class="dropdown-item"
                                onclick="$('#exportBookingsTable').DataTable().button('.buttons-print').trigger()"><i
                                    class="fa fa-print me-2"></i>Print</button></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <table id="exportBookingsTable" class="table table-hover table-striped table-bordered mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Action</th>
                        <th>Booking/Job No</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Party Bill Ref No</th>
                        <th>Party Bill Ref Date</th>
                        <th>Party Invoice No</th>
                        <th>Export B/L No</th>
                        <th>Service</th>
                        <th>POL → POD</th>
                        <th class="text-end list-total">Bill Amt (incl. VAT)<span class="head-total">Total <span data-total="bill_amount">0.00</span></span></th>
                        <th class="text-end list-total">Transport Amt<span class="head-total">Total <span data-total="transport_amount">0.00</span></span></th>
                        <th class="text-end list-total">Expense Amt<span class="head-total">Total <span data-total="expense_amount">0.00</span></span></th>
                        <th>Status</th>
                    </tr>
                    <tr>
                        <th></th>
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="20 Aug 2026"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="20 Aug 2026"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody></tbody>
                <tfoot>
                    <tr>
                        <td colspan="11" class="text-end">Total</td>
                        <td class="text-end"><span data-total="bill_amount">0.00</span></td>
                        <td class="text-end"><span data-total="transport_amount">0.00</span></td>
                        <td class="text-end"><span data-total="expense_amount">0.00</span></td>
                        <td colspan="1"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            var currentStatus = '';

            bindListTotals('#exportBookingsTable');

            var table = $('#exportBookingsTable').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                orderCellsTop: true,
                pageLength: 15,
                order: [
                    [2, 'desc']
                ],
                lengthMenu: [
                    [15, 25, 50, 100, 200, 500, 1000],
                    [15, 25, 50, 100, 200, 500, 1000]
                ],
                ajax: {
                    url: '{{ route('nas-freights.freight-export-bookings.index') }}',
                    data: function(d) {
                        d.status_filter = currentStatus;
                        d.from_date = $('#fromDate').val();
                        d.to_date = $('#toDate').val();
                    }
                },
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
                        width: '90px',
                        className: 'text-center'
                    },
                    {
                        data: 'export_booking_no',
                        name: 'export_booking_no'
                    },
                    {
                        data: 'booking_date',
                        name: 'booking_date'
                    },
                    {
                        data: 'customer_name',
                        name: 'customer_name'
                    },
                    {
                        data: 'party_bill_ref_no',
                        name: 'party_bill_ref_no'
                    },
                    {
                        data: 'party_bill_date',
                        name: 'party_bill_date'
                    },
                    {
                        data: 'party_invoice_no',
                        name: 'party_invoice_no',
                        orderable: false
                    },
                    {
                        data: 'export_bl_no',
                        name: 'export_bl_no'
                    },
                    {
                        data: 'service_type',
                        name: 'service_type'
                    },
                    {
                        data: 'route',
                        name: 'route',
                        orderable: false
                    },
                    {
                        data: 'bill_amount',
                        name: 'bill_amount',
                        className: 'text-end',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'transport_amount',
                        name: 'transport_amount',
                        className: 'text-end',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'expense_amount',
                        name: 'expense_amount',
                        className: 'text-end',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'status_badge',
                        name: 'status',
                        orderable: false,
                        searchable: false
                    },
                ],
                dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'f>>" +
                    "<'row g-0'<'col-12 export-table-wrapper'tr>>" +
                    "<'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
                buttons: listExportButtons(),
                language: {
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No export booking/jobs yet.</div>'
                },
                initComplete: function() {
                    const firstRowH = $('#exportBookingsTable thead tr:first-child').outerHeight();
                    $('#exportBookingsTable thead tr:last-child th').css('top', firstRowH + 'px');

                    var self = this.api();
                    self.columns().every(function(i) {
                        var col = this;
                        var $in = $('thead tr:eq(1) th:eq(' + i + ') input', self.table().container());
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
            });

            $('.status-tab').on('click', function() {
                $('.status-tab').removeClass('active');
                $(this).addClass('active');
                currentStatus = $(this).data('status');
                table.ajax.reload();
            });

            $('#fromDate').on('change', function() {
                const from = $(this).val();
                if (from) {
                    $('#toDate').attr('min', from);
                    if ($('#toDate').val() && $('#toDate').val() < from) {
                        $('#toDate').val('');
                    }
                } else {
                    $('#toDate').removeAttr('min');
                }
            });

            $('#toDate').on('change', function() {
                const to = $(this).val();
                if (to) {
                    $('#fromDate').attr('max', to);
                    if ($('#fromDate').val() && $('#fromDate').val() > to) {
                        $('#fromDate').val('');
                    }
                } else {
                    $('#fromDate').removeAttr('max');
                }
            });

            $('#btnFilter').on('click', function() {
                if (!$('#fromDate').val() && !$('#toDate').val()) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Select at least one date.',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    return;
                }
                table.ajax.reload();
            });

            $('#btnReset').on('click', function() {
                $('#fromDate, #toDate').val('');
                table.ajax.reload();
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
                    .then(res => {
                        if (res.isConfirmed) {
                            $.ajax({
                                    url,
                                    method: 'DELETE',
                                    data: {
                                        _token: $('meta[name="csrf-token"]').attr('content')
                                    }
                                })
                                .done(r => {
                                    Swal.fire({
                                        icon: 'success',
                                        title: r.message,
                                        timer: 1500,
                                        showConfirmButton: false
                                    });
                                    table.ajax.reload();
                                })
                                .fail((x) => Swal.fire({
                                    icon: 'error',
                                    title: x.responseJSON?.message || 'Delete failed.'
                                }));
                        }
                    });
            });
        });
    </script>
@endpush
