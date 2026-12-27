@extends('nas-freights.layouts.app')

@section('title', isset($bill) ? 'Edit Bill — '.$bill->bill_no : 'New Import Booking/Job Bill')

@push('styles')
<style>
/* ── Panels ── */
.panel { border: 1px solid #dee2e6; border-radius: .4rem; overflow: hidden; margin-bottom: 1rem; }
.panel-header {
    display: flex; align-items: center; gap: .45rem;
    padding: .45rem .85rem; font-size: .8rem; font-weight: 700;
    color: #fff; background: #1e293b;
}
.panel-body { padding: .75rem .85rem; }

/* ── Booking info ── */
.info-label { font-size: .67rem; font-weight: 700; color: #6b7a99; text-transform: uppercase; letter-spacing: .04em; margin-bottom: .1rem; }
.info-value { font-size: .8rem; color: #1e293b; }
.booking-search-panel .panel-header { background: #0a4f3c; }
.booking-info-panel .panel-header  { background: #155e75; }
.booking-expense-panel .panel-header { background: #047857; }

/* ── Job expense (read-only reference beside the bill form) ── */
.expense-toggle {
    display: inline-flex; align-items: center; gap: .45rem; min-height: 32px;
    padding: 0; border: 0; background: none; color: inherit; font: inherit; cursor: pointer;
}
.expense-toggle:focus-visible { outline: 2px solid #fff; outline-offset: 2px; border-radius: .2rem; }
.expense-toggle .expense-chevron { font-size: .65rem; transition: transform .15s; }
.expense-toggle.collapsed .expense-chevron { transform: rotate(-90deg); }
.expense-table { font-size: .76rem; }
.expense-table th { background: #ecfdf5; color: #14532d; font-size: .7rem; font-weight: 700; white-space: nowrap; }
.expense-table td { vertical-align: top; overflow-wrap: anywhere; }
.expense-table td.text-end { white-space: nowrap; font-variant-numeric: tabular-nums; }
.expense-meta { font-size: .68rem; color: #6b7280; }
.expense-total-row td { font-weight: 700; background: #f0fdf4; border-top: 2px solid #14532d; }
@media (prefers-reduced-motion: reduce) { .expense-toggle .expense-chevron { transition: none; } }

/* ── Bill form ── */
.bill-type-btn {
    flex: 1; padding: .55rem; border: 2px solid #dee2e6; border-radius: .4rem;
    background: #fff; cursor: pointer; transition: all .15s; font-size: .82rem; font-weight: 600; text-align: center;
}
.bill-type-btn:hover { border-color: #14b8a6; }
.bill-type-btn.active-customer { border-color: #1e40af; background: #dbeafe; color: #1e40af; }
.bill-type-btn.active-agent    { border-color: #854d0e; background: #fef9c3; color: #854d0e; }
.bill-type-btn.disabled-type   { opacity: .4; cursor: not-allowed; pointer-events: none; }

.form-label { font-size: .79rem; font-weight: 600; color: #374151; margin-bottom: .2rem; }
.req { color: #dc2626; }
.ro-field { background: #f1f5f9 !important; color: #6b7280; }

/* ── Items table ── */
#itemsTable th {
    background: #1e293b; color: #e2e8f0;
    font-size: .76rem; font-weight: 600;
    padding: .4rem .5rem; white-space: nowrap;
}
#itemsTable td { padding: .22rem .4rem; vertical-align: middle; }
#itemsTable tbody tr:nth-child(even) { background: #f8fafc; }
#itemsTable input { font-size: .78rem; padding: .2rem .35rem; height: auto; }
#itemsTable .select2-container { min-width: 150px; }
#itemsTable .select2-container .select2-selection { font-size: .78rem; min-height: calc(1.5em + .5rem + 2px); }
#itemsTable .select2-container .select2-selection__rendered { padding-top: .1rem; padding-bottom: .1rem; }
#itemsTable .desc-field { min-width: 0; }
#itemsTable .btn-desc-mode { flex: 0 0 auto; line-height: 1; }
.select2-results__option .add-new-desc { color: #15803d; font-weight: 600; }

/* ── Bill number prefix (typed by the user) ── */
.prefix-note { font-size: .76rem; color: #6b7280; }

/* Duplicate description: red border + inline message (icon + text, not colour alone) */
#itemsTable tr.desc-duplicate .form-control,
#itemsTable tr.desc-duplicate .select2-container .select2-selection { border-color: #dc2626 !important; box-shadow: 0 0 0 .15rem rgba(220, 38, 38, .15); }
#itemsTable tr.desc-duplicate { background: #fef2f2 !important; }
#itemsTable .desc-error { font-size: .72rem; font-weight: 600; color: #b91c1c; margin-top: .2rem; }

.subtotal-row td { font-weight: 600; background: #f0fdf4 !important; border-top: 2px solid #14b8a6 !important; }
.vat-row td { background: #fefce8 !important; border-top: 1px solid #e2e8f0 !important; }
.vat-row .vat-label { font-size: .76rem; font-weight: 700; color: #92400e; white-space: nowrap; }
.grand-total-row td { font-weight: 700; background: #dcfce7 !important; border-top: 2px solid #16a34a !important; font-size: .83rem; }
.total-label { font-size: .8rem; }

/* ── Currency badge ── */
.currency-badge {
    display: inline-block; min-width: 52px; text-align: center;
    padding: .18rem .55rem; border-radius: 2rem; font-size: .74rem; font-weight: 700;
    background: #e0f2fe; color: #0369a1;
}
.currency-badge.bdt { background: #dcfce7; color: #166534; }

</style>
@endpush

@section('content')

<div class="d-flex align-items-center justify-content-between mb-2">
    <div></div>
    <div class="fw-bold" style="font-size:.9rem; color:#0a4f3c;">
        @if(isset($bill))
            Edit Bill &nbsp;<span class="badge bg-light text-dark border">{{ $bill->bill_no }}</span>
        @else
            New Import Booking/Job Bill
        @endif
    </div>
    <div class="d-flex flex-wrap justify-content-end gap-2">
        @if(isset($bill))
            @if(auth()->user()->hasPermission('freight.import-booking-bill.view'))
                <a href="{{ route('nas-freights.freight-import-booking-bills.show', $bill->id) }}" class="btn btn-sm btn-outline-info">
                    <i class="fa fa-eye me-1"></i> View
                </a>
            @endif
            @if(auth()->user()->hasPermission('freight.import-booking-bill.print'))
                <a href="{{ route('nas-freights.freight-import-booking-bills.print', $bill->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success">
                    <i class="fa fa-print me-1"></i> Print
                </a>
            @endif
            @if(auth()->user()->hasPermission('freight.import-booking-bill.create'))
                {{-- Opens the new bill page with this bill's booking/job already selected --}}
                <a href="{{ route('nas-freights.freight-import-booking-bills.create', ['booking_id' => $bill->freight_booking_id]) }}"
                   id="btnNewBill" class="btn btn-sm btn-outline-primary">
                    <i class="fa fa-plus me-1"></i> New Bill
                </a>
            @endif
        @endif
        <a href="{{ route('nas-freights.freight-import-booking-bills.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1"></i> Back To List
        </a>
    </div>
</div>

@if (session('success'))
<div class="alert alert-success alert-dismissible fade show py-2 mb-3" role="status">
    {{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

@if($errors->any())
<div class="alert alert-danger alert-dismissible fade show py-2 mb-3">
    <ul class="mb-0 small">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
@endif

<form id="billForm" method="POST"
      action="{{ isset($bill) ? route('nas-freights.freight-import-booking-bills.update', $bill->id) : route('nas-freights.freight-import-booking-bills.store') }}">
    @csrf
    @if(isset($bill)) @method('PUT') @endif
    <input type="hidden" name="freight_booking_id" id="hidBookingId" value="{{ $booking?->id ?? '' }}">

    <div class="row g-3">

        @php $initCurrency = old('currency', isset($bill) ? $bill->currency : 'BDT'); @endphp
        {{-- ══════════════════════════ LEFT — Booking Info ══════════════════════════ --}}
        <div class="col-lg-5">

            {{-- Booking Search (create + edit) --}}
            <div class="panel booking-search-panel">
                <div class="panel-header"><i class="fa fa-search"></i> {{ isset($bill) ? 'Change Booking/Job' : 'Select Booking/Job' }}</div>
                <div class="panel-body">
                    <label class="form-label" for="bookingSelect">Import Booking/Job No / Customer <span class="req">*</span></label>
                    <select id="bookingSelect" class="form-select form-select-sm w-100">
                        @if($booking)
                            <option value="{{ $booking->id }}" selected>
                                {{ $booking->freight_booking_no }}{{ $booking->customer ? ' — '.$booking->customer->name : '' }}
                            </option>
                        @else
                            <option value="">Search booking/job (min 2 chars)…</option>
                        @endif
                    </select>
                </div>
            </div>

            {{-- Booking Info Panel (shown after selection) --}}
            <div class="panel booking-info-panel" id="bookingInfoPanel" @if(!$booking) style="display:none" @endif>
                <div class="panel-header"><i class="fa fa-ship"></i> Booking/Job Details</div>
                <div class="panel-body" id="bookingInfoBody">
                    @if($booking)
                        @include('nas-freights.freight-import-booking-bills._booking-info', ['booking' => $booking])
                    @endif
                </div>
            </div>

            {{-- Job Expense (read-only reference; shown after selection, same permission as the booking/job expense) --}}
            <div id="bookingExpenseWrap">
                @if($booking)
                    @include('nas-freights.freight-import-booking-bills._booking-expense', ['booking' => $booking])
                @endif
            </div>

        </div>

        {{-- ══════════════════════════ RIGHT — Bill Form ══════════════════════════ --}}
        <div class="col-lg-7">

            <div class="panel">
                <div class="panel-header"><i class="fa fa-file-invoice-dollar"></i> Bill Details</div>
                <div class="panel-body">

                    {{-- A partial bill (a job's second and later bill) carries a prefix on its Bill Ref and/or Job No. --}}
                    @php
                        $needsPrefix = ! isset($bill) && $booking && $booking->bills->contains(fn ($jobBill) => $jobBill->isPlain());
                        $prefixRef = old('bill_prefix_ref', isset($bill) ? $bill->bill_prefix_ref : ($needsPrefix ? \App\Models\NasFreights\NasFreightsFreightImportBookingBill::EXTRA_BILL_PREFIX_REF : ''));
                        $prefixJob = old('bill_prefix_job', isset($bill) ? $bill->bill_prefix_job : ($needsPrefix ? \App\Models\NasFreights\NasFreightsFreightImportBookingBill::EXTRA_BILL_PREFIX_JOB : ''));
                    @endphp
                    <div class="mb-3" id="prefixPanel" style="display:none">
                        <span class="form-label d-block">Partial Bill Prefix <span class="req" id="prefixRequired">*</span></span>
                        <div class="prefix-note mb-2" id="prefixNote"></div>
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label" for="prefixBillRef"><i class="fa fa-receipt me-1" aria-hidden="true"></i> Bill Ref</label>
                                <input type="text" id="prefixBillRef" name="bill_prefix_ref" maxlength="100" autocomplete="off"
                                    class="form-control form-control-sm prefix-input @error('bill_prefix_ref') is-invalid @enderror" @error('bill_prefix_ref') aria-invalid="true" aria-describedby="bill_prefix_ref-error" @enderror
                                    placeholder="e.g. _PB" value="{{ $prefixRef }}">
                                @error('bill_prefix_ref')<div id="bill_prefix_ref-error" role="alert" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="prefixJobNo"><i class="fa fa-hashtag me-1" aria-hidden="true"></i> Job No</label>
                                <input type="text" id="prefixJobNo" name="bill_prefix_job" maxlength="100" autocomplete="off"
                                    class="form-control form-control-sm prefix-input @error('bill_prefix_job') is-invalid @enderror" @error('bill_prefix_job') aria-invalid="true" aria-describedby="bill_prefix_job-error" @enderror
                                    placeholder="e.g. _PJ" value="{{ $prefixJob }}">
                                @error('bill_prefix_job')<div id="bill_prefix_job-error" role="alert" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div id="prefixError" class="text-danger small mt-1" style="display:none" role="alert">
                            <i class="fa fa-circle-exclamation me-1" aria-hidden="true"></i> Enter a Bill Ref and/or Job No.
                        </div>
                        @error('bill_prefix')
                            <div class="text-danger small mt-1" role="alert"><i class="fa fa-circle-exclamation me-1" aria-hidden="true"></i> {{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Bill Date --}}
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="billDate">Bill Date <span class="req">*</span></label>
                            <input type="date" id="billDate" name="bill_date" class="form-control form-control-sm @error('bill_date') is-invalid @enderror" @error('bill_date') aria-invalid="true" aria-describedby="bill_date-error" @enderror
                                value="{{ old('bill_date', isset($bill) ? $bill->bill_date->format('Y-m-d') : date('Y-m-d')) }}" required>
                            @error('bill_date')<div id="bill_date-error" role="alert" class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        {{-- Currency Toggle --}}
                        <div class="col-md-6">
                            <label class="form-label d-block">Currency <span class="req">*</span></label>
                            <input type="hidden" name="currency" id="currencyHidden" value="{{ $initCurrency }}">
                            <input type="hidden" name="exchange_rate" id="exchangeRateHidden" value="{{ old('exchange_rate', isset($bill) ? $bill->exchange_rate : 1) }}">
                            <div class="d-flex gap-2">
                                <button type="button" id="btnCurrencyBdt"
                                    class="bill-type-btn {{ $initCurrency === 'BDT' ? 'active-customer' : '' }}">
                                    <i class="fa fa-taka-sign me-1"></i> BDT
                                </button>
                                <button type="button" id="btnCurrencyForeign"
                                    class="bill-type-btn {{ $initCurrency !== 'BDT' ? 'active-agent' : '' }}">
                                    <i class="fa fa-dollar-sign me-1"></i> Foreign Currency
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Foreign currency fields (hidden when BDT) --}}
                    <div id="foreignCurrencyWrap" class="row g-2 mb-3" @if($initCurrency === 'BDT') style="display:none" @endif>
                        <div class="col-md-6">
                            <label class="form-label" for="currencySelect">Currency Code <span class="req">*</span></label>
                            <select id="currencySelect" class="form-select form-select-sm">
                                @foreach(['USD','EUR','GBP','JPY','CNY','SGD','AED','SAR','INR','THB','MYR','HKD'] as $cur)
                                    <option value="{{ $cur }}" {{ $initCurrency === $cur ? 'selected' : '' }}>{{ $cur }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="exchangeRateInput">Exchange Rate (1 unit → BDT) <span class="req">*</span></label>
                            <input type="number" id="exchangeRateInput"
                                class="form-control form-control-sm @error('exchange_rate') is-invalid @enderror" @error('exchange_rate') aria-invalid="true" aria-describedby="exchange_rate-error" @enderror
                                value="{{ old('exchange_rate', isset($bill) && $bill->currency !== 'BDT' ? $bill->exchange_rate : '') }}"
                                step="0.0001" min="0.0001" placeholder="e.g. 123.33">
                            @error('exchange_rate')<div id="exchange_rate-error" role="alert" class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    {{-- Attention / Designation (printed under the addressee) --}}
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="attention"><i class="fa fa-user-tie me-1"></i> Attention</label>
                            <input type="text" id="attention" name="attention" maxlength="150" autocomplete="off"
                                class="form-control form-control-sm @error('attention') is-invalid @enderror" @error('attention') aria-invalid="true" aria-describedby="attention-error" @enderror
                                placeholder="e.g. Mr. Rahman" value="{{ old('attention', $bill->attention ?? '') }}">
                            @error('attention')<div id="attention-error" role="alert" class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="designation"><i class="fa fa-id-badge me-1"></i> Designation</label>
                            <input type="text" id="designation" name="designation" maxlength="150" autocomplete="off"
                                class="form-control form-control-sm @error('designation') is-invalid @enderror" @error('designation') aria-invalid="true" aria-describedby="designation-error" @enderror
                                placeholder="e.g. Manager, Logistics" value="{{ old('designation', $bill->designation ?? '') }}">
                            @error('designation')<div id="designation-error" role="alert" class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    {{-- Bank (optional; printed on the bill as the payment account) --}}
                    @php $selectedBankId = (string) old('fund_id', $bill->fund_id ?? ''); @endphp
                    <div class="mb-3">
                        <label class="form-label" for="bankSelect"><i class="fa fa-university me-1"></i> Bank <span class="text-muted fw-normal">(optional)</span></label>
                        <select id="bankSelect" name="fund_id" class="form-select form-select-sm w-100 @error('fund_id') is-invalid @enderror" @error('fund_id') aria-invalid="true" aria-describedby="fund_id-error" @enderror>
                            <option value="">No bank</option>
                            @foreach($banks as $bank)
                                <option value="{{ $bank->id }}" @selected($selectedBankId === (string) $bank->id)>
                                    {{ $bank->optionLabel() }}{{ $bank->is_active ? '' : ' [Inactive]' }}
                                </option>
                            @endforeach
                        </select>
                        @error('fund_id')<div id="fund_id-error" role="alert" class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @if($banks->isEmpty())
                            <div class="form-text">
                                No banks yet.
                                @if(auth()->user()->hasPermission('freight.bank.list'))
                                    <a href="{{ route('nas-freights.settings.banks.index') }}" target="_blank" rel="noopener">Add one in Settings → Banks</a>.
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- Remarks --}}
                    <div class="mb-3">
                        <label class="form-label" for="remarks">Remarks</label>
                        <textarea id="remarks" name="remarks" class="form-control form-control-sm" rows="2"
                            placeholder="e.g. Part shipment, balance to follow">{{ old('remarks', isset($bill) ? $bill->remarks : '') }}</textarea>
                    </div>

                </div>
            </div>

            {{-- Items + VAT + Grand Total --}}
            <div class="panel">
                <div class="panel-header d-flex justify-content-between align-items-center">
                    <span><i class="fa fa-list-ul me-1"></i> Bill Items</span>
                    <button type="button" id="btnAddRow" class="btn btn-sm btn-outline-light py-0 px-2">
                        <i class="fa fa-plus me-1"></i> Add Row
                    </button>
                </div>
                <div class="panel-body p-0 table-responsive">
                    <table class="table table-bordered mb-0" id="itemsTable">
                        <thead>
                            <tr>
                                <th style="width:28px">#</th>
                                <th>Description / Name <span class="fw-normal d-block">Note (optional)</span></th>
                                <th style="width:90px; min-width:90px">Qty</th>
                                <th style="width:100px; min-width:100px">Rate <span id="currencyLabel" class="currency-badge {{ $initCurrency === 'BDT' ? 'bdt' : '' }}">{{ $initCurrency }}</span></th>
                                <th style="width:95px; min-width:95px">Amount</th>
                                <th style="width:95px; min-width:95px">Amount (BDT)</th>
                                <th style="width:32px"></th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody">
                            {{-- Rows populated by JS --}}
                        </tbody>
                        <tfoot>
                            {{-- Items subtotal --}}
                            <tr class="subtotal-row">
                                <td colspan="4" class="text-end total-label">Items Subtotal</td>
                                <td class="text-end"><span id="totalAmount">0.00</span></td>
                                <td class="text-end"><span id="totalBdt">0.00</span></td>
                                <td></td>
                            </tr>
                            {{-- VAT row --}}
                            <tr class="vat-row">
                                <td class="text-center vat-label">VAT</td>
                                <td colspan="3">
                                    <input type="text" name="vat_title" id="vatTitle" aria-label="VAT title"
                                        class="form-control form-control-sm"
                                        placeholder="e.g. VAT 15%, AIT…"
                                        value="{{ old('vat_title', isset($bill) ? $bill->vat_title : '') }}">
                                </td>
                                <td>
                                    <input type="number" name="vat_amount" id="vatAmount" aria-label="VAT amount"
                                        class="form-control form-control-sm text-end"
                                        placeholder="0.00" min="0" step="0.01"
                                        value="{{ old('vat_amount', isset($bill) && $bill->vat_amount > 0 ? $bill->vat_amount : '') }}">
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm ro-field text-end" id="vatBdt" readonly value="0.00">
                                </td>
                                <td></td>
                            </tr>
                            {{-- Grand total --}}
                            <tr class="grand-total-row">
                                <td colspan="4" class="text-end total-label">Grand Total</td>
                                <td class="text-end"><span id="grandTotalAmt">0.00</span></td>
                                <td class="text-end"><span id="grandTotalBdt">0.00</span></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="panel">
                <div class="panel-body d-flex justify-content-end gap-2 py-2">
                    <a href="{{ route('nas-freights.freight-import-booking-bills.index') }}" class="btn btn-outline-secondary">
                        <i class="fa fa-times me-1"></i> Cancel
                    </a>
                    @if(isset($bill))
                        {{-- First submit button = the one Enter triggers: it stays on the page, so it never loses the user's place --}}
                        <button type="submit" name="save_action" value="stay" class="btn btn-outline-success px-4"
                            title="Save and stay on this page">
                            <i class="fa fa-floppy-disk me-1"></i> Save
                        </button>
                        <button type="submit" name="save_action" value="list" class="btn btn-success px-4"
                            title="Save and go to the bill list">
                            <i class="fa fa-save me-1"></i> Update Bill
                        </button>
                    @else
                        <button type="submit" class="btn btn-success px-4">
                            <i class="fa fa-save me-1"></i> Save Bill
                        </button>
                    @endif
                </div>
            </div>

        </div>
    </div>
</form>
@endsection

@push('scripts')
@php
    // Built here: @json splits its argument on commas, so a longer array written inside it would be cut.
    $existingItems = isset($bill)
        ? $bill->items->map(fn ($item) => ['name' => $item->name, 'quantity' => (float) $item->quantity, 'rate' => $item->rate, 'note' => $item->note])
        : [];
@endphp
<script>
$(function () {

    // Active descriptions from Settings. Only the text is submitted (no ids).
    var descriptionOptions  = @json($descriptions);
    var canAddDescription   = @json($canAddDescription);
    var descriptionStoreUrl = '{{ route('nas-freights.settings.bill-item-descriptions.store') }}';
    var ADD_NEW             = '__add_new__';
    var isEditMode          = @json(isset($bill));
    var formDirty           = false; // true once the user changes anything; cleared when the page has finished loading
    var isSubmitting        = false; // edit page: one click sends one update

    $('#billForm').on('input change', function () { formDirty = true; });

    // ── Prefill items from server (edit mode) ──
    var existingItems = @json($existingItems);
    if (existingItems.length) {
        existingItems.forEach(function (item) { addRow(item.name, item.quantity, item.rate, item.note); });
    } else {
        addRow('', '', '', ''); // one empty row on create
    }

    // ── Bank (optional, clearable) ──
    $('#bankSelect').select2({
        theme: 'bootstrap-5',
        width: '100%',
        allowClear: true,
        placeholder: 'No bank'
    });

    // ── Partial bill prefix: a job's second and later bill carries a Bill Ref and/or Job No ──
    var originalBookingId = @json($bill->freight_booking_id ?? null);
    var savedPrefix       = { ref: @json($bill->bill_prefix_ref ?? ''), job: @json($bill->bill_prefix_job ?? '') };
    var isPlainBill       = isEditMode && !savedPrefix.ref && !savedPrefix.job; // the saved bill has no prefix
    var defaultPrefix     = {
        ref: @json(\App\Models\NasFreights\NasFreightsFreightImportBookingBill::EXTRA_BILL_PREFIX_REF),
        job: @json(\App\Models\NasFreights\NasFreightsFreightImportBookingBill::EXTRA_BILL_PREFIX_JOB)
    };

    function isOwnJob() {
        return isEditMode && String($('#hidBookingId').val()) === String(originalBookingId);
    }

    // The selected job's bills, not counting the one being edited.
    function otherBills() {
        var $data = $('#bookingPrefixData');
        var total = parseInt($data.attr('data-job-bills'), 10) || 0;
        var plain = parseInt($data.attr('data-job-plain-bills'), 10) || 0;

        if (isOwnJob()) {
            total -= 1;
            plain -= isPlainBill ? 1 : 0;
        }

        return { total: total, plain: plain };
    }

    // Only one bill of a job may be without a prefix.
    function needsPrefix() { return otherBills().plain > 0; }

    function updatePrefixPanel() {
        var others = otherBills();
        var show   = others.total > 0 || (isOwnJob() && !isPlainBill);

        $('#prefixPanel').toggle(show);
        $('#prefixRequired').toggle(needsPrefix());

        if (!show) {
            $('.prefix-input').val('').removeClass('is-invalid');
            $('#prefixError').hide();
            return;
        }

        $('#prefixNote').text(needsPrefix()
            ? 'This job already has a bill. This is a partial bill: give it a Bill Ref and/or Job No prefix.'
            : 'Optional for this bill: no other bill of this job is without a prefix.');
    }

    // Another job was picked: start from what suits that job.
    function resetPrefix() {
        var value = isOwnJob() ? savedPrefix : (needsPrefix() ? defaultPrefix : { ref: '', job: '' });

        $('#prefixBillRef').val(value.ref);
        $('#prefixJobNo').val(value.job);
        $('#prefixError').hide();
        $('.prefix-input').removeClass('is-invalid');
        updatePrefixPanel();
    }

    $(document).on('input', '.prefix-input', function () {
        $('#prefixError').hide();
        $('.prefix-input').removeClass('is-invalid');
    });

    updatePrefixPanel();

    // ── Currency toggle (BDT vs Foreign) ──
    function isBdt() { return $('#currencyHidden').val() === 'BDT'; }

    function getExchangeRate() {
        return isBdt() ? 1 : (parseFloat($('#exchangeRateInput').val()) || 1);
    }

    function selectCurrencyMode(mode) {
        if (mode === 'BDT') {
            $('#currencyHidden').val('BDT');
            $('#exchangeRateHidden').val(1);
            $('#foreignCurrencyWrap').hide();
            $('#btnCurrencyBdt').addClass('active-customer');
            $('#btnCurrencyForeign').removeClass('active-agent');
            $('#currencyLabel').text('BDT').addClass('bdt');
        } else {
            var cur = $('#currencySelect').val() || 'USD';
            $('#currencyHidden').val(cur);
            $('#exchangeRateHidden').val($('#exchangeRateInput').val() || '');
            $('#foreignCurrencyWrap').show();
            $('#btnCurrencyBdt').removeClass('active-customer');
            $('#btnCurrencyForeign').addClass('active-agent');
            $('#currencyLabel').text(cur).removeClass('bdt');
        }
        recalc();
    }

    // sync hidden fields when foreign currency inputs change
    $('#currencySelect').on('change', function () {
        $('#currencyHidden').val($(this).val());
        $('#currencyLabel').text($(this).val());
        recalc();
    });
    $('#exchangeRateInput').on('input', function () {
        $('#exchangeRateHidden').val($(this).val());
        recalc();
    });

    $('#btnCurrencyBdt').on('click', function () {
        if (!$(this).hasClass('disabled-type')) selectCurrencyMode('BDT');
    });
    $('#btnCurrencyForeign').on('click', function () { selectCurrencyMode('foreign'); });

    // init on load
    selectCurrencyMode(isBdt() ? 'BDT' : 'foreign');

    // ── Add row ──
    $('#btnAddRow').on('click', function () { addRow('', '', '', ''); });

    // The selected job's cargo quantity; 1 while no job is loaded.
    function jobQuantity() {
        return parseFloat($('#bookingPrefixData').attr('data-job-qty')) || 1;
    }

    // Rows whose quantity the user never typed follow the selected job.
    function applyJobQuantity() {
        $('.item-qty').each(function () {
            if ($(this).data('auto')) $(this).val(jobQuantity());
        });
        recalc();
    }

    // Money is rounded half up, the same as the server does it.
    function money(value) {
        return Math.round(value * 100 * (1 + Number.EPSILON)) / 100;
    }

    // An empty quantity means "take the job's".
    function addRow(name, quantity, rate, note) {
        var idx = $('#itemsBody tr').length;
        var $tr = $('<tr>');
        var isAuto = quantity === '';

        var $note = $('<input type="text" class="form-control form-control-sm item-note mt-1" maxlength="500" placeholder="Note, e.g. 1 x 40HC" aria-label="Item note">')
            .attr('name', 'items[' + idx + '][note]').val(note);
        var $quantity = $('<input type="number" class="form-control form-control-sm item-qty text-end" placeholder="e.g. 2" min="0" step="0.001" required aria-label="Quantity">')
            .attr('name', 'items[' + idx + '][quantity]').val(isAuto ? jobQuantity() : quantity).data('auto', isAuto);
        var $rate = $('<input type="number" class="form-control form-control-sm item-rate text-end" placeholder="e.g. 450.00" min="0" step="0.01" required aria-label="Rate">')
            .attr('name', 'items[' + idx + '][rate]').val(rate);

        $tr.append(
            $('<td class="text-center text-muted" style="font-size:.75rem">').text(idx + 1),
            $('<td>').append(
                $('<div class="desc-cell d-flex align-items-center gap-1">').append(
                    $('<div class="desc-field flex-grow-1">'),
                    $('<button type="button" class="btn btn-sm btn-outline-secondary btn-desc-mode px-2 py-1">')
                ),
                $('<div class="desc-error d-none" role="alert"></div>'),
                $note
            ),
            $('<td>').append($quantity),
            $('<td>').append($rate),
            $('<td>').append(
                $('<input type="text" class="form-control form-control-sm ro-field text-end item-amount" placeholder="0.00" aria-label="Amount" tabindex="-1" readonly>').val('0.00')
            ),
            $('<td>').append(
                $('<input type="text" class="form-control form-control-sm ro-field text-end item-bdt" placeholder="0.00" aria-label="Amount in BDT" tabindex="-1" readonly>').val('0.00')
            ),
            $('<td class="text-center">').append(
                $('<button type="button" class="btn btn-sm btn-outline-danger btn-remove-row py-0 px-1" title="Remove row" aria-label="Remove row"><i class="fa fa-times" aria-hidden="true"></i></button>')
            )
        );

        $('#itemsBody').append($tr);
        // No saved descriptions yet → start as a plain text input so the user can type straight away.
        setDescriptionMode($tr, descriptionOptions.length ? 'select' : 'text', name);
        recalc();
    }

    // ── Description field: dropdown (Select2) <-> plain text input ──
    function destroyDescriptionSelect($el) {
        if ($el.hasClass('select2-hidden-accessible')) $el.select2('destroy');
    }

    function setDescriptionMode($row, mode, value) {
        var $field = $row.find('.desc-field');
        var $btn   = $row.find('.btn-desc-mode');
        value = value || '';

        destroyDescriptionSelect($field.find('.item-name'));
        $field.empty();

        if (mode === 'select') {
            var $sel = buildDescriptionSelect(value);
            $field.append($sel);
            initDescriptionSelect($sel, value);
            $btn.html('<i class="fa fa-keyboard"></i>')
                .attr({ title: 'Type description manually', 'aria-label': 'Type description manually' });
        } else {
            $field.append(
                $('<input type="text" class="form-control form-control-sm item-name" maxlength="255" required placeholder="Type description…">').val(value)
            );
            $btn.html('<i class="fa fa-list"></i>')
                .attr({ title: 'Choose from saved descriptions', 'aria-label': 'Choose from saved descriptions' });
        }

        $row.data('descMode', mode);
        reindex();
        validateDuplicateDescriptions();
    }

    // ── Duplicate description check (case-insensitive, trimmed — mirrors server `distinct:ignore_case`) ──
    // Marks every repeated row with an inline message and returns the first offending row (or null).
    function validateDuplicateDescriptions() {
        var seen = {};
        var firstDuplicate = null;

        $('#itemsBody tr').each(function (i) {
            var $row   = $(this);
            var $field = $row.find('.item-name');
            var raw    = $.trim($field.val() || '');
            var key    = raw.toLowerCase();
            var isDup  = false;

            if (raw !== '' && raw !== ADD_NEW) {
                if (Object.prototype.hasOwnProperty.call(seen, key)) {
                    isDup = true;
                    $row.find('.desc-error').empty()
                        .append('<i class="fa fa-circle-exclamation me-1"></i>')
                        .append(document.createTextNode('Duplicate — already used in row ' + (seen[key] + 1) + '. Each description can be used once.'));
                } else {
                    seen[key] = i;
                }
            }

            $row.toggleClass('desc-duplicate', isDup);
            $row.find('.desc-error').toggleClass('d-none', !isDup);
            $field.attr('aria-invalid', isDup ? 'true' : 'false');
            if (isDup && firstDuplicate === null) firstDuplicate = $row;
        });

        return firstDuplicate;
    }

    $(document).on('change input', '.item-name', validateDuplicateDescriptions);

    // Build the <select>; keep a saved value that is no longer in the list (edit mode).
    function buildDescriptionSelect(name) {
        var $sel = $('<select class="form-select form-select-sm item-name" required></select>');
        var found = !name;
        $sel.append('<option value=""></option>');
        if (canAddDescription) $sel.append($('<option>').val(ADD_NEW).text('Add new description…'));
        descriptionOptions.forEach(function (d) {
            $sel.append($('<option>').val(d).text(d));
            if (d === name) found = true;
        });
        if (!found) $sel.append($('<option>').val(name).text(name));
        return $sel;
    }

    function initDescriptionSelect($sel, name) {
        $sel.val(name || '').data('prev', name || '').select2({
            theme: 'bootstrap-5',
            width: '100%',
            tags: true,
            allowClear: true,
            placeholder: 'Select or type description…',
            language: {
                noResults: function () { return 'No saved descriptions — type your own text'; }
            },
            // "Add new" row shows only when nothing is typed, so Enter on a search term
            // picks the matching description (or "Use …"), never the Add-new row.
            matcher: function (params, data) {
                var term = $.trim(params.term || '');
                if (data.id === ADD_NEW) return term === '' ? data : null;
                if (term === '') return data;
                if (typeof data.text === 'undefined') return null;
                return data.text.toUpperCase().indexOf(params.term.toUpperCase()) > -1 ? data : null;
            },
            createTag: function (params) {
                var term = $.trim(params.term);
                return term === '' ? null : { id: term, text: term, isNew: true };
            },
            templateResult: function (item) {
                if (item.loading) return item.text;
                if (item.id === ADD_NEW) {
                    return $('<span class="add-new-desc"><i class="fa fa-plus me-1"></i>Add new description…</span>');
                }
                return item.isNew ? 'Use "' + item.text + '"' : item.text;
            }
        });
    }

    // Select2 4.1 does not auto-focus the search box; do it for the description selects only.
    $(document).on('select2:open', '.item-name', function () {
        var field = document.querySelector('.select2-container--open .select2-search__field');
        if (field) {
            field.setAttribute('placeholder', 'Search, or type your own text…');
            field.focus();
        }
    });

    // Remember the last real value so "Add new" can restore it if the user cancels.
    $(document).on('select2:select', '.item-name', function (e) {
        var $sel = $(this);
        if (e.params.data.id === ADD_NEW) {
            $sel.val($sel.data('prev') || '').trigger('change');
            promptAddDescription($sel);
            return;
        }
        $sel.data('prev', $sel.val());
    });
    $(document).on('select2:clear', '.item-name', function () { $(this).data('prev', ''); });

    // Toggle dropdown <-> text input for one row.
    $(document).on('click', '.btn-desc-mode', function () {
        var $row  = $(this).closest('tr');
        var value = $.trim($row.find('.item-name').val() || '');
        var mode  = $row.data('descMode') === 'select' ? 'text' : 'select';
        setDescriptionMode($row, mode, value);
        if (mode === 'text') $row.find('.item-name').trigger('focus');
    });

    // Save a new description to Settings, add it to every dropdown and use it in this row.
    function promptAddDescription($sel) {
        Swal.fire({
            title: 'Add new description',
            input: 'text',
            inputPlaceholder: 'e.g. Air Freight Charges',
            inputAttributes: { maxlength: 255, 'aria-label': 'Description' },
            showCancelButton: true,
            confirmButtonText: 'Save & use',
            showLoaderOnConfirm: true,
            allowOutsideClick: function () { return !Swal.isLoading(); },
            preConfirm: function (value) {
                value = $.trim(value);
                if (!value) {
                    Swal.showValidationMessage('Description is required.');
                    return false;
                }
                return $.ajax({
                    url: descriptionStoreUrl,
                    method: 'POST',
                    data: { _token: $('meta[name="csrf-token"]').attr('content'), name: value, sort_order: 0, is_active: 1 }
                }).then(
                    function () { return value; },
                    function (xhr) {
                        var errors = xhr.responseJSON && xhr.responseJSON.errors;
                        Swal.showValidationMessage(
                            (errors && errors.name && errors.name[0]) ||
                            (xhr.responseJSON && xhr.responseJSON.message) ||
                            'Could not save the description.'
                        );
                        return false;
                    }
                );
            }
        }).then(function (result) {
            if (!result.isConfirmed || !result.value) return;
            registerDescription(result.value);
            $sel.val(result.value).data('prev', result.value).trigger('change');
        });
    }

    function registerDescription(value) {
        if (descriptionOptions.indexOf(value) === -1) descriptionOptions.push(value);
        $('select.item-name').each(function () {
            var present = $(this).find('option').filter(function () { return this.value === value; }).length > 0;
            if (!present) $(this).append($('<option>').val(value).text(value));
        });
    }

    // ── Remove row ──
    $(document).on('click', '.btn-remove-row', function () {
        if ($('#itemsBody tr').length <= 1) return; // keep at least one
        formDirty = true;
        var $row = $(this).closest('tr');
        destroyDescriptionSelect($row.find('.item-name'));
        $row.remove();
        reindex();
        recalc();
        validateDuplicateDescriptions();
    });

    // ── Recalc on quantity or rate change ──
    $(document).on('input', '.item-qty', function () { $(this).data('auto', false); });
    $(document).on('input', '.item-qty, .item-rate', function () { recalc(); });
    $('#vatAmount').on('input', recalc);

    function recalc() {
        var rate       = getExchangeRate();
        var subtotalAmt = 0;
        var subtotalBdt = 0;

        $('#itemsBody tr').each(function () {
            var quantity = parseFloat($(this).find('.item-qty').val()) || 0;
            var unitRate = parseFloat($(this).find('.item-rate').val()) || 0;
            var amt      = money(quantity * unitRate);
            var amtBdt   = money(amt * rate);
            $(this).find('.item-amount').val(amt.toFixed(2));
            $(this).find('.item-bdt').val(amtBdt.toFixed(2));
            subtotalAmt += amt;
            subtotalBdt += amtBdt;
        });

        $('#totalAmount').text(subtotalAmt.toFixed(2));
        $('#totalBdt').text(subtotalBdt.toFixed(2));

        // VAT
        var vatAmt = parseFloat($('#vatAmount').val()) || 0;
        var vatBdt = Math.round(vatAmt * rate * 100) / 100;
        $('#vatBdt').val(vatBdt.toFixed(2));

        // Grand total
        $('#grandTotalAmt').text((subtotalAmt + vatAmt).toFixed(2));
        $('#grandTotalBdt').text((subtotalBdt + vatBdt).toFixed(2));
    }

    function reindex() {
        $('#itemsBody tr').each(function (i) {
            $(this).find('td:first').text(i + 1);
            $(this).find('.item-name').attr('name',   'items[' + i + '][name]');
            $(this).find('.item-qty').attr('name',    'items[' + i + '][quantity]');
            $(this).find('.item-rate').attr('name',   'items[' + i + '][rate]');
            $(this).find('.item-note').attr('name',   'items[' + i + '][note]');
        });
    }

    // ── Booking search (Select2) ──
    $('#bookingSelect').select2({
        theme: 'bootstrap-5',
        width: '100%',
        placeholder: 'Search booking/job…',
        allowClear: true,
        minimumInputLength: 2,
        ajax: {
            url: '{{ route('nas-freights.freight-import-booking-bills.search-bookings') }}',
            dataType: 'json',
            delay: 300,
            data: function (p) { return { q: p.term }; },
            processResults: function (data) { return { results: data }; }
        }
    }).on('select2:select', function (e) {
        var id = e.params.data.id;
        $('#hidBookingId').val(id);
        loadBookingInfo(id);
    }).on('select2:clear', function () {
        clearBooking();
    });

    function lockSaveButtons(locked) {
        $('#billForm button[type="submit"]').prop('disabled', locked);
    }

    // No job selected: nothing of the old one stays behind.
    function clearBooking() {
        $('#hidBookingId').val('');
        $('#bookingInfoPanel').hide();
        $('#bookingInfoBody, #bookingExpenseWrap').empty();
        lockSaveButtons(false);
        resetPrefix();
        applyJobQuantity();
    }

    function loadBookingInfo(bookingId) {
        // A newer choice wins over a slower answer to an older one.
        var isStale = function () { return String($('#hidBookingId').val()) !== String(bookingId); };

        $('#bookingInfoPanel').show();
        $('#bookingInfoBody').html('<div class="text-center text-muted small py-3" role="status"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading booking/job…</div>');
        $('#bookingExpenseWrap').empty();
        lockSaveButtons(true);

        $.get('{{ route('nas-freights.freight-import-booking-bills.create') }}', { booking_id: bookingId }, null, 'html')
            .done(function (html) {
                if (isStale()) return;

                var $doc = $(html);
                $('#bookingInfoBody').html($doc.find('#bookingInfoBody').html());
                $('#bookingExpenseWrap').html($doc.find('#bookingExpenseWrap').html());
                lockSaveButtons(false);
                resetPrefix();
                applyJobQuantity();
            })
            .fail(function () {
                if (isStale()) return;

                $('#bookingSelect').val(null).trigger('change');
                clearBooking();
                $('#bookingInfoPanel').show();
                $('#bookingInfoBody').html('<div class="text-danger small py-2" role="alert">Could not load the booking/job. Select it again.</div>');
            });
    }

    // ── Form submit validation ──
    $('#billForm').on('submit', function (e) {
        if (!$('#hidBookingId').val()) {
            e.preventDefault();
            Swal.fire({ icon: 'warning', title: 'Please select a booking/job first.' });
            return;
        }
        if (needsPrefix() && !$('#prefixBillRef').val().trim() && !$('#prefixJobNo').val().trim()) {
            e.preventDefault();
            $('#prefixError').show();
            $('.prefix-input').addClass('is-invalid');
            $('html,body').animate({ scrollTop: $('#prefixPanel').offset().top - 80 }, 300);
            $('#prefixBillRef').trigger('focus');
            return;
        }

        var $duplicateRow = validateDuplicateDescriptions();
        if ($duplicateRow) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Duplicate bill item description',
                text: 'Each description can be used only once in a bill. Please fix the highlighted row(s).'
            }).then(function () {
                $duplicateRow.get(0).scrollIntoView({ behavior: 'smooth', block: 'center' });
                $duplicateRow.find('.select2-selection, input.item-name').first().trigger('focus');
            });
            return;
        }

        // Block a second submit and lock the save buttons. The lock runs on the next tick:
        // a submit button disabled inside the event can be left out of the form data (save_action would be lost).
        if (isSubmitting) {
            e.preventDefault();
            return;
        }
        isSubmitting = true;
        formDirty = false;
        setTimeout(function () { lockSaveButtons(true); }, 0);
    });

    // Back button can restore this page from cache with the buttons still locked.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        isSubmitting = false;
        $('#billForm button[type="submit"]').prop('disabled', false);
    });

    // ── New Bill link (edit page): ask before leaving a form that has unsaved changes ──
    $('#btnNewBill').on('click', function (e) {
        if (!formDirty) return;

        e.preventDefault();
        var url = this.href;
        Swal.fire({
            icon: 'warning',
            title: 'Leave without saving?',
            text: 'The changes on this bill are not saved yet.',
            showCancelButton: true,
            focusCancel: true,
            confirmButtonText: 'Leave',
            cancelButtonText: 'Stay'
        }).then(function (result) {
            if (result.isConfirmed) window.location.href = url;
        });
    });

    // Everything above ran during page start-up (Select2 and row set-up fire change events): start clean.
    formDirty = false;
});
</script>
@endpush
