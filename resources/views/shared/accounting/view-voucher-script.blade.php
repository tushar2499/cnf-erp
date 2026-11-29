<script>
    $(function () {
        const esc = value => $('<div>').text(value ?? '').html();
        const money = value => Number(value || 0).toLocaleString('en-BD', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        const amountCell = value => Number(value) > 0 ? money(value) : '—';

        $('<style>')
            .text('.swal2-container .swal2-confirm:focus{outline:2px solid #0d6efd;outline-offset:2px}')
            .appendTo('head');

        function voucherHtml(data) {
            const details = [
                ['Voucher no', data.voucher_no],
                ['Voucher date', data.voucher_date],
                ['Type', data.type],
                ['Status', data.status],
                ['Source', data.source_label],
                ['Document', data.document_no],
                ['Job no', data.job_no],
                ['Prepared by', data.prepared_by]
            ].map(([label, value]) => `<dt class="col-4">${esc(label)}</dt><dd class="col-8 mb-1">${esc(value ?? '—')}</dd>`).join('');

            const rows = data.lines.map(line => `
                <tr>
                    <td>${esc(line.parent)}</td>
                    <td>${esc(line.code)}</td>
                    <td>${esc(line.account)}${line.narration ? `<br><small class="text-muted">${esc(line.narration)}</small>` : ''}</td>
                    <td>${esc(line.party || '—')}</td>
                    <td class="text-end text-nowrap">${amountCell(line.debit)}</td>
                    <td class="text-end text-nowrap">${amountCell(line.credit)}</td>
                </tr>`).join('');

            const cancelled = data.cancel_reason
                ? `<div class="alert alert-danger small text-start mb-2" role="note">${esc(data.cancel_reason)}</div>`
                : '';

            return `
                <dl class="row small text-start mb-2">${details}</dl>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered text-start small mb-2" style="font-variant-numeric: tabular-nums">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">Parent Code / Description</th>
                                <th scope="col">Code</th>
                                <th scope="col">Account</th>
                                <th scope="col">Party</th>
                                <th scope="col" class="text-end">Debit</th>
                                <th scope="col" class="text-end">Credit</th>
                            </tr>
                        </thead>
                        <tbody>${rows}</tbody>
                        <tfoot class="table-light">
                            <tr class="fw-bold">
                                <th scope="row" colspan="4" class="text-end">Total</th>
                                <td class="text-end">${money(data.total_debit)}</td>
                                <td class="text-end">${money(data.total_credit)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                ${data.narration ? `<p class="small text-start mb-2"><b>Narration:</b> ${esc(data.narration)}</p>` : ''}
                ${cancelled}`;
        }

        $(document).on('click', '.btn-view-voucher', function () {
            const url = $(this).data('url');

            Swal.fire({
                title: 'Loading voucher…',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading()
            });

            $.getJSON(url)
                .done(data => Swal.fire({
                    title: esc(data.title),
                    html: voucherHtml(data),
                    width: '58rem',
                    confirmButtonText: 'Close',
                    focusConfirm: true
                }))
                .fail(xhr => Swal.fire({
                    icon: 'error',
                    titleText: (xhr.responseJSON && xhr.responseJSON.message) || 'The voucher could not be loaded.',
                    confirmButtonText: 'Close'
                }));
        });
    });
</script>
