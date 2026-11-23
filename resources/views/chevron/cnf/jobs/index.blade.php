@extends('chevron.layouts.app')

@section('title', 'C&F Jobs')

@push('styles')
    <style>
        #jobsTable th,
        #jobsTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #jobsTable thead th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            z-index: 2;
            top: 0;
        }

        #jobsTable thead tr:last-child th {
            background: #f8f9fa;
        }

        #jobsTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        .jobs-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .jobs-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .jobs-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .jobs-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #jobsTable_wrapper>.row:last-child {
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
        <h4><i class="fa fa-file-alt me-2 text-primary"></i> C&amp;F Jobs</h4>
        @if (auth()->user()->hasPermission('cnf.job.create'))
            <a href="{{ route('chevron.cnf.jobs.create') }}" class="btn btn-sm btn-primary">
                <i class="fa fa-plus me-1"></i> New Job
            </a>
        @endif
    </div>


    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa fa-list me-2"></i> All Jobs</span>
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
                                onclick="$('#jobsTable').DataTable().button('.buttons-csv').trigger()"><i
                                    class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#jobsTable').DataTable().button('.buttons-excel').trigger()"><i
                                    class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#jobsTable').DataTable().button('.buttons-pdf').trigger()"><i
                                    class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li><button class="dropdown-item"
                                onclick="$('#jobsTable').DataTable().button('.buttons-print').trigger()"><i
                                    class="fa fa-print me-2"></i>Print</button></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="jobs-table-wrapper">
                <table id="jobsTable" class="table table-hover table-striped table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Job No</th>
                            <th>Job Date</th>
                            <th>Party Name</th>
                            <th>Goods Name</th>
                            <th>HBL No</th>
                            <th>Job Type</th>
                            <th>Port</th>
                            <th>Country</th>
                            <th>B/E No</th>
                            <th>B/E Date</th>
                            <th>B/L No</th>
                            <th>Invoice No</th>
                            <th>Inv Date</th>
                            <th>Inv (FCY)</th>
                            <th>Inv (BDT)</th>
                            <th>Assess. Val</th>
                            <th>Currency</th>
                            <th>Rate</th>
                            <th>Assess. BDT</th>
                            <th>Duty</th>
                            <th>VAT</th>
                            <th>Net Pay (FCY)</th>
                            <th>Net Pay (BDT)</th>
                            <th>Vessel</th>
                            <th>ETA</th>
                            <th>Delivery</th>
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
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            var table = $('#jobsTable').DataTable({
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
                    url: '{{ route('chevron.cnf.jobs.index') }}',
                    data: function(d) {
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
                        width: '130px',
                        className: 'text-center'
                    },
                    {
                        data: 'job_no',
                        name: 'job_no'
                    },
                    {
                        data: 'job_date',
                        name: 'job_date'
                    },
                    {
                        data: 'party_name',
                        name: 'party_name'
                    },
                    {
                        data: 'goods_name',
                        name: 'goods_name'
                    },
                    {
                        data: 'hbi_hawb_no',
                        name: 'hbi_hawb_no'
                    },
                    {
                        data: 'job_type_name',
                        name: 'job_type_name'
                    },
                    {
                        data: 'port_name',
                        name: 'port_name'
                    },
                    {
                        data: 'country_of_origin',
                        name: 'country_of_origin'
                    },
                    {
                        data: 'be_no',
                        name: 'be_no'
                    },
                    {
                        data: 'be_date',
                        name: 'be_date'
                    },
                    {
                        data: 'bl_no',
                        name: 'bl_no'
                    },
                    {
                        data: 'invoice_no',
                        name: 'invoice_no'
                    },
                    {
                        data: 'invoice_date',
                        name: 'invoice_date'
                    },
                    {
                        data: 'invoice_value_1_fmt',
                        name: 'invoice_value_1',
                        className: 'text-end'
                    },
                    {
                        data: 'invoice_value_2_fmt',
                        name: 'invoice_value_2',
                        className: 'text-end'
                    },
                    {
                        data: 'assessable_value_fmt',
                        name: 'assessable_value',
                        className: 'text-end'
                    },
                    {
                        data: 'currency_type',
                        name: 'currency_type'
                    },
                    {
                        data: 'currency_rate',
                        name: 'currency_rate',
                        className: 'text-end'
                    },
                    {
                        data: 'assessable_value_bdt_fmt',
                        name: 'assessable_value_bdt',
                        className: 'text-end'
                    },
                    {
                        data: 'duty_amount_fmt',
                        name: 'duty_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'vat_amount_fmt',
                        name: 'vat_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'net_payable_1_fmt',
                        name: 'net_payable_1',
                        className: 'text-end'
                    },
                    {
                        data: 'net_payable_2_fmt',
                        name: 'net_payable_2',
                        className: 'text-end'
                    },
                    {
                        data: 'vessel_name',
                        name: 'vessel_name'
                    },
                    {
                        data: 'eta_date',
                        name: 'eta_date'
                    },
                    {
                        data: 'delivery_date',
                        name: 'delivery_date'
                    },
                    {
                        data: 'status_badge',
                        name: 'status',
                        orderable: false,
                        searchable: false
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
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No jobs yet.</div>'
                },
                initComplete: function() {
                    const firstRowH = $('#jobsTable thead tr:first-child').outerHeight();
                    $('#jobsTable thead tr:last-child th').css('top', firstRowH + 'px');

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
                        title: 'Delete Job "' + name + '"?',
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
                                .fail(xhr => {
                                    const res = xhr.responseJSON || {};

                                    if (xhr.status === 422 && res.blockers?.length) {
                                        showDeleteBlockers(name, res);
                                        return;
                                    }

                                    Swal.fire({
                                        icon: 'error',
                                        title: res.message || 'Delete failed.'
                                    });
                                });
                        }
                    });
            });

            const blockerIcons = {
                partial_jobs: 'fa-sitemap',
                job_expenses: 'fa-file-invoice-dollar',
                bills: 'fa-file-invoice'
            };

            function escapeHtml(value) {
                return $('<div>').text(value ?? '').html();
            }

            function showDeleteBlockers(jobNo, res) {
                const sections = res.blockers.map(b => {
                    const rows = b.items.map(i =>
                        '<li class="list-group-item d-flex justify-content-between gap-3 px-2 py-1">' +
                        '<span class="fw-semibold">' + escapeHtml(i.label) + '</span>' +
                        '<span class="text-muted">' + escapeHtml(i.detail) + '</span></li>'
                    ).join('');
                    const more = b.total > b.items.length ?
                        '<div class="small text-muted mt-1">and ' + (b.total - b.items.length) +
                        ' more not shown.</div>' : '';

                    return '<section class="mb-3 text-start">' +
                        '<h3 class="h6 mb-1"><i class="fa ' + (blockerIcons[b.type] || 'fa-circle-info') +
                        ' me-1" aria-hidden="true"></i>' + escapeHtml(b.title) +
                        ' <span class="badge bg-danger">' + b.total + '</span></h3>' +
                        '<ul class="list-group list-group-flush small border rounded">' + rows + '</ul>' +
                        more + '</section>';
                }).join('');

                Swal.fire({
                    icon: 'warning',
                    title: 'Cannot delete job "' + escapeHtml(jobNo) + '"',
                    html: '<p class="text-start mb-3">This job is still used in the records below. ' +
                        'Delete or move them first, then try again.</p>' +
                        '<div style="max-height:50vh;overflow-y:auto">' + sections + '</div>',
                    confirmButtonText: 'Got it',
                    width: 560,
                    focusConfirm: true
                });
            }
        });
    </script>
@endpush
