{{-- Left side: the job, its short information and its job expenses --}}
@php
    $selectedJobId = old('job_id', $bill?->job_id);

    // Filled from the selected job and saved with the bill as its own copy. Shown as text in #jobInfo.
    $jobFields = [
        'delivery_date'     => ['deliveryDate', old('delivery_date', $bill?->delivery_date?->format('Y-m-d'))],
        'party_name'        => ['partyName', old('party_name', $bill?->party_name)],
        'goods_description' => ['goodsDesc', old('goods_description', $bill?->goods_description)],
        'mate_code'         => ['mateCode', old('mate_code', $bill?->mate_code)],
        'po_no'             => ['poNo', old('po_no', $bill?->po_no)],
        'quantity'          => ['quantity', old('quantity', $bill?->quantity)],
        'quantity_unit'     => ['quantityUnit', old('quantity_unit', $bill?->quantity_unit ?? 'KG')],
        'gross_weight'      => ['grossWeight', old('gross_weight', $bill?->gross_weight)],
        'gross_weight_unit' => ['grossWeightUnit', old('gross_weight_unit', $bill?->gross_weight_unit)],
        'lc_no'             => ['lcNo', old('lc_no', $bill?->lc_no)],
        'lc_ref'            => ['lcRef', old('lc_ref', $bill?->lc_ref)],
        'be_no'             => ['beNo', old('be_no', $bill?->be_no)],
        'be_date'           => ['beDate', old('be_date', $bill?->be_date?->format('Y-m-d'))],
        'invoice_no'        => ['invoiceNo', old('invoice_no', $bill?->invoice_no)],
        'invoice_ref'       => ['invoiceRef', old('invoice_ref', $bill?->invoice_ref)],
        'invoice_date'      => ['invoiceDate', old('invoice_date', $bill?->invoice_date?->format('Y-m-d'))],
        'invoice_value'     => ['invoiceValue', old('invoice_value', $bill?->invoice_value)],
        'currency_type'     => ['currencyType', old('currency_type', $bill?->job?->currency_type ?? $bill?->currency_type)],
        'currency_rate'     => ['currencyRate', old('currency_rate', $bill?->job?->currency_rate ?? $bill?->currency_rate)],
        'invoice_value_bdt' => ['invoiceValueBdt', old('invoice_value_bdt', $bill?->invoice_value_bdt)],
        'assessable_value'  => ['assessableValue', old('assessable_value', $assessableValue ?? $bill?->assessable_value)],
        'bl_no'             => ['blNo', old('bl_no', $bill?->bl_no)],
        'bl_ref'            => ['blRef', old('bl_ref', $bill?->bl_ref)],
        'bl_date'           => ['blDate', old('bl_date', $bill?->bl_date?->format('Y-m-d'))],
    ];

    // key => [label, spans the full width, always visible]
    $jobInfo = [
        'jobNumber'       => ['Job No', true, true],
        'party'           => ['Party Name', true, true],
        'address'         => ['Address', true, true],
        'goods'           => ['Goods Description', true, true],
        'invoiceValue'    => ['Invoice Value', false, true],
        'assessableValue' => ['Assessable Value', false, true],
    ];
@endphp

<div class="bill-pane">
    <section class="section-card job-card" aria-labelledby="jobPanelTitle">
        <div class="form-header" id="jobPanelTitle">
            <i class="fa fa-briefcase me-1" aria-hidden="true"></i> Job Information
        </div>
        <div class="section-body">
            <label class="bill-form-label" for="jobSelect">Job No <span class="text-danger">*</span></label>
            <select name="job_id" id="jobSelect" class="form-select bill-input" style="width:100%">
                @if ($selectedJobId)
                    <option value="{{ $selectedJobId }}" selected>
                        {{ old('job_no', $bill?->job_no) }} — {{ old('party_name', $bill?->party_name) }}
                    </option>
                @endif
            </select>
            <input type="hidden" name="job_no" id="jobNo" value="{{ old('job_no', $bill?->job_no) }}">

            @foreach ($jobFields as $name => [$id, $value])
                <input type="hidden" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}">
            @endforeach
            {{-- A textarea, so the address keeps its line breaks --}}
            <textarea name="party_address" id="partyAddress" class="d-none" readonly>{{ old('party_address', $bill?->party_address) }}</textarea>

            <div class="job-info-note" id="jobInfoNote">Select a job to see its information.</div>
            <dl class="job-info d-none" id="jobInfo">
                @foreach ($jobInfo as $key => [$label, $isWide, $isCritical])
                    <div class="job-info-item {{ $isWide ? 'is-wide' : '' }} {{ $isCritical ? 'is-critical' : '' }}">
                        <dt>{{ $label }}</dt>
                        <dd data-info="{{ $key }}" data-always="{{ $isCritical ? '1' : '0' }}">—</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    @include('chevron.cnf.bills._rules-card')

    <section class="section-card expense-card" aria-labelledby="expensePanelTitle">
        <div class="form-header d-flex align-items-center gap-2">
            <span id="expensePanelTitle">
                <i class="fa fa-money-check-alt me-1" aria-hidden="true"></i> Job Expenses
                <span id="expenseCount"></span>
            </span>
            <span id="expenseSpinner" class="spinner-border spinner-border-sm ms-auto d-none" role="status">
                <span class="visually-hidden">Loading job expenses</span>
            </span>
        </div>
        <div class="expense-note" id="expenseNote" role="status">Select a job to see its expenses.</div>
        <div class="expense-retry d-none" id="expenseRetryWrap">
            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="expenseRetry">Try again</button>
        </div>
        {{-- Shown only when the job has an approved receiptable expense --}}
        <div class="expense-toolbar d-none" id="expenseToolbar">
            <span>
                Receiptable <small>(approved)</small>
                <strong class="ms-1" id="expenseReceiptableTotal">0.00</strong>
            </span>
            <button type="button" class="btn btn-sm btn-outline-success" id="addReceiptable">
                <i class="fa fa-plus me-1" aria-hidden="true"></i><span id="addReceiptableLabel">Add all receiptable</span>
            </button>
        </div>
        <div class="expense-add-message d-none" id="expenseAddMessage" role="status" aria-live="polite"></div>
        <div class="expense-scroll d-none" id="expenseList" tabindex="0" role="region" aria-label="Job expenses by category">
        </div>
        <dl class="expense-totals d-none" id="expenseTotals">
            <div class="expense-total-line">
                <dt>Total expense <small>(approved)</small></dt>
                <dd id="expenseTotal">0.00</dd>
            </div>
            <div class="expense-total-line is-other-branch d-none" id="expenseOtherBranchLine">
                <dt>Of which other branches</dt>
                <dd id="expenseOtherBranch">0.00</dd>
            </div>
            <div class="expense-total-line is-unapproved d-none" id="expenseUnapprovedLine">
                <dt>Not yet approved</dt>
                <dd id="expenseUnapproved">0.00</dd>
            </div>
        </dl>
    </section>
</div>
