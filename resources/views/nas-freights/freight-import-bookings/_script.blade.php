<script>
    var existingItems = @json($formRows);
    var existingOtherCosts = @json($formOtherCosts);
    var existingHsCodes = @json($formHsCodes);
    var existingPaymentRefs = @json($formPaymentRefs);
    var formErrors = @json($errors->messages());
    var savedMode = @json($freightBooking?->service_type);
    var isRetiredMode = @json($isRetiredMode);
    var etdLabels = @json($etdLabels);
    var isRfqForm = @json($isRfqForm ?? false);
    var selectNames = 0;
    var rfqCustomer = @json($selectedRfq['customer']['id'] ?? null);
    var savedCustomer = @json($savedCustomer ?? null);

    $(function() {
        var $form = $('#fbForm');

        initChoices($form);
        initSearch($('#customerSelect'), '{{ route('nas-freights.freight-import-bookings.search-customers') }}', 'Search customer...');
        initSearch($('#salespersonSelect'), '{{ route('nas-freights.freight-import-bookings.search-employees') }}', 'Search salesperson...');
        initSearch($('#overseasAgentSelect'), '{{ route('nas-freights.freight-import-bookings.search-overseas-agents') }}', 'Search overseas agent...');
        $('.carrier-select').each(function() {
            initSearch($(this), '{{ route('nas-freights.freight-import-bookings.search-shipping-carriers') }}', $(this).data('placeholder'));
        });

        initSearch($('#fbRfq'), '{{ route('nas-freights.freight-import-bookings.search-rfqs') }}', 'No RFQ (CFR job)');

        var setCustomer = function(customer) {
            var $customer = $('#customerSelect');

            if (!$customer.find('option[value="' + customer.id + '"]').length) {
                $customer.append(new Option(customer.text, customer.id));
            }
            $customer.val(customer.id).trigger('change');
            // A locked Customer field sends this instead.
            $('#fbForm input[type="hidden"][name="customer_id"]').val(customer.id);
        };

        // Without the RFQ that set it, the Customer field goes back to the job's saved customer.
        var restoreCustomer = function() {
            var setByRfq = rfqCustomer && Number($('#customerSelect').val()) === rfqCustomer;
            rfqCustomer = null;

            if (setByRfq && savedCustomer) {
                setCustomer(savedCustomer);
            }
        };

        // The job takes the customer of the RFQ picked for it, so the Customer field shows that one at once.
        $('#fbRfq').on('select2:select', function(event) {
            var customer = event.params.data.customer;

            if (customer) {
                rfqCustomer = customer.id;
                setCustomer(customer);
            } else {
                restoreCustomer();
            }
        }).on('change', function() {
            if (!this.value) {
                restoreCustomer();
            }
        });

        // A customer changed by hand drops an RFQ of another customer.
        $('#customerSelect').on('change', function() {
            if (rfqCustomer && Number(this.value) !== rfqCustomer) {
                rfqCustomer = null;
                $('#fbRfq').val('').trigger('change');
            }
        });

        // A label click goes to the Select2 box, as it would to a plain dropdown.
        $(document).on('click', '#fbForm label[for], .quick-add label[for]', function(event) {
            var $select = $('#' + this.htmlFor);

            if ($select.hasClass('select2-hidden-accessible')) {
                event.preventDefault();
                $select.next('.select2-container').find('.select2-selection').trigger('focus');
            }
        });

        // jQuery 3.7 does not put the cursor in Select2's search box by itself.
        $(document).on('select2:open', function() {
            var search = document.querySelector('.select2-container--open .select2-search__field');

            if (search) {
                search.focus();
            }
        });

        // ── LC / TT / CAD / PI / PO numbers ──
        (existingPaymentRefs.length ? existingPaymentRefs : [{}]).forEach(addPaymentRefRow);

        $form.on('click', '.add-payment-ref', function() {
            addPaymentRefRow().find('.select2-selection').trigger('focus');
        });

        $form.on('click', '.remove-payment-ref', function() {
            $(this).closest('.payment-ref-item').remove();
            reindexPaymentRefs();
        });

        // ── HS codes ──
        (existingHsCodes.length ? existingHsCodes : ['']).forEach(addHsCodeRow);

        $form.on('click', '.add-hs-code', function() {
            addHsCodeRow().find('.hs-code-input').trigger('focus');
        });

        $form.on('click', '.remove-hs-code', function() {
            $(this).closest('.hs-code-item').remove();
            reindexHsCodes();
        });

        // ── Cargo rows: the saved or submitted ones go to the chosen tab ──
        $('.mode-pane').each(function() {
            var $pane = $(this);
            var rows = isRetiredMode || $pane.data('pane') === selectedMode() ? existingItems : [];

            (rows.length ? rows : [null]).forEach(function(row) {
                addItemRow($pane, row);
            });
        });

        $form.on('click', '.add-item-row', function() {
            var $row = addItemRow($(this).closest('.mode-pane'));
            var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            $row[0].scrollIntoView({ block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' });
            $row.find('.select2-selection:visible, input:visible').first().trigger('focus');
        });

        $form.on('click', '.remove-item-row', function() {
            var $pane = $(this).closest('.mode-pane');
            if ($pane.find('.items-body tr').length <= 1) {
                return;
            }
            $(this).closest('tr').remove();
            reindexItems($pane);
        });

        $form.on('change', '.item-type-sel', function() {
            toggleItemTypeFields($(this).closest('tr'));
        });

        // ── Shipment mode tabs ──
        $('.fb-mode').on('change', showMode);

        // ── Financial summary ──
        var $currency = $('#fbCurrency');
        var $rate = $('#fbExchangeRate');
        var $commissionRate = $('#fbCommissionRate');
        // The commission rate follows the booking rate until it is given its own.
        var commissionRateTouched = $commissionRate.val() !== '' && numberIn($commissionRate) !== numberIn($rate);
        var foreignRates = { rate: '', commission: '', touched: false };
        var wasLocal = null;

        function applyCurrency() {
            var isLocal = $currency.val() === 'BDT';
            $('#fbFinCurHead').text($currency.val());

            if (isLocal) {
                if (wasLocal === false) {
                    foreignRates = { rate: $rate.val(), commission: $commissionRate.val(), touched: commissionRateTouched };
                }
                $rate.val(1);
                $commissionRate.val(1);
            } else if (wasLocal) {
                $rate.val(foreignRates.rate);
                $commissionRate.val(foreignRates.commission);
                commissionRateTouched = foreignRates.touched;
            }

            $rate.add($commissionRate).prop('readonly', isLocal).toggleClass('bg-light', isLocal);
            wasLocal = isLocal;
            recalculate();
        }

        // A preview only: the server works out the saved values the same way.
        function recalculate() {
            var isLocal = $currency.val() === 'BDT';
            var rate = isLocal ? 1 : numberIn($rate);

            if (!isLocal && !commissionRateTouched) {
                $commissionRate.val($rate.val());
            }

            var ownRate = numberIn($commissionRate);
            var buy = toBdt(numberIn($('#fbBuyAmount')), rate);
            var sell = toBdt(numberIn($('#fbSellAmount')), rate);
            var commission = toBdt(numberIn($('#fbCommissionAmount')), isLocal ? 1 : (ownRate === null ? rate : ownRate));
            var profit = null;
            var loss = null;

            // An RFQ's company buying rates are not added up: no one buying figure, so no profit or loss.
            if (sell !== null && !(isRfqForm && $('.buy-rate-row').length)) {
                var otherCosts = 0;
                $('.other-cost-amount').each(function() {
                    otherCosts += numberIn($(this)) || 0;
                });
                var net = round3(sell - (buy || 0) - (commission || 0) - (numberIn($('#fbDoCharge')) || 0) - otherCosts);
                profit = Math.max(net, 0);
                loss = Math.max(-net, 0);
            }

            var toForeign = function(value) {
                return value === null || isLocal || !rate ? null : round3(value / rate);
            };

            $('#fbBuyBdt').text(money(buy));
            $('#fbSellBdt').text(money(sell));
            $('#fbCommissionBdt').text(money(commission));
            $('#fbProfitBdt').text(money(profit));
            $('#fbLossBdt').text(money(loss));
            $('#fbProfit').text(money(toForeign(profit)));
            $('#fbLoss').text(money(toForeign(loss)));
        }

        function addOtherCost(cost) {
            var $row = $(document.getElementById('otherCostTemplate').content.cloneNode(true).querySelector('tr'));
            $('#otherCostBody').append($row);

            if (cost) {
                $row.find('.other-cost-description').val(cost.description);
                $row.find('.other-cost-amount').val(cost.amount_bdt);
            }

            reindexOtherCosts();

            return $row;
        }

        existingOtherCosts.forEach(addOtherCost);

        $('#addOtherCost').on('click', function() {
            addOtherCost().find('.other-cost-description').trigger('focus');
        });

        $form.on('click', '.remove-other-cost', function() {
            $(this).closest('tr').remove();
            reindexOtherCosts();
            recalculate();
            $('#addOtherCost').trigger('focus');
        });

        $currency.on('change', applyCurrency);
        $commissionRate.on('input', function() {
            commissionRateTouched = true;
        });
        $form.on('input change', '#fbExchangeRate, #fbBuyAmount, #fbSellAmount, #fbCommissionAmount, #fbCommissionRate, #fbDoCharge, .other-cost-amount', recalculate);

        applyCurrency();

        // ── Server errors, shown under their fields ──
        markErrors($form);

        // ── Save ──
        $form.on('submit', function(event) {
            var form = this;
            var mode = selectedMode();
            var questions = [];

            if (savedMode && !isRetiredMode && savedMode !== mode) {
                questions.push({
                    icon: 'warning',
                    title: 'Change shipment mode?',
                    text: 'Changing from ' + savedMode + ' to ' + mode + ' removes the ' + savedMode + ' details.',
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Yes, change'
                });
            }

            // A job from an RFQ is made only after the user says Yes.
            if (form.dataset.confirm) {
                questions.push({
                    icon: 'question',
                    title: form.dataset.confirm,
                    confirmButtonColor: '#198754',
                    confirmButtonText: 'Yes',
                    cancelButtonText: 'No'
                });
            }

            if (questions.length && !form.dataset.confirmed) {
                event.preventDefault();
                askInTurn(questions).then(function(yes) {
                    if (yes) {
                        // The submit event fires inside requestSubmit(). The answers cover this attempt only.
                        form.dataset.confirmed = '1';
                        form.requestSubmit();
                        delete form.dataset.confirmed;
                    }
                });

                return;
            }

            $('#fbSubmit').prop('disabled', true);
        });

        window.addEventListener('pageshow', function() {
            $('#fbSubmit').prop('disabled', false);
        });
    });

    // Shows the questions one after another and stops at the first that is not answered Yes.
    function askInTurn(questions) {
        return questions.reduce(function(previous, question) {
            return previous.then(function(yes) {
                return yes && Swal.fire(Object.assign({ showCancelButton: true }, question)).then(function(result) {
                    return result.isConfirmed;
                });
            });
        }, Promise.resolve(true));
    }

    // Every fixed-list dropdown in the given part of the page. An empty option becomes the placeholder.
    function initChoices($scope, $dropdownParent) {
        $scope.find('select.fb-choice').each(function() {
            var $select = $(this);
            var $empty = $select.children('option[value=""]');
            var options = { theme: 'bootstrap-5', width: '100%', minimumResultsForSearch: 8 };

            if ($dropdownParent) {
                options.dropdownParent = $dropdownParent;
            }

            if ($empty.length) {
                options.placeholder = $empty.text();
                options.allowClear = true;
            }

            $select.select2(options);
            nameSelect($select);
        });
    }

    // Select2 draws its own box, so screen readers need the field's name put on that box.
    function nameSelect($select) {
        var $container = $select.next('.select2-container');
        var $box = $container.find('.select2-selection');
        var name = $select.attr('aria-label') || $('label[for="' + $select.attr('id') + '"]').text();
        var id = 'fbSelectName' + (++selectNames);

        $('<span class="visually-hidden"></span>').attr('id', id).text(name.replace('*', '').trim()).insertAfter($container);
        $box.attr('aria-labelledby', id + ' ' + $box.attr('aria-labelledby'));
    }

    function initSearch($select, url, placeholder) {
        $select.select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: placeholder,
            allowClear: true,
            minimumInputLength: 1,
            ajax: {
                url: url,
                dataType: 'json',
                delay: 300,
                data: function(params) {
                    return { q: params.term };
                },
                processResults: function(results) {
                    return { results: results };
                }
            },
        });
        nameSelect($select);
    }

    function selectedMode() {
        // Radio tabs on a job, a dropdown on an RFQ.
        return $('select.fb-mode').val() || $('.fb-mode:checked').val();
    }

    function showMode() {
        var mode = selectedMode();

        $('.mode-pane').each(function() {
            var isActive = $(this).data('pane') === mode;
            $(this).prop('disabled', !isActive).toggleClass('d-none', !isActive);
        });

        $('#fbEtdLabel').text(etdLabels[mode]);
    }

    function addItemRow($pane, data) {
        var $row = $($pane.children('template.item-template')[0].content.cloneNode(true).querySelector('tr'));
        $pane.find('.items-body').append($row);

        if (data) {
            fillItemRow($row, data);
        }

        initChoices($row);
        toggleItemTypeFields($row);
        reindexItems($pane);

        return $row;
    }

    function fillItemRow($row, data) {
        $row.find('[name]').not('[type="hidden"]').each(function() {
            var $input = $(this);
            var key = this.name.replace(/^items\[\d+\]\[(.+)\]$/, '$1');
            var value = data[key];

            if (value === null || value === undefined || value === '') {
                return;
            }

            value = value === true ? '1' : (value === false ? '0' : String(value));

            // A saved value no longer in the settings list must not be lost on the next save.
            if ($input.is('select') && !$input.find('option').filter(function() { return this.value === value; }).length) {
                $input.append(new Option(value, value));
            }

            $input.val(value);
        });
    }

    function toggleItemTypeFields($row) {
        var $type = $row.find('.item-type-sel');

        if (!$type.length) {
            return;
        }

        var isContainer = $type.val() === 'container';
        $row.find('.size-cell').attr('data-label', isContainer ? 'Container Size' : 'Package Type');
        $row.find('.container-size-choice').toggleClass('d-none', !isContainer).find('select').prop('disabled', !isContainer);
        $row.find('.package-type-choice').toggleClass('d-none', isContainer).find('select').prop('disabled', isContainer);
        $row.find('.container-only').toggleClass('is-na', !isContainer).find('input, select').prop('disabled', !isContainer);
    }

    function reindexItems($pane) {
        $pane.find('.items-body tr').each(function(i) {
            $(this).find('.sl-no').text(i + 1);
            $(this).find('[name]').each(function() {
                this.name = this.name.replace(/^items\[\d+\]/, 'items[' + i + ']');
            });
        });
    }

    function reindexOtherCosts() {
        $('#otherCostBody tr').each(function(i) {
            $(this).find('[name]').each(function() {
                this.name = this.name.replace(/^other_costs\[\d+\]/, 'other_costs[' + i + ']');
            });
        });
    }

    function addPaymentRefRow(row) {
        var $item = $(document.getElementById('paymentRefTemplate').content.cloneNode(true).querySelector('.payment-ref-item'));
        $item.find('.payment-ref-type').val((row && row.type) || '');
        $item.find('.payment-ref-no').val((row && row.ref_no) || '');
        $('#paymentRefList').append($item);
        // Numbered first: Select2 takes the box's name from the dropdown.
        reindexPaymentRefs();
        initChoices($item);

        return $item;
    }

    // Names carry the row number, so a validation error finds its own field.
    function reindexPaymentRefs() {
        $('#paymentRefList .payment-ref-item').each(function(i) {
            var $action = $(this).find('.payment-ref-action');
            $(this).find('.payment-ref-type').attr({ name: 'payment_refs[' + i + '][type]', 'aria-label': 'LC / TT / CAD / PI / PO type ' + (i + 1) });
            $(this).find('.select2-container + .visually-hidden').text('LC / TT / CAD / PI / PO type ' + (i + 1));
            $(this).find('.payment-ref-no').attr({ name: 'payment_refs[' + i + '][ref_no]', 'aria-label': 'LC / TT / CAD / PI / PO number ' + (i + 1) });

            if (i === 0) {
                $action.removeClass('btn-outline-danger remove-payment-ref').addClass('btn-success add-payment-ref')
                    .attr({ title: 'Add another LC / TT / CAD / PI / PO number', 'aria-label': 'Add another LC / TT / CAD / PI / PO number' })
                    .html('<i class="fa fa-plus"></i>');
            } else {
                $action.removeClass('btn-success add-payment-ref').addClass('btn-outline-danger remove-payment-ref')
                    .attr({ title: 'Remove number', 'aria-label': 'Remove LC / TT / CAD / PI / PO number ' + (i + 1) })
                    .html('<i class="fa fa-times"></i>');
            }
        });
    }

    function addHsCodeRow(value) {
        var $item = $(document.getElementById('hsCodeTemplate').content.cloneNode(true).querySelector('.hs-code-item'));
        $item.find('.hs-code-input').val(typeof value === 'string' ? value : '');
        $('#hsCodeList').append($item);
        reindexHsCodes();

        return $item;
    }

    function reindexHsCodes() {
        $('#hsCodeList .hs-code-item').each(function(i) {
            var $action = $(this).find('.hs-code-action');
            $(this).find('.hs-code-input').attr('aria-label', 'HS Code ' + (i + 1));

            if (i === 0) {
                $action.removeClass('btn-outline-danger remove-hs-code').addClass('btn-success add-hs-code')
                    .attr({ title: 'Add another HS code', 'aria-label': 'Add another HS code' })
                    .html('<i class="fa fa-plus"></i>');
            } else {
                $action.removeClass('btn-success add-hs-code').addClass('btn-outline-danger remove-hs-code')
                    .attr({ title: 'Remove HS code', 'aria-label': 'Remove HS Code ' + (i + 1) })
                    .html('<i class="fa fa-times"></i>');
            }
        });
    }

    function markErrors($form) {
        Object.keys(formErrors).forEach(function(key, index) {
            var parts = key.split('.');
            var $field;

            if (parts[0] === 'hs_codes') {
                $field = $('.hs-code-input').eq(Number(parts[1] || 0));
            } else {
                var name = parts[0] + parts.slice(1).map(function(part) { return '[' + part + ']'; }).join('');
                $field = $form.find('[name="' + name + '"]').filter(function() {
                    return !$(this).closest('.mode-pane').prop('disabled');
                }).first();
            }

            if (!$field.length) {
                return;
            }

            var id = 'fbError' + index;
            var $message = $('<div class="invalid-feedback d-block"></div>').attr('id', id).text(formErrors[key][0]);
            $field.addClass('is-invalid').attr({ 'aria-invalid': 'true', 'aria-describedby': id });

            if (key === 'service_type' && $('.mode-switch').length) {
                $('.mode-switch').append($message);
            } else if ($field.hasClass('select2-hidden-accessible')) {
                var $container = $field.next('.select2-container').addClass('is-invalid');
                $container.find('.select2-selection').attr('aria-describedby', id);

                // Beside a "+" button the message goes to the end of the row, so it wraps below both.
                if ($field.closest('.fb-pick, .input-group').length) {
                    $field.closest('.fb-pick, .input-group').append($message);
                } else {
                    $container.after($message);
                }
            } else if ($field.closest('.input-group').length) {
                $field.closest('.input-group').append($message);
            } else {
                $field.after($message);
            }
        });

        $('#fbErrorSummary').trigger('focus');
    }

    function numberIn($input) {
        var value = parseFloat($input.val());

        return isNaN(value) ? null : value;
    }

    function round3(value) {
        return Math.round((value + Number.EPSILON) * 1000) / 1000;
    }

    function toBdt(amount, rate) {
        return amount === null || rate === null ? null : round3(amount * rate);
    }

    function money(value) {
        return value === null ? '—' : value.toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    }
</script>
