@php
    // Rows typed before a failed save come back; otherwise the rows of the bill being edited.
    $formRows = collect(old('rows', $existingRows))->values();
@endphp

@push('scripts')
    <script>
        var allHeads = @json($expenseHeadsJson);
        var existingRows = @json($formRows);
        var billId = @json($bill?->id);
        var advanceInfoUrl = @json(route('chevron.cnf.bills.advance-info'));
        var jobExpensesUrl = @json(route('chevron.cnf.bills.job-expenses'));
        var advanceSeq = 0;
        var advanceState = emptyAdvance('idle');
        var advancePanelState = null;
        var expenseSeq = 0;

        function emptyAdvance(status) {
            return {
                status: status, // idle | loading | ready | error
                customerId: null,
                customerName: '',
                jobCollections: [],
                jobAdvance: 0,
                totalAdvance: 0,
                available: 0,
                statementUrl: null
            };
        }

        // Date-wise advance receipts of the selected job; the whole section stays hidden when there are none.
        function renderJobCollections(collections, total) {
            var $rows = $('#advJobRows').empty();

            collections.forEach(function(c) {
                $rows.append(
                    $('<tr>').append(
                        $('<td>').text(c.date || '—'),
                        $('<td>').append(c.receipt_url ?
                            $('<a>', {
                                href: c.receipt_url,
                                target: '_blank',
                                rel: 'noopener',
                                text: c.receipt_no
                            }) :
                            document.createTextNode(c.receipt_no)),
                        $('<td class="text-end">').text(money(c.amount))
                    )
                );
            });

            $('#advJobTotal').text(money(total));
            $('#advJobSection').toggleClass('d-none', collections.length === 0);
        }

        function money(v) {
            return (parseFloat(v) || 0).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        // ── Job information ──

        function fieldValue(id) {
            return String($('#' + id).val() || '').trim();
        }

        function plainNumber(value, decimals) {
            return value === '' ? '' : (parseFloat(value) || 0).toLocaleString('en-US', {
                maximumFractionDigits: decimals
            });
        }

        // 2026-11-05 → 05 Nov 2026, without a timezone shifting the day.
        function shortDate(value) {
            var parts = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);
            var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

            return parts ? parts[3] + ' ' + months[parts[2] - 1] + ' ' + parts[1] : value;
        }

        function joined(values, separator) {
            return values.filter(Boolean).join(separator);
        }

        // The job's short information, read from the hidden fields so a new, edited and re-shown form agree.
        function renderJobInfo() {
            var hasJob = !!(fieldValue('jobSelect') || fieldValue('jobNo'));

            $('#jobInfoNote').toggleClass('d-none', hasJob);
            $('#jobInfo').toggleClass('d-none', !hasJob);

            if (!hasJob) return;

            var quantity = plainNumber(fieldValue('quantity'), 3);
            var weight = plainNumber(fieldValue('grossWeight'), 3);
            var invoiceValue = fieldValue('invoiceValue');
            var invoiceValueBdt = fieldValue('invoiceValueBdt');
            var assessable = fieldValue('assessableValue');
            var info = {
                party: fieldValue('partyName'),
                address: fieldValue('partyAddress'),
                goods: fieldValue('goodsDesc'),
                mate: fieldValue('mateCode'),
                po: fieldValue('poNo'),
                quantity: quantity ? joined([quantity, fieldValue('quantityUnit')], ' ') : '',
                weight: weight ? joined([weight, fieldValue('grossWeightUnit')], ' ') : '',
                lc: joined([fieldValue('lcNo'), fieldValue('lcRef')], ' / '),
                be: joined([fieldValue('beNo'), shortDate(fieldValue('beDate'))], ' · '),
                invoice: joined([fieldValue('invoiceNo'), fieldValue('invoiceRef')], ' / '),
                invoiceDate: shortDate(fieldValue('invoiceDate')),
                invoiceValue: invoiceValue ? joined([fieldValue('currencyType'), money(invoiceValue)], ' ') : '',
                currencyRate: plainNumber(fieldValue('currencyRate'), 4),
                invoiceValueBdt: invoiceValueBdt ? money(invoiceValueBdt) : '',
                assessable: assessable ? money(assessable) : '',
                bl: joined([fieldValue('blNo'), fieldValue('blRef')], ' / '),
                blDate: shortDate(fieldValue('blDate')),
                delivery: shortDate(fieldValue('deliveryDate'))
            };

            // Empty ones are left out to keep the side short; the party always shows
            $('#jobInfo [data-info]').each(function() {
                var key = $(this).data('info');

                $(this).text(info[key] || '—').parent().toggleClass('d-none', !info[key] && key !== 'party');
            });
        }

        // ── Job expenses ──

        function showExpenseNote(note, options) {
            var settings = options || {};

            $('#expenseNote').text(note).removeClass('d-none').toggleClass('is-error', !!settings.error);
            $('#expenseSpinner').toggleClass('d-none', !settings.loading);
            $('#expenseRetryWrap').toggleClass('d-none', !settings.error);
            $('#expenseList').addClass('d-none').empty();
            $('#expenseTotals').addClass('d-none');
            $('#expenseCount').text('');
        }

        function loadJobExpenses(jobId) {
            var seq = ++expenseSeq;

            if (!jobId) {
                showExpenseNote(fieldValue('jobNo') ?
                    'This bill is not linked to a job. Select the job to see its expenses.' :
                    'Select a job to see its expenses.');
                return;
            }

            showExpenseNote('Loading job expenses…', {
                loading: true
            });

            $.getJSON(jobExpensesUrl, { job_id: jobId })
                .done(function(data) {
                    if (seq === expenseSeq) renderJobExpenses(data);
                })
                .fail(function() {
                    if (seq !== expenseSeq) return;
                    showExpenseNote('Could not load the job expenses.', {
                        error: true
                    });
                });
        }

        // One job expense: its number, date and employee, then its lines. Text is never inserted as HTML.
        function expenseEntry(entry) {
            var shown = function(amount) {
                return entry.is_approved ? money(amount) : '(' + money(amount) + ')';
            };
            var $number = entry.url ?
                $('<a>', {
                    'class': 'expense-no',
                    href: entry.url,
                    target: '_blank',
                    rel: 'noopener',
                    title: 'Open job expense in a new tab',
                    text: entry.expense_no
                }) :
                $('<span>', {
                    'class': 'expense-no',
                    text: entry.expense_no
                });
            var $title = $('<div>').append($number);

            if (!entry.is_approved) {
                $title.append(' ', $('<span class="expense-tag is-unapproved">').text(entry.status));
            }

            $title.append($('<span class="expense-meta">').text(joined([entry.date, entry.employee], ' · ')));

            var $lines = $('<ul class="expense-lines">');

            entry.items.forEach(function(item) {
                var $head = $('<span class="expense-head">').text(item.head);

                if (item.receiptable) {
                    $head.append(' ', $('<span class="expense-tag">').text('Receipt'));
                }
                if (item.note) {
                    $head.append($('<small class="expense-line-note">').text(item.note));
                }

                $lines.append($('<li>').append($head, $('<span class="expense-amount">').text(shown(item.amount))));
            });

            return $('<article class="expense-entry">')
                .toggleClass('is-unapproved', !entry.is_approved)
                .append(
                    $('<div class="expense-entry-head">').append(
                        $title,
                        $('<strong class="expense-entry-total">').text(shown(entry.total))
                    ),
                    $lines
                );
        }

        function renderJobExpenses(data) {
            if (!data.expenses.length) {
                showExpenseNote('No expense has been entered for this job.');
                return;
            }

            showExpenseNote('');
            $('#expenseNote').addClass('d-none');

            data.expenses.forEach(function(entry) {
                $('#expenseList').append(expenseEntry(entry));
            });

            $('#expenseList, #expenseTotals').removeClass('d-none');
            $('#expenseCount').text('(' + data.expenses.length + ')');
            $('#expenseTotal').text(money(data.total_approved));
            $('#expenseUnapproved').text(money(data.total_unapproved));
            $('#expenseUnapprovedLine').toggleClass('d-none', !(data.total_unapproved > 0));
        }

        // ── Customer advance ──

        // Most advance this bill can use: the customer's available advance, never more than the net payable.
        function advanceCap() {
            var net = parseFloat($('#netPayable').val()) || 0;
            return Math.max(0, Math.min(advanceState.available, net));
        }

        function loadAdvance(jobId) {
            var seq = ++advanceSeq;

            if (!jobId) {
                advanceState = emptyAdvance('idle');
                renderAdvance();
                return;
            }

            advanceState = emptyAdvance('loading');
            renderAdvance();

            $.getJSON(advanceInfoUrl, { job_id: jobId, bill_id: billId || '' })
                .done(function(d) {
                    if (seq !== advanceSeq) return;
                    advanceState = {
                        status: 'ready',
                        customerId: d.customer_id,
                        customerName: d.customer_name || '',
                        jobCollections: d.job_collections || [],
                        jobAdvance: parseFloat(d.job_advance) || 0,
                        totalAdvance: parseFloat(d.total_advance) || 0,
                        available: parseFloat(d.available) || 0,
                        statementUrl: d.statement_url
                    };
                })
                .fail(function() {
                    if (seq !== advanceSeq) return;
                    advanceState = emptyAdvance('error');
                })
                .always(function() {
                    if (seq !== advanceSeq) return;
                    renderAdvance();
                });
        }

        function renderAdvance() {
            var s = advanceState;
            var cap = advanceCap();
            var loading = s.status === 'loading';
            var linked = s.status === 'ready' && s.customerId;
            var note = '';
            var noteIsError = false;

            if (s.status === 'idle') {
                note = 'Select a job to see the customer\'s advance.';
            } else if (loading) {
                note = 'Checking the customer\'s advance…';
            } else if (s.status === 'error') {
                note = 'Could not load the customer\'s advance. Select the job again to retry.';
                noteIsError = true;
            } else if (!s.customerId) {
                note = 'This job has no linked customer, so no advance can be applied.';
            }

            $('#advancePanel').attr('aria-busy', loading ? 'true' : 'false');
            $('#advanceSpinner').toggleClass('d-none', !loading);
            $('#advanceNote').text(note).toggleClass('d-none', !!linked).toggleClass('is-error', noteIsError);
            $('#advanceStats').toggleClass('d-none', !linked);
            $('#advanceActions').toggleClass('d-none', !linked);
            $('#advanceBrief').text(linked ? 'Available ' + money(s.available) : '');

            // Closed only when there is no advance at all. Set once per result, so the user can still toggle it.
            if (advancePanelState !== s) {
                advancePanelState = s;
                $('#advancePanel').prop('open', !(linked && s.totalAdvance <= 0 && s.available <= 0 &&
                    s.jobCollections.length === 0));
            }

            if (linked) {
                $('#advCustomer').text(s.customerName || '—');
                renderJobCollections(s.jobCollections, s.jobAdvance);
                $('#advTotal').text(money(s.totalAdvance));
                $('#advMax').text(money(cap));
                $('#useJobAdvance')
                    .toggleClass('d-none', s.jobCollections.length === 0)
                    .prop('disabled', Math.min(s.jobAdvance, cap) <= 0);
                $('#useMaxAdvance').prop('disabled', cap <= 0);
                $('#advanceStatement').toggleClass('d-none', !s.statementUrl).attr('href', s.statementUrl || '#');
            }

            validateAdvance();
        }

        // Inline check of the advance field; returns false while it holds an amount the bill cannot use.
        function validateAdvance(warning) {
            var s = advanceState;
            var $input = $('#advanceAmount');
            var $feedback = $('#advanceFeedback');
            var value = parseFloat($input.val()) || 0;
            var net = parseFloat($('#netPayable').val()) || 0;
            var error = '';
            var hint = '';

            if (s.status === 'loading') {
                hint = 'Checking available advance…';
            } else if (s.status === 'idle') {
                if (value > 0) {
                    error = 'Select a job before applying advance.';
                }
            } else if (s.status === 'ready') {
                if (value < 0) {
                    error = 'Advance cannot be negative.';
                } else if (value - Math.max(net, 0) > 0.004) {
                    error = 'Advance cannot exceed the net payable (BDT ' + money(net) + ').';
                } else if (value - s.available > 0.004) {
                    error = s.customerId ?
                        'Only BDT ' + money(s.available) + ' of advance is available for this customer.' :
                        'No customer advance is available for this job.';
                } else {
                    hint = advanceCap() > 0 ?
                        'You can apply up to BDT ' + money(advanceCap()) + ' on this bill.' :
                        'No advance available to apply.';
                }
            }

            $input.toggleClass('is-invalid', !!error).attr('aria-invalid', error ? 'true' : 'false');
            $feedback
                .toggleClass('is-error', !!error)
                .toggleClass('is-warning', !error && !!warning)
                .text(error || warning || hint);

            return !error;
        }

        function setAdvance(amount) {
            $('#advanceAmount').val((Math.max(0, amount)).toFixed(2));
            recalcAll();
        }

        // ── Bill items ──

        function initRowSelects($row) {
            $row.find('.cat-select').select2({ theme: 'bootstrap-5', width: '100%', placeholder: '-- Category --' });
            $row.find('.head-select').select2({ theme: 'bootstrap-5', width: '100%', placeholder: '-- Head --' });
        }

        // A head's default amount fills an empty row, or replaces an earlier default. A typed amount stays.
        function applyHeadAmount($row) {
            var $amount = $row.find('.row-amount');

            if ((parseFloat($amount.val()) || 0) !== 0 && !$amount.data('isDefault')) return;

            var headId = parseInt($row.find('.head-select').val());
            var head = allHeads.find(function(h) {
                return h.id === headId;
            });
            var amount = head ? parseFloat(head.amount) || 0 : 0;

            $amount.val(amount).data('isDefault', amount > 0);
            recalcAll();
        }

        $(function() {
            // Job No Select2 AJAX
            $('#jobSelect').select2({
                theme: 'bootstrap-5',
                placeholder: 'Enter min 3 characters...',
                minimumInputLength: 3,
                ajax: {
                    url: @json(route('chevron.cnf.bills.search-jobs')),
                    dataType: 'json',
                    delay: 300,
                    data: d => ({
                        q: d.term
                    }),
                    processResults: d => ({
                        results: d
                    }),
                },
            }).on('select2:select', function(e) {
                var d = e.params.data;
                $('#jobNo').val(d.job_no || '');
                $('#deliveryDate').val(d.delivery_date || '');
                $('#partyName').val(d.party_name || '');
                $('#partyAddress').val(d.party_address || '');
                $('#goodsDesc').val(d.goods_name || '');
                $('#mateCode').val(d.mate_code || '');
                $('#poNo').val(d.po_no || '');
                $('#quantity').val(d.quantity || '');
                $('#quantityUnit').val(d.quantity_unit || 'KG');
                $('#grossWeight').val(d.gross_weight || '');
                $('#grossWeightUnit').val(d.gross_weight_unit || '');
                $('#lcNo').val(d.lc_no || '');
                $('#lcRef').val(d.lc_ref || '');
                $('#beNo').val(d.be_no || '');
                $('#beDate').val(d.be_date || '');
                $('#assessableValue').val(d.assessable_value || '');
                $('#invoiceNo').val(d.invoice_no || '');
                $('#invoiceRef').val(d.invoice_ref || '');
                $('#invoiceDate').val(d.invoice_date || '');
                $('#invoiceValueBdt').val(d.invoice_value_bdt || '');
                $('#blNo').val(d.bl_no || '');
                $('#blRef').val(d.bl_ref || '');
                $('#blDate').val(d.bl_date || '');
                $('#invoiceValue').val(d.invoice_value || '');
                $('#currencyType').val(d.currency_type || '');
                $('#currencyRate').val(d.currency_rate || '');
                $('#advanceAmount').val('0.00'); // advance belongs to the previous job's customer
                renderJobInfo();
                loadJobExpenses(d.id);
                loadAdvance(d.id);
                recalcAll();
            });

            $('#expenseRetry').on('click', function() {
                loadJobExpenses($('#jobSelect').val());
            });

            // Load existing rows or start with 1 blank
            if (existingRows.length > 0) {
                existingRows.forEach(function(r) {
                    addRow(r);
                });
            } else {
                addRow();
            }

            // Add row button
            $('#addRow').on('click', function() {
                addRow();
            });

            // Remove row
            $(document).on('click', '.remove-row', function() {
                if ($('#rowsBody tr').length <= 1) return;
                $(this).closest('tr').remove();
                reindex();
                recalcAll();
            });

            // Amount typed → recalc; it is no longer a head's default
            $(document).on('input', '.row-amount', function() {
                $(this).data('isDefault', false);
                recalcAll();
            });

            // Commission rate / on change
            $('#commissionRate, #commissionOn').on('input change', recalcAll);
            $('#commissionOn').on('change', function() {
                var manual = ['MINIMUM', 'MAXIMUM'].includes($(this).val());
                if (manual) {
                    $('#commissionRate').attr('readonly', 'readonly').val(0);
                    $('#commissionAmount').removeAttr('readonly');
                } else {
                    $('#commissionRate').removeAttr('readonly');
                    $('#commissionAmount').attr('readonly', 'readonly').val(0);
                }
                recalcAll();
            });
            $('#commissionAmount').on('input', recalcAll);

            // Less duty, income tax, advance change
            $('#lessDutyTax, #incomeTax, #advanceAmount').on('input', recalcAll);

            // Advance: quick fills, limit to what the bill can use on blur, block submit when over the limit
            $('#useJobAdvance').on('click', function() {
                setAdvance(Math.min(advanceState.jobAdvance, advanceCap()));
            });
            $('#useMaxAdvance').on('click', function() {
                setAdvance(advanceCap());
            });
            $('#advanceAmount').on('change', function() {
                var value = parseFloat($(this).val()) || 0;
                var cap = advanceCap();

                if (advanceState.status === 'ready' && value - cap > 0.004) {
                    $(this).val(cap.toFixed(2));
                    recalcAll();
                    validateAdvance('Limited to BDT ' + money(cap) + ', the most this bill can use.');
                }
            });
            $('#billForm').on('submit', function(e) {
                if (!validateAdvance()) {
                    e.preventDefault();
                    $('#advanceAmount').trigger('focus');
                }
            });

            // Category filter heads
            $(document).on('change', '.cat-select', function() {
                filterHeads($(this).closest('tr'));
            });

            // Head select → fill default amount
            $(document).on('change', '.head-select', function() {
                applyHeadAmount($(this).closest('tr'));
            });

            renderJobInfo();
            recalcAll();
            loadJobExpenses($('#jobSelect').val());
            loadAdvance($('#jobSelect').val());
        });

        function addRow(data) {
            var tmpl = document.getElementById('rowTemplate').content.cloneNode(true);
            var $tr = $(tmpl.querySelector('tr'));
            $('#rowsBody').append($tr);
            var $row = $('#rowsBody tr:last');

            if (data) {
                $row.find('.cat-select').val(data.expense_category_id);
                filterHeads($row);
                $row.find('.head-select').val(data.expense_head_id);
                $row.find('.row-amount').val(data.amount);
                $row.find('.row-note').val(data.note);
            }
            reindex();
            initRowSelects($row);
        }

        function reindex() {
            $('#rowsBody tr').each(function(i) {
                var $tr = $(this);
                $tr.find('.sl-no').text(i + 1);
                $tr.find('[name]').each(function() {
                    $(this).attr('name', $(this).attr('name').replace(/rows\[\d+\]/, 'rows[' + i + ']'));
                });
            });
        }

        function filterHeads($row) {
            var catId = parseInt($row.find('.cat-select').val());
            var $head = $row.find('.head-select');
            var curVal = $head.val();
            var keep = '';

            // new Option() takes the name as text, so a head name can never run as HTML
            $head.empty().append(new Option('-- Head --', ''));
            allHeads.forEach(function(h) {
                if (!catId || h.cat == catId) {
                    $head.append(new Option(h.name, h.id));
                    if (String(h.id) === String(curVal)) keep = curVal;
                }
            });
            // A head outside the category falls back to the empty choice, which is still submitted
            $head.val(keep).trigger('change');
        }

        function recalcAll() {
            // Sub total
            var subTotal = 0;
            $('#rowsBody .row-amount').each(function() {
                subTotal += parseFloat($(this).val()) || 0;
            });
            $('#subTotal').val(subTotal.toFixed(2));

            // Commission
            var commOn = $('#commissionOn').val();
            var commAmt;
            if (['MINIMUM', 'MAXIMUM'].includes(commOn)) {
                commAmt = parseFloat($('#commissionAmount').val()) || 0;
            } else {
                var base = commOn === 'INVOICE VALUE' ?
                    (parseFloat($('#invoiceValueBdt').val()) || 0) :
                    (parseFloat($('#assessableValue').val()) || 0);
                var rate = parseFloat($('#commissionRate').val()) || 0;
                commAmt = base * rate / 100;
                $('#commissionAmount').val(commAmt.toFixed(2));
            }

            // Total payable
            var totalPayable = subTotal + commAmt;
            $('#totalPayable').val(totalPayable.toFixed(2));

            // Net payable
            var lessDuty = parseFloat($('#lessDutyTax').val()) || 0;
            var incomeTax = parseFloat($('#incomeTax').val()) || 0;
            var netPayable = totalPayable - lessDuty - incomeTax;
            $('#netPayable').val(netPayable.toFixed(2));

            // Due amount
            var advance = parseFloat($('#advanceAmount').val()) || 0;
            var dueAmount = netPayable - advance;
            $('#dueAmount').val(dueAmount.toFixed(2));

            // The action bar repeats the totals that scroll out of view
            $('#barSubTotal').text(money(subTotal));
            $('#barDue').text(money(dueAmount));

            // The net payable caps the advance, so keep the panel and field check in step with it
            if (advanceState.status === 'ready') {
                renderAdvance();
            } else {
                validateAdvance();
            }
        }
    </script>
@endpush
