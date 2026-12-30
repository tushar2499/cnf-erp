@extends('chevron.layouts.app')

@section('title', 'Money Refunds')

@push('styles')
    <style>
        #refundTable th,
        #refundTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #refundTable thead th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            z-index: 2;
            top: 0;
        }

        #refundTable thead tr:last-child th {
            background: #f8f9fa;
        }

        #refundTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        .refund-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        #refundTable_wrapper>.row:last-child {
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
        <h4><i class="fa fa-rotate-left me-2 text-primary"></i> Money Refunds</h4>
        <div class="d-flex gap-2 flex-wrap">
            @if (auth()->user()->hasPermission('cnf.money-receipt.list'))
                <a href="{{ route('chevron.cnf.advance-balances.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="fa fa-wallet me-1"></i> Advance Balances
                </a>
            @endif
            @if (auth()->user()->hasPermission('cnf.money-refund.create'))
                <a href="{{ route('chevron.cnf.money-refunds.create') }}" class="btn btn-sm btn-primary">
                    <i class="fa fa-plus me-1"></i> New Refund
                </a>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa fa-list me-2"></i> All Money Refunds</span>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                @include('chevron.cnf._list-filters')
            </div>
        </div>
        <div class="card-body p-0">
            <div class="refund-table-wrapper">
                <table id="refundTable" class="table table-hover table-striped table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Voucher</th>
                            <th>Refund No</th>
                            <th>Date</th>
                            @if ($branches)
                                <th>Branch</th>
                            @endif
                            <th>Customer</th>
                            <th>Account</th>
                            <th class="text-end">Amount</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th></th>
                            <th></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search refund number"></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search date"></th>
                            @if ($branches)
                                <th></th>
                            @endif
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search customer"></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search account"></th>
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
    @include('chevron.cnf._list-filters-script')
    <script>
        $(function() {
            var table = $('#refundTable').DataTable({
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
                    url: '{{ route('chevron.cnf.money-refunds.index') }}',
                    data: cnfListFilters.params
                },
                columns: [
                    { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, width: '40px', className: 'text-center' },
                    { data: 'action', name: 'action', orderable: false, searchable: false, width: '140px', className: 'text-center' },
                    { data: 'voucher', name: 'voucher', orderable: false, searchable: false, className: 'text-center' },
                    { data: 'refund_no', name: 'refund_no' },
                    { data: 'refund_date', name: 'refund_date' },
                    @if ($branches)
                        { data: 'branch_name', name: 'branch_name', orderable: false, searchable: false },
                    @endif
                    { data: 'customer_name', name: 'customer_name' },
                    { data: 'account_label', name: 'account_label', orderable: false },
                    { data: 'amount', name: 'amount', searchable: false, className: 'text-end' },
                ],
                dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'f>><'row'<'col-12'tr>><'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
                language: {
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No money refunds found.</div>'
                },
                initComplete: function() {
                    const firstRowH = $('#refundTable thead tr:first-child').outerHeight();
                    $('#refundTable thead tr:last-child th').css('top', firstRowH + 'px');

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

            cnfListFilters.bind(table);

            $(document).on('voucher:posted', () => table.ajax.reload(null, false));

            $(document).on('click', '.btn-delete', function() {
                const url = $(this).data('url'),
                    name = $(this).data('name');
                Swal.fire({
                        title: 'Delete "' + name + '"?',
                        text: 'The amount goes back to the customer\'s advance balance.',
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
                                    title: (xhr.responseJSON && xhr.responseJSON.message) || 'Delete failed.'
                                }));
                        }
                    });
            });
        });
    </script>
    @include('shared.accounting.post-voucher-script')
    @include('shared.accounting.view-voucher-script')
@endpush
