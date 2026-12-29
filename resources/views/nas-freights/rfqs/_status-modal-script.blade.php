{{-- Behaviour of the status popup. The list page reloads its own table on "rfq:status-saved". --}}
<script>
    $(function() {
        var modal = new bootstrap.Modal('#statusModal');
        var $form = $('#statusForm');
        var $save = $('#statusSave');
        var $reason = $('#statusLostReason');
        var loading = null;
        var updateUrl = '';
        var current = null;
        var jobUrl = '';

        function chosen() {
            return $form.find('input[name="status"]:checked').val();
        }

        // Lose asks for its reason; saving is offered only for a status the RFQ does not have.
        function refresh() {
            $('#statusLostWrap').toggleClass('d-none', chosen() !== 'Lose');
            $save.prop('disabled', current === null || !chosen() || chosen() === current);
        }

        function busy(isBusy) {
            $save.prop('disabled', isBusy).find('.spinner-border').toggleClass('d-none', !isBusy);
        }

        $(document).on('click', '.btn-status', function() {
            var $button = $(this);

            if (loading) {
                loading.abort();
            }

            $form[0].reset();
            $reason.removeClass('is-invalid');
            $('#statusError').addClass('d-none');
            $('#statusCurrent').attr('class', 'status-pill ms-auto me-3').text('');
            $('#statusRfqNo').text($button.data('name'));
            $('#statusInfo').html('<div class="text-center py-4"><span class="spinner-border text-secondary" role="status"><span class="visually-hidden">Loading</span></span></div>');
            updateUrl = $button.data('update-url');
            current = null;
            busy(false);
            refresh();
            modal.show();

            loading = $.get($button.data('url'))
                .done(function(html) {
                    $('#statusInfo').html(html);

                    var $info = $('#statusInfo .rfq-status-info');
                    current = $info.data('status');
                    jobUrl = $info.data('job-url');
                    $('#statusCurrent').addClass('status-' + current).text(current);
                    $form.find('input[name="status"][value="' + current + '"]').prop('checked', true);
                    $reason.val($info.data('lost-reason') || '');
                    refresh();
                })
                .fail(function(xhr, textStatus) {
                    if (textStatus !== 'abort') {
                        $('#statusInfo').html('<div class="alert alert-danger py-2 small mb-0" role="alert">The RFQ could not be loaded.</div>');
                    }
                });
        });

        $form.on('change', 'input[name="status"]', refresh);

        $reason.on('change', function() {
            $reason.removeClass('is-invalid');
        });

        $form.on('submit', function(event) {
            event.preventDefault();

            var status = chosen();

            if (status === 'Lose' && !$reason.val()) {
                $reason.addClass('is-invalid').trigger('focus');

                return;
            }

            $('#statusError').addClass('d-none');
            busy(true);

            $.ajax({
                    url: updateUrl,
                    method: 'PATCH',
                    dataType: 'json',
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        status: status,
                        lost_reason: status === 'Lose' ? $reason.val() : null
                    }
                })
                .done(function(response) {
                    modal.hide();
                    $(document).trigger('rfq:status-saved');

                    // A won import RFQ goes on to its booking job, when the user may make one.
                    if (status === 'Win' && jobUrl) {
                        Swal.fire({
                            icon: 'success',
                            title: response.message,
                            showCancelButton: true,
                            confirmButtonColor: '#198754',
                            confirmButtonText: 'Create Booking Job',
                            cancelButtonText: 'Close'
                        }).then(function(result) {
                            if (result.isConfirmed) {
                                window.location.href = jobUrl;
                            }
                        });

                        return;
                    }

                    Swal.fire({
                        icon: 'success',
                        title: response.message,
                        timer: 1500,
                        showConfirmButton: false
                    });
                })
                .fail(function(xhr) {
                    $('#statusError').removeClass('d-none').text(xhr.responseJSON?.message ?? 'Status update failed.');
                })
                .always(function() {
                    busy(false);
                });
        });
    });
</script>
