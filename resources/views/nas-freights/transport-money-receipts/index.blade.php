@extends('nas-freights.layouts.app')

@section('title', 'Transport Money Receipts')

@section('content')
<div class="page-header">
    <h4><i class="fa fa-money-bill-wave me-2 text-primary"></i>Transport Money Receipts</h4>
    @if(auth()->user()->hasPermission('freight.money-receipt.create'))
        <a href="{{ route('nas-freights.transport-money-receipts.create') }}" class="btn btn-sm btn-primary">
            <i class="fa fa-plus me-1"></i> New Receipt
        </a>
    @endif
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="filterType">Receipt Type</label>
                <select id="filterType" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <option value="Advance">Advance</option>
                    <option value="Bill">Bill</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="fromDate">From Date</label>
                <input type="date" id="fromDate" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="toDate">To Date</label>
                <input type="date" id="toDate" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="btnReset">Reset</button>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm w-100" id="receiptsTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Action</th>
                        <th>Receipt No</th>
                        <th>Hard Copy No</th>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Customer</th>
                        <th>Bill / Job</th>
                        <th class="text-end">Amount</th>
                        <th>Payment</th>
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
    var table = $('#receiptsTable').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        order: [],
        ajax: {
            url: '{{ route('nas-freights.transport-money-receipts.index') }}',
            data: function (d) {
                d.receipt_type = $('#filterType').val();
                d.from_date = $('#fromDate').val();
                d.to_date = $('#toDate').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'action', orderable: false, searchable: false, className: 'text-nowrap' },
            { data: 'receipt_no', name: 'receipt_no' },
            { data: 'hard_copy_no', name: 'hard_copy_no', defaultContent: '—' },
            { data: 'receipt_date', name: 'receipt_date', searchable: false },
            { data: 'receipt_type', name: 'receipt_type' },
            { data: 'party_name', name: 'party_name' },
            { data: 'reference', name: 'reference', orderable: false },
            { data: 'total_amount', name: 'total_amount', searchable: false, className: 'text-end' },
            { data: 'pay_types', orderable: false, searchable: false }
        ],
        language: { emptyTable: 'No money receipts yet.' }
    });

    $('#filterType, #fromDate, #toDate').on('change', function () { table.ajax.reload(); });
    $('#btnReset').on('click', function () {
        $('#filterType, #fromDate, #toDate').val('');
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
