@extends('chevron.layouts.app')

@section('title', 'Bills')

@push('styles')
    <style>
        #billsTable th,
        #billsTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #billsTable thead th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            z-index: 2;
            top: 0;
        }

        #billsTable thead tr:last-child th {
            background: #f8f9fa;
        }

        #billsTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        #billsTable thead tr:last-child th select.form-select {
            min-width: 110px;
            font-size: .73rem;
        }

        .bills-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .bills-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .bills-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .bills-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #billsTable tfoot td {
            background: #d4e8ff;
            /* The Due column's fw-semibold class reaches its total too. */
            font-weight: 700 !important;
            position: sticky;
            bottom: 0;
            z-index: 2;
        }

        .head-total {
            display: block;
            margin-top: 3px;
            padding-top: 3px;
            border-top: 1px dashed #9bb8d6;
            font-size: 11px;
            font-weight: 700;
            color: #12405f;
        }

        /* Digits of one width, so amounts line up down a column. */
        #billsTable .text-end {
            font-variant-numeric: tabular-nums;
        }

        /* Room for the sort arrows beside the right aligned total. */
        #billsTable thead th.bill-total {
            padding-right: 1.6rem;
        }

        #billsTable_wrapper>.row:last-child {
            border-top: 1px solid #dee2e6;
            margin: 0;
            padding: 6px 12px;
        }
    </style>
@endpush

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-file-invoice me-2 text-success"></i> Bills</h4>
        <div class="d-flex gap-2 flex-wrap">
            @if (auth()->user()->hasPermission('cnf.bill.print'))
                <a href="{{ route('chevron.cnf.bills.format-guide') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="fa fa-book-open me-1" aria-hidden="true"></i> Format Guide
                </a>
            @endif
            @if (auth()->user()->hasPermission('cnf.bill.create'))
                <a href="{{ route('chevron.cnf.bills.create') }}" class="btn btn-sm btn-success">
                    <i class="fa fa-plus me-1"></i> New Bill
                </a>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa fa-list me-2"></i> All Bills</span>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                @include('chevron.cnf._list-filters')
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                        aria-expanded="false">
                        <i class="fa fa-download me-1"></i> Export
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><button class="dropdown-item"
                                onclick="$('#billsTable').DataTable().button('.buttons-csv').trigger()"><i
                                    class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#billsTable').DataTable().button('.buttons-excel').trigger()"><i
                                    class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#billsTable').DataTable().button('.buttons-pdf').trigger()"><i
                                    class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li><button class="dropdown-item"
                                onclick="$('#billsTable').DataTable().button('.buttons-print').trigger()"><i
                                    class="fa fa-print me-2"></i>Print</button></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <table id="billsTable" class="table table-hover table-striped table-bordered mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Action</th>
                        <th>Voucher</th>
                        <th>Bill No</th>
                        <th>Bill Type</th>
                        <th>Bill Date</th>
                        @if ($branches)
                            <th>Branch</th>
                        @endif
                        <th>Job No</th>
                        <th>Party Name</th>
                        <th>B/E No</th>
                        <th>Invoice No</th>
                        <th>Assessable Val</th>
                        <th class="text-end bill-total">Round Off<span class="head-total">Plus <span
                                    data-total="round_off_plus">0.00</span></span><span class="head-total">Minus <span
                                    data-total="round_off_minus">0.00</span></span><span class="head-total">Net <span
                                    data-total="round_off_net">0.00</span></span></th>
                        <th class="text-end bill-total">Net Payable<span class="head-total">Total <span
                                    data-total="net_payable">0.00</span></span></th>
                        <th class="text-end bill-total">Advance<span class="head-total">Total <span
                                    data-total="advance_amount">0.00</span></span></th>
                        <th class="text-end bill-total">Received<span class="head-total">Total <span
                                    data-total="received_amount">0.00</span></span></th>
                        <th class="text-end bill-total">Settled<span class="head-total">Total <span
                                    data-total="settled_amount">0.00</span></span></th>
                        <th class="text-end bill-total">Due<span class="head-total">Total <span
                                    data-total="due_amount">0.00</span></span></th>
                        <th>Payment Status</th>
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
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        @if ($branches)
                            <th></th>
                        @endif
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody></tbody>
                <tfoot>
                    <tr>
                        <td colspan="{{ $branches ? 12 : 11 }}" class="text-end">Total</td>
                        <td class="text-end text-nowrap">Plus <span data-total="round_off_plus">0.00</span><br>Minus <span
                                data-total="round_off_minus">0.00</span><br>Net <span
                                data-total="round_off_net">0.00</span></td>
                        <td class="text-end"><span data-total="net_payable">0.00</span></td>
                        <td class="text-end"><span data-total="advance_amount">0.00</span></td>
                        <td class="text-end"><span data-total="received_amount">0.00</span></td>
                        <td class="text-end"><span data-total="settled_amount">0.00</span></td>
                        <td class="text-end"><span data-total="due_amount">0.00</span></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    @include('chevron.cnf._list-filters-script')
    <script>
        $(function() {
            // Exports keep the plain column titles and no Total row: they hold only the rows on screen.
            const plainTitle = (title) => $.fn.dataTable.Buttons.stripData(
                $('<div>').html(title).find('.head-total').remove().end().html()
            );

            var table = $('#billsTable').DataTable({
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
                ajax: {
                    url: '{{ route('chevron.cnf.bills.index') }}',
                    data: cnfListFilters.params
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
                        data: 'bill_no',
                        name: 'bill_no'
                    },
                    {
                        data: 'bill_type',
                        name: 'bill_type'
                    },
                    {
                        data: 'bill_date',
                        name: 'bill_date'
                    },
                    @if ($branches)
                        {
                            data: 'branch_name',
                            name: 'branch_name',
                            orderable: false,
                            searchable: false
                        },
                    @endif
                    {
                        data: 'job_no',
                        name: 'job_no'
                    },
                    {
                        data: 'party_name',
                        name: 'party_name'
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
                        data: 'assessable_value',
                        name: 'assessable_value',
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'round_off_fmt',
                        name: 'round_off',
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'net_payable_fmt',
                        name: 'net_payable',
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'advance_amount',
                        name: 'advance_amount',
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'received_amount_fmt',
                        name: 'received_amount',
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'settled_amount_fmt',
                        name: 'settled_amount',
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'due_amount_fmt',
                        name: 'due_amount',
                        searchable: false,
                        className: 'text-end fw-semibold'
                    },
                    {
                        data: 'payment_status',
                        name: 'payment_status',
                        orderable: false,
                        searchable: false,
                        className: 'text-center'
                    },
                    {
                        data: 'status_badge',
                        name: 'status',
                        orderable: false,
                        searchable: false
                    },
                ],
                // Only the table scrolls, so the pager never covers the sticky Total row.
                dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'f>>" +
                    "<'row g-0'<'col-12 bills-table-wrapper'tr>>" +
                    "<'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
                buttons: cnfListFilters.buttons({
                    format: {
                        header: plainTitle,
                        // A space before a cell's sub-line, so it does not run into the amount.
                        body: (data) => $.fn.dataTable.Buttons.stripData(
                            typeof data === 'string' ? data.replace(/<div/g, ' <div') : data
                        )
                    }
                }),
                language: {
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No bills found.</div>'
                },
                initComplete: function() {
                    const firstRowH = $('#billsTable thead tr:first-child').outerHeight();
                    $('#billsTable thead tr:last-child th').css('top', firstRowH + 'px');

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

            cnfListFilters.bind(table);

            $(document).on('voucher:posted', () => table.ajax.reload(null, false));

            table.on('xhr.dt', function(e, settings, json) {
                if (!json || !json.totals) {
                    return;
                }

                $.each(json.totals, (column, total) => $('#billsTable [data-total="' + column + '"]').html(total));
            });

            $(document).on('click', '.btn-delete', function() {
                const url = $(this).data('url'),
                    name = $(this).data('name');
                Swal.fire({
                        title: 'Delete Bill "' + name + '"?',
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
@endpush
