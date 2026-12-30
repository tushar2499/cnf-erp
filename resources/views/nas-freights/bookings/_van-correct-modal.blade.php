{{-- Correct one billed cover van. Opened by the Correct button of the Cover Van table on the booking view page. --}}
<div class="modal fade" id="vanCorrectModal" tabindex="-1" aria-labelledby="vanCorrectTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="vanCorrectForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="vanCorrectTitle">Correct cover van <span id="vanCorrectVan"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">On bill <strong id="vanCorrectBills"></strong></p>
                <div class="alert alert-warning py-2" id="vanCorrectLockNote" hidden></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="vanCorrectCustomerRate">Customer Rate <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="vanCorrectCustomerRate" min="0" step="0.01" placeholder="e.g. 5000" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="vanCorrectSupplierRate">Supplier Rate <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="vanCorrectSupplierRate" min="0" step="0.01" placeholder="e.g. 4000" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="vanCorrectDays">Demrr. Days <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="vanCorrectDays" min="0" step="1" placeholder="e.g. 2" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="vanCorrectCusDemurrage">Cus. Demurrage Charge <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="vanCorrectCusDemurrage" min="0" step="0.01" placeholder="e.g. 1000" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="vanCorrectSupDemurrage">Sup. Demurrage Charge <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="vanCorrectSupDemurrage" min="0" step="0.01" placeholder="e.g. 800" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="vanCorrectChallan">Challan No</label>
                        <input type="text" class="form-control" id="vanCorrectChallan" maxlength="255" placeholder="e.g. 0012345">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="vanCorrectReason">Reason <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="vanCorrectReason" rows="2" maxlength="500" required
                            placeholder="e.g. Rate agreed again after delivery"></textarea>
                    </div>
                </div>
                <div class="text-danger small mt-2" id="vanCorrectError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="vanCorrectSubmit">Save correction</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        $(function() {
            const modal = new bootstrap.Modal('#vanCorrectModal');
            let url = '';

            $('.btn-van-correct').on('click', function() {
                const van = $(this);
                const lock = van.attr('data-supplier-lock');
                url = van.data('url');

                $('#vanCorrectForm')[0].reset();
                $('#vanCorrectVan').text(van.data('van'));
                $('#vanCorrectBills').text(van.data('bills'));
                $('#vanCorrectCustomerRate').val(van.data('customer-rate'));
                $('#vanCorrectSupplierRate').val(van.data('supplier-rate'));
                $('#vanCorrectDays').val(van.data('days'));
                $('#vanCorrectCusDemurrage').val(van.data('cus-demurrage'));
                $('#vanCorrectSupDemurrage').val(van.data('sup-demurrage'));
                $('#vanCorrectChallan').val(van.attr('data-challan'));

                // A confirmed supplier bill cannot be edited, so what it takes from the van stays.
                $('#vanCorrectSupplierRate, #vanCorrectSupDemurrage').prop('readonly', !!lock);
                $('#vanCorrectDays').prop('readonly', !!lock && Number(van.data('sup-demurrage')) > 0);
                $('#vanCorrectLockNote').prop('hidden', !lock)
                    .text(lock ? 'On ' + lock + ', which is confirmed: the supplier rate and demurrage cannot change.' : '');

                $('#vanCorrectError').text('');
                $('#vanCorrectSubmit').prop('disabled', false).text('Save correction');
                modal.show();
            });

            $('#vanCorrectModal').on('shown.bs.modal', () => $('#vanCorrectCustomerRate').trigger('focus'));

            $('#vanCorrectForm').on('submit', function(e) {
                e.preventDefault();

                if (!$('#vanCorrectReason').val().trim()) {
                    $('#vanCorrectError').text('Write the reason.');
                    $('#vanCorrectReason').trigger('focus');
                    return;
                }

                const $btn = $('#vanCorrectSubmit').prop('disabled', true)
                    .html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                $.ajax({
                    url: url,
                    method: 'PATCH',
                    headers: { Accept: 'application/json' },
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        customer_rate: $('#vanCorrectCustomerRate').val(),
                        supplier_rate: $('#vanCorrectSupplierRate').val(),
                        demurrage_days: $('#vanCorrectDays').val(),
                        cus_demurrage_charge: $('#vanCorrectCusDemurrage').val(),
                        sup_demurrage_charge: $('#vanCorrectSupDemurrage').val(),
                        challan_no: $('#vanCorrectChallan').val(),
                        reason: $('#vanCorrectReason').val().trim()
                    }
                }).done(function(r) {
                    modal.hide();
                    // Stays open: it names the bills that now have to be updated.
                    Swal.fire({ icon: 'success', title: 'Corrected', text: r.message }).then(() => window.location.reload());
                }).fail(function(xhr) {
                    $btn.prop('disabled', false).text('Save correction');
                    $('#vanCorrectError').text(xhr.responseJSON?.message || 'Something went wrong. Try again.');
                });
            });
        });
    </script>
@endpush
