{{--
    Post voucher: preview the debit and credit lines, confirm, post.
    Any ".btn-post-voucher" with data-url starts it; "voucher:posted" fires on the document after success.
    The preview returns: doc_no, details [{label, value}], notes [], lock_message, problems [], lines [].
--}}
<script>
    $(function() {
        const esc = value => $('<div>').text(value ?? '').html();
        const money = value => Number(value || 0).toLocaleString('en-BD', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        const amountCell = value => Number(value) > 0 ? money(value) : '—';
        const errorText = (xhr, fallback) => (xhr.responseJSON && xhr.responseJSON.message) || fallback;

        function previewHtml(data) {
            const total = side => data.lines.reduce((sum, line) => sum + Number(line[side]), 0);
            const details = data.details.map(detail =>
                `<dt class="col-4">${esc(detail.label)}</dt><dd class="col-8 mb-1">${esc(detail.value)}</dd>`).join('');
            const rows = data.lines.map(line => `
                <tr>
                    <td><span class="fw-semibold">${esc(line.account_code)}</span> ${esc(line.account_name)}</td>
                    <td class="text-end text-nowrap">${amountCell(line.debit)}</td>
                    <td class="text-end text-nowrap">${amountCell(line.credit)}</td>
                </tr>`).join('');
            const notes = data.notes.map(note => `
                <div class="alert alert-info small text-start mb-2" role="note">
                    <i class="fa fa-circle-info me-1" aria-hidden="true"></i>${esc(note)}
                </div>`).join('');

            return `
                <dl class="row small text-start mb-2">${details}</dl>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered text-start small mb-2" style="font-variant-numeric: tabular-nums">
                        <thead class="table-light">
                            <tr><th scope="col">Account</th><th scope="col" class="text-end">Debit</th><th scope="col" class="text-end">Credit</th></tr>
                        </thead>
                        <tbody>${rows}</tbody>
                        <tfoot class="table-light">
                            <tr><th scope="row">Total</th><th class="text-end">${money(total('debit'))}</th><th class="text-end">${money(total('credit'))}</th></tr>
                        </tfoot>
                    </table>
                </div>
                ${notes}
                <div class="alert alert-warning small text-start mb-0" role="note">
                    <i class="fa fa-lock me-1" aria-hidden="true"></i>${esc(data.lock_message)}
                </div>`;
        }

        function showProblems(data) {
            Swal.fire({
                icon: 'info',
                titleText: `${data.doc_no} cannot be posted yet`,
                html: `<ul class="text-start small mb-0 ps-3">${data.problems.map(problem => `<li>${esc(problem)}</li>`).join('')}</ul>`,
                confirmButtonText: 'Close'
            });
        }

        function confirmPost(url, data) {
            Swal.fire({
                titleText: `Post voucher for ${data.doc_no}?`,
                html: previewHtml(data),
                width: '42rem',
                showCancelButton: true,
                confirmButtonText: 'Post voucher',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#198754',
                focusCancel: true,
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                allowEscapeKey: () => !Swal.isLoading(),
                preConfirm: () => Promise.resolve($.post(url, {
                    _token: $('meta[name="csrf-token"]').attr('content')
                })).catch(xhr => {
                    Swal.showValidationMessage(esc(errorText(xhr, 'The voucher could not be posted.')));

                    return false;
                })
            }).then(result => {
                if (!result.isConfirmed) {
                    return;
                }

                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    titleText: result.value.message,
                    showConfirmButton: false,
                    timer: 3500,
                    timerProgressBar: true
                });
                $(document).trigger('voucher:posted');
            });
        }

        $(document).on('click', '.btn-post-voucher', function() {
            const url = $(this).data('url');

            Swal.fire({
                title: 'Preparing voucher…',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading()
            });

            $.getJSON(url)
                .done(data => data.problems.length ? showProblems(data) : confirmPost(url, data))
                .fail(xhr => Swal.fire({
                    icon: 'error',
                    titleText: errorText(xhr, 'The voucher could not be prepared.')
                }));
        });
    });
</script>
