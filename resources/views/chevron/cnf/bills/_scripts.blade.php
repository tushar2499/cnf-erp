@php
    // Rows typed before a failed save come back; otherwise the rows of the bill being edited.
    $formRows = collect(old('rows', $existingRows))->values();
@endphp

@push('scripts')
    {{-- The Voucher buttons of the job expenses --}}
    @include('shared.accounting.view-voucher-script')
    <script>
        var allHeads = @json($expenseHeadsJson);
        var allExpenseHeads = @json($allExpenseHeadsJson);
        var allCategories = @json($allExpenseCategoriesJson);
        var existingRows = @json($formRows);
        var billId = @json($bill?->id);
        var savedJobId = @json($bill?->job_id);
        var savedBillType = @json($bill?->bill_type);
        // Less E-Payment: for a customer of this bill format, Income Tax C&F goes into one row under Customs Duty
        var billFormat = @json($billFormat ?? null); // of the selected job's customer
        // The bill types whose amount is rounded: the customer's setting, or what a receipted bill keeps
        var roundedBillTypes = @json($roundedBillTypes ?? []);
        var formatNames = @json(\App\Services\Chevron\BillFormats::assignable());
        var formatGuideUrl = @json(route('chevron.cnf.bills.format-guide'));

        // "Prints as" under the job header box (plan 111): hidden until the job's customer is known
        function showFormatPreview(known) {
            var code = formatNames[billFormat] ? billFormat : 'general';

            $('#formatPreview').toggleClass('d-none', !known);
            $('#formatPreviewName').text(formatNames[code] || 'General');
            $('#formatPreviewLink').attr('href', formatGuideUrl + '?format=' + encodeURIComponent(code));
        }
        // Per bill format: the Receipt value a row gets, and the heads that get the other one
        var receiptRules = @json($receiptRules);
        var ePaymentFormat = @json($lessEPaymentFormat);
        var customsDutyHeadId = @json($customsDutyHeadId);
        var lessEPaymentHeadId = @json($lessEPaymentHead?->id);
        // Nothing is worked out until Income Tax C&F is changed, so opening a saved bill never alters it
        var openedIncomeTax = @json($incomeTaxValue ?? 0); // the figure the form opens with
        var savedEPaymentAmount = @json($savedEPaymentAmount ?? null); // the saved row that holds that figure
        // A bill already saved at 0 without rows may be saved again without an amount
        var savedAtZero = @json($bill !== null && (float) $bill->sub_total === 0.0 && $bill->items->isEmpty());
        var advanceInfoUrl = @json(route('chevron.cnf.bills.advance-info'));
        var jobExpensesUrl = @json(route('chevron.cnf.bills.job-expenses'));
        var billRulesUrl = @json(route('chevron.cnf.bills.customer-rules'));
        var billingSuggestionUrl = @json(route('chevron.cnf.bills.billing-suggestion'));
        var jobHeaderUrl = @json(route('chevron.cnf.bills.job-header'));
        var printFormatNames = @json(\App\Services\Chevron\BillFormats::options()); // code => name, for the formats that print a header field
        var typedCommissionModes = @json($typedCommissionModes); // commission modes where the amount is typed and the rate is 0
        // A saved bill, or a form sent back after a failed save, is never filled in by itself. The rule line offers "Apply rule".
        var autoFillRule = @json($bill === null && old('commission_on') === null);
        var suggestSeq = 0;
        var suggestion = { status: 'idle', data: null }; // status: idle | loading | ready | error
        var caseTouched = false; // the user chose a billing case for this job, so the page does not pick one
        var commissionEdited = false; // the user typed in a commission field since the rule was last applied
        var ruleFilled = false; // the commission fields hold what the rule gave
        var rulesSeq = 0;
        var billRules = []; // commission rules, fixed charges and notes of the selected job's customer, kept for the filter box
        var rulesFilterFrom = 8; // the filter box shows when the customer has more rules than this
        var headerSeq = 0;
        var advanceSeq = 0;
        var advanceState = emptyAdvance('idle');
        var advancePanelState = null;
        var expenseSeq = 0;
        var receiptableRows = []; // approved job expense rows with a head and a receiptable amount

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

        function fieldValue(id) {
            return String($('#' + id).val() || '').trim();
        }

        function joined(values, separator) {
            return values.filter(Boolean).join(separator);
        }

        // ── Job expenses ──

        // The customer's bill rules are a guide for the biller: nothing here fills in, checks or blocks a bill.
        function showRulesNote(note, options) {
            var settings = options || {};

            // The card is only there for a customer with rules. A failed load still shows it, so a missing guide is not mistaken for no rules.
            // It starts closed every time; a failed load opens it so the message and "Try again" are seen.
            $('#rulesCard').toggleClass('d-none', !settings.error);
            setRulesOpen(!!settings.error);
            $('#rulesNote').text(note).removeClass('d-none visually-hidden').toggleClass('is-error', !!settings.error);
            $('#rulesSpinner').toggleClass('d-none', !settings.loading);
            $('#rulesRetryWrap').toggleClass('d-none', !settings.error);
            $('#rulesFilterWrap, #rulesList').addClass('d-none');
            $('#rulesList').empty();
            setRulesCount(0);
            billRules = [];
        }

        // Opens or closes the card body. The header button carries the state for screen readers.
        function setRulesOpen(open) {
            $('#rulesToggle').attr('aria-expanded', open ? 'true' : 'false');
            $('#rulesBody').prop('hidden', !open);
            $('#rulesToggleText').text(open ? 'Hide' : 'Show');
        }

        // The number beside the title, read out as "2 rules"
        function setRulesCount(count) {
            var $count = $('#rulesCount').empty();

            if (count) {
                $count.append(document.createTextNode(count), $('<span class="visually-hidden">').text(count === 1 ? ' rule' : ' rules'));
            }
        }

        function loadBillRules(jobId) {
            var seq = ++rulesSeq;

            if (!jobId) {
                showRulesNote(fieldValue('jobNo') ?
                    'This bill is not linked to a job. Select the job to see the bill rules of its customer.' :
                    'Select a job to see the bill rules of its customer.');
                return;
            }

            showRulesNote('Loading bill rules…', {
                loading: true
            });

            $.getJSON(billRulesUrl, { job_id: jobId })
                .done(function(data) {
                    if (seq === rulesSeq) renderBillRules(data);
                })
                .fail(function() {
                    if (seq !== rulesSeq) return;
                    showRulesNote('Could not load the bill rules.', {
                        error: true
                    });
                });
        }

        // ── Print header details of the job (context/plans/040) ──
        // What the headers of the bill prints show for the selected job, with the print's own labels. Nothing here
        // fills in, checks or blocks a bill.
        function setHeaderOpen(open) {
            $('#headerToggle').attr('aria-expanded', open ? 'true' : 'false');
            $('#headerBody').prop('hidden', !open);
            $('#headerToggleText').text(open ? 'Hide' : 'Show');
        }

        function hideHeaderCheck() {
            headerSeq++;
            $('#headerCheck').addClass('d-none');
            $('#headerList').addClass('d-none').empty();
            setHeaderOpen(false);
        }

        // The form where a missing field is filled
        function headerWhere(field) {
            if (field.customer_label) return 'Customer form: ' + field.customer_label;
            if (field.form_label) return 'Bill Information: ' + field.form_label;
            if (field.job_label) return 'Job form: ' + field.job_label;
            return 'Not on the job form.';
        }

        // A bill type the job already has cannot be chosen (context/plans/063). No argument frees every type.
        function applyBilledTypes(billed, jobId) {
            var taken = $.extend({}, billed);
            // The edited bill's own job and type stay allowed, as in the request rule
            if (jobId && jobId === savedJobId) delete taken[savedBillType];
            var $type = $('#billType');
            var chosen = $type.val(); // read first: a disabled option has no value
            var $note = $('#billTypeNote').empty();
            var count = 0;

            $type.find('option[value!=""]').each(function() {
                var isTaken = Object.prototype.hasOwnProperty.call(taken, this.value);
                $(this).prop('disabled', isTaken).text(this.value + (isTaken ? ' — already billed' : ''));
            });

            $.each(taken, function(type, bill) {
                var $number = bill.url ? $('<a>', { href: bill.url, target: '_blank', rel: 'noopener' }) : $('<span>');
                $note.append(document.createTextNode((count++ ? ', ' : 'Already billed: ') + type + ' ('), $number.text(bill.bill_no), document.createTextNode(')'));
            });

            if (chosen && Object.prototype.hasOwnProperty.call(taken, chosen)) {
                $type.val('').trigger('change');
            }
        }

        function renderHeaderCheck(data) {
            applyBilledTypes(data.billed, data.job.id);
            var format = data.format.code;
            var missing = 0;
            var $list = $('<dl class="hdr-list"></dl>');

            data.fields.forEach(function(field) {
                var counted = field.printed_by.indexOf(format) !== -1; // the customer's format prints this field
                var $item = $('<div class="hdr-item"></div>').toggleClass('is-wide', !!field.wide);
                var $label = $('<dt></dt>').text(field.label);
                var $value = $('<dd></dd>');

                // The fields General does not print say which formats do
                if (field.printed_by.indexOf('general') === -1) {
                    $label.append($('<span class="hdr-formats"></span>').text('Printed by ' + field.printed_by.map(function(code) {
                        return printFormatNames[code] || code;
                    }).join(', ')));
                }

                if (field.filled) {
                    $value.text(field.value);
                } else if (counted) {
                    missing++;
                    $item.addClass('is-missing');
                    $value.append(
                        $('<span class="hdr-status"></span>').append($('<i class="fa fa-exclamation-triangle me-1" aria-hidden="true"></i>'), document.createTextNode('Missing')),
                        $('<span class="hdr-where"></span>').text(headerWhere(field))
                    );
                } else {
                    $item.addClass('is-unprinted');
                    $value.append(document.createTextNode('—'), $('<span class="visually-hidden"></span>').text(' Not printed by ' + data.format.name));
                }

                $list.append($item.append($label, $value));
            });

            $('#headerTitle').text(data.job.job_no);
            // The note is a status line for loading and errors; when the list is shown it is empty
            $('#headerNote').removeClass('is-error').addClass('visually-hidden').text('');
            $('#headerSpinner').addClass('d-none');
            $('#headerRetryWrap').addClass('d-none');
            $('#headerList').empty().append($list).removeClass('d-none');
        }

        // jobId empty hides the block. forBillId is the bill being edited, so what is typed on it is checked too.
        // options.keepOpen leaves the block as it is.
        function loadHeaderCheck(jobId, forBillId, options) {
            var settings = options || {};
            var seq = ++headerSeq;
            applyBilledTypes();

            if (!jobId) {
                hideHeaderCheck();
                return;
            }

            if (!settings.keepOpen) setHeaderOpen(false);
            $('#headerTitle').text(fieldValue('jobNo')); // the title of the block is the job number
            $('#headerCheck').removeClass('d-none');
            $('#headerSpinner').removeClass('d-none');
            $('#headerRetryWrap, #headerList').addClass('d-none');
            $('#headerNote').removeClass('is-error visually-hidden').text('Loading print header details…');

            $.getJSON(jobHeaderUrl, forBillId ? { job_id: jobId, bill_id: forBillId } : { job_id: jobId })
                .done(function(data) {
                    if (seq !== headerSeq) return;
                    renderHeaderCheck(data);
                })
                .fail(function() {
                    if (seq !== headerSeq) return;
                    // A failed load opens the block so the message and "Try again" are seen
                    setHeaderOpen(true);
                    $('#headerSpinner').addClass('d-none');
                    $('#headerNote').removeClass('visually-hidden').addClass('is-error').text('Could not load the print header details.');
                    $('#headerRetryWrap').removeClass('d-none');
                });
        }

        function chargeText(charge) {
            return (charge.head || 'A head that no longer exists') + ' ' + money(charge.amount)
                + (charge.basis_text ? ' ' + charge.basis_text : '')
                + (charge.vat_rate ? ' + VAT ' + charge.vat_rate + '%' : '')
                + (charge.note ? ' (' + charge.note + ')' : '');
        }

        // The "+" of a fixed charge in the rules card: the same button as a job expense has, so one click adds the charge
        // to the bill items (the existing .expense-add-btn handler does it and disables the button once the head is in).
        // A head that is not an active bill head cannot be a bill row, so it gets no button.
        function chargeAddButton(charge) {
            var head = allHeads.find(function(h) {
                return h.id === charge.expense_head_id;
            });

            if (!head) return null;

            var label = 'Add ' + head.name + ' to bill items';

            return $('<button>', {
                'type': 'button',
                'class': 'btn btn-sm btn-outline-success expense-add-btn',
                'data-category-id': head.cat || '',
                'data-head-id': head.id,
                'data-amount': charge.amount,
                'data-note': charge.note || '',
                'data-vat-rate': charge.vat_rate || '',
                'data-add-label': label,
                'title': label,
                'aria-label': label
            }).append($('<i class="fa fa-plus" aria-hidden="true">'));
        }

        function renderBillRules(data) {
            // A rate per container is not a bill amount, so such a customer's charges are added from the Container
            // Charges box only
            var perContainer = (data.charges || []).some(function(charge) {
                return !!charge.basis_text;
            });
            // One list for the three kinds, commission rules first, then fixed charges, then the notes
            var rules = (data.commission || []).map(function(line) {
                return { kind: 'commission', charge: 'Commission rule', applies_when: line.case || '', instruction: line.text };
            }).concat((data.charges || []).map(function(charge) {
                return { kind: 'charge', charge: 'Fixed charges', applies_when: charge.case || '', instruction: chargeText(charge), fixedCharge: perContainer ? null : charge };
            }), (data.rules || []).map(function(rule) {
                return { kind: 'note', charge: rule.charge, applies_when: rule.applies_when, instruction: rule.instruction };
            }));

            if (!data.customer_id) {
                showRulesNote('No customer is linked to this job, so there are no bill rules to show.');
                return;
            }

            if (!rules.length) {
                showRulesNote(data.customer_name + ' has no bill rules. They are added in the customer form.');
                return;
            }

            // The list speaks for itself: the note is kept for screen readers only
            showRulesNote('Bill rules of ' + data.customer_name + ': ' + rules.length + (rules.length === 1 ? ' rule.' : ' rules.'));
            $('#rulesCard').removeClass('d-none');
            $('#rulesNote').addClass('visually-hidden');
            $('#rulesList').attr('aria-label', 'Bill rules of ' + data.customer_name);
            billRules = rules;
            setRulesCount(rules.length);
            $('#rulesFilter').val('');
            $('#rulesFilterWrap').toggleClass('d-none', rules.length <= rulesFilterFrom);
            $('#rulesList').removeClass('d-none');
            renderRuleGroups('');
        }

        // One block per kind and charge, in the order the customer's rules were written: the commission rule, the fixed
        // charges, then the notes (those without a charge first). Rules of the chosen billing case carry a "This case" mark.
        function renderRuleGroups(filter) {
            var term = String(filter || '').trim().toLowerCase();
            var chosenCase = String($('#billingCase').val() || '').trim().toLowerCase();
            var $list = $('#rulesList').empty();
            var groups = [];
            var byCharge = {};

            billRules.filter(function(rule) {
                return !term || [rule.charge, rule.applies_when, rule.instruction].join(' ').toLowerCase().indexOf(term) !== -1;
            }).forEach(function(rule) {
                var charge = String(rule.charge || '').trim();
                var key = rule.kind + '|' + charge;

                if (!byCharge.hasOwnProperty(key)) {
                    byCharge[key] = {
                        kind: rule.kind,
                        charge: charge,
                        rules: []
                    };
                    groups.push(byCharge[key]);
                }

                byCharge[key].rules.push(rule);
            });

            if (!groups.length) {
                $list.append($('<p class="rules-none">').text('No rule matches "' + $('#rulesFilter').val().trim() + '".'));
                return;
            }

            var rank = function(group) {
                return group.kind === 'commission' ? 0 : (group.kind === 'charge' ? 1 : (group.charge === '' ? 2 : 3));
            };

            groups.sort(function(a, b) {
                return rank(a) - rank(b);
            });

            groups.forEach(function(group) {
                var $items = $('<ul class="rule-list">');

                group.rules.forEach(function(rule) {
                    var when = String(rule.applies_when || '').trim();
                    var isThisCase = chosenCase !== '' && when.toLowerCase() === chosenCase;

                    $items.append($('<li class="rule-item">').toggleClass('is-this-case', isThisCase).append(
                        $('<span class="rule-when">').toggleClass('is-always', when === '').append(
                            $('<span class="visually-hidden">').text('When '),
                            document.createTextNode(when || 'Always'),
                            isThisCase ? $('<span class="rule-case-mark">').text('This case') : null
                        ),
                        $('<span class="rule-then">').toggleClass('has-action', !!rule.fixedCharge).append(
                            $('<span class="visually-hidden">').text('Then '),
                            document.createTextNode(rule.instruction),
                            rule.fixedCharge ? chargeAddButton(rule.fixedCharge) : null
                        )
                    ));
                });

                $list.append($('<section class="rule-group">').append(
                    $('<h4 class="rule-group-title">').text(group.charge || 'General'),
                    $items
                ));
            });

            // A charge whose head is already in the bill items starts disabled
            refreshExpenseAddButtons();
        }

        function showExpenseNote(note, options) {
            var settings = options || {};

            $('#expenseNote').text(note).removeClass('d-none').toggleClass('is-error', !!settings.error);
            $('#expenseSpinner').toggleClass('d-none', !settings.loading);
            $('#expenseRetryWrap').toggleClass('d-none', !settings.error);
            $('#expenseList').addClass('d-none').empty();
            $('#expenseTotals').addClass('d-none');
            $('#expenseCount').text('');
            receiptableRows = [];
            $('#expenseToolbar').addClass('d-none');
            showExpenseAddMessage('');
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

            $.getJSON(jobExpensesUrl, { job_id: jobId, bill_id: billId || '' })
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

        // Each expense number opens its view page. A posted expense also shows its voucher in a popup.
        function expenseRefs(group) {
            var $refs = $('<span class="expense-refs">').append('(');

            group.expenses.forEach(function(ref, index) {
                if (index) {
                    $refs.append(', ');
                }

                $refs.append(ref.url ?
                    $('<a>', {
                        'class': 'expense-ref',
                        href: ref.url,
                        target: '_blank',
                        rel: 'noopener',
                        title: 'View job expense ' + ref.expense_no + ' in a new tab',
                        text: ref.expense_no
                    }).prepend($('<i class="fa fa-eye me-1" aria-hidden="true">')) :
                    $('<span>', {
                        'class': 'expense-ref',
                        text: ref.expense_no
                    })
                );

                if (ref.branch) {
                    $refs.append($('<span class="expense-ref-branch">').text(' · ' + ref.branch));
                }

                if (ref.voucher_url) {
                    $refs.append(' ', $('<button>', {
                        'type': 'button',
                        'class': 'btn btn-outline-success expense-voucher-btn btn-view-voucher',
                        'data-url': ref.voucher_url,
                        'title': 'View voucher ' + ref.voucher_no,
                        'aria-label': 'View voucher ' + ref.voucher_no + ' of ' + ref.expense_no
                    }).append($('<i class="fa fa-book me-1" aria-hidden="true">'), 'Voucher'));
                }
            });

            return $refs.append(')');
        }

        function expenseNoteText(notes) {
            return joined(notes, ' · ').slice(0, 255);
        }

        function expenseAddButton(group) {
            var label = group.head === '—' ? 'Add expense to bill items' : 'Add ' + group.head + ' to bill items';

            return $('<button>', {
                'type': 'button',
                'class': 'btn btn-sm btn-outline-success expense-add-btn',
                'data-category-id': group.expense_category_id || '',
                'data-head-id': group.expense_head_id || '',
                'data-amount': group.amount,
                'data-note': expenseNoteText(group.notes),
                // Only a wholly receiptable expense settles it; else the customer format's rule does
                'data-receiptable': group.receiptable && group.amount - group.receiptable_amount <= 0.004 ? 'Yes' : '',
                'data-add-label': label,
                'title': label,
                'aria-label': label
            }).append($('<i class="fa fa-plus" aria-hidden="true">'));
        }

        function expenseCategoryHeading(category) {
            return $('<h4 class="expense-category-heading">').text(category.category);
        }

        function expenseEntry(group) {
            var shown = function(amount) {
                return group.is_approved ? money(amount) : '(' + money(amount) + ')';
            };
            var $head = $('<span class="expense-head">').text(group.head);

            if (group.receiptable) {
                // A partly receiptable row says how much of it is
                var isPartly = group.amount - group.receiptable_amount > 0.004;

                $head.append(' ', $('<span class="expense-tag">').text(isPartly ?
                    'Receipt ' + money(group.receiptable_amount) : 'Receipt'));
            }
            if (!group.is_approved) {
                $head.append(' ', $('<span class="expense-tag is-unapproved">').text(group.status));
            }

            var $title = $('<div class="expense-entry-title">').append($head, ' ', expenseRefs(group));
            var $side = $('<div class="expense-entry-side">');

            group.notes.forEach(function(note) {
                $title.append($('<small class="expense-line-note">').text(note));
            });

            $side.append(expenseAddButton(group));
            $side.append($('<strong class="expense-entry-total">').text(shown(group.amount)));

            return $('<article class="expense-entry">')
                .toggleClass('is-unapproved', !group.is_approved)
                .append($('<div class="expense-entry-head">').append($title, $side));
        }

        function renderJobExpenses(data) {
            if (!data.expenses.length) {
                showExpenseNote('No expense has been entered for this job.');
                return;
            }

            showExpenseNote('');
            $('#expenseNote').addClass('d-none');

            var rowCount = 0;

            data.expenses.forEach(function(category) {
                var $group = $('<div class="expense-category-group">').append(expenseCategoryHeading(category));

                category.rows.forEach(function(row) {
                    $group.append(expenseEntry(row));
                    rowCount++;

                    // A row without a head is left out: it could not be told apart from one already added
                    if (row.is_approved && row.receiptable_amount > 0 && row.expense_head_id) {
                        receiptableRows.push(row);
                    }
                });

                $('#expenseList').append($group);
            });

            $('#expenseList, #expenseTotals').removeClass('d-none');
            $('#expenseCount').text('(' + rowCount + ')');
            $('#expenseTotal').text(money(data.total_approved));
            $('#expenseUnapproved').text(money(data.total_unapproved));
            $('#expenseUnapprovedLine').toggleClass('d-none', !(data.total_unapproved > 0));
            $('#expenseOtherBranch').text(money(data.total_other_branch));
            $('#expenseOtherBranchLine').toggleClass('d-none', !(data.total_other_branch > 0));
            $('#expenseReceiptableTotal').text(money(receiptableRows.reduce(function(sum, row) {
                return sum + row.receiptable_amount;
            }, 0)));
            refreshExpenseAddButtons();
        }

        // ── Customer commission rule ──

        // The commission is the only thing a rule fills in by itself. A number the user typed is never replaced: the rule
        // line offers "Apply rule" for that. The fixed charges are added by the "Add customer charges" button, not here.

        function isAdvanceBill() {
            return $('#billType').val() === 'Advance';
        }

        // Rate modes work the amount out from the rate and the value. The typed modes keep a typed amount and a rate of 0.
        function syncCommissionMode() {
            if (typedCommissionModes.includes($('#commissionOn').val())) {
                $('#commissionRate').attr('readonly', 'readonly').val(0);
                $('#commissionAmount').removeAttr('readonly');
            } else {
                $('#commissionRate').removeAttr('readonly');
                $('#commissionAmount').attr('readonly', 'readonly').val(0);
            }
        }

        function ruleMatchesForm(rule) {
            return $('#commissionOn').val() === rule.commission_on &&
                Math.abs((parseFloat($('#commissionRate').val()) || 0) - rule.commission_rate) < 0.005 &&
                Math.abs((parseFloat($('#commissionAmount').val()) || 0) - rule.commission_amount) < 0.005;
        }

        function applyRule(rule) {
            $('#commissionOn').val(rule.commission_on);
            syncCommissionMode();

            if (typedCommissionModes.includes(rule.commission_on)) {
                $('#commissionAmount').val(Number(rule.commission_amount).toFixed(2));
            } else {
                $('#commissionRate').val(Number(rule.commission_rate).toFixed(2));
            }

            ruleFilled = true;
            recalcAll();
        }

        // Puts the commission back to an empty form when the rule that filled it no longer applies (another job or case, or an Advance bill)
        function undoRuleFill() {
            ruleFilled = false;
            $('#commissionOn').val('ASSESSABLE');
            syncCommissionMode();
            $('#commissionRate').val('');
            recalcAll();
        }

        function showRuleLine(state, text, buttons) {
            var icons = {
                loading: 'fa-spinner fa-spin',
                applied: 'fa-check-circle',
                differs: 'fa-info-circle',
                warning: 'fa-exclamation-triangle',
                error: 'fa-exclamation-circle'
            };
            var settings = buttons || {};

            $('#ruleLine').removeClass('d-none is-loading is-applied is-differs is-warning is-error').addClass('is-' + state);
            $('#ruleLineIcon').attr('class', 'fa rule-line-icon ' + icons[state]);
            $('#ruleLineText').text(text);
            $('#ruleApply').toggleClass('d-none', !settings.apply).attr('aria-label', settings.apply ? 'Apply rule: ' + settings.apply : null);
            $('#ruleRetry').toggleClass('d-none', !settings.retry);
        }

        function hideRuleLine() {
            $('#ruleLine').addClass('d-none');
            $('#ruleLineText').text('');
            $('#ruleApply, #ruleRetry').addClass('d-none');
        }

        // Runs after every answer, bill type change and edit of a commission field. It fills or clears the commission when
        // that is allowed, then says in the rule line what the rule is and whether the form follows it.
        function refreshRule() {
            var rule = suggestion.data && suggestion.data.commission;
            var usable = suggestion.status === 'ready' && !isAdvanceBill() && !!rule && rule.status === 'ready';
            var settled = suggestion.status === 'ready' || suggestion.status === 'idle' || isAdvanceBill();

            if (autoFillRule && !commissionEdited) {
                if (usable && !ruleMatchesForm(rule)) {
                    applyRule(rule);
                } else if (!usable && ruleFilled && settled) {
                    undoRuleFill();
                }
            }

            if (isAdvanceBill() || suggestion.status === 'idle') {
                hideRuleLine();
            } else if (suggestion.status === 'loading') {
                showRuleLine('loading', 'Checking the customer\'s rule.');
            } else if (suggestion.status === 'error') {
                showRuleLine('error', 'Could not load the rule.', { retry: true });
            } else if (!rule || rule.status === 'none') {
                var otherCases = (suggestion.data && suggestion.data.commission_cases) || [];

                // The customer has a commission rule, but only for other cases: say so instead of staying silent
                if (otherCases.length) {
                    showRuleLine('differs', 'No commission rule for ' + ($('#billingCase').val() || 'General') + '. Choose a billing case: ' + otherCases.join(', ') + '.');
                } else {
                    hideRuleLine();
                }
            } else {
                var sentence = (rule.case || 'General') + '. ' + rule.text + '.';

                if (rule.status === 'needs_value') {
                    showRuleLine('warning', 'Rule: ' + sentence + ' It needs the ' + (rule.base === 'ASSESSABLE' ? 'assessable' : 'invoice') + ' value, and this job has none. Set the commission by hand.');
                } else if (rule.status === 'no_band') {
                    showRuleLine('warning', 'Rule: ' + sentence + ' No band of the rule covers ' + money(rule.base_value) + '. Set the commission by hand.');
                } else if (ruleMatchesForm(rule)) {
                    showRuleLine('applied', 'Rule applied: ' + sentence);
                } else {
                    showRuleLine('differs', 'Rule: ' + sentence, { apply: rule.case || 'General' });
                }
            }
        }

        // The case list of the customer. A saved case the customer no longer has stays chosen, so an edit cannot lose it.
        function showCases(cases, chosen) {
            var $select = $('#billingCase');
            var keep = chosen || String($select.val() || '');
            var values = cases.slice();

            if (keep && !values.some(function(value) {
                    return value.toLowerCase() === keep.toLowerCase();
                })) {
                values.push(keep);
            }

            $select.empty().append(new Option(values.length ? 'General' : '—', ''));
            values.forEach(function(value) {
                $select.append(new Option(value, value));
            });
            $select.val(values.filter(function(value) {
                return keep && value.toLowerCase() === keep.toLowerCase();
            })[0] || '').prop('disabled', values.length === 0);
        }

        function resetCases() {
            caseTouched = false;
            $('#billingCase').empty().append(new Option('—', '')).val('').prop('disabled', true);
        }

        function showChargesMessage(message) {
            $('#chargesMessage').toggleClass('d-none', !message).text(message);
        }

        function loadSuggestion() {
            var seq = ++suggestSeq;
            var jobId = $('#jobSelect').val();

            showChargesMessage('');

            if (!jobId) {
                suggestion = { status: 'idle', data: null };
                showCases([]);
                refreshRule();
                refreshCustomerCharges();
                return;
            }

            suggestion = { status: 'loading', data: null };
            refreshRule();
            refreshCustomerCharges();

            $.getJSON(billingSuggestionUrl, {
                    job_id: jobId,
                    bill_type: $('#billType').val() || '',
                    'case': $('#billingCase').val() || '',
                    auto_case: autoFillRule && !caseTouched ? 1 : 0
                })
                .done(function(data) {
                    if (seq !== suggestSeq) return;
                    suggestion = { status: 'ready', data: data };
                    showCases(data.cases || [], data.case);

                    // The rules card marks the rules of the chosen case
                    if (billRules.length) {
                        renderRuleGroups($('#rulesFilter').val());
                    }

                    refreshRule();
                    refreshCustomerCharges();
                })
                .fail(function() {
                    if (seq !== suggestSeq) return;
                    suggestion = { status: 'error', data: null };
                    refreshRule();
                    refreshCustomerCharges();
                });
        }

        // ── Customer fixed charges ──
        // Added only by a button: "Add customer charges", or the one of the Container Charges box for a customer with a
        // charge per container. Choosing a head never fills the customer's amount.

        // The charges of the chosen case that the bill can take: a head turned off is not offered
        function customerCharges() {
            var heads = suggestion.status === 'ready' ? (suggestion.data.heads || []) : [];

            return heads.filter(function(charge) {
                return allHeads.some(function(head) {
                    return head.id === charge.expense_head_id;
                });
            });
        }

        // A charge per container has no amount while the job's container count is unknown
        function pendingCustomerCharges() {
            return customerCharges().filter(function(charge) {
                return charge.amount !== null && !findBillRowByHead(charge.expense_head_id);
            });
        }

        function refreshCustomerCharges() {
            var pending = pendingCustomerCharges().length;

            // The Container Charges box has a button of its own, so this one is for the other customers
            $('#addCustomerCharges').toggleClass('d-none', pricesByContainer() || customerCharges().length === 0).prop('disabled', pending === 0);
            $('#addCustomerChargesLabel').text(pending ? 'Add customer charges (' + pending + ')' : 'Customer charges added');
            renderContainerCharges();
        }

        // A blank VAT % takes the rate of the charges added. A typed one stays.
        function fillVatRate(rate) {
            if (!rate || $.trim($('#vatRate').val()) !== '') return;

            $('#vatRate').val(rate);
            vatChanged();
        }

        // Adds a row for every charge whose head is not in the bill yet. A head already there keeps its amount.
        function addCustomerCharges() {
            var pending = pendingCustomerCharges();
            var skipped = customerCharges().filter(function(charge) {
                return !!findBillRowByHead(charge.expense_head_id);
            }).length;

            if (!pending.length) return;

            var $added = pending.map(function(charge) {
                var head = allHeads.find(function(h) {
                    return h.id === charge.expense_head_id;
                });

                return addExpenseToBill({
                    expense_category_id: head.cat || '',
                    expense_head_id: charge.expense_head_id,
                    amount: charge.amount,
                    note: charge.note || null,
                    apply_vat: charge.vat_rate ? 1 : 0
                });
            });
            var message = 'Added ' + pending.length + ' customer ' + (pending.length === 1 ? 'charge' : 'charges') + '.';
            var charged = pending.find(function(charge) {
                return !!charge.vat_rate;
            });

            fillVatRate(charged && charged.vat_rate);

            if (skipped) {
                message += ' ' + skipped + ' skipped, already in bill items.';
            }

            showChargesMessage(message);
            refreshExpenseAddButtons();
            recalcAll();
            // The clicked button is disabled now, so the focus moves to the first new amount
            $added[0].find('.row-amount').trigger('focus');
        }

        // ── Container charges (context/plans/093) ──
        // On every bill. For a customer with a charge per container: every charge of the chosen case worked out, before
        // any is added. The server does the counting: the page shows it and adds it.

        function pricesByContainer() {
            return suggestion.status === 'ready' && !!suggestion.data.container_pricing && !isAdvanceBill();
        }

        // The one line the box says when it has no charges to list, or '' when it has them
        function containerEmptyText() {
            if (isAdvanceBill()) return 'An advance bill has no charges.';
            if (!$('#jobSelect').val()) return 'Select a job to see its container charges.';
            if (suggestion.status === 'error') return 'Could not load the charges. Press Refresh.';

            return pricesByContainer() ? '' : 'This customer has no charge per container.';
        }

        // Open job is a link only for a job the user may edit. A greyed out one says why on hover.
        function showContainerJobLink(url, why) {
            $('#containerJobLink').toggleClass('disabled', !url).attr({ href: url || null, 'aria-disabled': url ? null : 'true' });
            $('#containerJobWrap').attr('title', url ? null : why);
        }

        function renderContainerCharges() {
            var jobPicked = !!$('#jobSelect').val();

            // While the answer is on its way, or not asked for yet, the box stays as it was with its buttons off, so the
            // form does not jump
            if (suggestion.status === 'loading' || (suggestion.status === 'idle' && jobPicked)) {
                $('#containerRefresh, #addContainerCharges').prop('disabled', true);
                showContainerJobLink(null, 'Loading the job.');
                return;
            }

            var data = suggestion.data;
            var emptyText = containerEmptyText();

            $('#containerRefresh').prop('disabled', !jobPicked);
            showContainerJobLink(jobPicked && data ? data.job_url : null,
                !jobPicked ? 'Select a job first.' : (data && data.job_locked) || 'The job could not be loaded.');

            if (emptyText) {
                $('#containerJobText').text('');
                $('#containerRows').empty();
                $('#containerTableWrap, #containerFoot').addClass('d-none');
                $('#containerNote').removeClass('is-warning').text(emptyText);
                return;
            }

            var charges = customerCharges();
            var chosenCase = String($('#billingCase').val() || '');
            var billVat = $.trim($('#vatRate').val());
            var charged = charges.find(function(charge) {
                return !!charge.vat_rate;
            });
            // The bill's own VAT % when typed, else the one that adding the charges fills in
            var vatRate = billVat !== '' ? parseFloat(billVat) || 0 : (charged ? charged.vat_rate : 0);
            var total = 0;
            var vatBase = 0;
            var uncounted = false;
            var otherRate = false;
            var $rows = $('#containerRows').empty();

            charges.forEach(function(charge) {
                var head = allHeads.find(function(h) {
                    return h.id === charge.expense_head_id;
                });
                var $billRow = findBillRowByHead(charge.expense_head_id);
                var $name = $('<td>').text(head.name);

                if (charge.note) {
                    $name.append($('<span class="text-muted">').text(' (' + charge.note + ')'));
                }

                if ($billRow) {
                    var billed = parseFloat($billRow.find('.row-amount').val()) || 0;
                    var differs = charge.amount !== null && Math.abs(billed - charge.amount) >= 0.005;

                    $name.append(' ', $('<span class="badge">').addClass(differs ? 'bg-warning text-dark' : 'bg-success')
                        .text(differs ? 'In bill: ' + money(billed) : 'In bill'));
                }

                if (charge.basis_text) {
                    $name.append($('<span class="container-basis">').text(charge.basis_text));
                }

                if (charge.amount === null) {
                    uncounted = true;
                } else {
                    total += charge.amount;
                    vatBase += charge.vat_rate ? charge.amount : 0;
                }

                otherRate = otherRate || (!!charge.vat_rate && charge.vat_rate !== vatRate);

                $rows.append($('<tr>').append(
                    $name,
                    $('<td class="num">').text(money(charge.rate)),
                    $('<td class="num">').text(charge.quantity === null ? '—' : charge.quantity),
                    $('<td class="num">').text(charge.amount === null ? '—' : money(charge.amount)),
                    $('<td class="num">').text(charge.vat_rate ? vatRate + '%' : '—')
                ));
            });

            var vatAmount = round2(vatBase * vatRate / 100);
            var note = '';
            var isWarning = false;

            if (!chosenCase && (data.cases || []).length) {
                note = 'Choose the billing case: ' + data.cases.join(', ') + '.';
            } else if (!charges.length) {
                note = 'No customer charge for ' + (chosenCase || 'this bill') + '.';
            }

            if (uncounted) {
                note = 'This job has no container lines, so the charges per container are not added. Add the lines on the job, then press Refresh.';
                isWarning = true;
            } else if (otherRate) {
                note = 'A bill takes one VAT %, here ' + vatRate + '%. Some charges are saved with another rate.';
                isWarning = true;
            }

            $('#containerJobText').text('Job: ' + (data.container_text || 'no container lines'));
            $('#containerNote').toggleClass('is-warning', isWarning).text(note);
            $('#containerTableWrap, #containerFoot').toggleClass('d-none', !charges.length);
            $('#containerTotal').text(money(total) + (vatAmount ? ' + VAT ' + money(vatAmount) + ' = ' + money(total + vatAmount) : ''));

            var pending = pendingCustomerCharges().length;

            $('#addContainerCharges').prop('disabled', pending === 0).text(pending ? 'Add ' + pending + ' to bill' : 'Nothing to add');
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
                roundedBillTypes = [];
                advanceState = emptyAdvance('idle');
                renderAdvance();
                return;
            }

            advanceState = emptyAdvance('loading');
            renderAdvance();

            $.getJSON(advanceInfoUrl, { job_id: jobId, bill_id: billId || '' })
                .done(function(d) {
                    if (seq !== advanceSeq) return;
                    billFormat = d.bill_format || null;
                    roundedBillTypes = d.round_bill_types || [];
                    showFormatPreview(true);
                    refreshReceiptDefaults();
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
                    recalcAll(); // the customer's bill format decides the Less E-Payment row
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
                } else if (!s.customerId && value - s.available > 0.004) {
                    error = 'No customer advance is available for this job.';
                } else if (value - Math.max(net, 0) > 0.004) {
                    // A linked customer's advance has no limit: these two only say what saving it does
                    warning = warning || 'BDT ' + money(value - Math.max(net, 0)) +
                        ' more than the bill. Due will be negative.';
                } else if (value - s.available > 0.004) {
                    warning = warning || 'BDT ' + money(value - s.available) +
                        ' more than the recorded advance. Enter the bank receipt later.';
                } else if (advanceCap() > 0) {
                    hint = 'Recorded advance usable on this bill: BDT ' + money(advanceCap()) + '.';
                } else {
                    hint = s.customerId && s.available <= 0 ?
                        'No advance is recorded. You can still enter the amount collected.' :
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

        // The items are in blocks by category (context/plans/140)
        var headPageSize = 50;
        var ePaymentShown = false; // while the Less E-Payment row is worked out, its head is not offered
        var offeredCategories = []; // what "Add category" lists: {key, id, name}, one for each name
        var categoryNames = {};
        allCategories.forEach(function(category) {
            categoryNames[category.id] = category.name;
        });

        function billRows() {
            return $('#rowsTable tr.bill-row');
        }

        function billBlocks() {
            return $('#rowsTable tbody.bill-block');
        }

        // Categories of one name share a block, as the print joins them by name
        function categoryKey(name) {
            return $.trim(name || '').toUpperCase();
        }

        function findBlock(key) {
            return billBlocks().filter(function() {
                return $(this).attr('data-key') === key;
            });
        }

        function templateElement(id, selector) {
            return $(document.getElementById(id).content.querySelector(selector).cloneNode(true));
        }

        // The block of a category, made at the end of the list when the bill has none yet
        function ensureBlock(categoryId) {
            var name = $.trim(categoryNames[categoryId] || '');
            var key = categoryKey(name);
            var $block = findBlock(key);

            if ($block.length) return $block;

            var offered = offeredCategories.find(function(category) {
                return category.key === key;
            });

            $block = templateElement('blockTemplate', 'tbody');
            // A row added in the block takes the offered category of its name, else the one that made the block
            $block.attr({ 'data-key': key, 'data-category-id': offered ? offered.id : (categoryId || '') });
            $block.find('.block-title').text(name || 'No category');
            $('#rowsTable').append($block);

            if (key) {
                var $adder = $block.find('.head-adder').attr('aria-label', 'Add a head to ' + name);

                initHeadSearch($adder, 'Search a head to add to ' + name + '…', function() {
                    return $block.attr('data-category-id');
                });
            } else {
                $block.find('.block-add').remove();
            }

            refreshCategoryPicker();

            return $block;
        }

        // "Add category" lists the categories that are not on the bill yet
        function refreshCategoryPicker() {
            var $picker = $('#addCategory');
            $picker.find('option[value!=""]').remove();

            offeredCategories.forEach(function(category) {
                if (!findBlock(category.key).length) {
                    $picker.append(new Option(category.name, category.id));
                }
            });

            $picker.val('').trigger('change.select2');
        }

        function initCategoryPicker() {
            var $picker = $('#addCategory');

            $picker.find('option[value!=""]').each(function() {
                var name = $.trim(this.text);
                var key = categoryKey(name);
                var listed = offeredCategories.some(function(category) {
                    return category.key === key;
                });

                if (!listed) {
                    offeredCategories.push({ key: key, id: parseInt(this.value, 10), name: name });
                }
            });

            $picker.select2({ theme: 'bootstrap-5', width: '100%', placeholder: 'Search a category to add…' });
            refreshCategoryPicker();

            $picker.on('select2:select', function(e) {
                var $block = ensureBlock(e.params.data.id);
                refreshBlocks();
                refreshItemsState();

                // After Select2 has closed this list and taken the focus back
                setTimeout(function() {
                    $block.find('.head-adder').select2('open');
                }, 10);
            });
        }

        function focusCategoryPicker() {
            $('#addCategory').next('.select2').find('.select2-selection').trigger('focus');
        }

        // The head search of a block's foot and of a row: one list, from the heads the page already holds. A select
        // holds only the heads chosen in it.
        function initHeadSearch($select, placeholder, categoryId) {
            QuickExpenseHead.init($select, {
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: placeholder,
                ajax: {
                    transport: function(params, success) {
                        success(headResults($select, params.data));
                    }
                },
                templateResult: headResult,
                // The mark comes first in the closed box, so a long head name does not cut it off
                templateSelection: function(option) { return headLabel(option, true); }
            }, categoryId, addQuickHead);
        }

        // The Move button of a row: a Select2 that shows only its icon
        function initMoveSelect($row) {
            var $select = $row.find('.move-row');

            $select.select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'Move to another category',
                dropdownCssClass: 'move-dropdown',
                templateSelection: function() {
                    return $('<i class="fa fa-exchange-alt" aria-hidden="true"></i>');
                }
            });

            $select.next('.select2').find('.select2-selection')
                .removeAttr('aria-labelledby')
                .attr({ title: 'Move to another category', 'aria-label': 'Move to another category' });
        }

        function initRowSelects($row) {
            initMoveSelect($row);
            initHeadSearch($row.find('.head-select'), 'Search a head…', function() {
                return $row.find('.row-category').val();
            });
        }

        // Head id to the name of the block it is in, for every row but the one being searched
        function headsOnBill($except) {
            var used = {};

            billRows().each(function() {
                var headId = rowHead($(this));

                if (headId && !$(this).find('.head-select').is($except)) {
                    used[headId] = $(this).closest('tbody').find('.block-title').text();
                }
            });

            return used;
        }

        // The block's own category first, then every other category's heads under its name
        function headResults($select, params) {
            var key = $select.closest('tbody').attr('data-key');
            var search = $.trim(params.term || '').toUpperCase();
            var page = params.page || 1;
            var matches = allHeads.map(function(head) {
                return {
                    head: head,
                    group: $.trim(categoryNames[head.cat] || '') || 'No category',
                    own: categoryKey(categoryNames[head.cat]) === key
                };
            }).filter(function(match) {
                return !search || match.head.name.toUpperCase().indexOf(search) !== -1 ||
                    match.group.toUpperCase().indexOf(search) !== -1;
            }).sort(function(a, b) {
                return (b.own - a.own) || a.group.localeCompare(b.group);
            });
            var end = Math.min(page * headPageSize, matches.length);
            var used = headsOnBill($select);
            var results = page === 1 ? [{ id: QuickExpenseHead.ADD_NEW, text: QuickExpenseHead.LABEL }] : [];

            for (var i = (page - 1) * headPageSize; i < end; i++) {
                var head = matches[i].head;

                // A heading once, where its category starts, also across two pages
                if (i === 0 || matches[i - 1].group !== matches[i].group) {
                    results.push({ id: 'group-' + i, text: matches[i].group, heading: true, disabled: true });
                }

                results.push({
                    id: head.id,
                    text: head.name,
                    usedIn: used[head.id],
                    disabled: used[head.id] !== undefined || (ePaymentShown && head.id === lessEPaymentHeadId)
                });
            }

            return { results: results, pagination: { more: end < matches.length } };
        }

        function headResult(option) {
            if (option.heading) return $('<span class="head-heading">').text(option.text);
            if (option.usedIn === undefined) return headLabel(option, false);

            var label = headLabel(option, false);

            return $('<span>').append(
                typeof label === 'string' ? document.createTextNode(label) : label,
                $('<span class="head-used">').text(' · already in ' + option.usedIn)
            );
        }

        // Chooses a head in a row
        function setRowHead($row, headId) {
            var head = findById(allExpenseHeads, headId);

            if (!head) return;

            var $select = $row.find('.head-select');
            $select.find('option').filter(function() {
                return this.value === String(head.id);
            }).remove();
            $select.append(new Option(head.name, head.id, true, true));
        }

        // A head used under another category than its own says which
        function showHeadSource($row) {
            var head = findById(allExpenseHeads, rowHead($row));
            var own = head ? $.trim(categoryNames[head.cat] || '') : '';
            var elsewhere = own !== '' && categoryKey(own) !== $row.closest('tbody').attr('data-key');

            $row.find('.head-from').toggleClass('d-none', !elsewhere).text(elsewhere ? own : '')
                .attr('title', elsewhere ? 'A head of ' + own : null);
        }

        // A head picked in a block's search, as a new row of that block
        function addHeadToBlock(categoryId, headId) {
            var $row = addRow({ expense_category_id: categoryId, expense_head_id: headId });
            applyHeadAmount($row);
            refreshExpenseAddButtons();
            recalcAll();

            return $row;
        }

        function focusAmount($row) {
            $row.find('.row-amount').trigger('focus').trigger('select');
        }

        // Puts a row in another category's block
        function moveRow($row, categoryId) {
            var $block = ensureBlock(categoryId);

            $row.find('.row-category').val($block.attr('data-category-id'));
            $block.find('.block-add').before($row);

            if ($row.find('.row-receiptable').data('auto')) setReceiptDefault($row);

            showHeadSource($row);
            reindex();
            recalcAll();
        }

        // Where a row can move to: the offered categories and the ones already on the bill
        function moveTargets(currentKey) {
            var targets = offeredCategories.slice();

            billBlocks().each(function() {
                var key = $(this).attr('data-key');
                var listed = targets.some(function(category) {
                    return category.key === key;
                });

                if (key && !listed) {
                    targets.push({ key: key, id: $(this).attr('data-category-id'), name: $(this).find('.block-title').text() });
                }
            });

            return targets.filter(function(category) {
                return category.key !== currentKey;
            });
        }

        // Each block's line count and total, and the remove button of an empty one
        function refreshBlocks() {
            billBlocks().each(function() {
                var $block = $(this);
                var $lines = $block.find('tr.bill-row, tr.epayment-row');
                var total = 0;

                $lines.find('.row-amount, .epayment-amount').each(function() {
                    total += round2(parseFloat($(this).val()) || 0);
                });

                $block.find('.block-count').text($lines.length + ($lines.length === 1 ? ' item' : ' items'));
                $block.find('.block-total').text(money(total));
                $block.find('.remove-block').toggleClass('d-none', $lines.length > 0);
            });
        }

        // A head just added: found by every head search, and put where the popup was opened from, in the block of
        // the category chosen in the popup
        function addQuickHead(head, $select) {
            var entry = { id: head.id, name: head.name, cat: head.category_id, amount: head.amount };
            if (!findById(allHeads, head.id)) allHeads.push(entry);
            if (!findById(allExpenseHeads, head.id)) allExpenseHeads.push(entry);

            var $block = $select.closest('tbody');
            var sameBlock = categoryKey(categoryNames[head.category_id]) === $block.attr('data-key');
            var $row = $select.hasClass('head-adder') ? null : $select.closest('tr');
            var $existing = findBillRowByHead(head.id);

            if ($existing && !($row && $existing.is($row))) {
                showChargesMessage(head.name + ' is already in the bill items.');
                return;
            }

            if (!$row) {
                var $added = addHeadToBlock(sameBlock ? $block.attr('data-category-id') : head.category_id, head.id);

                // The popup hands the focus back to the search it came from: the new amount takes it after that
                $('#quickHeadModal').one('hidden.bs.modal', function() {
                    focusAmount($added);
                });
                return;
            }

            if (!sameBlock) moveRow($row, head.category_id);

            setRowHead($row, head.id);
            $select.trigger('change');
        }

        // A head's name, with a mark when it is Customs Duty or Less E-Payment
        function headLabel(option, markFirst) {
            var id = parseInt(option.id, 10);
            var mark = null;

            if (lessEPaymentHeadId && id === lessEPaymentHeadId) {
                mark = { text: 'Less E-Payment', css: 'bg-info text-dark' };
            } else if (customsDutyHeadId && id === customsDutyHeadId) {
                mark = { text: 'Customs Duty', css: 'bg-warning text-dark' };
            }

            if (!mark) return option.text;

            var $badge = $('<span class="badge">').addClass(mark.css).text(mark.text);
            var $name = $('<span>').text(option.text);

            return $('<span>').append(markFirst ? [$badge, ' ', $name] : [$name, ' ', $badge]);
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
            // The print pages read the saved bill, so a click asks first where the form holds something else
            // (context/plans/143). The form is read before the first thing done on the page: what the page fills in
            // by itself while loading is not the user's change.
            if (billId) {
                var formBefore = null;
                var keepForm = function() {
                    if (formBefore === null) {
                        formBefore = $('#billForm').serialize();
                    }
                };
                document.addEventListener('pointerdown', keepForm, true);
                document.addEventListener('keydown', keepForm, true);

                $('.js-bill-print').on('click', function(e) {
                    // After a failed save the form already holds values the bill does not have
                    var changed = @json(session()->hasOldInput()) || (formBefore !== null && formBefore !== $('#billForm').serialize());
                    if (!changed) {
                        return;
                    }

                    e.preventDefault();
                    var url = this.href;
                    Swal.fire({
                        icon: 'warning',
                        text: 'Unsaved changes are not printed. Print the saved bill?',
                        showCancelButton: true,
                        confirmButtonText: 'Print saved bill',
                        // Opened inside the click, so the browser does not block the new tab
                        preConfirm: function() {
                            window.open(url, '_blank', 'noopener');
                        }
                    });
                });
            }

            // Optional, so the choice can be cleared (context/plans/142)
            $('#bankFundId').select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'Select bank account',
                allowClear: true
            });

            // Job No Select2 AJAX
            $('#jobSelect').select2({
                theme: 'bootstrap-5',
                placeholder: 'Enter min 3 characters...',
                minimumInputLength: 3,
                language: {
                    noResults: () => @json($noJobText)
                },
                ajax: {
                    url: @json(route('chevron.cnf.bills.search-jobs')),
                    dataType: 'json',
                    delay: 300,
                    data: d => ({
                        q: d.term,
                        bill_id: billId || ''
                    }),
                    processResults: d => ({
                        results: d
                    }),
                },
            }).on('select2:select', function(e) {
                var d = e.params.data;
                $('#jobNo').val(d.job_no || '');
                $('#assessableValue').val(d.assessable_value || '');
                $('#invoiceValueBdt').val(d.invoice_value_bdt || '');
                $('#advanceAmount').val('0.00'); // advance belongs to the previous job's customer
                loadBillRules(d.id);
                loadHeaderCheck(d.id, null);
                resetCases(); // the new job's customer has its own cases
                loadSuggestion();
                loadJobExpenses(d.id);
                billFormat = null; // the previous customer's; loadAdvance brings the new one
                roundedBillTypes = [];
                showFormatPreview(false);
                loadAdvance(d.id);
                recalcAll();
            });

            $('#expenseRetry').on('click', function() {
                loadJobExpenses($('#jobSelect').val());
            });

            $('#rulesToggle').on('click', function() {
                setRulesOpen($(this).attr('aria-expanded') !== 'true');
            });

            $('#rulesRetry').on('click', function() {
                loadBillRules($('#jobSelect').val());
            });

            $('#headerToggle').on('click', function() {
                setHeaderOpen($(this).attr('aria-expanded') !== 'true');
            });

            $('#headerRetry').on('click', function() {
                // A failed load opened the block; it stays open so the list is seen when the retry works
                loadHeaderCheck($('#jobSelect').val(), billId, {
                    keepOpen: true
                });
            });

            $('#rulesFilter').on('input', function() {
                renderRuleGroups($(this).val());
            }).on('keydown', function(e) {
                // Enter in the filter must not save the bill
                if (e.key === 'Enter') {
                    e.preventDefault();
                }
            });

            $(document).on('click', '.expense-add-btn', function() {
                var $button = $(this);
                var headId = $button.attr('data-head-id') || '';
                var $existing = findBillRowByHead(headId);

                if ($existing) {
                    showExpenseAddMessage('This expense head is already added to bill items.', true);
                    $existing.find('.head-select').trigger('focus');
                    return;
                }

                var $row = addExpenseToBill({
                    expense_category_id: $button.attr('data-category-id') || '',
                    expense_head_id: headId,
                    amount: $button.attr('data-amount'),
                    note: $button.attr('data-note') || null,
                    receiptable: $button.attr('data-receiptable') || null,
                    apply_vat: $button.attr('data-vat-rate') ? 1 : 0
                });
                fillVatRate($button.attr('data-vat-rate'));
                showExpenseAddMessage('');
                refreshExpenseAddButtons();
                recalcAll();
                $row.find('.row-amount').trigger('focus');
            });

            $('#addReceiptable').on('click', addAllReceiptable);

            initCategoryPicker();

            // A new bill starts without a row
            existingRows.forEach(function(r) {
                addRow(r);
            });
            refreshItemsState();
            $(document).on('input change', '#rowsTable .bill-row :input', refreshItemsState);

            // With jQuery 3.7 this Select2 does not always focus its search box by itself
            $(document).on('select2:open', '#addCategory, .head-adder, .head-select, .move-row', function() {
                var field = document.querySelector('.select2-container--open .select2-search__field');
                if (!field) return;

                if ($(this).is('.move-row')) field.placeholder = 'Search a category…';
                field.focus();
            });

            $('#rowsTable').on('select2:select', '.head-adder', function(e) {
                var $adder = $(this);
                var $row = addHeadToBlock($adder.closest('tbody').attr('data-category-id'), e.params.data.id);

                // The box is ready for the next head
                $adder.val('').trigger('change');
                // After Select2 has closed the list and taken the focus back
                setTimeout(function() {
                    focusAmount($row);
                }, 10);
            });

            // Enter never saves the bill from an item row. From Amount or Note it goes on to the block's next head.
            $('#rowsTable').on('keydown', 'input, select', function(e) {
                if (e.key !== 'Enter') return;

                e.preventDefault();

                var $adder = $(this).closest('tbody').find('.head-adder');

                if ($adder.length && $(this).is('.row-amount, .row-note')) {
                    setTimeout(function() {
                        $adder.select2('open');
                    }, 0);
                }
            });

            // The list is made when it opens: the categories on the bill change as lines are added
            $('#rowsTable').on('select2:opening', '.move-row', function() {
                var $select = $(this);
                $select.find('option[value!=""]').remove();

                moveTargets($select.closest('tbody').attr('data-key')).forEach(function(category) {
                    $select.append(new Option(category.name, category.id));
                });
                $select.val('');
            });

            $('#rowsTable').on('select2:select', '.move-row', function(e) {
                var $select = $(this);
                var categoryId = e.params.data.id;

                // After Select2 has closed the list
                setTimeout(function() {
                    $select.val('').trigger('change.select2');
                    moveRow($select.closest('tr'), categoryId);
                    $select.next('.select2').find('.select2-selection').trigger('focus');
                }, 10);
            });

            $(document).on('click', '.remove-block', function() {
                $(this).closest('tbody').remove();
                refreshCategoryPicker();
                refreshItemsState();
                focusCategoryPicker();
            });

            // Remove row, the last one too. Its block stays, empty, until it is removed.
            $(document).on('click', '.remove-row', function() {
                var $row = $(this).closest('tr');
                var $block = $row.closest('tbody');
                var at = billRows().index($row);

                $row.remove();
                reindex();
                // The sum of removed rows must not be saved as a typed sub total by mistake
                if (!billRows().length) {
                    $('#subTotal').val('0.00');
                }
                showExpenseAddMessage('');
                refreshExpenseAddButtons();
                recalcAll();

                // The clicked button is gone, so the focus moves to the row now in its place, or to the empty block
                var $rows = billRows();

                if ($rows.length) {
                    $rows.eq(Math.min(at, $rows.length - 1)).find('.remove-row').trigger('focus');
                } else {
                    $block.find('.remove-block').trigger('focus');
                }
            });

            // Amount typed → recalc; it is no longer a head's default
            $(document).on('input', '.row-amount', function() {
                $(this).data('isDefault', false);
                recalcAll();
                renderContainerCharges();
            });

            // Sub total typed on a bill without rows
            $('#subTotal').on('input', recalcAll);

            $('#vatRate').on('input', vatChanged);
            $(document).on('change', '.row-vat', vatChanged);

            // Commission rate / on change
            $('#commissionRate, #commissionOn').on('input change', recalcAll);
            $('#commissionOn').on('change', function() {
                syncCommissionMode();
                recalcAll();
            });
            $('#commissionAmount').on('input', recalcAll);

            // The user's own typing in a commission field stops the rule from filling it. Registered after the
            // handlers above, so the amount is already worked out when the rule line compares it.
            $('#commissionOn, #commissionRate, #commissionAmount').on('input change', function(e) {
                if (!e.originalEvent) return;

                commissionEdited = true;
                ruleFilled = false;
                refreshRule();
            });

            // FCL and LCL are cases of the C&F bill: a case the page picked goes, and is picked again for the new type
            $('#billType').on('change', function() {
                if (autoFillRule && !caseTouched) {
                    $('#billingCase').val('');
                    loadSuggestion();
                } else {
                    refreshRule();
                    refreshCustomerCharges();
                }
                recalcAll(); // the type decides whether the amount is rounded
            });
            $('#billingCase').on('change', function(e) {
                // Only the user's own choice stops the page from picking the case
                if (e.originalEvent) {
                    caseTouched = true;
                }

                loadSuggestion();

                if (billRules.length) {
                    renderRuleGroups($('#rulesFilter').val());
                }
            });
            $('#ruleRetry').on('click', loadSuggestion);
            $('#ruleApply').on('click', function() {
                var rule = suggestion.data && suggestion.data.commission;

                if (!rule || rule.status !== 'ready') return;

                commissionEdited = false;
                applyRule(rule);
                refreshRule();
                // The clicked button is gone once the rule is applied, so the focus moves to the field it filled
                $('#commissionOn').trigger('focus');
            });
            $('#addCustomerCharges').on('click', addCustomerCharges);
            $('#addContainerCharges').on('click', addCustomerCharges);
            // The job may have been changed in the other tab
            $('#containerRefresh').on('click', function() {
                if (autoFillRule && !caseTouched) {
                    $('#billingCase').val('');
                }

                loadSuggestion();
            });

            // Less duty, income tax, advance change
            $('#lessDutyTax, #incomeTax, #advanceAmount').on('input', recalcAll);

            // Advance: quick fills, block submit on an error. A linked customer's amount is kept as typed; only a
            // job with no customer is limited on blur.
            $('#useJobAdvance').on('click', function() {
                setAdvance(Math.min(advanceState.jobAdvance, advanceCap()));
            });
            $('#useMaxAdvance').on('click', function() {
                setAdvance(advanceCap());
            });
            $('#advanceAmount').on('change', function() {
                var value = parseFloat($(this).val()) || 0;
                var cap = advanceState.available;

                if (advanceState.status === 'ready' && !advanceState.customerId && value - cap > 0.004) {
                    $(this).val(cap.toFixed(2));
                    recalcAll();
                    validateAdvance('Limited to BDT ' + money(cap) + ', the most this bill can use.');
                }
            });
            $('#billForm').on('submit', function(e) {
                if (!hasBillItem() && !hasSubTotalOnly()) {
                    e.preventDefault();

                    if (billRows().length) {
                        $('#rowsError').removeClass('d-none');
                        $('#rowsErrorText').text('Add at least one bill item before saving.');
                        focusCategoryPicker();
                    } else {
                        showSubTotalError('Add a bill item or enter the sub total.');
                        $('#subTotal').trigger('focus');
                    }
                } else if (!validateVat()) {
                    e.preventDefault();
                    $('#vatRate').trigger('focus');
                } else if (!validateAdvance()) {
                    e.preventDefault();
                    $('#advanceAmount').trigger('focus');
                } else {
                    // One save only: a second click would be refused as "already billed" by the first one
                    setSaving(true);
                }
            });

            // The browser's Back button can bring the page back with Save still disabled
            $(window).on('pageshow', function(e) {
                if (e.originalEvent.persisted) setSaving(false);
            });

            function setSaving(saving) {
                var $save = $('#billForm button[type="submit"]').prop('disabled', saving).attr('aria-busy', saving);
                $save.find('i').toggleClass('fa fa-save', !saving).toggleClass('spinner-border spinner-border-sm', saving);
            }

            // A value picked by hand stays when the customer's format changes
            $(document).on('change', '.row-receiptable', function() {
                $(this).data('auto', false);
            });

            // Head select → fill default amount and Receipt value
            $(document).on('change', '.head-select', function() {
                setReceiptDefault($(this).closest('tr'));
                applyHeadAmount($(this).closest('tr'));
                showHeadSource($(this).closest('tr'));
                refreshExpenseAddButtons();
                recalcAll(); // a row that became or stopped being Customs Duty changes the Less E-Payment row
            });

            refreshExpenseAddButtons();
            recalcAll();
            loadBillRules($('#jobSelect').val());
            loadHeaderCheck($('#jobSelect').val(), billId);
            loadSuggestion();
            loadJobExpenses($('#jobSelect').val());
            loadAdvance($('#jobSelect').val());
        });

        function isBlankBillRow($row) {
            return !$row.find('.row-category').val() &&
                !$row.find('.head-select').val() &&
                (parseFloat($row.find('.row-amount').val()) || 0) === 0 &&
                !String($row.find('.row-note').val() || '').trim();
        }

        // A bill without any row is saved by its typed sub total
        function hasSubTotalOnly() {
            return !billRows().length && (savedAtZero || (parseFloat($('#subTotal').val()) || 0) > 0);
        }

        // An empty message clears the error
        function showSubTotalError(message) {
            $('#subTotalFeedback').text(message).toggleClass('d-none', !message);
            $('#subTotal').toggleClass('is-invalid', !!message).attr('aria-invalid', message ? 'true' : 'false');
        }

        // Saving needs one row that is not blank, or a sub total without rows: the same rule as the server
        function hasBillItem() {
            return billRows().toArray().some(function(row) {
                return !isBlankBillRow($(row));
            });
        }

        // Without a block the card says how to add one, and the save error goes once there is an item
        function refreshItemsState() {
            $('#rowsEmpty').toggleClass('d-none', billBlocks().length > 0);

            if (hasBillItem()) {
                $('#rowsError').addClass('d-none');
            }
        }

        function findById(items, id) {
            return items.find(function(item) {
                return String(item.id) === String(id);
            });
        }

        function showExpenseAddMessage(message, isError) {
            var $message = $('#expenseAddMessage');

            if (!message) {
                $message.addClass('d-none').removeClass('is-error').attr('role', 'status').text('');
                return;
            }

            $message.removeClass('d-none').toggleClass('is-error', !!isError)
                .attr('role', isError ? 'alert' : 'status')
                .text(message);
        }

        function findBillRowByHead(headId) {
            if (!headId) return null;

            var found = null;

            billRows().each(function() {
                if (rowHead($(this)) === String(headId)) {
                    found = $(this);
                    return false;
                }
            });

            return found;
        }

        function refreshExpenseAddButtons() {
            $('.expense-add-btn').each(function() {
                var $button = $(this);
                var headId = $button.attr('data-head-id') || '';
                var label = $button.attr('data-add-label') || 'Add expense to bill items';
                var duplicate = !!findBillRowByHead(headId);
                var text = duplicate ? 'Already added to bill items' : label;

                $button.prop('disabled', duplicate).attr('title', text).attr('aria-label', text);
            });

            refreshReceiptableToolbar();
            refreshCustomerCharges();
        }

        // Receiptable rows whose head is not in the bill items yet
        function pendingReceiptableRows() {
            return receiptableRows.filter(function(row) {
                return !findBillRowByHead(row.expense_head_id);
            });
        }

        function refreshReceiptableToolbar() {
            var pending = pendingReceiptableRows().length;

            $('#expenseToolbar').toggleClass('d-none', receiptableRows.length === 0);
            $('#addReceiptable').prop('disabled', pending === 0);
            $('#addReceiptableLabel').text(pending ? 'Add all receiptable (' + pending + ')' : 'All receiptable added');
        }

        // Puts a job expense or a customer charge on a new row of its category's block
        function addExpenseToBill(data) {
            return addRow(data);
        }

        // Adds the receiptable part of every pending row. A head already in the bill keeps its typed amount.
        function addAllReceiptable() {
            var pending = pendingReceiptableRows();
            var skipped = receiptableRows.length - pending.length;

            if (!pending.length) return;

            var $added = pending.map(function(row) {
                return addExpenseToBill({
                    expense_category_id: row.expense_category_id || '',
                    expense_head_id: row.expense_head_id,
                    amount: row.receiptable_amount,
                    note: expenseNoteText(row.receiptable_notes) || null,
                    receiptable: 'Yes'
                });
            });
            var message = 'Added ' + pending.length + ' receiptable ' + (pending.length === 1 ? 'item' : 'items') + '.';

            if (skipped) {
                message += ' ' + skipped + ' skipped, already in bill items.';
            }

            showExpenseAddMessage(message);
            refreshExpenseAddButtons();
            recalcAll();
            // The clicked button is disabled now, so the focus moves to the first new amount
            $added[0].find('.row-amount').trigger('focus');
        }

        // A row at the end of its category's block
        function addRow(data) {
            var $block = ensureBlock(data.expense_category_id);
            var $row = templateElement('rowTemplate', 'tr');
            var $foot = $block.find('.block-add');

            if ($foot.length) {
                $foot.before($row);
            } else {
                $block.append($row);
            }

            $row.find('.row-category').val(data.expense_category_id || '');
            setRowHead($row, data.expense_head_id);
            if (data.amount !== undefined) {
                $row.find('.row-amount').val(data.amount);
            }
            $row.find('.row-note').val(data.note);
            // true from a saved bill, "1" from the old input of a failed save
            $row.find('.row-vat').prop('checked', !!Number(data.apply_vat));
            // A saved, typed or job expense value is kept; any other row takes the format's rule
            if (data.receiptable) {
                $row.find('.row-receiptable').val(data.receiptable).data('auto', false);
            } else {
                setReceiptDefault($row);
            }
            showHeadSource($row);
            reindex();
            initRowSelects($row);

            return $row;
        }

        function setReceiptDefault($row) {
            var rule = receiptRules[billFormat] || { default: 'No', headIds: [], exceptHeadIds: [], categoryIds: [] };
            var other = rule.default === 'Yes' ? 'No' : 'Yes';
            var headId = parseInt(rowHead($row), 10);
            var categoryId = parseInt($row.find('.row-category').val(), 10);
            // As the saved item is judged: by the head's name, or the category it is billed under
            var matched = rule.exceptHeadIds.indexOf(headId) === -1 &&
                (rule.headIds.indexOf(headId) !== -1 || rule.categoryIds.indexOf(categoryId) !== -1);

            $row.find('.row-receiptable')
                .val(matched ? other : rule.default)
                .data('auto', true);
        }

        function refreshReceiptDefaults() {
            billRows().each(function() {
                if ($(this).find('.row-receiptable').data('auto')) setReceiptDefault($(this));
            });
        }

        function numberRows() {
            $('#rowsTable .sl-no').each(function(i) {
                $(this).text(i + 1);
            });
        }

        function reindex() {
            billRows().each(function(i) {
                $(this).find('[name]').each(function() {
                    $(this).attr('name', $(this).attr('name').replace(/rows\[\d+\]/, 'rows[' + i + ']'));
                });
            });
            numberRows();
            // Every added or removed row passes through here
            refreshItemsState();
        }

        // The head chosen in a row. Read from the option itself: val() gives nothing while that option is disabled.
        function rowHead($tr) {
            var select = $tr.find('.head-select')[0];

            return select && select.selectedIndex >= 0 ? select.options[select.selectedIndex].value : '';
        }

        function incomeTaxChanged(incomeTax) {
            return Math.abs(incomeTax - openedIncomeTax) >= 0.005;
        }

        // Keeps the Less E-Payment row under the last Customs Duty row, and gives its amount: 0 when there is no row.
        // The same rule as the save (LessEPayment on the server).
        function syncEPaymentRow(incomeTax) {
            var $dutyRows = billRows().filter(function() {
                return !!customsDutyHeadId && String($(this).find('.head-select').val() || '') === String(customsDutyHeadId);
            });
            var duty = 0;
            var $row = $('#rowsTable .epayment-row');

            $dutyRows.find('.row-amount').each(function() {
                duty += parseFloat($(this).val()) || 0;
            });

            var $typed = billRows().filter(function() {
                return !!lessEPaymentHeadId && rowHead($(this)) === String(lessEPaymentHeadId);
            });

            var changed = incomeTaxChanged(incomeTax);
            var auto = changed && billFormat === ePaymentFormat && !!lessEPaymentHeadId && incomeTax > 0 && duty > 0;
            var saved = !changed && savedEPaymentAmount !== null && duty > 0; // shown as saved, not worked out
            var shown = auto || saved;

            // While the row is worked out, one typed by hand is replaced, as the save does, and cannot be picked
            if (lessEPaymentHeadId && shown && $typed.length) {
                $typed.remove();
                reindex();
            }

            ePaymentShown = !!lessEPaymentHeadId && shown;

            if (!shown) {
                if ($row.length) {
                    $row.remove();
                    numberRows();
                }
                return 0;
            }

            if (!$row.length) {
                $row = $(document.getElementById('ePaymentRowTemplate').content.cloneNode(true).querySelector('tr'));
            }

            if (!$dutyRows.last().next().is($row)) {
                $dutyRows.last().after($row);
                numberRows();
            }

            // It sits under the duty, and prints under its own head's category
            var own = $.trim($row.attr('data-category') || '');
            var elsewhere = own !== '' && categoryKey(own) !== $row.closest('tbody').attr('data-key');
            $row.find('.head-from').toggleClass('d-none', !elsewhere).text(elsewhere ? 'Prints under ' + own : '');

            var amount = saved ? savedEPaymentAmount : -Math.round((duty + incomeTax) * 100) / 100;
            $row.find('.epayment-amount').val(amount.toFixed(2));

            return amount;
        }

        // Without this line a Beximco bill with no Customs Duty row would get no Less E-Payment row and no reason why
        function showEPaymentNote(incomeTax, ePayment) {
            var note = '';

            if (ePayment) {
                note = 'Included in Less E-Payment';
            } else if (incomeTaxChanged(incomeTax) && billFormat === ePaymentFormat && incomeTax > 0) {
                var dutyHead = findById(allExpenseHeads, customsDutyHeadId);

                note = dutyHead && lessEPaymentHeadId ?
                    'No Less E-Payment: add a "' + dutyHead.name + '" row with its amount.' :
                    'No Less E-Payment: mark Customs Duty and Less E-Payment in Expense Heads.';
            }

            $('#incomeTaxInEPayment').text(note)
                .toggleClass('d-none', !note)
                .toggleClass('text-muted', !!ePayment)
                .toggleClass('text-danger', !ePayment);
        }

        // Half up to 2 places, as PHP's round() does: 1.005 is 1.01
        function round2(value) {
            return Math.sign(value) * Math.round(Number((Math.abs(value) * 100).toPrecision(15))) / 100;
        }

        // VAT already on the bill as its own row would be charged twice
        function showVatDoubleNote(vatRate) {
            var hasVatRow = vatRate > 0 && billRows().find('.head-select').toArray().some(function(select) {
                var option = select.selectedIndex >= 0 ? select.options[select.selectedIndex] : null;

                return !!option && /^(add )?vat\b/i.test($.trim(option.text));
            });

            $('#vatDoubleNote').toggleClass('d-none', !hasVatRow);
        }

        // An empty message clears the error
        function showVatError(message) {
            $('#vatRateFeedback').text(message).toggleClass('d-none', !message);
            $('#vatRate').toggleClass('is-invalid', !!message).attr('aria-invalid', message ? 'true' : 'false');
        }

        // A tick without a percentage would add nothing: the same rule as the server
        function validateVat() {
            var missing = $.trim($('#vatRate').val()) === '' && billRows().find('.row-vat:checked').length > 0;
            showVatError(missing ? 'Enter the VAT %, or untick VAT.' : '');

            return !missing;
        }

        function vatChanged() {
            if ($('#vatRate').hasClass('is-invalid')) validateVat();
            recalcAll();
            renderContainerCharges();
        }

        function recalcAll() {
            var lessDuty = parseFloat($('#lessDutyTax').val()) || 0;
            var incomeTax = parseFloat($('#incomeTax').val()) || 0;
            var ePayment = syncEPaymentRow(incomeTax);

            // Sub total: the sum of the rows. Without a row it is the typed one, and the field takes input.
            var hasRows = billRows().length > 0;
            var subTotal = 0;
            $('#subTotal').prop('readonly', hasRows);

            if (hasRows) {
                billRows().find('.row-amount').each(function() {
                    subTotal += round2(parseFloat($(this).val()) || 0);
                });
                subTotal = round2(subTotal + ePayment);
                $('#subTotal').val(subTotal.toFixed(2));
            } else {
                subTotal = parseFloat($('#subTotal').val()) || 0;
            }

            if (hasRows || subTotal > 0) {
                showSubTotalError('');
            }

            // Commission
            var commOn = $('#commissionOn').val();
            var commAmt;
            if (typedCommissionModes.includes(commOn)) {
                commAmt = round2(parseFloat($('#commissionAmount').val()) || 0);
            } else {
                var base = commOn === 'INVOICE VALUE' ?
                    (parseFloat($('#invoiceValueBdt').val()) || 0) :
                    (parseFloat($('#assessableValue').val()) || 0);
                var rate = parseFloat($('#commissionRate').val()) || 0;
                commAmt = round2(base * rate / 100);
                $('#commissionAmount').val(commAmt.toFixed(2));
            }

            // VAT of the ticked rows, rounded as the save rounds it. A minus row never has VAT.
            var vatRate = parseFloat($('#vatRate').val()) || 0;
            var vatBase = 0;
            billRows().find('.row-vat:checked').each(function() {
                vatBase += Math.max(parseFloat($(this).closest('tr').find('.row-amount').val()) || 0, 0);
            });
            var vatAmount = round2(vatBase * vatRate / 100);
            $('#vatAmount').val(vatAmount.toFixed(2));
            showVatDoubleNote(vatRate);

            // Total payable
            var totalPayable = round2(subTotal + commAmt + vatAmount);
            $('#totalPayable').val(totalPayable.toFixed(2));

            // Net payable. Income Tax C&F that is in the Less E-Payment row is not taken off a second time.
            var netPayable = round2(totalPayable - lessDuty - (ePayment ? 0 : incomeTax));
            // Rounded as the save does it: half goes up
            var roundOff = 0;
            var roundsBillAmount = roundedBillTypes.indexOf($('#billType').val()) !== -1;
            if (roundsBillAmount) {
                var whole = Math.sign(netPayable) * Math.round(Math.abs(netPayable));
                roundOff = round2(whole - netPayable);
                netPayable = whole;
            }
            $('#roundOffRow').toggleClass('d-none', !roundsBillAmount);
            $('#roundOff').val(roundOff.toFixed(2));
            showEPaymentNote(incomeTax, ePayment);
            $('#netPayable').val(netPayable.toFixed(2));

            // Due amount
            var advance = parseFloat($('#advanceAmount').val()) || 0;
            var dueAmount = round2(netPayable - advance);
            $('#dueAmount').val(dueAmount.toFixed(2));

            refreshBlocks();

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
