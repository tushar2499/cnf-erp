{{-- Company buy and quote rate rows. Included before the shipment form script, whose money helpers
     it uses and which must see the rows before it works out profit and loss. --}}
<script>
    var existingBuyRates = @json($formBuyRates);
    var existingQuoteRates = @json($formQuoteRates);

    $(function() {
        var $form = $('#fbForm');
        // A side with company rows has no single rate of its own.
        var singles = { buy: '#fbBuyAmount, #fbBuyBdt', quote: '#fbQuoteAmount, #fbQuoteBdt' };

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
            $('.' + type + '-rate-row').each(function(i) {
                $(this).find('[name]').each(function() {
                    this.name = this.name.replace(/_rates\[\d+\]/, '_rates[' + i + ']');
                });
            });
        }

        function exchangeRate() {
            return $('#fbCurrency').val() === 'BDT' ? 1 : numberIn($('#fbExchangeRate'));
        }

        function inBdt($input) {
            return money(toBdt(numberIn($input), exchangeRate()));
        }

        function showRates() {
            ['buy', 'quote'].forEach(function(type) {
                $(singles[type]).toggleClass('d-none', $('.' + type + '-rate-row').length > 0);
            });

            $('.rate-row').each(function() {
                $(this).find('.rate-bdt').text(inBdt($(this).find('.rate-amount')));
            });
            $('#fbQuoteBdt').text(inBdt($('#fbQuoteAmount')));
        }

        // The shipment form script shows no profit or loss while there are company buying rates.
        function ratesChanged() {
            showRates();
            $('#fbBuyAmount').trigger('input');
        }

        existingBuyRates.forEach(function(rate) {
            addRate('buy', rate);
        });
        existingQuoteRates.forEach(function(rate) {
            addRate('quote', rate);
        });

        $('#addBuyRate').on('click', function() {
            var $row = addRate('buy');
            ratesChanged();
            $row.find('.rate-company').trigger('focus');
        });

        $('#addQuoteRate').on('click', function() {
            var $row = addRate('quote');
            ratesChanged();
            $row.find('.rate-company').trigger('focus');
        });

        $form.on('click', '.remove-rate', function() {
            var $row = $(this).closest('tr');
            var type = $row.hasClass('buy-rate-row') ? 'buy' : 'quote';

            $row.remove();
            reindexRates(type);
            ratesChanged();
            $(type === 'buy' ? '#addBuyRate' : '#addQuoteRate').trigger('focus');
        });

        $form.on('input change', '.rate-amount, #fbQuoteAmount, #fbCurrency, #fbExchangeRate', showRates);

        showRates();
        // Again after the shipment form script has set the rate of a BDT RFQ.
        setTimeout(showRates, 0);
    });
</script>
