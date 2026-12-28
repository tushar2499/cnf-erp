{{-- Container types (load type Container) and package types (load type LCL), one list. --}}
@extends('chevron.layouts.app')

@section('title', 'Cargo Types')

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-boxes me-2 text-success" aria-hidden="true"></i> Cargo Types</h4>
        @if (auth()->user()->hasPermission('cnf.cargo-type.create'))
            <button type="button" class="btn btn-sm btn-success" id="btnAdd">
                <i class="fa fa-plus me-1" aria-hidden="true"></i> Add Cargo Type
            </button>
        @endif
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table id="typesTable" class="table table-sm table-hover table-striped table-bordered w-100 mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Load Type</th>
                            <th>Name</th>
                            <th>Description</th>
                            <th>Sort Order</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="typeModal" tabindex="-1" aria-labelledby="typeModalTitle">
        <div class="modal-dialog">
            <form class="modal-content" id="typeForm" novalidate>
                <div class="modal-header">
                    <h6 class="modal-title" id="typeModalTitle">Cargo Type</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="typeId">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="typeLoadType">Load Type <span class="text-danger">*</span></label>
                            <select id="typeLoadType" name="load_type" class="form-select" required>
                                <option value="" disabled selected hidden>Select load type</option>
                                <option value="container">Container</option>
                                <option value="lcl">LCL</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="typeName">Name <span class="text-danger">*</span></label>
                            <input type="text" id="typeName" name="name" class="form-control" required maxlength="100"
                                placeholder="e.g. 40HC or Carton">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="typeSortOrder">Sort Order</label>
                            <input type="number" id="typeSortOrder" name="sort_order" class="form-control" min="0"
                                max="65535" placeholder="e.g. 1">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="typeDescription">Description</label>
                            <input type="text" id="typeDescription" name="description" class="form-control"
                                maxlength="255" placeholder="e.g. 40ft high cube">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="typeActive" checked>
                                <label class="form-check-label" for="typeActive">Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm" id="btnSave">
                        <i class="fa fa-save me-1" aria-hidden="true"></i> Save
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            var listUrl = '{{ route('chevron.settings.cargo-types.index') }}';
            var token = $('meta[name="csrf-token"]').attr('content');
            var $form = $('#typeForm');

            var table = $('#typesTable').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                pageLength: 25,
                order: [],
                ajax: listUrl,
                columns: [
                    { data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
                    { data: 'action', orderable: false, searchable: false, className: 'text-center text-nowrap' },
                    { data: 'load_type_label', name: 'load_type' },
                    { data: 'name', name: 'name' },
                    { data: 'description', name: 'description', defaultContent: '' },
                    { data: 'sort_order', name: 'sort_order', searchable: false },
                    { data: 'status_badge', name: 'is_active', searchable: false },
                ],
            });

            function openForm(type) {
                $form[0].reset();
                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.invalid-feedback').remove();
                $('#typeId').val(type.id || '');
                $('#typeLoadType').val(type.load_type || '');
                $('#typeName').val(type.name || '');
                $('#typeDescription').val(type.description || '');
                $('#typeSortOrder').val(type.sort_order);
                $('#typeActive').prop('checked', type.is_active === undefined || type.is_active == 1);
                $('#typeModalTitle').text((type.id ? 'Edit' : 'Add') + ' Cargo Type');
                bootstrap.Modal.getOrCreateInstance('#typeModal').show();
            }

            $('#typeModal').on('shown.bs.modal', function() {
                $('#typeLoadType').trigger('focus');
            });

            $('#btnAdd').on('click', function() {
                openForm({});
            });

            $('#typesTable').on('click', '.btn-edit', function() {
                openForm($(this).data());
            });

            $('#typesTable').on('click', '.btn-delete', function() {
                var type = $(this).data();

                Swal.fire({
                    title: 'Delete "' + type.name + '"?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Yes, delete',
                }).then(function(result) {
                    if (!result.isConfirmed) {
                        return;
                    }

                    $.ajax({ url: listUrl + '/' + type.id, method: 'DELETE', data: { _token: token } })
                        .done(function(response) {
                            Swal.fire({ icon: 'success', title: response.message, timer: 1500, showConfirmButton: false });
                            table.ajax.reload();
                        })
                        .fail(function(xhr) {
                            Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Delete failed.' });
                        });
                });
            });

            $form.on('submit', function(event) {
                event.preventDefault();
                var id = $('#typeId').val();

                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.invalid-feedback').remove();
                $('#btnSave').prop('disabled', true);

                $.ajax({
                        url: id ? listUrl + '/' + id : listUrl,
                        method: id ? 'PUT' : 'POST',
                        data: $form.serialize() + '&_token=' + token + '&is_active=' + ($('#typeActive').is(':checked') ? 1 : 0),
                    })
                    .done(function(response) {
                        bootstrap.Modal.getOrCreateInstance('#typeModal').hide();
                        Swal.fire({ icon: 'success', title: response.message, timer: 1500, showConfirmButton: false });
                        table.ajax.reload();
                    })
                    .fail(function(xhr) {
                        if (xhr.status !== 422) {
                            Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Something went wrong.' });
                            return;
                        }

                        $.each(xhr.responseJSON.errors, function(field, messages) {
                            $form.find('[name="' + field + '"]').addClass('is-invalid')
                                .after($('<div class="invalid-feedback"></div>').text(messages[0]));
                        });
                        $form.find('.is-invalid').first().trigger('focus');
                    })
                    .always(function() {
                        $('#btnSave').prop('disabled', false);
                    });
            });
        });
    </script>
@endpush
