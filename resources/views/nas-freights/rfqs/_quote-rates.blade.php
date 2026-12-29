{{-- The Quote Rate row of an import RFQ and its company rows. Profit and loss do not use them. --}}
<tr class="fin-quote">
    <th scope="row"><label for="fbQuoteAmount">Quote Rate</label></th>
    <td><input type="number" id="fbQuoteAmount" name="quote_amount" class="form-control text-end" step="0.001" min="0" placeholder="e.g. 1200.500" inputmode="decimal" value="{{ $formQuoteAmount }}"></td>
    <td></td>
    <td><output class="fin-output" id="fbQuoteBdt" aria-label="Quote rate in BDT">—</output></td>
    <td class="text-center">
        <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 add-rate" id="addQuoteRate"
            title="Add company quote rate" aria-label="Add company quote rate">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </button>
    </td>
</tr>
<template id="quoteRateTemplate">
    <tr class="rate-row quote-rate-row fin-quote">
        <td>
            <input type="text" name="quote_rates[0][company_name]" class="form-control rate-company" maxlength="255"
                placeholder="e.g. MSC" aria-label="Quote rate company">
        </td>
        <td>
            <input type="number" name="quote_rates[0][amount]" class="form-control text-end rate-amount" step="0.001" min="0"
                placeholder="e.g. 1200.500" inputmode="decimal" aria-label="Quote rate amount">
        </td>
        <td></td>
        <td><output class="fin-output rate-bdt" aria-label="Company quote rate in BDT">—</output></td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-rate" aria-label="Remove quote rate">
                <i class="fa fa-times" aria-hidden="true"></i>
            </button>
        </td>
    </tr>
</template>
