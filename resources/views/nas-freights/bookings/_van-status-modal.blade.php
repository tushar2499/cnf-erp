{{-- Reject, refund and restore one cover van. Opened by the buttons of the Cover Van table on the booking view page. --}}
<div class="modal fade" id="vanStatusModal" tabindex="-1" aria-labelledby="vanStatusTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="vanStatusForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="vanStatusTitle">Reject cover van</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-2">
                    <dt class="col-4">Cover Van No</dt>
                    <dd class="col-8" id="vanStatusVan"></dd>
                    <dt class="col-4">Supplier</dt>
                    <dd class="col-8" id="vanStatusSupplier"></dd>
                    <dt class="col-4">Amount</dt>
                    <dd class="col-8" id="vanStatusAmount"></dd>
                </dl>
                <label class="form-label" for="vanStatusReason">Reason <span class="text-danger">*</span></label>
                <textarea class="form-control" id="vanStatusReason" rows="3" maxlength="500" required
                    aria-describedby="vanStatusError" placeholder="e.g. Van broke down before loading"></textarea>
                <div class="invalid-feedback" id="vanStatusError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger" id="vanStatusSubmit">Reject</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        $(function() {
            const modal = new bootstrap.Modal('#vanStatusModal');
            let url = '';
            let status = '';

            function send(data) {
                return $.ajax({
                    url: url,
                    method: 'PATCH',
                    headers: { Accept: 'application/json' },
                    data: Object.assign({ _token: $('meta[name="csrf-token"]').attr('content') }, data)
                });
            }

            function done(r) {
                Swal.fire({ icon: 'success', title: r.message, timer: 1500, showConfirmButton: false })
                    .then(() => window.location.reload());
            }

            function errorText(xhr) {
                return xhr.responseJSON?.message || 'Something went wrong. Try again.';
            }

            function showError(text) {
                $('#vanStatusReason').addClass('is-invalid').attr('aria-invalid', 'true').trigger('focus');
                $('#vanStatusError').text(text);
            }

            $('.btn-van-block').on('click', function() {
                const label = $(this).data('status') === 'Refunded' ? 'Refund' : 'Reject';
                url = $(this).data('url');
                status = $(this).data('status');
                $('#vanStatusTitle').text(label + ' cover van');
                $('#vanStatusSubmit').text(label).prop('disabled', false);
                $('#vanStatusVan').text($(this).data('van'));
                $('#vanStatusSupplier').text($(this).data('supplier'));
                $('#vanStatusAmount').text($(this).data('amount'));
                $('#vanStatusReason').val('').removeClass('is-invalid').removeAttr('aria-invalid');
                modal.show();
            });

            $('#vanStatusModal').on('shown.bs.modal', () => $('#vanStatusReason').trigger('focus'));

            $('#vanStatusForm').on('submit', function(e) {
                e.preventDefault();
                const reason = $('#vanStatusReason').val().trim();
                if (!reason) {
                    showError('Write the reason.');
                    return;
                }
                const $btn = $('#vanStatusSubmit');
                const label = $btn.text();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');
                send({ status: status, reason: reason })
                    .done(function(r) {
                        modal.hide();
                        done(r);
                    })
                    .fail(function(xhr) {
                        $btn.prop('disabled', false).text(label);
                        showError(errorText(xhr));
                    });
            });

            $('.btn-van-restore').on('click', function() {
                url = $(this).data('url');
                Swal.fire({
                    title: 'Restore cover van ' + $(this).data('van') + '?',
                    text: 'It becomes Active and can be billed again.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#198754',
                    confirmButtonText: 'Yes, restore',
                    showLoaderOnConfirm: true,
                    allowOutsideClick: () => !Swal.isLoading(),
                    preConfirm: () => new Promise(resolve => send({ status: 'Active' })
                        .done(resolve)
                        .fail(xhr => {
                            Swal.showValidationMessage($('<i>').text(errorText(xhr)).html());
                            resolve(false);
                        }))
                }).then(res => {
                    if (res.isConfirmed) {
                        done(res.value);
                    }
                });
            });
        });
    </script>
@endpush
