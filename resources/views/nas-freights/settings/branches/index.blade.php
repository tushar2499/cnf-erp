@extends('nas-freights.layouts.app')
@section('title', 'Branches')

@push('styles')
    <style>
        #branchesTable th,
        #branchesTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #branchesTable thead tr:first-child th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            top: 0;
            z-index: 2;
        }

        #branchesTable thead tr:last-child th {
            background: #f8f9fa;
            font-weight: normal;
            position: sticky;
            z-index: 2;
        }

        #branchesTable thead tr:last-child th input.form-control {
            min-width: 120px;
            width: 100%;
            box-sizing: border-box;
            font-size: .78rem;
            padding: .3rem .5rem;
        }

        .branches-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .branches-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .branches-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .branches-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #branchesTable_wrapper>.row:last-child {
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
    <h4><i class="fa fa-code-branch me-2 text-warning"></i> Branches</h4>
    <button class="btn btn-sm btn-warning text-dark" data-bs-toggle="modal" data-bs-target="#branchModal" id="btnAdd">
        <i class="fa fa-plus me-1"></i> Add Branch
    </button>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fa fa-list me-2"></i> All Branches</span>
        <div class="dropdown">
            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
                data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa fa-download me-1"></i> Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><button class="dropdown-item"
                        onclick="$('#branchesTable').DataTable().button('.buttons-csv').trigger()"><i
                            class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                <li><button class="dropdown-item"
                        onclick="$('#branchesTable').DataTable().button('.buttons-excel').trigger()"><i
                            class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                <li><button class="dropdown-item"
                        onclick="$('#branchesTable').DataTable().button('.buttons-pdf').trigger()"><i
                            class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                <li>
                    <hr class="dropdown-divider">
                </li>
                <li><button class="dropdown-item"
                        onclick="$('#branchesTable').DataTable().button('.buttons-print').trigger()"><i
                            class="fa fa-print me-2"></i>Print</button></li>
            </ul>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="branches-table-wrapper">
            <table id="branchesTable" class="table table-hover table-striped table-bordered mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Action</th>
                        <th>Name</th>
                        <th>Code</th>
                        <th>Address</th>
                        <th>Phone</th>
                        <th>Status</th>
                    </tr>
                    <tr>
                        <th></th>
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Name"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Code"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Address"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Phone"></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="branchModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-600" id="modalTitle"><i class="fa fa-plus me-2"></i>Add Branch</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="branchForm">
                @csrf
                <input type="hidden" id="branchId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Branch Name <span class="text-danger">*</span></label>
                            <input type="text" id="branchName" class="form-control" placeholder="e.g. Chittagong Branch">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Code</label>
                            <input type="text" id="branchCode" class="form-control" placeholder="e.g. CGP" maxlength="20" style="text-transform:uppercase">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <input type="text" id="branchAddress" class="form-control" placeholder="Branch address">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Phone</label>
                            <input type="text" id="branchPhone" class="form-control" placeholder="Phone number">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="branchSeaLicense">Sea License No</label>
                            <input type="text" id="branchSeaLicense" class="form-control" placeholder="e.g. 0683/2026" maxlength="50">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="branchAirLicense">Air License No</label>
                            <input type="text" id="branchAirLicense" class="form-control" placeholder="e.g. 0683/2026" maxlength="50">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="branchRoadLicense">Road License No</label>
                            <input type="text" id="branchRoadLicense" class="form-control" placeholder="e.g. 0683/2026" maxlength="50">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="branchActive" checked>
                                <label class="form-check-label" for="branchActive">Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning btn-sm text-dark" id="btnSave"><i class="fa fa-save me-1"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
var table;
$(function () {
    table = $('#branchesTable').DataTable({
        processing: true, serverSide: true,
        autoWidth: false,
        orderCellsTop: true,
        pageLength: 15,
        order: [],
        lengthMenu: [
            [10, 15, 25, 50, 100, 200],
            [10, 15, 25, 50, 100, 200]
        ],
        ajax: '{{ route('nas-freights.settings.branches.index') }}',
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, width: '40px', className: 'text-center' },
            { data: 'action', name: 'action', orderable: false, searchable: false, width: '80px', className: 'text-center' },
            { data: 'name', name: 'name' },
            { data: 'code', name: 'code' },
            { data: 'address', name: 'address' },
            { data: 'phone', name: 'phone' },
            { data: 'status_badge', name: 'status_badge', orderable: false, searchable: false, className: 'text-center' },
        ],
        dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'>>" +
            "<'row'<'col-12'tr>>" +
            "<'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
        buttons: [
            { extend: 'csv' },
            { extend: 'excel' },
            { extend: 'pdf' },
            { extend: 'print' }
        ],
        language: { emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No branches yet.</div>' },
        initComplete: function () {
            const firstRowH = $('#branchesTable thead tr:first-child').outerHeight();
            $('#branchesTable thead tr:last-child th').css('top', firstRowH + 'px');

            var self = this.api();
            self.columns().every(function (i) {
                var col = this;
                var $in = $('thead tr:eq(1) th:eq(' + i + ') input', self.table().container());
                if ($in.length) {
                    $in.on('click mousedown keydown', function (e) {
                        e.stopPropagation();
                    });
                    var timer;
                    $in.on('input', function () {
                        clearTimeout(timer);
                        timer = setTimeout(function () {
                            col.search($in.val()).draw();
                        }, 400);
                    });
                }
            });
        },
    });

    $('#btnAdd').on('click', function () {
        $('#modalTitle').html('<i class="fa fa-plus me-2"></i>Add Branch');
        $('#branchId, #branchName, #branchCode, #branchAddress, #branchPhone').val('');
        $('#branchSeaLicense, #branchAirLicense, #branchRoadLicense').val('');
        $('#branchActive').prop('checked', true);
    });

    $(document).on('click', '.btn-edit', function () {
        const d = $(this).data();
        $('#modalTitle').html('<i class="fa fa-edit me-2"></i>Edit Branch');
        $('#branchId').val(d.id); $('#branchName').val(d.name); $('#branchCode').val(d.code);
        $('#branchAddress').val(d.address); $('#branchPhone').val(d.phone);
        // attr(), not data(): data() would turn a license number such as 0683 into 683
        $('#branchSeaLicense').val($(this).attr('data-sea_license_no'));
        $('#branchAirLicense').val($(this).attr('data-air_license_no'));
        $('#branchRoadLicense').val($(this).attr('data-road_license_no'));
        $('#branchActive').prop('checked', d.is_active == 1);
        $('#branchModal').modal('show');
    });

    $(document).on('click', '.btn-delete', function () {
        const url = $(this).data('url'), name = $(this).data('name');
        Swal.fire({ title: 'Delete "' + name + '"?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Delete' })
        .then(res => {
            if (res.isConfirmed) {
                $.ajax({ url, method: 'DELETE', data: { _token: $('meta[name="csrf-token"]').attr('content') } })
                .done(r => { Swal.fire({ icon: 'success', title: r.message, timer: 1500, showConfirmButton: false }); table.ajax.reload(); })
                .fail(() => Swal.fire({ icon: 'error', title: 'Delete failed.' }));
            }
        });
    });

    $('#branchForm').on('submit', function (e) {
        e.preventDefault();
        if (!$('#branchName').val().trim()) { $('#branchName').addClass('is-invalid'); return; }
        var id = $('#branchId').val();
        var url = id ? '{{ url('nas-freights/settings/branches') }}/' + id : '{{ route('nas-freights.settings.branches.store') }}';
        $('#btnSave').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>');
        $.ajax({ url, method: id ? 'PUT' : 'POST', data: {
            _token: $('meta[name="csrf-token"]').attr('content'),
            name: $('#branchName').val(), code: $('#branchCode').val(),
            address: $('#branchAddress').val(), phone: $('#branchPhone').val(),
            sea_license_no: $('#branchSeaLicense').val(),
            air_license_no: $('#branchAirLicense').val(),
            road_license_no: $('#branchRoadLicense').val(),
            is_active: $('#branchActive').is(':checked') ? 1 : 0,
        }})
        .done(r => { $('#branchModal').modal('hide'); Swal.fire({ icon: 'success', title: r.message, timer: 1500, showConfirmButton: false }); table.ajax.reload(); })
        .fail(xhr => Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Error.' }))
        .always(() => $('#btnSave').prop('disabled', false).html('<i class="fa fa-save me-1"></i> Save'));
    });

    $('#branchCode').on('input', function () { this.value = this.value.toUpperCase(); });
});
</script>
@endpush
