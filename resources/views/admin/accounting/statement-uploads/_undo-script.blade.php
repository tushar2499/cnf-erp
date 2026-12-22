{{--
    Undo of a posted settlement: any ".btn-undo" with data-url and data-count. Pass $afterUndo, the JavaScript run on success.
--}}
<script>
$(function () {
    $(document).on('click', '.btn-undo', function () {
        const url = $(this).data('url');
        const count = $(this).data('count');

        Swal.fire({
            title: 'Undo this settlement?',
            text: 'All ' + count + ' vouchers of this settlement will be cancelled. Its lines go back to Checked, with their ledgers.',
            icon: 'warning',
            input: 'text',
            inputLabel: 'Reason',
            inputPlaceholder: 'Settled with a wrong ledger',
            inputAttributes: { maxlength: 255 },
            inputValidator: value => !value.trim() && 'Give a reason.',
            showCancelButton: true,
            reverseButtons: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Undo settlement',
            showLoaderOnConfirm: true,
            allowOutsideClick: () => !Swal.isLoading(),
            preConfirm: reason => $.post(url, { _token: $('meta[name="csrf-token"]').attr('content'), reason: reason })
                .then(response => response, xhr => {
                    Swal.showValidationMessage($('<div>').text(xhr.responseJSON?.message || 'Undo failed. Try again.').html());
                    return false;
                }),
        }).then(function (result) {
            if (!result.isConfirmed) { return; }
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: result.value.message, showConfirmButton: false, timer: 2500 });
            {!! $afterUndo !!}
        });
    });
});
</script>
