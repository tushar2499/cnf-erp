@extends('nas-freights.layouts.app')

@section('title', 'Supplier Payments')

@push('styles')
<style>
    #mrTable th, #mrTable td { white-space: nowrap; font-size: .73rem; padding: .3rem .5rem; }
    #mrTable thead th { background: #e9ecef; font-weight: 600; position: sticky; z-index: 2; top: 0; }
    #mrTable thead tr:last-child th { background: #f8f9fa; }
    #mrTable thead tr:last-child th input.form-control { min-width: 72px; width: 100%; box-sizing: border-box; }
    .mr-table-wrapper { max-height: 65vh; overflow: auto; }
    .mr-table-wrapper::-webkit-scrollbar { width: 6px; height: 6px; }
    .mr-table-wrapper::-webkit-scrollbar-track { background: #f1f1f1; }
    .mr-table-wrapper::-webkit-scrollbar-thumb { background: #c1c1c1; border-radius: 3px; }
    #mrTable_wrapper>.row:last-child { position: sticky; bottom: 0; background: #fff; z-index: 3; border-top: 1px solid #dee2e6; margin: 0; padding: 6px 12px; }
</style>
@endpush

@section('content')
<div class="page-header">
    <h4><i class="fa fa-hand-holding-usd me-2 text-primary"></i>Supplier Payments</h4>
    @if(auth()->user()->hasPermission('freight.supplier-payment.create'))
        <a href="{{ route('nas-freights.supplier-payments.create') }}" class="btn btn-sm btn-primary">
            <i class="fa fa-plus me-1"></i> New Payment
        </a>
    @endif
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fa fa-list me-2"></i>All Supplier Payments</span>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select id="typeFilter" class="form-select form-select-sm" style="width:150px" aria-label="Filter by payment type">
                <option value="">All Types</option>
                <option value="Bill">Bill Payment</option>
                <option value="Advance">Advance</option>
            </select>
            <input type="date" id="fromDate" class="form-control form-control-sm" style="width:145px" title="From Date" aria-label="From Date">
            <span class="text-muted small fw-semibold">to</span>
            <input type="date" id="toDate" class="form-control form-control-sm" style="width:145px" title="To Date" aria-label="To Date">
            <button type="button" id="btnFilter" class="btn btn-sm btn-primary"><i class="fa fa-filter me-1"></i>Filter</button>
            <button type="button" id="btnReset" class="btn btn-sm btn-outline-secondary"><i class="fa fa-times me-1"></i>Reset</button>
            <div class="vr"></div>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fa fa-download me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button type="button" class="dropdown-item" onclick="$('#mrTable').DataTable().button('.buttons-csv').trigger()"><i class="fa fa-file-csv text-secondary me-2"></i>CSV</button></li>
                    <li><button type="button" class="dropdown-item" onclick="$('#mrTable').DataTable().button('.buttons-excel').trigger()"><i class="fa fa-file-excel text-success me-2"></i>Excel</button></li>
                    <li><button type="button" class="dropdown-item" onclick="$('#mrTable').DataTable().button('.buttons-pdf').trigger()"><i class="fa fa-file-pdf text-danger me-2"></i>PDF</button></li>
                    <li><button type="button" class="dropdown-item" onclick="$('#mrTable').DataTable().button('.buttons-print').trigger()"><i class="fa fa-print me-2"></i>Print</button></li>
                </ul>
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="mr-table-wrapper">
            <table id="mrTable" class="table table-hover table-striped table-bordered mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Action</th>
                        <th>Payment No</th>
                        <th>Hard Copy No</th>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Supplier</th>
                        <th>Bill / Job</th>
                        <th class="text-end">Amount</th>
                        <th>Payment</th>
                        <th>Supplier MR No</th>
                        <th>MR Date</th>
                    </tr>
                    <tr>
                        <th></th>
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search Payment No"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search Hard Copy No"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="YYYY-MM-DD" aria-label="Search Date"></th>
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search Supplier"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Bill / Job no..." aria-label="Search Bill / Job"></th>
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search Payment"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search..." aria-label="Search Supplier MR No"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="YYYY-MM-DD" aria-label="Search MR Date"></th>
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
$(function () {
    var table = $('#mrTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        pageLength: 15,
        order: [],
        orderCellsTop: true,
        lengthMenu: [[15, 25, 50, 100, 200, 500, 1000], [15, 25, 50, 100, 200, 500, 1000]],
        ajax: {
            url: '{{ route('nas-freights.supplier-payments.index') }}',
            data: function (d) {
                d.payment_for = $('#typeFilter').val();
                d.from_date = $('#fromDate').val();
                d.to_date = $('#toDate').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', orderable: false, searchable: false, width: '40px', className: 'text-center' },
            { data: 'action', orderable: false, searchable: false, className: 'text-center' },
            { data: 'payment_no', name: 'payment_no' },
            { data: 'hard_copy_no', name: 'hard_copy_no', defaultContent: '—' },
            { data: 'payment_date', name: 'payment_date' },
            { data: 'type_badge', name: 'payment_for', orderable: false, searchable: false },
            { data: 'supplier_name', name: 'supplier_name' },
            { data: 'reference', name: 'reference', orderable: false },
            { data: 'amount_paid', name: 'amount_paid', searchable: false, className: 'text-end' },
            { data: 'pay_types', name: 'pay_types', orderable: false },
            { data: 'supplier_mr_no', name: 'supplier_mr_no', defaultContent: '—' },
            { data: 'supplier_mr_date', name: 'supplier_mr_date' }
        ],
        dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'f>><'row'<'col-12'tr>><'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
        // Exports leave out the Action column and the row of search boxes.
        buttons: ['csv', 'excel', 'pdf', 'print'].map(function (type) {
            return $.extend({
                extend: type,
                exportOptions: {
                    columns: function (index) { return index !== 1; },
                    customizeData: function (data) { data.headerStructure.splice(1); }
                }
            }, type === 'pdf' ? { orientation: 'landscape', pageSize: 'A3' } : {});
        }),
        language: {
            emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No supplier payments found.</div>'
        },
        initComplete: function () {
            $('#mrTable thead tr:last-child th').css('top', $('#mrTable thead tr:first-child').outerHeight() + 'px');

            var api = this.api();
            api.columns().every(function (i) {
                var column = this;
                var $input = $('thead tr:eq(1) th:eq(' + i + ') input', api.table().container());
                var timer;

                $input.on('click mousedown keydown', function (e) { e.stopPropagation(); });
                $input.on('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(function () { column.search($input.val()).draw(); }, 400);
                });
            });
        }
    });

    // From and To cannot cross each other.
    $('#fromDate').on('change', function () {
        var from = $(this).val();
        $('#toDate').attr('min', from);
        if (from && $('#toDate').val() && $('#toDate').val() < from) { $('#toDate').val(''); }
    });
    $('#toDate').on('change', function () {
        var to = $(this).val();
        $('#fromDate').attr('max', to);
        if (to && $('#fromDate').val() && $('#fromDate').val() > to) { $('#fromDate').val(''); }
    });

    $('#btnFilter').on('click', function () { table.ajax.reload(); });
    $('#btnReset').on('click', function () {
        $('#typeFilter, #fromDate, #toDate').val('');
        $('#fromDate, #toDate').removeAttr('min max');
        table.ajax.reload();
    });

    $(document).on('click', '.btn-delete', function () {
        var url = $(this).data('url');
        var name = $(this).data('name');

        Swal.fire({ title: 'Delete ' + name + '?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#dc3545' })
            .then(function (result) {
                if (!result.isConfirmed) { return; }
                $.ajax({ url: url, type: 'DELETE', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } })
                    .done(function (r) {
                        Swal.fire({ icon: 'success', title: r.message, timer: 1500, showConfirmButton: false });
                        table.ajax.reload();
                    })
                    .fail(function (x) { Swal.fire({ icon: 'error', title: (x.responseJSON && x.responseJSON.message) || 'Delete failed.' }); });
            });
    });
});
</script>
@endpush
