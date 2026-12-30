{{-- Right side: totals on one half, customer advance and due amount on the other --}}
@php
    $commissionOn = old('commission_on', $bill?->commission_on ?? 'ASSESSABLE');
    $isManualCommission = in_array($commissionOn, $typedCommissionModes, true);
    $hasRows = collect(old('rows', $existingRows))->isNotEmpty();
@endphp

<div class="section-card">
    <div class="form-header"><i class="fa fa-calculator me-1" aria-hidden="true"></i> Summary</div>
    <div class="row g-0">
        <div class="col-md-6 summary-col">
            {{-- Sub Total: the sum of the rows. A bill without rows is saved by the sub total typed here. --}}
            <div class="totals-row totals-row-subtotal">
                <label class="totals-label" for="subTotal">Sub Total</label>
                <input type="number" name="sub_total" id="subTotal"
                    class="form-control totals-input text-end {{ $errors->has('sub_total') ? 'is-invalid' : '' }}"
                    step="0.01" min="0" inputmode="decimal" placeholder="e.g. 143456.51"
                    aria-describedby="subTotalFeedback"
                    aria-invalid="{{ $errors->has('sub_total') ? 'true' : 'false' }}"
                    value="{{ old('sub_total', $bill?->sub_total) }}" @readonly($hasRows)>
            </div>
            <div class="advance-feedback is-error {{ $errors->has('sub_total') ? '' : 'd-none' }}"
                id="subTotalFeedback" role="alert">{{ $errors->first('sub_total') }}</div>
            <hr class="totals-divider">
            {{-- Commission On --}}
            <div class="totals-row">
                <label class="totals-label" for="commissionOn">Commission On</label>
                <select name="commission_on" id="commissionOn" class="form-select totals-input"
                    style="font-size:.7rem;">
                    @foreach ($commissionOnOptions as $opt)
                        <option value="{{ $opt }}" {{ $commissionOn === $opt ? 'selected' : '' }}>
                            {{ $opt }}</option>
                    @endforeach
                </select>
            </div>
            {{-- Comm Rate + Amount --}}
            <div class="totals-row">
                <label class="totals-label" for="commissionRate">Comm. Rate %</label>
                <div class="d-flex gap-1 comm-rate-row" style="flex:1; min-width:0;">
                    <input type="number" name="commission_rate" id="commissionRate"
                        class="form-control totals-input text-end" step="0.01"
                        value="{{ $isManualCommission ? '0' : old('commission_rate', $bill?->commission_rate) }}"
                        placeholder="0.00" style="flex:0 0 4rem;" {{ $isManualCommission ? 'readonly' : '' }}>
                    <input type="number" name="commission_amount" id="commissionAmount"
                        class="form-control totals-input text-end" step="0.01"
                        value="{{ old('commission_amount', $bill?->commission_amount ?? 0) }}" placeholder="Amount"
                        aria-label="Commission amount" style="flex:1; min-width:0;"
                        {{ $isManualCommission ? '' : 'readonly' }}>
                </div>
            </div>
            {{-- The customer's commission rule and whether the form follows it. Only the commission is filled in by a rule. --}}
            <div class="rule-line d-none" id="ruleLine" role="status" aria-live="polite">
                <span class="rule-line-text"><i class="fa rule-line-icon" id="ruleLineIcon" aria-hidden="true"></i><span id="ruleLineText"></span></span>
                <span class="rule-line-actions">
                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 d-none" id="ruleApply">Apply rule</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 d-none" id="ruleRetry">Try again</button>
                </span>
            </div>
            <hr class="totals-divider">
            {{-- VAT: only the percentage is typed. The amount is worked out from the ticked rows. --}}
            <div class="totals-row">
                <label class="totals-label" for="vatRate">VAT %</label>
                <div class="d-flex gap-1 comm-rate-row" style="flex:1; min-width:0;">
                    <input type="number" name="vat_rate" id="vatRate"
                        class="form-control totals-input text-end {{ $errors->has('vat_rate') ? 'is-invalid' : '' }}"
                        step="0.01" min="0" max="100" inputmode="decimal" placeholder="00" style="flex:0 0 4rem;"
                        aria-describedby="vatRateFeedback"
                        aria-invalid="{{ $errors->has('vat_rate') ? 'true' : 'false' }}"
                        value="{{ old('vat_rate', $bill?->vat_rate) }}">
                    <input type="number" id="vatAmount" class="form-control totals-input text-end" step="0.01"
                        value="{{ $bill?->vat_amount ?? 0 }}" aria-label="VAT amount" style="flex:1; min-width:0;"
                        readonly tabindex="-1">
                </div>
            </div>
            <div class="advance-feedback is-error {{ $errors->has('vat_rate') ? '' : 'd-none' }}" id="vatRateFeedback"
                role="alert">{{ $errors->first('vat_rate') }}</div>
            <div class="advance-feedback is-warning d-none" id="vatDoubleNote" role="status">
                <i class="fa fa-exclamation-triangle me-1" aria-hidden="true"></i>A VAT row is also on this bill. Check VAT
                is not charged twice.
            </div>
            <hr class="totals-divider">
            {{-- Total Payable --}}
            <div class="totals-row totals-row-total">
                <label class="totals-label" for="totalPayable">Total Payable</label>
                <input type="number" name="total_payable" id="totalPayable"
                    class="form-control totals-input text-end fw-semibold" step="0.01"
                    value="{{ old('total_payable', $bill?->total_payable ?? 0) }}" readonly>
            </div>
            {{-- Deductions --}}
            <div class="totals-row">
                <label class="totals-label" for="lessDutyTax">Less Duty &amp; Tax</label>
                <input type="number" name="less_customs_duty_tax" id="lessDutyTax"
                    class="form-control totals-input text-end" step="0.01"
                    value="{{ old('less_customs_duty_tax', $bill?->less_customs_duty_tax ?? 0) }}" placeholder="0.00">
            </div>
            <div class="totals-row">
                <label class="totals-label" for="incomeTax">Income Tax C&amp;F</label>
                <input type="number" name="income_tax_cnf_com" id="incomeTax"
                    class="form-control totals-input text-end" step="0.01"
                    value="{{ old('income_tax_cnf_com', $incomeTaxValue ?? $bill?->income_tax_cnf_com ?? 0) }}" placeholder="0.00">
            </div>
            {{-- Beximco: says the amount is in the Less E-Payment row, or why the bill has no such row --}}
            <div class="text-muted text-end d-none" id="incomeTaxInEPayment" role="status" style="font-size:.68rem;"></div>
            <hr class="totals-divider">
            {{-- Only for a bill type the customer's setting rounds (context/plans/134). Not posted: the server works it out again. --}}
            <div class="totals-row {{ in_array(old('bill_type', $bill?->bill_type), $roundedBillTypes ?? [], true) ? '' : 'd-none' }}" id="roundOffRow">
                <label class="totals-label" for="roundOff">Round Off</label>
                <input type="number" id="roundOff" class="form-control totals-input text-end" step="0.01"
                    value="{{ number_format((float) $bill?->round_off, 2, '.', '') }}" readonly tabindex="-1">
            </div>
            {{-- Net Payable --}}
            <div class="totals-row totals-row-net">
                <label class="totals-label" for="netPayable">Net Payable</label>
                <input type="number" name="net_payable" id="netPayable"
                    class="form-control totals-input text-end fw-bold" step="0.01"
                    value="{{ old('net_payable', $bill?->net_payable ?? 0) }}" readonly>
            </div>
        </div>

        <div class="col-md-6 summary-col is-advance">
            {{-- Customer advance: job-wise collection, total balance, and what this bill may use --}}
            <details class="advance-panel" id="advancePanel" aria-live="polite" aria-busy="false" open>
                <summary class="advance-panel-head">
                    <i class="fa fa-wallet" aria-hidden="true"></i> Customer Advance
                    <span class="advance-brief" id="advanceBrief"></span>
                    <span id="advanceSpinner" class="spinner-border spinner-border-sm d-none" role="status">
                        <span class="visually-hidden">Loading advance</span>
                    </span>
                    <i class="fa fa-chevron-down advance-chevron" aria-hidden="true"></i>
                </summary>
                <div class="advance-note" id="advanceNote">Select a job to see the customer's advance.</div>
                <div class="d-none" id="advanceStats">
                    <dl class="mb-0">
                        <div class="advance-line">
                            <dt>Customer</dt>
                            <dd id="advCustomer">—</dd>
                        </div>
                    </dl>
                    {{-- Date-wise advance collected for the selected job; hidden when there is none --}}
                    <div class="advance-collections d-none" id="advJobSection" role="region"
                        aria-labelledby="advJobTitle">
                        <div class="advance-collections-title" id="advJobTitle">Advance collected for this job</div>
                        <div class="advance-collections-scroll" tabindex="0">
                            <table class="advance-collections-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Date</th>
                                        <th scope="col">Receipt</th>
                                        <th scope="col" class="text-end">Amount</th>
                                    </tr>
                                </thead>
                                <tbody id="advJobRows"></tbody>
                                <tfoot>
                                    <tr>
                                        <th scope="row" colspan="2">Total collected</th>
                                        <td class="text-end" id="advJobTotal">0.00</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <dl class="mb-0">
                        <div class="advance-line">
                            <dt>Total advance balance</dt>
                            <dd id="advTotal">0.00</dd>
                        </div>
                        <div class="advance-line advance-line-max">
                            <dt>From recorded advance</dt>
                            <dd id="advMax">0.00</dd>
                        </div>
                    </dl>
                </div>
                <div class="advance-actions d-none" id="advanceActions">
                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" id="useJobAdvance">Use job
                        advance</button>
                    <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" id="useMaxAdvance">Use
                        maximum</button>
                    <a href="#" class="btn btn-sm btn-link py-0 px-1 d-none" id="advanceStatement" target="_blank"
                        rel="noopener">View statement</a>
                </div>
            </details>
            {{-- Advance --}}
            <div class="totals-row">
                <label class="totals-label" for="advanceAmount">Advance Amount</label>
                <input type="number" name="advance_amount" id="advanceAmount"
                    class="form-control totals-input text-end {{ $errors->has('advance_amount') ? 'is-invalid' : '' }}"
                    step="0.01" min="0" aria-describedby="advanceFeedback"
                    aria-invalid="{{ $errors->has('advance_amount') ? 'true' : 'false' }}"
                    value="{{ old('advance_amount', $bill?->advance_amount ?? 0) }}" placeholder="0.00">
            </div>
            <div class="advance-feedback {{ $errors->has('advance_amount') ? 'is-error' : '' }}"
                id="advanceFeedback" role="status">{{ $errors->first('advance_amount') }}</div>
            <hr class="totals-divider">
            {{-- Due Amount --}}
            <div class="totals-row due-row">
                <label class="totals-label" for="dueAmount">Due Amount</label>
                <input type="number" name="due_amount" id="dueAmount"
                    class="form-control totals-input text-end fw-bold text-danger" step="0.01"
                    value="{{ old('due_amount', $bill?->due_amount ?? 0) }}" readonly>
            </div>
        </div>
    </div>
</div>
