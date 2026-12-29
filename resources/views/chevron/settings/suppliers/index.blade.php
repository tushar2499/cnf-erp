{{-- Suppliers picked on the C&F job form (plan 112). --}}
@extends('chevron.layouts.app')

@section('title', 'Suppliers')

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-truck-loading me-2 text-success" aria-hidden="true"></i> Suppliers</h4>
        @if (auth()->user()->hasPermission('cnf.supplier.create'))
            <button type="button" class="btn btn-sm btn-success" id="btnAdd">
                <i class="fa fa-plus me-1" aria-hidden="true"></i> Add Supplier
            </button>
        @endif
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table id="suppliersTable" class="table table-sm table-hover table-striped table-bordered w-100 mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Name</th>
                            <th>Address</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="supplierModal" tabindex="-1" aria-labelledby="supplierModalTitle">
        <div class="modal-dialog">
            <form class="modal-content" id="supplierForm" novalidate>
                <div class="modal-header">
                    <h6 class="modal-title" id="supplierModalTitle">Supplier</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="supplierId">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="supplierName">Name <span class="text-danger">*</span></label>
                            <input type="text" id="supplierName" name="name" class="form-control" required
                                maxlength="255" placeholder="e.g. Shanghai Textile Co. Ltd.">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="supplierAddress">Address</label>
                            <textarea id="supplierAddress" name="address" class="form-control" rows="3" maxlength="500"
                                placeholder="e.g. 88 Pudong Road, Shanghai, China"></textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="supplierActive" checked>
                                <label class="form-check-label" for="supplierActive">Active</label>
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
            var listUrl = '{{ route('chevron.settings.suppliers.index') }}';
            var token = $('meta[name="csrf-token"]').attr('content');
            var $form = $('#supplierForm');

            var table = $('#suppliersTable').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                pageLength: 25,
                order: [
                    [2, 'asc']
                ],
                ajax: listUrl,
                columns: [
                    { data: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
                    { data: 'action', orderable: false, searchable: false, className: 'text-center text-nowrap' },
                    { data: 'name', name: 'name' },
                    { data: 'address', name: 'address', defaultContent: '' },
                    { data: 'status_badge', name: 'is_active', searchable: false },
                ],
            });

            function openForm(supplier) {
                $form[0].reset();
                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.invalid-feedback').remove();
                $('#supplierId').val(supplier.id || '');
                $('#supplierName').val(supplier.name || '');
                $('#supplierAddress').val(supplier.address || '');
                $('#supplierActive').prop('checked', supplier.is_active === undefined || supplier.is_active == 1);
                $('#supplierModalTitle').text((supplier.id ? 'Edit' : 'Add') + ' Supplier');
                bootstrap.Modal.getOrCreateInstance('#supplierModal').show();
            }

            $('#supplierModal').on('shown.bs.modal', function() {
                $('#supplierName').trigger('focus');
            });

            $('#btnAdd').on('click', function() {
                openForm({});
            });

            $('#suppliersTable').on('click', '.btn-edit', function() {
                openForm($(this).data());
            });

            $('#suppliersTable').on('click', '.btn-delete', function() {
                var supplier = $(this).data();

                Swal.fire({
                    title: 'Delete "' + supplier.name + '"?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Yes, delete',
                }).then(function(result) {
                    if (!result.isConfirmed) {
                        return;
                    }

                    $.ajax({ url: listUrl + '/' + supplier.id, method: 'DELETE', data: { _token: token } })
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
                var id = $('#supplierId').val();

                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.invalid-feedback').remove();
                $('#btnSave').prop('disabled', true);

                $.ajax({
                        url: id ? listUrl + '/' + id : listUrl,
                        method: id ? 'PUT' : 'POST',
                        data: $form.serialize() + '&_token=' + token + '&is_active=' + ($('#supplierActive').is(':checked') ? 1 : 0),
                    })
                    .done(function(response) {
                        bootstrap.Modal.getOrCreateInstance('#supplierModal').hide();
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
