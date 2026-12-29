{{-- ═══ FINANCIAL SUMMARY: one per job, the same for every shipment mode ═══ --}}
@php
    $amountOf = fn (string $field) => old($field, $freightBooking?->{$field} !== null ? (float) $freightBooking->{$field} : null);
    $currency = old('currency', $freightBooking?->currency ?? 'BDT');
@endphp

<div class="d-flex justify-content-end mb-2">
    <div class="fin-summary-card {{ ($isRfqForm ?? false) ? 'fin-rated' : '' }}">
        <div class="form-header py-1"><i class="fa fa-exchange-alt me-1" aria-hidden="true"></i> Financial Summary</div>
        <div class="fin-summary-body">

            <div class="row g-2 align-items-end mb-2">
                <div class="col-4">
                    <label class="fb-label" for="fbCurrency">Currency</label>
                    <select name="currency" id="fbCurrency" class="form-select fb-input fb-choice">
                        @foreach ($currencies as $option)
                            <option value="{{ $option }}" @selected($currency === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-5">
                    <label class="fb-label" for="fbExchangeRate">Exchange Rate <small class="text-muted fw-normal">(1 = ? BDT)</small></label>
                    <input type="number" id="fbExchangeRate" name="exchange_rate" class="form-control fb-input text-end"
                        step="0.000001" min="0" placeholder="e.g. 110.50" value="{{ $amountOf('exchange_rate') }}">
                </div>
                <div class="col-3">
                    <span class="fb-label">Local Currency</span>
                    <div class="form-control fb-input bg-light text-center fw-bold">BDT</div>
                </div>
            </div>

            <table class="fin-table">
                <colgroup>
                    <col class="fin-col-description">
                    <col class="fin-col-amount">
                    <col class="fin-col-rate">
                    <col class="fin-col-bdt">
                    <col class="fin-col-remove">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-end">Amount <span class="fin-cur-badge" id="fbFinCurHead">{{ $currency }}</span></th>
                        <th scope="col" class="text-end">Rate</th>
                        <th scope="col" class="text-end">BDT</th>
                        <th scope="col"><span class="visually-hidden">Remove</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="fin-buy">
                        <th scope="row"><label for="fbBuyAmount">Buying Rate</label></th>
                        <td><input type="number" id="fbBuyAmount" name="buy_amount" class="form-control text-end" step="0.001" min="0" placeholder="e.g. 1000.250" inputmode="decimal" value="{{ $amountOf('buy_amount') }}"></td>
                        <td></td>
                        <td><output class="fin-output" id="fbBuyBdt" aria-label="Buying rate in BDT">—</output></td>
                        <td class="text-center">
                            @if ($isRfqForm ?? false)
                                <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 add-rate" id="addBuyRate"
                                    title="Add company buying rate" aria-label="Add company buying rate">
                                    <i class="fa fa-plus" aria-hidden="true"></i>
                                </button>
                            @endif
                        </td>
                    </tr>
                    @if ($isRfqForm ?? false)
                        @include('nas-freights.rfqs._buy-rates')
                        @include('nas-freights.rfqs._quote-rates')
                    @endif
                    <tr>
                        <th scope="row"><label for="fbSellAmount">Selling Rate</label></th>
                        <td><input type="number" id="fbSellAmount" name="sell_amount" class="form-control text-end" step="0.001" min="0" placeholder="e.g. 1200.500" inputmode="decimal" value="{{ $amountOf('sell_amount') }}"></td>
                        <td></td>
                        <td><output class="fin-output" id="fbSellBdt" aria-label="Selling rate in BDT">—</output></td>
                        <td></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="fbCommissionAmount">Commission</label></th>
                        <td><input type="number" id="fbCommissionAmount" name="commission_amount" class="form-control text-end" step="0.001" min="0" placeholder="e.g. 50.125" inputmode="decimal" value="{{ $amountOf('commission_amount') }}"></td>
                        <td><input type="number" id="fbCommissionRate" name="commission_exchange_rate" class="form-control text-end" step="0.000001" min="0" placeholder="e.g. 110" aria-label="Commission exchange rate" value="{{ $amountOf('commission_exchange_rate') }}"></td>
                        <td><output class="fin-output" id="fbCommissionBdt" aria-label="Commission in BDT">—</output></td>
                        <td></td>
                    </tr>
                    <tr>
                        <th scope="row" colspan="2"><label for="fbDoCharge">D/O Charges (BDT)</label></th>
                        <td colspan="2"><input type="number" id="fbDoCharge" name="do_charge_bdt" class="form-control text-end" step="0.001" min="0" placeholder="e.g. 3000.000" inputmode="decimal" value="{{ $amountOf('do_charge_bdt') }}"></td>
                        <td></td>
                    </tr>
                </tbody>
                <tbody id="otherCostBody"></tbody>
                <tbody>
                    <tr>
                        <td colspan="5">
                            <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" id="addOtherCost">
                                <i class="fa fa-plus me-1" aria-hidden="true"></i> Add Other Cost
                            </button>
                        </td>
                    </tr>
                    <tr class="fin-row-profit">
                        <th scope="row">Profit</th>
                        <td><output class="fin-output" id="fbProfit" aria-label="Profit in booking currency">—</output></td>
                        <td></td>
                        <td><output class="fin-output" id="fbProfitBdt" aria-label="Profit in BDT">—</output></td>
                        <td></td>
                    </tr>
                    <tr class="fin-row-loss">
                        <th scope="row">Loss</th>
                        <td><output class="fin-output" id="fbLoss" aria-label="Loss in booking currency">—</output></td>
                        <td></td>
                        <td><output class="fin-output" id="fbLossBdt" aria-label="Loss in BDT">—</output></td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<template id="otherCostTemplate">
    <tr class="other-cost-row">
        <td colspan="2">
            <input type="text" name="other_costs[0][description]" class="form-control other-cost-description" maxlength="255"
                placeholder="e.g. Port handling" aria-label="Other cost description">
        </td>
        <td colspan="2">
            <input type="number" name="other_costs[0][amount_bdt]" class="form-control text-end other-cost-amount" step="0.001" min="0"
                placeholder="e.g. 2000.750" inputmode="decimal" aria-label="Other cost amount in BDT">
        </td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-other-cost" aria-label="Remove other cost">
                <i class="fa fa-times" aria-hidden="true"></i>
            </button>
        </td>
    </tr>
</template>
