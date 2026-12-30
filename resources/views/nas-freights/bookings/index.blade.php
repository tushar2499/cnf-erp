@extends('nas-freights.layouts.app')

@section('title', 'TMS Bookings')

@push('styles')
    <style>
        .btn-xs {
            padding: .12rem .38rem;
            font-size: .72rem;
            line-height: 1.4;
            border-radius: .25rem;
        }

        #bookingsTable th,
        #bookingsTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #bookingsTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        .bookings-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .bookings-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .bookings-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .bookings-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #bookingsTable_wrapper>.row:last-child {
            border-top: 1px solid #dee2e6;
            margin: 0;
            padding: 6px 12px;
        }

        /* Cover van, capacity and supplier cells: comma-joined text cut with an ellipsis */
        #bookingsTable .item-summary {
            display: flex;
            align-items: center;
            gap: .3rem;
            max-width: 200px;
            cursor: default;
        }

        #bookingsTable .item-summary .item-first {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        #bookingsTable .blocked-vans-note {
            margin-top: 2px;
            color: #b02a37;
        }

        /* The customer name opens the panel of its booking */
        #bookingsTable .customer-toggle {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 0;
            font: inherit;
            color: inherit;
            text-align: left;
            text-decoration: underline dotted #6c757d;
            text-underline-offset: 3px;
            background: none;
            border: 0;
            cursor: pointer;
            user-select: text;
        }

        #bookingsTable .customer-toggle:hover {
            color: #1a6b60;
            text-decoration-style: solid;
            text-decoration-color: #1a6b60;
        }

        #bookingsTable .customer-toggle[aria-expanded="true"] {
            font-weight: 600;
            color: #1a6b60;
        }

        #bookingsTable .customer-toggle:focus-visible {
            outline: 2px solid #0d6efd;
            outline-offset: 2px;
            border-radius: 2px;
        }

        /* Detail panel under a booking row (DataTables child row) */
        #bookingsTable td.item-panel-cell {
            --bs-table-bg-type: transparent;
            --bs-table-bg-state: transparent;
            --bs-table-accent-bg: transparent;
            padding: 0;
            background: #f4f7fa;
        }

        #bookingsTable .item-panel {
            position: sticky;
            left: 0;
            box-sizing: border-box;
            width: var(--wrap-w, 100%);
            padding: .5rem .75rem .65rem 1rem;
        }

        /* Head and table share one box, so the Close button ends at the table's right edge */
        #bookingsTable .item-panel-box {
            display: inline-block;
            max-width: 100%;
            vertical-align: top;
        }

        #bookingsTable .item-panel-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-bottom: .35rem;
            font-size: .75rem;
            color: #495057;
        }

        #bookingsTable .item-panel-close {
            flex-shrink: 0;
            min-height: 26px;
            padding: .1rem .6rem;
            font-size: .75rem;
        }

        #bookingsTable .item-panel-scroll {
            max-height: 260px;
            overflow: auto;
            background: #fff;
            border: 1px solid #dee2e6;
        }

        #bookingsTable .item-panel-table {
            width: auto;
            min-width: 100%;
            margin: 0;
        }

        #bookingsTable .item-panel-table thead tr:first-child th {
            top: 0;
            color: #212529;
            font-weight: 600;
            background: #e9eef3;
        }

        #bookingsTable .item-panel-table td,
        #bookingsTable .item-panel-table th {
            padding: .25rem .6rem;
        }
    </style>
@endpush

@section('content')
    @include('nas-freights._list-totals', ['table' => 'bookingsTable'])

    <div class="page-header">
        <h4><i class="fa fa-clipboard-list me-2 text-info"></i> TMS Bookings</h4>
        <a href="{{ route('nas-freights.bookings.create') }}" class="btn btn-sm btn-info text-white">
            <i class="fa fa-plus me-1"></i> New Booking
        </a>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2"
            style="background:#0c2340; color:#fff;">
            <span><i class="fa fa-list me-2"></i> Booking List</span>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <input type="date" id="fromDate" class="form-control form-control-sm" style="width:145px"
                    title="From Date">
                <span class="text-white-50 small fw-semibold">to</span>
                <input type="date" id="toDate" class="form-control form-control-sm" style="width:145px"
                    title="To Date">
                <button id="btnFilter" class="btn btn-sm btn-info text-white"><i class="fa fa-filter me-1"></i>Filter</button>
                <button id="btnReset" class="btn btn-sm btn-outline-light"><i class="fa fa-times me-1"></i>Reset</button>
                <div class="vr bg-light"></div>
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-light dropdown-toggle" type="button"
                        data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fa fa-download me-1"></i> Export
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><button class="dropdown-item"
                                onclick="$('#bookingsTable').DataTable().button('.buttons-csv').trigger()"><i
                                    class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#bookingsTable').DataTable().button('.buttons-excel').trigger()"><i
                                    class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                        <li><button class="dropdown-item"
                                onclick="$('#bookingsTable').DataTable().button('.buttons-pdf').trigger()"><i
                                    class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li><button class="dropdown-item"
                                onclick="$('#bookingsTable').DataTable().button('.buttons-print').trigger()"><i
                                    class="fa fa-print me-2"></i>Print</button></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <table id="bookingsTable" class="table table-hover table-striped table-bordered mb-0">
                <thead>
                    {{-- Row 1: titles --}}
                    <tr>
                        <th>#</th>
                        <th>Action</th>
                        <th>Job No</th>
                        <th>Job Date</th>
                        <th>Delivery Date</th>
                        <th>Entry</th>
                        <th>Branch</th>
                        <th>Customer</th>
                        <th>Cover Van Details</th>
                        <th>Capacity</th>
                        <th>Supplier</th>
                        <th>Location From</th>
                        <th>Location To</th>
                        <th class="text-end list-total">Item Amount<span class="head-total">Total <span
                                    data-total="item_amount">0.00</span></span></th>
                        <th class="text-end list-total">AIT Amt<span class="head-total">Total <span
                                    data-total="ait_amount">0.00</span></span></th>
                        <th class="text-end list-total">TDS Amt<span class="head-total">Total <span
                                    data-total="tds_amount">0.00</span></span></th>
                        <th class="text-end list-total">VAT Amt<span class="head-total">Total <span
                                    data-total="vat_amount">0.00</span></span></th>
                        <th class="text-end list-total">T. Amount<span class="head-total">Total <span
                                    data-total="total_amount">0.00</span></span></th>
                        <th class="text-end list-total">Dis.<span class="head-total">Total <span
                                    data-total="discount">0.00</span></span></th>
                        <th class="text-end list-total">F.Feited Amt<span class="head-total">Total <span
                                    data-total="forfeited_amount">0.00</span></span></th>
                        <th>Status</th>
                        <th>Billed</th>
                        <th>Note</th>
                    </tr>
                    {{-- Row 2: search inputs --}}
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
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        <th></th>
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                    </tr>
                </thead>
                <tbody></tbody>
                <tfoot>
                    <tr>
                        <td colspan="13" class="text-end">Total</td>
                        <td class="text-end"><span data-total="item_amount">0.00</span></td>
                        <td class="text-end"><span data-total="ait_amount">0.00</span></td>
                        <td class="text-end"><span data-total="tds_amount">0.00</span></td>
                        <td class="text-end"><span data-total="vat_amount">0.00</span></td>
                        <td class="text-end"><span data-total="total_amount">0.00</span></td>
                        <td class="text-end"><span data-total="discount">0.00</span></td>
                        <td class="text-end"><span data-total="forfeited_amount">0.00</span></td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            /* ── Cover van, capacity and supplier: row summary and detail panel ── */
            var openIds = new Set();
            var keepOpen = false;
            var exportOptions = {
                orthogonal: 'export'
            };

            function esc(v) {
                return String(v == null ? '' : v).replace(/[&<>"']/g, function(c) {
                    return {
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#39;'
                    } [c];
                });
            }

            function clean(v) {
                return String(v == null ? '' : v).trim();
            }

            function plural(n, one, many) {
                return n + ' ' + (n === 1 ? one : many);
            }

            function itemsOf(row) {
                if (!row.__items) {
                    try {
                        row.__items = JSON.parse(row.item_rows || '[]');
                    } catch (e) {
                        row.__items = [];
                    }
                }
                return row.__items;
            }

            function valuesOf(row, key, unique) {
                var list = itemsOf(row).map(function(i) {
                    return clean(i[key]);
                }).filter(Boolean);
                return unique ? list.filter(function(v, i) {
                    return list.indexOf(v) === i;
                }) : list;
            }

            function toggleTitle(open) {
                return open ? 'Hide cover vans' : 'Show cover vans';
            }

            /* The customer name is the control. Its text is its accessible name, so it gets no aria-label. */
            function customerCell(row, type) {
                var name = row.customer_name == null ? '' : row.customer_name;
                if (type !== 'display') {
                    return name;
                }
                /* name comes from the server already escaped, as for every other column */
                return '<button type="button" class="customer-toggle js-items-toggle" aria-expanded="false" title="' + toggleTitle(false) + '">' +
                    (clean(name) ? name : '—') + '</button>';
            }

            /* All values joined with commas, cut with an ellipsis; the full text is in the tooltip and in the panel */
            function summaryCell(row, type, key, unique) {
                var text = valuesOf(row, key, unique).join(', ');
                if (type !== 'display') {
                    return text;
                }
                if (!text) {
                    return '—';
                }
                return '<div class="item-summary" title="' + esc(text) + '"><span class="item-first">' + esc(text) + '</span></div>';
            }

            function panelHtml(row) {
                var items = itemsOf(row);
                var head = plural(items.length, 'cover van', 'cover vans') +
                    ' · ' + plural(valuesOf(row, 'supplier_name', true).length, 'supplier', 'suppliers') +
                    ' · ' + plural(valuesOf(row, 'capacity', true).length, 'capacity', 'capacities');
                var body = items.map(function(i, n) {
                    var from = clean(i.location_from),
                        to = clean(i.location_to);
                    var route = (from || to) ? esc(from || '—') + ' &rarr; ' + esc(to || '—') : '—';
                    var blocked = i.status === 'Rejected' || i.status === 'Refunded';
                    var badge = blocked ? ' <span class="badge ' + (i.status === 'Refunded' ? 'bg-secondary' : 'bg-danger') + '">' + esc(i.status.toUpperCase()) + '</span>' : '';
                    var amount = blocked ? '<del>' + esc(i.amount) + '</del>' : esc(i.amount);
                    return '<tr><td class="text-end">' + (n + 1) + '</td>' +
                        '<td>' + esc(clean(i.cover_van_no) || '—') + badge + '</td>' +
                        '<td>' + esc(clean(i.capacity) || '—') + '</td>' +
                        '<td>' + esc(clean(i.supplier_name) || '—') + '</td>' +
                        '<td>' + route + '</td>' +
                        '<td class="text-end">' + amount + '</td></tr>';
                }).join('') || '<tr><td colspan="6" class="text-muted">No cover vans on this booking.</td></tr>';

                return '<div class="item-panel" id="booking-items-' + esc(row.id) + '" role="region" aria-label="Cover vans of ' + esc(clean(row.job_no)) + '">' +
                    '<div class="item-panel-box"><div class="item-panel-head"><span>' + esc(head) + '</span>' +
                    '<button type="button" class="btn btn-sm btn-light border item-panel-close js-items-close">' +
                    '<i class="fa fa-times me-1" aria-hidden="true"></i>Close</button></div>' +
                    '<div class="item-panel-scroll"><table class="table table-sm table-bordered item-panel-table">' +
                    '<thead><tr><th class="text-end">#</th><th>Cover Van</th><th>Capacity</th><th>Supplier</th><th>From &rarr; To</th>' +
                    '<th class="text-end">Amount</th></tr></thead>' +
                    '<tbody>' + body + '</tbody></table></div></div></div>';
            }

            function syncToggles($tr, open, row) {
                var $toggles = $tr.find('.js-items-toggle');
                $toggles.attr('aria-expanded', open ? 'true' : 'false').attr('title', toggleTitle(open));
                if (open) {
                    $toggles.attr('aria-controls', 'booking-items-' + row.id);
                } else {
                    $toggles.removeAttr('aria-controls');
                }
            }

            function openPanel(dtRow) {
                var data = dtRow.data();
                dtRow.child(panelHtml(data), 'item-panel-cell').show();
                syncToggles($(dtRow.node()), true, data);
                openIds.add(data.id);
            }

            function closePanel(dtRow) {
                var data = dtRow.data();
                dtRow.child.hide();
                syncToggles($(dtRow.node()), false, data);
                openIds.delete(data.id);
            }

            /* The panel is as wide as the visible scroll area, so it stays in view when the table is scrolled sideways */
            function setPanelWidth() {
                var wrap = document.querySelector('.bookings-table-wrapper');
                if (wrap) {
                    wrap.style.setProperty('--wrap-w', wrap.clientWidth + 'px');
                }
            }
            $(window).on('resize', setPanelWidth);

            /* Reload in place (Confirm, Reject) and keep the panels that are open */
            function reloadKeepingPanels() {
                keepOpen = true;
                table.ajax.reload(null, false);
            }

            bindListTotals('#bookingsTable');

            var table = $('#bookingsTable').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                orderCellsTop: true,
                pageLength: 15,
                order: [],
                lengthMenu: [
                    [15, 25, 50, 100, 200, 500, 1000],
                    [15, 25, 50, 100, 200, 500, 1000]
                ],
                ajax: {
                    url: '{{ route('nas-freights.bookings.index') }}',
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
                        width: '160px',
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
                        data: 'delivery_date',
                        name: 'delivery_date'
                    },
                    {
                        data: 'entry_by',
                        name: 'entry_by'
                    },
                    {
                        data: 'branch_name',
                        name: 'branch_id'
                    },
                    {
                        data: 'customer_name',
                        name: 'customer_name',
                        render: (d, type, row) => customerCell(row, type)
                    },
                    {
                        data: 'item_rows',
                        name: 'item_details',
                        orderable: false,
                        searchable: true,
                        render: (d, type, row) => summaryCell(row, type, 'cover_van_no', false)
                    },
                    {
                        data: 'item_rows',
                        name: 'capacity_details',
                        orderable: false,
                        searchable: true,
                        render: (d, type, row) => summaryCell(row, type, 'capacity', true)
                    },
                    {
                        data: 'item_rows',
                        name: 'supplier_details',
                        orderable: false,
                        searchable: true,
                        render: (d, type, row) => summaryCell(row, type, 'supplier_name', true)
                    },
                    {
                        data: 'location_from',
                        name: 'location_from',
                        orderable: false,
                        searchable: true
                    },
                    {
                        data: 'location_to',
                        name: 'location_to',
                        orderable: false,
                        searchable: true
                    },
                    {
                        data: 'item_amount',
                        name: 'item_amount',
                        orderable: false,
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'ait_amount',
                        name: 'ait_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'tds_amount',
                        name: 'tds_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'vat_amount',
                        name: 'vat_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'total_amount',
                        name: 'total_amount',
                        className: 'text-end fw-bold'
                    },
                    {
                        data: 'discount',
                        name: 'discount',
                        className: 'text-end'
                    },
                    {
                        data: 'forfeited_amount',
                        name: 'forfeited_amount',
                        className: 'text-end'
                    },
                    {
                        data: 'status_badge',
                        name: 'status',
                        orderable: false,
                        searchable: false,
                        className: 'text-center'
                    },
                    {
                        data: 'billed_badge',
                        name: 'billed',
                        orderable: false,
                        searchable: false,
                        className: 'text-center'
                    },
                    {
                        data: 'note',
                        name: 'note'
                    },
                ],
                dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'f>>" +
                    "<'row g-0'<'col-12 bookings-table-wrapper'tr>>" +
                    "<'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
                buttons: listExportButtons(exportOptions),
                drawCallback: function() {
                    var api = this.api();
                    var stillThere = new Set();
                    if (!keepOpen) {
                        openIds.clear();
                    }
                    keepOpen = false;
                    if (!openIds.size) {
                        return;
                    }
                    api.rows({
                        page: 'current'
                    }).every(function() {
                        if (openIds.has(this.data().id)) {
                            openPanel(this);
                            stillThere.add(this.data().id);
                        }
                    });
                    openIds = stillThere;
                },
                language: {
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-clipboard fa-2x mb-2 d-block"></i>No bookings yet.</div>',
                },
                initComplete: function() {
                    setPanelWidth();

                    const firstRowH = $('#bookingsTable thead tr:first-child').outerHeight();
                    $('#bookingsTable thead tr:last-child th').css('top', firstRowH + 'px');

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

            $('#bookingsTable tbody').on('click', '.js-items-toggle', function() {
                /* Dragging over the customer name to copy it must not open the panel */
                var selection = window.getSelection ? window.getSelection() : null;
                if (selection && String(selection).trim() !== '' && (this.contains(selection.anchorNode) || this.contains(selection.focusNode))) {
                    return;
                }
                var dtRow = table.row($(this).closest('tr'));
                if (dtRow.child.isShown()) {
                    closePanel(dtRow);
                } else {
                    openPanel(dtRow);
                }
            });

            /* The panel sits in the child row, right after its booking row */
            $('#bookingsTable tbody').on('click', '.js-items-close', function() {
                var $tr = $(this).closest('tr').prev('tr');
                closePanel(table.row($tr));
                /* The button is gone, so focus goes back to what opened the panel */
                $tr.find('.js-items-toggle').trigger('focus');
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

            /* ── Confirm ── */
            $(document).on('click', '.btn-confirm', function() {
                const url = $(this).data('url'),
                    no = $(this).data('no');
                Swal.fire({
                        title: 'Confirm booking ' + no + '?',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#198754',
                        confirmButtonText: 'Yes, confirm'
                    })
                    .then(res => {
                        if (res.isConfirmed) {
                            $.ajax({
                                    url,
                                    method: 'PATCH',
                                    data: {
                                        _token: $('meta[name="csrf-token"]').attr('content')
                                    }
                                })
                               .done(r => {
                                    Swal.fire({
                                        icon: 'success',
                                        title: r.message,
                                        timer: 1800,
                                        showConfirmButton: false
                                    });
                                    reloadKeepingPanels();
                                })
                                .fail(() => Swal.fire({
                                    icon: 'error',
                                    title: 'Action failed.'
                                }));
                        }
                    });
            });

            /* ── Reject ── */
            $(document).on('click', '.btn-reject', function() {
                const url = $(this).data('url'),
                    no = $(this).data('no');
                Swal.fire({
                        title: 'Reject booking ' + no + '?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#dc3545',
                        confirmButtonText: 'Yes, reject'
                    })
                    .then(res => {
                        if (res.isConfirmed) {
                            $.ajax({
                                    url,
                                    method: 'PATCH',
                                    data: {
                                        _token: $('meta[name="csrf-token"]').attr('content')
                                    }
                                })
                                .done(r => {
                                    Swal.fire({
                                        icon: 'success',
                                        title: r.message,
                                        timer: 1800,
                                        showConfirmButton: false
                                    });
                                    reloadKeepingPanels();
                                })
                                .fail(xhr => Swal.fire({
                                    icon: 'error',
                                    title: xhr.responseJSON?.message || 'Action failed.'
                                }));
                        }
                    });
            });
        });
    </script>
@endpush
