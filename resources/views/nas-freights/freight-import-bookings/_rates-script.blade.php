{{-- Company buying and selling rate rows of an import job: a side's Buying or Selling Rate is their total.
     Included before the shipment form script, whose money helpers it uses and which must see the totals
     before it works out profit and loss. The RFQ has its own script: it never adds its rows up. --}}
<script>
    var existingBuyRates = @json($formBuyRates);
    var existingSellRates = @json($formSellRates);

    $(function() {
        var $form = $('#fbForm');
        var sides = {
            buy: { total: '#fbBuyAmount', add: '#addBuyRate' },
            sell: { total: '#fbSellAmount', add: '#addSellRate' }
        };

        function rowsOf(type) {
            return $('.' + type + '-rate-row');
        }

        function addRate(type, rate) {
            var template = document.getElementById(type + 'RateTemplate').content;
            var $row = $(template.cloneNode(true).querySelector('tr'));
            $('#' + type + 'RateTemplate').before($row);

            if (rate) {
                $row.find('.rate-company').val(rate.company_name);
                $row.find('.rate-amount').val(rate.amount);
            }

            reindexRates(type);

            return $row;
        }

        // Names carry the row number, so a validation error finds its own field.
        function reindexRates(type) {
            rowsOf(type).each(function(i) {
                $(this).find('[name]').each(function() {
                    this.name = this.name.replace(/_rates\[\d+\]/, '_rates[' + i + ']');
                });
            });
        }

        // A preview only: the server converts and adds the rows up the same way.
        function showRates() {
            var exchangeRate = $('#fbCurrency').val() === 'BDT' ? 1 : numberIn($('#fbExchangeRate'));

            $.each(sides, function(type, side) {
                var $rows = rowsOf(type);
                var sum = null;

                $rows.each(function() {
                    var amount = numberIn($(this).find('.rate-amount'));
                    $(this).find('.rate-bdt').text(money(toBdt(amount, exchangeRate)));

                    if (amount !== null) {
                        sum = round3((sum || 0) + amount);
                    }
                });

                // With company rows the side's own box shows their total and is not typed in.
                $(side.total).prop('readonly', $rows.length > 0).toggleClass('bg-light', $rows.length > 0);

                if ($rows.length) {
                    $(side.total).val(sum === null ? '' : sum);
                }
            });
        }

        // The shipment form script then works out profit and loss again.
        function ratesChanged() {
            showRates();
            $('#fbBuyAmount').trigger('input');
        }

        existingBuyRates.forEach(function(rate) {
            addRate('buy', rate);
        });
        existingSellRates.forEach(function(rate) {
            addRate('sell', rate);
        });

        $.each(sides, function(type, side) {
            $(side.add).on('click', function() {
                var isFirst = !rowsOf(type).length;
                var typed = $(side.total).val();
                var $row = addRate(type);

                // A single rate already typed becomes the first company's amount, so it is not lost.
                if (isFirst) {
                    $row.find('.rate-amount').val(typed);
                }

                ratesChanged();
                $row.find('.rate-company').trigger('focus');
            });
        });

        $form.on('click', '.remove-rate', function() {
            var $row = $(this).closest('tr');
            var type = $row.hasClass('buy-rate-row') ? 'buy' : 'sell';

            $row.remove();
            reindexRates(type);

            if (!rowsOf(type).length) {
                $(sides[type].total).val('');
            }

            ratesChanged();
            $(sides[type].add).trigger('focus');
        });

        $form.on('input change', '.rate-amount', ratesChanged);
        $form.on('input change', '#fbCurrency, #fbExchangeRate', showRates);

        showRates();
    });
</script>
