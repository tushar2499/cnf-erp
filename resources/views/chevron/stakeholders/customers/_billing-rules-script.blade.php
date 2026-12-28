<script>
    /*
     * The Commission and Fixed charges panes of the customer form (context/plans/026 and 025).
     * Defined at once, not on page ready, because the customer form script below calls it from its own handlers.
     * The form posts commission_rules[i][...] and head_amounts[i][...]. It never calculates a rule: the bill page asks the server.
     */
    window.billingRulesForm = (function() {
        'use strict';

        var rowCounter = 0;
        var sentRows = []; // the commission rows posted, by index, so a server error finds its row
        var sentCharges = [];
        var counts = {
            commission: 0,
            charges: 0,
            notes: 0
        };

        // The one element a template holds. jQuery reads a string as HTML only when it starts with a tag, so the spaces around it go.
        function fromTemplate(id) {
            return $($.trim($('#' + id).html()));
        }

        function text(value) {
            return $.trim(value === undefined || value === null ? '' : String(value));
        }

        // ── Counts ──

        function showCounts() {
            $('#commissionCount').text(counts.commission || '');
            $('#chargesCount').text(counts.charges || '');
            $('#notesCount').text(counts.notes || '');

            var total = counts.commission + counts.charges + counts.notes;
            $('#billRulesCount').text(total ? '(' + total + ')' : '');
        }

        function setNotesCount(count) {
            counts.notes = count;
            showCounts();
        }

        // The conditions and cases in use, so one is typed the same way every time
        function refreshCases() {
            var seen = {};
            var $list = $('#billingCaseList').empty();

            $('.cm-case, .ha-case').each(function() {
                var label = text($(this).val());
                var key = label.toLowerCase();

                if (label !== '' && !seen[key]) {
                    seen[key] = true;
                    $list.append($('<option>').val(label));
                }
            });
        }

        // ── Commission rows ──

        function commissionRows() {
            return $('#commissionTable > tbody.commission-row');
        }

        function caseKey($row) {
            return text($row.find('.cm-case').val()).toLowerCase();
        }

        // A row nobody typed in. The condition copied from the row above does not count as typed.
        function rowIsBlank($row) {
            var label = text($row.find('.cm-case').val());
            var copied = $row.attr('data-auto-case');

            return (label === '' || (copied !== undefined && label === copied)) &&
                ['.cm-upto', '.cm-value', '.cm-min'].every(function(selector) {
                    return text($row.find(selector).val()) === '';
                });
        }

        function isRate($row) {
            return $row.find('.cm-type').val() === 'rate';
        }

        // The conditions that may use "each band": two or more rows, every one with a rate
        function bandConditions() {
            var groups = {};
            var eligible = {};

            commissionRows().each(function() {
                var $row = $(this);

                if (!rowIsBlank($row)) {
                    (groups[caseKey($row)] = groups[caseKey($row)] || []).push($row);
                }
            });

            $.each(groups, function(key, list) {
                eligible[key] = list.length >= 2 && list.every(function($row) {
                    return isRate($row) && text($row.find('.cm-value').val()) !== '';
                });
            });

            return eligible;
        }

        // A row gives a rate or a fixed amount, never both, and only a rate can have a minimum amount
        function syncType($row) {
            if (!isRate($row)) {
                $row.find('.cm-min').val('');
            }

            $row.find('.cm-min').prop('disabled', !isRate($row));
            $row.find('.cm-value').attr('placeholder', isRate($row) ? 'e.g. 0.25' : 'e.g. 5000');
            $row.attr('data-type', $row.find('.cm-type').val());
            labelValue($row, $row.index('#commissionTable > tbody.commission-row') + 1);
        }

        function labelValue($row, n) {
            $row.find('.cm-value').attr('aria-label', (isRate($row) ? 'Rate %' : 'Fixed amount') + ', commission row ' + n);
        }

        // Shows the "each band" choice only where it can change a result, and takes the minimum away from the rows it covers
        function refreshCommission() {
            var eligible = bandConditions();
            var anyBand = Object.keys(eligible).some(function(key) {
                return eligible[key];
            });

            $('#commissionSliceBox').toggleClass('d-none', !anyBand);

            if (!anyBand) {
                $('#commissionSliced').prop('checked', false);
            }

            var sliced = $('#commissionSliced').prop('checked');

            commissionRows().each(function() {
                var $row = $(this);
                var covered = sliced && !!eligible[caseKey($row)] && !rowIsBlank($row);

                if (covered) {
                    $row.find('.cm-min').val('');
                }

                $row.find('.cm-min').prop('disabled', covered || !isRate($row));
            });

            return eligible;
        }

        function addRow(row, copyFrom) {
            row = row || {};
            var $row = fromTemplate('commissionRowTemplate');

            function value(field) {
                return row[field] !== undefined && row[field] !== null ? row[field] : '';
            }

            $row.attr('data-rule-id', row.id || '');
            $row.find('.cm-case').val(row.case_label || '');
            $row.find('.cm-base').val(row.base || 'INVOICE VALUE');
            $row.find('.cm-upto').val(value('up_to'));

            // A saved row has a rate or a fixed amount. The type says which one the single value box holds.
            var isFixed = row.fixed_amount !== undefined && row.fixed_amount !== null && (row.rate === undefined || row.rate === null);

            $row.find('.cm-type').val(isFixed ? 'fixed' : 'rate');
            $row.find('.cm-value').val(isFixed ? value('fixed_amount') : value('rate'));
            $row.find('.cm-min').val(value('min_amount'));

            // A new row starts like the row above, so a list of bands needs only Up to and the rate typed
            if (copyFrom) {
                $row.find('.cm-case').val(copyFrom.case_label);
                $row.find('.cm-base').val(copyFrom.base);
                $row.attr('data-auto-case', text(copyFrom.case_label));
            }

            $('#commissionTable').append($row);
            syncType($row);

            return $row;
        }

        // Labels that name the row, and the count
        function reindexCommission() {
            var $rows = commissionRows();

            $rows.each(function(index) {
                var $row = $(this);
                var suffix = ', commission row ' + (index + 1);

                $row.find('.cm-case').attr('aria-label', 'Condition' + suffix);
                $row.find('.cm-base').attr('aria-label', 'Based on' + suffix);
                $row.find('.cm-upto').attr('aria-label', 'Up to' + suffix);
                $row.find('.cm-type').attr('aria-label', 'Commission type' + suffix);
                labelValue($row, index + 1);
                $row.find('.cm-min').attr('aria-label', 'Minimum amount' + suffix);
                $row.find('.cm-remove').attr({
                    'aria-label': 'Remove commission row ' + (index + 1),
                    title: 'Remove row'
                });
            });

            counts.commission = $rows.length;
            showCounts();
            refreshCases();
            refreshCommission();
        }

        // ── Fixed charge rows ──

        // The expense category and expense head boxes are select2. The head box lists only the heads of the chosen category,
        // or every head when no category is chosen. Only the head is posted: a head has one category, so the category follows from it.
        function matchHead(params, data) {
            if (!data.element) {
                return data;
            }

            var category = $(data.element).closest('.head-amount-row').find('.ha-category').val();

            if (category && String($(data.element).attr('data-category')) !== String(category)) {
                return null;
            }

            var term = $.trim(params.term || '').toLowerCase();

            return term === '' || data.text.toLowerCase().indexOf(term) > -1 ? data : null;
        }

        function initChargeSelects($row) {
            var common = {
                theme: 'bootstrap-5',
                width: '100%',
                allowClear: true,
                selectionCssClass: 'select2--small',
                dropdownCssClass: 'select2--small',
                dropdownParent: $('#customerModal .modal-dialog')
            };

            $row.find('.ha-category').select2($.extend({}, common, {
                placeholder: 'Choose expense category',
                language: {
                    noResults: function() {
                        return 'No expense category found';
                    }
                }
            }));
            $row.find('.ha-head').select2($.extend({}, common, {
                placeholder: 'Choose expense head',
                matcher: matchHead,
                language: {
                    noResults: function() {
                        return 'No expense head found';
                    }
                }
            }));
        }

        // The select2 box of a select has no name of its own, so the name goes on it, followed by the chosen value.
        function nameSelect($select, name) {
            var $box = $select.next('.select2-container').find('.select2-selection');
            var valueId = $box.find('.select2-selection__rendered').attr('id');

            $select.attr('aria-label', name);

            if ($box.length && valueId) {
                $box.attr({
                    id: valueId + '-box',
                    'aria-label': name,
                    'aria-labelledby': valueId + '-box ' + valueId
                });
            }
        }

        function addCharge(row) {
            row = row || {};
            var $row = fromTemplate('headAmountRowTemplate');
            var $head = $row.find('.ha-head');
            var $category = $row.find('.ha-category');
            var head = row.expense_head || {};
            var headId = row.expense_head_id ? String(row.expense_head_id) : '';
            var categoryId = '';

            if (headId) {
                var $known = $head.find('option[value="' + headId + '"]');

                // A head turned off after the charge was saved is still offered, with its category, so the row is not silently emptied
                if (!$known.length) {
                    categoryId = head.expense_category_id ? String(head.expense_category_id) : '';
                    $head.append($('<option>').val(headId).attr('data-category', categoryId).text((head.name || 'Head ' + headId) + ' (turned off)'));

                    if (categoryId && !$category.find('option[value="' + categoryId + '"]').length) {
                        $category.append($('<option>').val(categoryId).text((head.expense_category && head.expense_category.name) || 'Category ' + categoryId));
                    }
                } else {
                    categoryId = String($known.attr('data-category') || '');
                }
            }

            $row.attr('data-charge-id', row.id || '');
            $category.val(categoryId);
            $head.val(headId);
            $row.find('.ha-case').val(row.case_label || '');
            $row.find('.ha-amount').val(row.amount !== undefined && row.amount !== null ? row.amount : '');
            $row.find('.ha-basis').val(row.charge_basis === 'container' ? 'container' : 'consignment');
            $row.find('.ha-free').val(row.free_containers !== undefined && row.free_containers !== null ? row.free_containers : '');
            $row.find('.ha-vat').val(row.vat_rate !== undefined && row.vat_rate !== null ? row.vat_rate : '');
            syncBasis($row);
            $row.find('.ha-note').val(row.note || '');
            $('#headAmountsBody').append($row);

            // select2 reads its box size and value from the select, so it starts once the row is in the page
            initChargeSelects($row);

            return $row;
        }

        // Free containers are only counted for a charge per container
        function syncBasis($row) {
            var perContainer = $row.find('.ha-basis').val() === 'container';
            var $free = $row.find('.ha-free').prop('disabled', !perContainer);

            if (!perContainer) {
                $free.val('');
            }
        }

        function reindexCharges() {
            var $rows = $('#headAmountsBody .head-amount-row');

            $rows.each(function(index) {
                var $row = $(this);
                var n = index + 1;
                var suffix = ', fixed charge ' + n;

                nameSelect($row.find('.ha-category'), 'Expense category' + suffix);
                nameSelect($row.find('.ha-head'), 'Expense head' + suffix);
                $row.find('.ha-case').attr('aria-label', 'Case' + suffix);
                $row.find('.ha-amount').attr('aria-label', 'Amount' + suffix);
                $row.find('.ha-basis').attr('aria-label', 'Per' + suffix);
                $row.find('.ha-free').attr('aria-label', 'Free containers' + suffix);
                $row.find('.ha-vat').attr('aria-label', 'VAT %' + suffix);
                $row.find('.ha-note').attr('aria-label', 'Note' + suffix);
                $row.find('.ha-up').attr({
                    'aria-label': 'Move fixed charge ' + n + ' up',
                    title: 'Move up'
                }).prop('disabled', index === 0);
                $row.find('.ha-down').attr({
                    'aria-label': 'Move fixed charge ' + n + ' down',
                    title: 'Move down'
                }).prop('disabled', index === $rows.length - 1);
                $row.find('.ha-remove').attr({
                    'aria-label': 'Remove fixed charge ' + n,
                    title: 'Remove charge'
                });
            });

            counts.charges = $rows.length;
            showCounts();
            refreshCases();
        }

        function chargeIsBlank($row) {
            return ['.ha-head', '.ha-case', '.ha-amount', '.ha-free', '.ha-vat', '.ha-note'].every(function(selector) {
                return text($row.find(selector).val()) === '';
            });
        }

        // ── Errors ──

        function clearErrors() {
            $('#commissionTable .commission-error-row').addClass('d-none').find('.rule-error').empty();
            $('#commissionTable .is-invalid, #commissionSliceBox .is-invalid, #headAmountsBody .is-invalid').removeClass('is-invalid').removeAttr('aria-invalid aria-describedby');
            $('#headAmountsBody .select2-selection').removeAttr('aria-invalid aria-describedby');
            $('#headAmountsBody .rule-error').addClass('d-none').empty();
            $('#commissionRulesNote, #headAmountsNote').text('').removeClass('text-danger');
        }

        function markInvalid($field, describedBy) {
            var attributes = {
                'aria-invalid': 'true',
                'aria-describedby': describedBy
            };

            $field.addClass('is-invalid').attr(attributes);
            // Keyboard and screen reader users are on the select2 box, not on the select behind it
            $field.filter('.select2-hidden-accessible').next('.select2-container').find('.select2-selection').attr(attributes);
        }

        function addMessage($box, message) {
            $box.removeClass('d-none').append($('<p class="mb-0">').text(message));
        }

        var commissionFields = {
            case_label: ['.cm-case', 'Condition'],
            base: ['.cm-base', 'Based on'],
            up_to: ['.cm-upto', 'Up to'],
            rate: ['.cm-value', 'Rate'],
            fixed_amount: ['.cm-value', 'Fixed amount'],
            min_amount: ['.cm-min', 'Minimum amount']
        };
        var chargeFields = {
            expense_head_id: ['.ha-head', 'Expense head'],
            case_label: ['.ha-case', 'Case'],
            amount: ['.ha-amount', 'Amount'],
            charge_basis: ['.ha-basis', 'Per'],
            free_containers: ['.ha-free', 'Free containers'],
            vat_rate: ['.ha-vat', 'VAT %'],
            note: ['.ha-note', 'Note']
        };

        // Shows the server's errors next to their fields. Returns the keys it handled and the pane to open first.
        function showErrors(errors) {
            var handled = [];
            var inCommission = false;
            var inCharges = false;

            Object.keys(errors).forEach(function(key) {
                var message = errors[key][0];
                var commission = key.match(/^commission_rules\.(\d+)\.(\w+)$/);
                var charge = key.match(/^head_amounts\.(\d+)\.(\w+)$/);

                if (commission && sentRows[commission[1]] && (commissionFields[commission[2]] || commission[2] === 'is_sliced')) {
                    var $row = sentRows[commission[1]];
                    var $line = $row.find('.commission-error-row').removeClass('d-none');
                    var $box = $line.find('.rule-error');
                    var isBandChoice = commission[2] === 'is_sliced';
                    var $field = isBandChoice ? $('#commissionSliced') : $row.find(commissionFields[commission[2]][0]);

                    markInvalid($field, $box.attr('id'));
                    addMessage($box, (isBandChoice ? 'Each band' : commissionFields[commission[2]][1]) + ': ' + message);
                    handled.push(key);
                    inCommission = true;
                } else if (key === 'commission_rules') {
                    $('#commissionRulesNote').addClass('text-danger').text(message);
                    handled.push(key);
                    inCommission = true;
                } else if (charge && sentCharges[charge[1]] && chargeFields[charge[2]]) {
                    var $chargeRow = sentCharges[charge[1]];
                    var $chargeBox = $chargeRow.find('.rule-error');

                    markInvalid($chargeRow.find(chargeFields[charge[2]][0]), $chargeBox.attr('id'));
                    addMessage($chargeBox, chargeFields[charge[2]][1] + ': ' + message);
                    handled.push(key);
                    inCharges = true;
                } else if (key === 'head_amounts') {
                    $('#headAmountsNote').addClass('text-danger').text(message);
                    handled.push(key);
                    inCharges = true;
                }
            });

            return {
                keys: handled,
                pane: inCommission ? 'commission' : (inCharges ? 'charges' : null)
            };
        }

        function showPane(name) {
            var pills = {
                commission: '#pillCommission',
                charges: '#pillCharges',
                notes: '#pillNotes'
            };

            $(pills[name] || pills.commission).tab('show');
        }

        // ── Events ──

        $(document).on('click', '#btnAddCommissionRow', function() {
            var $previous = commissionRows().last();
            var $row = addRow({}, $previous.length ? {
                case_label: $previous.find('.cm-case').val(),
                base: $previous.find('.cm-base').val()
            } : null);

            reindexCommission();
            // The condition and base are copied, so the next thing to type is the limit. A first row starts with the condition.
            $row.find($previous.length ? '.cm-upto' : '.cm-case').trigger('focus');
        });

        $(document).on('click', '.cm-remove', function() {
            var $row = $(this).closest('.commission-row');
            var $next = $row.next('.commission-row').length ? $row.next('.commission-row') : $row.prev('.commission-row');

            $row.remove();
            reindexCommission();
            ($next.length ? $next.find('.cm-case') : $('#btnAddCommissionRow')).trigger('focus');
        });

        $(document).on('input change', '#commissionTable input, #commissionTable select', function() {
            var $row = $(this).closest('.commission-row');

            if ($(this).is('.cm-type')) {
                // A rate and a fixed amount mean different things, so the number typed for one is not kept for the other
                if ($row.attr('data-type') !== $(this).val()) {
                    $row.find('.cm-value').val('');
                }

                syncType($row);
            }

            refreshCommission();

            if ($(this).is('.cm-case')) {
                refreshCases();
            }
        });

        $(document).on('change', '#commissionSliced', refreshCommission);

        $(document).on('click', '#btnAddHeadAmount', function() {
            var $row = addCharge({});

            reindexCharges();
            $row.find('.ha-category').trigger('focus');
            // The rows have their own scroll box, so the whole new row is brought into it
            $row[0].scrollIntoView({
                block: 'nearest'
            });
        });

        $(document).on('click', '.ha-remove', function() {
            var $row = $(this).closest('.head-amount-row');
            var $next = $row.next('.head-amount-row').length ? $row.next('.head-amount-row') : $row.prev('.head-amount-row');

            $row.remove();
            reindexCharges();
            ($next.length ? $next.find('.ha-category') : $('#btnAddHeadAmount')).trigger('focus');
        });

        // A head that is not in the chosen category is cleared, so the two boxes never disagree
        $(document).on('change', '.head-amount-row .ha-category', function() {
            var $head = $(this).closest('.head-amount-row').find('.ha-head');
            var category = $(this).val();

            if (category && $head.val() && String($head.find('option:selected').attr('data-category')) !== String(category)) {
                $head.val('').trigger('change');
            }
        });

        // Choosing a head fills in its category. `change.select2` only redraws the box, so the handler above does not run.
        $(document).on('change', '.head-amount-row .ha-head', function() {
            var $category = $(this).closest('.head-amount-row').find('.ha-category');
            var category = String($(this).find('option:selected').attr('data-category') || '');

            if (category && $category.val() !== category) {
                $category.val(category).trigger('change.select2');
            }
        });

        $(document).on('click', '.ha-up, .ha-down', function() {
            var $button = $(this);
            var $row = $button.closest('.head-amount-row');
            var movesUp = $button.hasClass('ha-up');

            if (movesUp) {
                $row.insertBefore($row.prev('.head-amount-row'));
            } else {
                $row.insertAfter($row.next('.head-amount-row'));
            }

            reindexCharges();
            var $same = $row.find(movesUp ? '.ha-up' : '.ha-down');
            ($same.prop('disabled') ? $row.find(movesUp ? '.ha-down' : '.ha-up') : $same).trigger('focus');
        });

        $(document).on('change', '.head-amount-row .ha-basis', function() {
            syncBasis($(this).closest('.head-amount-row'));
        });

        $(document).on('input change', '.head-amount-row .ha-case', refreshCases);

        // Enter moves to the next field. It must not send the whole customer form.
        $(document).on('keydown', '#paneCommission input, #paneCharges input', function(e) {
            if (e.key !== 'Enter' || $(this).is('[type="radio"], [type="checkbox"]')) {
                return;
            }

            e.preventDefault();
            var $pane = $(this).closest('.tab-pane');
            var $fields = $pane.find('input:not(:disabled):not([type="checkbox"]), select:not(:disabled)').filter(':visible');
            var next = $fields.eq($fields.index(this) + 1);

            if (next.length) {
                next.trigger('focus');
            }
        });

        // The error box of a row needs an id the invalid fields can point to
        function nextBoxId() {
            return 'billing-rule-error-' + (++rowCounter);
        }

        // ── What the customer form calls ──

        function reset() {
            commissionRows().remove();
            $('#commissionSliced').prop('checked', false);
            $('#headAmountsBody').empty();
            sentRows = [];
            sentCharges = [];
            clearErrors();
            reindexCommission();
            reindexCharges();
        }

        function fill(customer) {
            reset();
            (customer.commission_rules || []).forEach(function(row) {
                addRow(row);
            });
            (customer.head_amounts || []).forEach(addCharge);

            $('#commissionSliced').prop('checked', (customer.commission_rules || []).some(function(row) {
                return !!row.is_sliced;
            }));
            reindexCommission();
            reindexCharges();
        }

        // Whether the commission or fixed charge panes hold a row somebody typed or saved
        function hasRows() {
            return commissionRows().toArray().some(function(row) {
                return !rowIsBlank($(row));
            }) || $('#headAmountsBody .head-amount-row').toArray().some(function(row) {
                return !chargeIsBlank($(row));
            });
        }

        // Adds the commission rows and fixed charges of another customer as new rows, below the ones in the form.
        // With replace the form's own rows go first. Returns how many rows came in.
        function copyFrom(source, replace) {
            var rules = source.commission_rules || [];
            var charges = source.head_amounts || [];

            if (replace) {
                reset();
            }

            rules.forEach(function(row) {
                addRow($.extend({}, row, {
                    id: ''
                }));
            });
            charges.forEach(function(row) {
                addCharge($.extend({}, row, {
                    id: ''
                }));
            });

            if (rules.some(function(row) {
                    return !!row.is_sliced;
                })) {
                $('#commissionSliced').prop('checked', true);
            }

            reindexCommission();
            reindexCharges();

            return rules.length + charges.length;
        }

        // The rows to post. Rows nobody typed in are left out, and the posted position is remembered for the errors.
        function collect() {
            sentRows = [];
            sentCharges = [];

            var eligible = refreshCommission();
            var sliced = $('#commissionSliced').prop('checked');

            var commissionRules = commissionRows().toArray().map(function(row) {
                return $(row);
            }).filter(function($row) {
                return !rowIsBlank($row);
            }).map(function($row) {
                var $box = $row.find('.rule-error');

                if (!$box.attr('id')) {
                    $box.attr('id', nextBoxId());
                }

                sentRows.push($row);

                return {
                    id: $row.attr('data-rule-id') || '',
                    case_label: $row.find('.cm-case').val(),
                    base: $row.find('.cm-base').val(),
                    up_to: $row.find('.cm-upto').val(),
                    rate: isRate($row) ? $row.find('.cm-value').val() : '',
                    fixed_amount: isRate($row) ? '' : $row.find('.cm-value').val(),
                    min_amount: $row.find('.cm-min').val(),
                    is_sliced: sliced && eligible[caseKey($row)] ? 1 : 0
                };
            });

            var headAmounts = $('#headAmountsBody .head-amount-row').toArray().map(function(row) {
                return $(row);
            }).filter(function($row) {
                return !chargeIsBlank($row);
            }).map(function($row) {
                if (!$row.find('.rule-error').attr('id')) {
                    $row.find('.rule-error').attr('id', nextBoxId());
                }

                sentCharges.push($row);

                return {
                    id: $row.attr('data-charge-id') || '',
                    expense_head_id: $row.find('.ha-head').val(),
                    case_label: $row.find('.ha-case').val(),
                    amount: $row.find('.ha-amount').val(),
                    charge_basis: $row.find('.ha-basis').val(),
                    free_containers: $row.find('.ha-free').val(),
                    vat_rate: $row.find('.ha-vat').val(),
                    note: $row.find('.ha-note').val()
                };
            });

            return {
                commission_rules: commissionRules,
                commission_rules_present: 1,
                head_amounts: headAmounts,
                head_amounts_present: 1
            };
        }

        return {
            reset: reset,
            fill: fill,
            hasRows: hasRows,
            copyFrom: copyFrom,
            collect: collect,
            clearErrors: clearErrors,
            showErrors: showErrors,
            showPane: showPane,
            setNotesCount: setNotesCount
        };
    })();
</script>
