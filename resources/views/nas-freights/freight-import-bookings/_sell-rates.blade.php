{{-- The Selling Rate row of an import job and its company rows. The script adds the rows under it. --}}
<tr class="fin-sell">
    <th scope="row"><label for="fbSellAmount">Selling Rate</label></th>
    <td><input type="number" id="fbSellAmount" name="sell_amount" class="form-control text-end" step="0.001" min="0" placeholder="e.g. 1200.500" inputmode="decimal" value="{{ $amountOf('sell_amount') }}"></td>
    <td></td>
    <td><output class="fin-output" id="fbSellBdt" aria-label="Selling rate in BDT">—</output></td>
    <td class="text-center">
        <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 add-rate" id="addSellRate"
            title="Add company selling rate" aria-label="Add company selling rate">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </button>
    </td>
</tr>
<template id="sellRateTemplate">
    <tr class="rate-row sell-rate-row fin-sell">
        <td>
            <input type="text" name="sell_rates[0][company_name]" class="form-control rate-company" maxlength="255"
                placeholder="e.g. MSC" aria-label="Selling rate company">
        </td>
        <td>
            <input type="number" name="sell_rates[0][amount]" class="form-control text-end rate-amount" step="0.001" min="0"
                placeholder="e.g. 1200.500" inputmode="decimal" aria-label="Selling rate amount">
        </td>
        <td></td>
        <td><output class="fin-output rate-bdt" aria-label="Company selling rate in BDT">—</output></td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-rate" aria-label="Remove selling rate">
                <i class="fa fa-times" aria-hidden="true"></i>
            </button>
        </td>
    </tr>
</template>
