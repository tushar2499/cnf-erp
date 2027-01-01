{{-- A company buying rate of an import RFQ or import job. The script adds its rows under the Buying Rate row. --}}
<template id="buyRateTemplate">
    <tr class="rate-row buy-rate-row fin-buy">
        <td>
            <input type="text" name="buy_rates[0][company_name]" class="form-control rate-company" maxlength="255"
                placeholder="e.g. Maersk Line" aria-label="Buying rate company">
        </td>
        <td>
            <input type="number" name="buy_rates[0][amount]" class="form-control text-end rate-amount" step="0.001" min="0"
                placeholder="e.g. 1000.250" inputmode="decimal" aria-label="Buying rate amount">
        </td>
        <td></td>
        <td><output class="fin-output rate-bdt" aria-label="Company buying rate in BDT">—</output></td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-rate" aria-label="Remove buying rate">
                <i class="fa fa-times" aria-hidden="true"></i>
            </button>
        </td>
    </tr>
</template>
