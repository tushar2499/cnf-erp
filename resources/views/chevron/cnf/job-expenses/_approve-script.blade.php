{{--
    Approve a draft job expense: show its rows with the claimed amount as the approved amount, let it be changed, save.
    Any ".btn-approve-expense" with data-url starts it; "expense:approved" fires on the document after success.
    GET data-url returns expense_no, job_no, employee, date, problem, items [{id, head, receiptable, claimed}].
    POST data-url takes items [{id, approved_amount}].
--}}
<script>
    $(function() {
        // Quotes are escaped too, because values are also written into attributes.
        const esc = value => $('<div>').text(value ?? '').html().replace(/"/g, '&quot;');
        const money = value => Number(value || 0).toLocaleString('en-BD', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        const errorText = (xhr, fallback) => (xhr.responseJSON && xhr.responseJSON.message) || fallback;

        function dialogHtml(data) {
            const claimed = data.items.reduce((sum, item) => sum + Number(item.claimed), 0);
            const rows = data.items.map((item, index) => `
                <tr>
                    <td>${esc(item.head)}</td>
                    <td>${esc(item.receiptable)}</td>
                    <td class="text-end text-nowrap">${money(item.claimed)}</td>
                    <td style="min-width: 9rem">
                        <input type="number" step="0.01" min="0" inputmode="decimal"
                            class="form-control form-control-sm text-end je-approve-amount"
                            data-id="${Number(item.id)}" data-claimed="${Number(item.claimed)}"
                            value="${Number(item.claimed).toFixed(2)}"
                            aria-label="Approved amount for row ${index + 1}, ${esc(item.head)}">
                        <div class="small text-warning-emphasis text-end d-none je-over-claim">
                            <i class="fa fa-triangle-exclamation me-1" aria-hidden="true"></i>Above the claim
                        </div>
                    </td>
                </tr>`).join('');

            return `
                <dl class="row small text-start mb-2">
                    <dt class="col-4">Job No</dt><dd class="col-8 mb-1">${esc(data.job_no || '—')}</dd>
                    <dt class="col-4">Employee</dt><dd class="col-8 mb-1">${esc(data.employee || '—')}</dd>
                    <dt class="col-4">Date</dt><dd class="col-8 mb-1">${esc(data.date || '—')}</dd>
                </dl>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle text-start small mb-2" style="font-variant-numeric: tabular-nums">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">Expense Head</th><th scope="col" class="text-nowrap">Receiptable</th>
                                <th scope="col" class="text-end">Claimed</th><th scope="col" class="text-end">Approved</th>
                            </tr>
                        </thead>
                        <tbody>${rows}</tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th scope="row" colspan="2">Total</th>
                                <th class="text-end text-nowrap">${money(claimed)}</th>
                                <th class="text-end text-nowrap" id="jeApproveTotal" aria-live="polite">${money(claimed)}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="alert alert-info small text-start mb-0" role="note">
                    <i class="fa fa-circle-info me-1" aria-hidden="true"></i>Approving does not post a voucher.
                    An approved expense can be posted, and posting a bill of this job also posts it.
                </div>`;
        }

        function watchAmounts(popup) {
            $(popup).on('input', '.je-approve-amount', function() {
                $(this).siblings('.je-over-claim').toggleClass('d-none', !(Number(this.value) > Number($(this).data('claimed'))));

                const total = $(popup).find('.je-approve-amount').toArray()
                    .reduce((sum, input) => sum + (Number(input.value) || 0), 0);
                $(popup).find('#jeApproveTotal').text(money(total));
            });
        }

        function save(url) {
            const inputs = Swal.getPopup().querySelectorAll('.je-approve-amount');
            const items = Array.from(inputs, input => ({
                id: input.dataset.id,
                approved_amount: input.value
            }));

            return Promise.resolve($.post(url, {
                _token: $('meta[name="csrf-token"]').attr('content'),
                items
            })).catch(xhr => {
                Swal.showValidationMessage(esc(errorText(xhr, 'The expense could not be approved.')));

                return false;
            });
        }

        function confirmApproval(url, data) {
            Swal.fire({
                titleText: `Approve ${data.expense_no}?`,
                html: dialogHtml(data),
                width: '46rem',
                showCancelButton: true,
                confirmButtonText: 'Approve',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#198754',
                focusCancel: true,
                showLoaderOnConfirm: true,
                // A click outside must not throw away typed amounts.
                allowOutsideClick: false,
                allowEscapeKey: () => !Swal.isLoading(),
                didOpen: watchAmounts,
                preConfirm: () => save(url)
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
                $(document).trigger('expense:approved');
            });
        }

        $(document).on('click', '.btn-approve-expense', function() {
            const url = $(this).data('url');

            Swal.fire({
                title: 'Loading expense…',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading()
            });

            $.getJSON(url)
                .done(data => data.problem ?
                    Swal.fire({
                        icon: 'info',
                        titleText: data.problem,
                        confirmButtonText: 'Close'
                    }) :
                    confirmApproval(url, data))
                .fail(xhr => Swal.fire({
                    icon: 'error',
                    titleText: errorText(xhr, 'The expense could not be loaded.')
                }));
        });
    });
</script>
