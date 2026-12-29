{{-- Quick add from the job form (plan 112). Its own form, so Enter saves the supplier, not the job. --}}
<div class="modal fade" id="quickSupplierModal" tabindex="-1" aria-labelledby="quickSupplierTitle"
    data-bs-backdrop="static">
    <div class="modal-dialog modal-sm">
        <form class="modal-content" id="quickSupplierForm" novalidate>
            <div class="modal-header py-2" style="background:#1e293b;">
                <h6 class="modal-title text-white mb-0" id="quickSupplierTitle">
                    <i class="fa fa-truck-loading me-1" aria-hidden="true"></i> New Supplier
                </h6>
                <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div class="mb-2">
                    <label class="form-label" for="qs_name">Name <span class="req">*</span></label>
                    <input type="text" id="qs_name" name="name" class="form-control form-control-sm" maxlength="255"
                        placeholder="e.g. Shanghai Textile Co. Ltd." aria-describedby="qs_name_err" required>
                    <div class="invalid-feedback" id="qs_name_err"></div>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="qs_address">Address</label>
                    <textarea id="qs_address" name="address" class="form-control form-control-sm" rows="3" maxlength="500"
                        placeholder="e.g. 88 Pudong Road, Shanghai, China" aria-describedby="qs_address_err"></textarea>
                    <div class="invalid-feedback" id="qs_address_err"></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-success" id="btnSaveQuickSupplier">
                    <i class="fa fa-save me-1" aria-hidden="true"></i> Save &amp; Select
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        $(function() {
            var $modal = $('#quickSupplierModal');
            var $form = $('#quickSupplierForm');
            var $save = $('#btnSaveQuickSupplier');
            var saveLabel = $save.html();

            function clearErrors() {
                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.invalid-feedback').text('');
            }

            $('#btnQuickSupplier').on('click', function() {
                $form[0].reset();
                clearErrors();
                bootstrap.Modal.getOrCreateInstance($modal[0]).show();
            });

            $modal.on('shown.bs.modal', function() {
                $('#qs_name').trigger('focus');
            });

            $form.on('submit', function(event) {
                event.preventDefault();
                clearErrors();
                $save.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                $.ajax({
                        url: '{{ route('chevron.settings.suppliers.store') }}',
                        method: 'POST',
                        data: $form.serialize() + '&_token=' + $('meta[name="csrf-token"]').attr('content'),
                    })
                    .done(function(supplier) {
                        $('#supplierSelect').append(new Option(supplier.name, supplier.id, true, true)).trigger('change');
                        $('#supplierAddress').val(supplier.address);
                        bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
                        Swal.fire({ icon: 'success', title: supplier.message, timer: 1800, showConfirmButton: false });
                    })
                    .fail(function(xhr) {
                        if (xhr.status !== 422) {
                            Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Save failed.' });
                            return;
                        }

                        $.each(xhr.responseJSON.errors, function(field, messages) {
                            $('#qs_' + field).addClass('is-invalid');
                            $('#qs_' + field + '_err').text(messages[0]);
                        });
                        $form.find('.is-invalid').first().trigger('focus');
                    })
                    .always(function() {
                        $save.prop('disabled', false).html(saveLabel);
                    });
            });
        });
    </script>
@endpush
