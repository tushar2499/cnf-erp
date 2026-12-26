@extends('chevron.layouts.app')

@section('title', 'Job Types')

@push('styles')
    <style>
        #jobTypesTable th,
        #jobTypesTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #jobTypesTable thead th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            z-index: 2;
            top: 0;
        }

        #jobTypesTable thead tr:last-child th {
            background: #f8f9fa;
        }

        #jobTypesTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        .job-types-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .job-types-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .job-types-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .job-types-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #jobTypesTable_wrapper>.row:last-child {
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
        <h4><i class="fa fa-tags me-2 text-success"></i> Job Types</h4>
        @if (auth()->user()->hasPermission('cnf.job-type.create'))
            <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#jobTypeModal" id="btnAdd">
                <i class="fa fa-plus me-1"></i> Add Job Type
            </button>
        @endif
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa fa-list me-2"></i> All Job Types</span>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                    aria-expanded="false">
                    <i class="fa fa-download me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button class="dropdown-item"
                            onclick="$('#jobTypesTable').DataTable().button('.buttons-csv').trigger()"><i
                                class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#jobTypesTable').DataTable().button('.buttons-excel').trigger()"><i
                                class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#jobTypesTable').DataTable().button('.buttons-pdf').trigger()"><i
                                class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li><button class="dropdown-item"
                            onclick="$('#jobTypesTable').DataTable().button('.buttons-print').trigger()"><i
                                class="fa fa-print me-2"></i>Print</button></li>
                </ul>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="job-types-table-wrapper">
                <table id="jobTypesTable" class="table table-hover table-striped table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Job Type Name</th>
                            <th>Code</th>
                            <th>Prefix (job / bill)</th>
                            <th>Status</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Modal --}}
    <div class="modal fade" id="jobTypeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-600" id="modalTitle"><i class="fa fa-plus me-2"></i>Add Job Type</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="jobTypeForm">
                    @csrf
                    <input type="hidden" id="jobTypeId">
                    <div class="modal-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-8">
                                <label class="form-label">Job Type Name <span class="text-danger">*</span></label>
                                <input type="text" id="jtName" class="form-control" placeholder="e.g. Sea Import">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Code <span class="text-danger">*</span></label>
                                <input type="text" id="jtCode" class="form-control" placeholder="e.g. SI"
                                    maxlength="20" style="text-transform:uppercase">
                            </div>
                        </div>
                        <div class="table-responsive mb-3">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Branch</th>
                                        <th>Job prefix</th>
                                        <th>Bill prefix</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($branches as $branch)
                                        <tr>
                                            <td>{{ $branch->name }}</td>
                                            <td>
                                                <input type="text" class="form-control form-control-sm js-prefix"
                                                    id="jtJobPrefix{{ $branch->id }}" data-branch="{{ $branch->id }}"
                                                    data-field="job_prefix" inputmode="numeric" maxlength="2"
                                                    placeholder="e.g. 11" aria-label="Job prefix for {{ $branch->name }}">
                                            </td>
                                            <td>
                                                <input type="text" class="form-control form-control-sm js-prefix"
                                                    id="jtBillPrefix{{ $branch->id }}" data-branch="{{ $branch->id }}"
                                                    data-field="bill_prefix" inputmode="numeric" maxlength="2"
                                                    placeholder="e.g. 11" aria-label="Bill prefix for {{ $branch->name }}">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="jtActive" checked>
                            <label class="form-check-label" for="jtActive">Active</label>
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
@endsection

@push('scripts')
    <script>
        var table;

        $(function() {
            table = $('#jobTypesTable').DataTable({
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
                ajax: '{{ route('chevron.settings.job-types.index') }}',
                columns: [{
                        data: 'DT_RowIndex',
                        name: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '50px',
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
                        data: 'name',
                        name: 'name'
                    },
                    {
                        data: 'code',
                        name: 'code'
                    },
                    {
                        data: 'prefixes',
                        name: 'prefixes',
                        orderable: false,
                        searchable: false
                    },
                    {
                        data: 'status_badge',
                        name: 'is_active',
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
                initComplete: function() {
                    const firstRowH = $('#jobTypesTable thead tr:first-child').outerHeight();
                    $('#jobTypesTable thead tr:last-child th').css('top', firstRowH + 'px');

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
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No job types yet.</div>'
                },
            });

            $('#btnAdd').on('click', function() {
                $('#modalTitle').html('<i class="fa fa-plus me-2"></i>Add Job Type');
                $('#jobTypeId').val('');
                $('#jtName').val('').removeClass('is-invalid');
                $('#jtCode').val('').removeClass('is-invalid');
                $('#jtActive').prop('checked', true);
                $('.js-prefix').val('').removeClass('is-invalid');
                $('.invalid-feedback').remove();
            });

            $(document).on('click', '.btn-edit', function() {
                const d = $(this).data();
                $('#modalTitle').html('<i class="fa fa-edit me-2"></i>Edit Job Type');
                $('#jobTypeId').val(d.id);
                $('#jtName').val(d.name).removeClass('is-invalid');
                $('#jtCode').val(d.code).removeClass('is-invalid');
                $('#jtActive').prop('checked', d.is_active == 1);
                $('.invalid-feedback').remove();
                $('.js-prefix').removeClass('is-invalid').val(function() {
                    const rule = (d.series || {})[$(this).data('branch')];
                    return rule ? rule[$(this).data('field')] : '';
                });
                $('#jobTypeModal').modal('show');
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

            function prefixError($input, message) {
                const id = $input.attr('id') + 'Error';
                $('#' + id).remove();
                $input.toggleClass('is-invalid', !!message).removeAttr('aria-describedby');

                if (message) {
                    $input.attr('aria-describedby', id)
                        .after($('<div class="invalid-feedback"></div>').attr('id', id).text(message));
                }
            }

            // Blank, or exactly 2 digits.
            function checkPrefix($input) {
                const valid = /^(\d{2})?$/.test($input.val());
                prefixError($input, valid ? '' : 'Enter 2 digits, or leave blank.');
                return valid;
            }

            $('.js-prefix')
                .on('input', function() {
                    this.value = this.value.replace(/\D/g, '');
                })
                .on('blur', function() {
                    checkPrefix($(this));
                });

            $('#jobTypeForm').on('submit', function(e) {
                e.preventDefault();
                const id = $('#jobTypeId').val();
                const url = id ?
                    '{{ url('chevron/settings/job-types') }}/' + id :
                    '{{ route('chevron.settings.job-types.store') }}';

                $('.is-invalid').removeClass('is-invalid');
                $('.invalid-feedback').remove();

                if (!$('#jtName').val().trim()) {
                    $('#jtName').addClass('is-invalid').after(
                        '<div class="invalid-feedback">Name is required.</div>');
                    return;
                }
                if (!$('#jtCode').val().trim()) {
                    $('#jtCode').addClass('is-invalid').after(
                        '<div class="invalid-feedback">Code is required.</div>');
                    return;
                }

                const $wrong = $('.js-prefix').filter(function() {
                    return !checkPrefix($(this));
                });
                if ($wrong.length) {
                    $wrong.first().trigger('focus');
                    return;
                }

                const data = {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    name: $('#jtName').val(),
                    code: $('#jtCode').val(),
                    is_active: $('#jtActive').is(':checked') ? 1 : 0,
                };
                $('.js-prefix').each(function() {
                    data['series[' + $(this).data('branch') + '][' + $(this).data('field') + ']'] = this.value;
                });

                $('#btnSave').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                $.ajax({
                        url: url,
                        method: id ? 'PUT' : 'POST',
                        data: data,
                    })
                    .done(function(r) {
                        $('#jobTypeModal').modal('hide');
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
                                $('#jtName').addClass('is-invalid').after(
                                    '<div class="invalid-feedback">' + errors.name[0] + '</div>');
                            }
                            if (errors.code) {
                                $('#jtCode').addClass('is-invalid').after(
                                    '<div class="invalid-feedback">' + errors.code[0] + '</div>');
                            }
                            $('.js-prefix').each(function() {
                                const key = 'series.' + $(this).data('branch') + '.' + $(this).data('field');
                                if (errors[key]) {
                                    prefixError($(this), errors[key][0]);
                                }
                            });
                            $('#jobTypeForm .is-invalid').first().trigger('focus');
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
            $('#jtCode').on('input', function() {
                this.value = this.value.toUpperCase();
            });
        });
    </script>
@endpush
