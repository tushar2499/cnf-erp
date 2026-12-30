@extends('nas-freights.layouts.app')

@section('title', 'Edit Customer Bill — '.$customerBill->bill_no)

@push('styles')
<style>
.bill-panel { background:#fff; border:1px solid #dee2e6; border-radius:.4rem; overflow:hidden; margin-bottom:1rem; }
.bill-panel-header { background:#0c2340; color:#fff; padding:.5rem 1rem; font-size:.83rem; font-weight:600; }
.form-label { font-size:.81rem; font-weight:600; color:#374151; margin-bottom:.2rem; }
#rowsTable th { background:#1a6b60; color:#fff; font-size:.75rem; padding:.35rem .4rem; white-space:nowrap; }
#rowsTable td { font-size:.75rem; padding:.25rem .3rem; vertical-align:middle; white-space:nowrap; }
#rowsTable input[type=number], #rowsTable input[type=text], #rowsTable input[type=date] { font-size:.75rem; padding:.2rem .3rem; height:auto; min-width:60px; }
.req { color:#dc3545; }
.form-control[readonly] { background-color: #e8eff5 !important; color: #6b7280; cursor: not-allowed; }
#rowsTable tfoot td { background:#f1f5f4; font-weight:700; text-align:right; padding-right:calc(.6rem + 1px); border-top:2px solid #1a6b60; }
#rowsTable input[type=date][readonly]::-webkit-calendar-picker-indicator { visibility:hidden; }
</style>
@endpush

@section('content')
<div class="page-header">
    <h4><i class="fa fa-edit me-2 text-info"></i> Edit Customer Bill — <strong>{{ $customerBill->bill_no }}</strong></h4>
    <a href="{{ route('nas-freights.customer-bills.index') }}" class="btn btn-sm btn-outline-secondary">
        <i class="fa fa-arrow-left me-1"></i> Back
    </a>
</div>

<form id="billForm">
@csrf
@method('PUT')

{{-- ── Filter / Load Section ── --}}
<div class="bill-panel">
    <div class="bill-panel-header"><i class="fa fa-filter me-2"></i> Filter</div>
    <div class="p-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label">From Date <span class="req">*</span></label>
                <input type="date" id="fldFromDate" class="form-control form-control-sm" value="{{ $customerBill->from_date?->format('Y-m-d') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">To Date <span class="req">*</span></label>
                <input type="date" id="fldToDate" class="form-control form-control-sm" value="{{ $customerBill->to_date?->format('Y-m-d') }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Customer</label>
                <select id="fldCustomer" class="form-select form-select-sm" style="width:100%"></select>
                <input type="hidden" id="fldCustomerId" name="customer_id" value="{{ $customerBill->customer_id }}">
                <input type="hidden" id="fldCustomerName" name="customer_name" value="{{ $customerBill->customer_name }}">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="fldCapacity">Capacity</label>
                <input type="text" id="fldCapacity" class="form-control form-control-sm" list="capacityOptions"
                       placeholder="e.g. 5, 2-3, 10 M/T" autocomplete="off">
                <datalist id="capacityOptions">
                    @foreach($capacities as $capacity)
                        <option value="{{ $capacity }}"></option>
                    @endforeach
                </datalist>
                <div class="form-text" style="font-size:.7rem; margin-top:.1rem">Blank = all. Range like 2-3 also matches vehicles covering it.</div>
            </div>
            <div class="col-md-2">
                <button type="button" id="btnLoadData" class="btn btn-warning btn-sm w-100">
                    <i class="fa fa-sync me-1"></i> Reload Data
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── Bill Header ── --}}
<div id="billHeaderSection">
    <div class="bill-panel">
        <div class="bill-panel-header"><i class="fa fa-file-alt me-2"></i> Bill Details</div>
        <div class="p-3">
            <div class="row g-2">
                {{-- Left: input fields --}}
                <div class="col-md-8">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Bill Date <span class="req">*</span></label>
                            <input type="date" id="fldBillDate" name="bill_date" class="form-control form-control-sm" value="{{ $customerBill->bill_date?->format('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Delivery Type <span class="req">*</span></label>
                            <select id="fldDeliveryType" name="delivery_type" class="form-select form-select-sm" required>
                                <option value="">--Delivery Type--</option>
                                @foreach($deliveryTypes as $dt)
                                    <option value="{{ $dt }}" {{ $customerBill->delivery_type === $dt ? 'selected' : '' }}>{{ $dt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="fldChallanNo">Challan No</label>
                            <input type="text" id="fldChallanNo" name="challan_no" class="form-control form-control-sm" maxlength="50"
                                   autocomplete="off" aria-describedby="challanNoHelp" placeholder="e.g. 0012345" value="{{ $customerBill->challan_no }}">
                            <div id="challanNoHelp" class="form-text" style="font-size:.7rem; margin-top:.1rem">Printed on Mushak-6.3 only. Optional.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bill Type <span class="req">*</span></label>
                            <select id="fldBillType" name="bill_type" class="form-select form-select-sm" required>
                                <option value="">--Transport Type--</option>
                                @foreach($billTypes as $bt)
                                    <option value="{{ $bt }}" {{ $customerBill->bill_type === $bt ? 'selected' : '' }}>{{ $bt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bill By</label>
                            <select id="fldBillBy" class="form-select form-select-sm" style="width:100%"></select>
                            <input type="hidden" id="fldBillByName" name="bill_by" value="{{ $customerBill->bill_by }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="fldPrintFormat">Print Format</label>
                            <select id="fldPrintFormat" name="print_format" class="form-select form-select-sm">
                                @foreach($printFormats as $slug => $label)
                                    <option value="{{ $slug }}" {{ $customerBill->print_format === $slug ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Bill Address</label>
                            <textarea id="fldBillAddress" name="customer_address" class="form-control form-control-sm" rows="2">{{ $customerBill->customer_address }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Note</label>
                            <textarea id="fldNote" name="note" class="form-control form-control-sm" rows="2">{{ $customerBill->note }}</textarea>
                        </div>
                    </div>
                </div>
                {{-- Right: calculation table --}}
                <div class="col-md-4">
                    <table style="width:100%;border-collapse:collapse">
                        <tr>
                            <td class="text-end pe-2 py-1"><label class="form-label mb-0" for="fldItemTotal">Item Total</label></td>
                            <td class="py-1"><input type="text" id="fldItemTotal" class="form-control form-control-sm bg-light fw-bold text-end" readonly tabindex="-1" value="0.00"></td>
                        </tr>
                        <tr>
                            <td class="text-end pe-2 py-1"><label class="form-label mb-0">TDS (%)</label></td>
                            <td class="py-1">
                                <div class="input-group input-group-sm">
                                    <input type="number" id="fldTdsPct" name="tds_percent" class="form-control form-control-sm" value="{{ $customerBill->tds_percent }}" min="0" step="0.01" oninput="applyMasterRates()">
                                    <input type="text" id="fldTdsAmt" name="tds_amount" class="form-control form-control-sm bg-light fw-bold" readonly placeholder="Amt">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-end pe-2 py-1"><label class="form-label mb-0" for="fldAitPct">AIT (%)</label></td>
                            <td class="py-1">
                                <div class="input-group input-group-sm">
                                    <input type="number" id="fldAitPct" name="ait_percent" class="form-control form-control-sm" value="{{ $customerBill->ait_percent }}" min="0" step="0.01" oninput="applyMasterRates()">
                                    <input type="text" id="fldAitAmt" name="ait_amount" class="form-control form-control-sm bg-light fw-bold" readonly placeholder="Amt">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-end pe-2 py-1"><label class="form-label mb-0" for="fldVatPct">VAT (%)</label></td>
                            <td class="py-1">
                                <div class="input-group input-group-sm">
                                    <input type="number" id="fldVatPct" name="vat_percent" class="form-control form-control-sm" value="{{ $customerBill->vat_percent }}" min="0" step="0.01" oninput="applyMasterRates()">
                                    <input type="text" id="fldVatAmt" name="vat_amount" class="form-control form-control-sm bg-light fw-bold" readonly placeholder="Amt">
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-end pe-2 py-1"><label class="form-label mb-0" for="fldVatOnAit">VAT on AIT</label></td>
                            <td class="py-1">
                                <select id="fldVatOnAit" name="vat_on_ait" class="form-select form-select-sm" onchange="applyMasterRates()" aria-describedby="vatOnAitHelp">
                                    <option value="0" {{ ! $customerBill->vat_on_ait ? 'selected' : '' }}>No</option>
                                    <option value="1" {{ $customerBill->vat_on_ait ? 'selected' : '' }}>Yes</option>
                                </select>
                                <div id="vatOnAitHelp" class="form-text" style="font-size:.7rem; margin-top:.1rem">Yes = VAT charged on Rate + AIT.</div>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-end pe-2 py-1"><label class="form-label mb-0">Sub Total</label></td>
                            <td class="py-1"><input type="text" id="fldSubTotal" name="sub_total" class="form-control form-control-sm bg-light fw-bold text-end" readonly></td>
                        </tr>
                        <tr>
                            <td class="text-end pe-2 py-1"><label class="form-label mb-0 fw-bold" style="color:#dc3545">Total Amount</label></td>
                            <td class="py-1"><input type="text" id="fldTotalAmt" name="total_amount" class="form-control form-control-sm bg-light fw-bold text-end" style="color:#dc3545" readonly></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Table actions --}}
    <div class="d-flex justify-content-between align-items-center mb-2 px-1">
        <span class="text-muted" style="font-size:.8rem">
            Total Items: <strong id="rowCount">0</strong>
        </span>
        <div class="d-flex gap-2">
            <button type="button" id="btnClearData" class="btn btn-sm btn-danger">
                <i class="fa fa-trash me-1"></i> Clear Data
            </button>
            <button type="button" id="btnAddRow" class="btn btn-sm btn-success">
                <i class="fa fa-plus me-1"></i> Add Row
            </button>
            <button type="submit" class="btn btn-sm btn-primary" id="btnSave">
                <i class="fa fa-save me-1"></i> Update Bill
            </button>
        </div>
    </div>
</div>

{{-- ── Items Table ── --}}
<div class="bill-panel">
    <div id="blockedVansLine" class="text-danger fw-semibold px-3 py-2" role="status" hidden></div>
    <div id="changedRowsLine" class="fw-semibold text-primary px-3 py-2" role="status" hidden></div>
    <div style="overflow-x:auto">
        <table class="table table-bordered table-hover mb-0" id="rowsTable">
            <thead>
                <tr>
                    <th style="width:40px">SL</th>
                    <th style="width:30px"></th>
                    <th>Booking No</th>
                    <th>Booking Date</th>
                    <th>Delivery Date</th>
                    <th>Item Code</th>
                    <th>Item Name</th>
                    <th>Location</th>
                    <th>Price</th>
                    <th>Dem. Days</th>
                    <th>Dem. Amount</th>
                    <th>Disc%</th>
                    <th>Discount</th>
                    <th>AIT Amt</th>
                    <th>VAT Amt</th>
                    <th>TDS Amt</th>
                    <th>Line Amount</th>
                    <th>Note</th>
                </tr>
            </thead>
            <tbody id="rowsBody"></tbody>
            <tfoot>
                <tr>
                    <td colspan="8">Total</td>
                    <td id="totPrice">0.00</td>
                    <td id="totDemDay">0.00</td>
                    <td id="totDemAmt">0.00</td>
                    <td></td>
                    <td id="totDisc">0.00</td>
                    <td id="totAit">0.00</td>
                    <td id="totVat">0.00</td>
                    <td id="totTds">0.00</td>
                    <td id="totLine">0.00</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

</form>
@endsection

@push('scripts')
@include('nas-freights.partials._bill-booking-rows')
<script>
var CSRF = '{{ csrf_token() }}';

/* ── Pre-initialize Customer Select2 ── */
@if($customerBill->customer_id)
$('#fldCustomer').append(new Option(@json($customerBill->customer_name), @json($customerBill->customer_id), true, true)).trigger('change');
@endif
$('#fldCustomer').select2({
    theme: 'bootstrap-5',
    placeholder: 'Enter (Code or Name) minimum 3 character',
    minimumInputLength: 3,
    allowClear: true,
    ajax: {
        url: '{{ route('nas-freights.customer-bills.search-customers') }}',
        dataType: 'json', delay: 250,
        data: d => ({ q: d.term }),
        processResults: d => ({ results: d }),
    },
}).on('select2:select', function (e) {
    var d = e.params.data;
    $('#fldCustomerId').val(d.id);
    $('#fldCustomerName').val(d.name);
    if (d.address) $('#fldBillAddress').val(d.address);
}).on('select2:clear', function () {
    $('#fldCustomerId').val('');
    $('#fldCustomerName').val('');
});

/* ── Pre-initialize Bill By Select2 ── */
@if($customerBill->bill_by)
$('#fldBillBy').append(new Option(@json($customerBill->bill_by), @json($customerBill->bill_by), true, true)).trigger('change');
@endif
$('#fldBillBy').select2({
    theme: 'bootstrap-5',
    placeholder: 'Enter Employee Name Or Code (Min 3 chars)',
    minimumInputLength: 3,
    allowClear: true,
    ajax: {
        url: '{{ route('nas-freights.bookings.search-employees') }}',
        dataType: 'json', delay: 250,
        data: d => ({ q: d.term }),
        processResults: d => ({ results: d }),
    },
}).on('select2:select', function (e) {
    $('#fldBillByName').val(e.params.data.name);
}).on('select2:clear', function () {
    $('#fldBillByName').val('');
});

/* ── Row template ── */
var rowIdx = 0;
function addRow(item) {
    rowIdx++;
    var i = rowIdx;
    var price  = parseFloat(item.price  || 0);
    var demDay = parseFloat(item.demurrage_day || 0);
    var demAmt = parseFloat(item.demurrage_amount || 0);
    var discPct= parseFloat(item.disc_percent || 0);
    var disc   = parseFloat(item.discount || 0);

    var tr = `<tr data-idx="${i}">
        <td class="text-center row-sl">${i}</td>
        <td class="text-center"><span class="text-danger fw-bold btn-del-row" style="cursor:pointer">×</span></td>
        <td class="row-booking-no text-nowrap align-middle"></td>
        <td><input type="date" class="form-control form-control-sm row-bdate" value="${item.booking_date||''}" readonly tabindex="-1" style="width:130px"></td>
        <td><input type="date" class="form-control form-control-sm row-ddate" value="${item.delivery_date||''}" style="width:130px"></td>
        <td><input type="text" class="form-control form-control-sm row-icode" value="${item.item_code||''}" readonly tabindex="-1" style="width:110px"></td>
        <td><input type="text" class="form-control form-control-sm row-iname" value="${item.item_name||''}" readonly tabindex="-1" style="width:180px"></td>
        <td><input type="text" class="form-control form-control-sm row-loc"   value="${item.location||''}" readonly tabindex="-1" style="width:200px"></td>
        <td><input type="number" class="form-control form-control-sm row-price text-end" value="${price}" readonly tabindex="-1" style="width:85px"></td>
        <td><input type="number" class="form-control form-control-sm row-demday text-end" value="${demDay.toFixed(2)}" min="0" step="0.01" style="width:75px" oninput="recalcBill()"></td>
        <td><input type="number" class="form-control form-control-sm row-demamt text-end" value="${demAmt.toFixed(2)}" min="0" step="0.01" style="width:85px" oninput="recalcBill()"></td>
        <td><input type="number" class="form-control form-control-sm row-discpct text-end" value="${discPct}" min="0" step="0.01" style="width:65px" oninput="rowRecalc(this)"></td>
        <td><input type="number" class="form-control form-control-sm row-disc text-end bg-light" value="${disc.toFixed(2)}" readonly tabindex="-1" style="width:80px"></td>
        <td><input type="number" class="form-control form-control-sm row-aitamt text-end" value="0.00" readonly tabindex="-1" style="width:80px"></td>
        <td><input type="number" class="form-control form-control-sm row-vatamt text-end" value="0.00" readonly tabindex="-1" style="width:80px"></td>
        <td><input type="number" class="form-control form-control-sm row-tdsamt text-end" value="0.00" readonly tabindex="-1" style="width:80px"></td>
        <td><input type="number" class="form-control form-control-sm row-lineamt text-end fw-bold" value="0.00" readonly tabindex="-1" style="width:90px"></td>
        <td><input type="text" class="form-control form-control-sm row-note" placeholder="e.g. Waited 2 days at port" style="width:220px"></td>
        <td style="display:none">
            <input class="row-booking-id"      type="hidden" value="${item.booking_id||''}">
            <input class="row-booking-item-id" type="hidden" value="${item.booking_item_id||''}">
        </td>
    </tr>`;
    var $tr = $(tr).appendTo('#rowsBody');
    bindBookingRow($tr, item);
    $tr.find('.row-note').val(item.note || '');
    calcRow($tr);
    reindex();
    recalcBill();
}

function round2(n) {
    // toFixed drops the float noise first, so 2.175 rounds up as the server does.
    return Math.round(Number((n * 100).toFixed(6))) / 100;
}

/* TDS, AIT and VAT come from the master and apply to the price only (price less
   discount), not demurrage. Line Amount = price base + AIT + VAT; TDS is shown per row and
   added once in the bill total. "VAT on AIT" = Yes charges VAT on price base + AIT.
   Mirrors CustomerBillController::calculateBill(). */
function calcRow($tr) {
    var price   = parseFloat($tr.find('.row-price').val()) || 0;
    var discPct = parseFloat($tr.find('.row-discpct').val()) || 0;
    var aitPct  = parseFloat($('#fldAitPct').val()) || 0;
    var vatPct  = parseFloat($('#fldVatPct').val()) || 0;
    var tdsPct  = parseFloat($('#fldTdsPct').val()) || 0;
    var vatOnAit = $('#fldVatOnAit').val() === '1';
    var gross   = round2(price);
    var disc    = round2(gross * discPct / 100);
    var base    = round2(gross - disc);
    var ait     = round2(base * aitPct / 100);
    var vat     = round2((vatOnAit ? base + ait : base) * vatPct / 100);
    var tds     = round2(base * tdsPct / 100);
    $tr.data('base', base);
    $tr.find('.row-disc').val(disc.toFixed(2));
    $tr.find('.row-aitamt').val(ait.toFixed(2));
    $tr.find('.row-vatamt').val(vat.toFixed(2));
    $tr.find('.row-tdsamt').val(tds.toFixed(2));
    $tr.find('.row-lineamt').val(round2(base + ait + vat).toFixed(2));
}

function rowRecalc(el) {
    var $tr   = $(el).closest('tr');
    calcRow($tr);
    recalcBill();
}

/* Master TDS %, AIT % and VAT % drive every bill item row */
function applyMasterRates() {
    $('#rowsBody tr').each(function () {
        calcRow($(this));
    });
    recalcBill();
}

/* Item Total = sum of price less discount: the amount TDS, AIT and VAT are charged on.
   With "VAT on AIT" = Yes the VAT base is Item Total + AIT, shown in the dropdown's hint. */
function showItemTotal(rateBase, aitAmt) {
    $('#fldItemTotal').val(round2(rateBase).toFixed(2));
    $('#vatOnAitHelp').text($('#fldVatOnAit').val() === '1'
        ? 'VAT charged on Rate + AIT: ' + round2(rateBase + aitAmt).toFixed(2)
        : 'Yes = VAT charged on Rate + AIT.');
}

/* Footer row: one total under each money and day column of the item table. */
function showColumnTotals() {
    var columns = { totPrice: '.row-price', totDemDay: '.row-demday', totDemAmt: '.row-demamt', totDisc: '.row-disc',
        totAit: '.row-aitamt', totVat: '.row-vatamt', totTds: '.row-tdsamt', totLine: '.row-lineamt' };
    $.each(columns, function (id, selector) {
        var sum = 0;
        $('#rowsBody ' + selector).each(function () { sum += parseFloat(this.value) || 0; });
        $('#' + id).text(round2(sum).toFixed(2));
    });
}

function recalcBill() {
    countChangedRows();
    var tdsAmt = 0, aitAmt = 0, vatAmt = 0, subTotal = 0, totalDem = 0, rateBase = 0;
    $('#rowsBody tr').each(function () {
        var $tr = $(this);
        rateBase += parseFloat($tr.data('base')) || 0;
        tdsAmt   += parseFloat($tr.find('.row-tdsamt').val()) || 0;
        aitAmt   += parseFloat($tr.find('.row-aitamt').val()) || 0;
        vatAmt   += parseFloat($tr.find('.row-vatamt').val()) || 0;
        subTotal += parseFloat($tr.find('.row-lineamt').val()) || 0;
        totalDem += parseFloat($tr.find('.row-demamt').val()) || 0;
    });
    var totalAmt = round2(subTotal + totalDem + tdsAmt);
    $('#fldSubTotal').val(round2(subTotal).toFixed(2));
    $('#fldTdsAmt').val(round2(tdsAmt).toFixed(2));
    $('#fldAitAmt').val(round2(aitAmt).toFixed(2));
    $('#fldVatAmt').val(round2(vatAmt).toFixed(2));
    showItemTotal(rateBase, aitAmt);
    $('#fldTotalAmt').val(totalAmt.toFixed(2));
    $('#rowCount').text($('#rowsBody tr').length);
    showColumnTotals();
}

function reindex() {
    $('#rowsBody tr').each(function (i) { $(this).find('.row-sl').text(i + 1); });
    $('#rowCount').text($('#rowsBody tr').length);
}

$(document).on('click', '.btn-del-row', function () {
    $(this).closest('tr').remove();
    reindex();
    recalcBill();
});

/* ── Load existing items ── */
@php
$existingItems = $customerBill->items->values()->map(fn($i, $k) => array_merge([
    'booking_id'       => $i->booking_id,
    'booking_item_id'  => $i->booking_item_id,
    'job_no'           => $i->booking?->job_no,
    'booking_url'      => $i->booking?->openUrl(),
    // Older rows can have a null booking_date/delivery_date (saved before a
    // date-format bug fix) — fall back to the linked booking's own dates so
    // the field still shows something instead of a blank input.
    'booking_date'     => $i->booking_date
        ? \Carbon\Carbon::parse($i->booking_date)->format('Y-m-d')
        : ($i->booking?->job_date?->format('Y-m-d') ?? ''),
    'delivery_date'    => $i->delivery_date
        ? \Carbon\Carbon::parse($i->delivery_date)->format('Y-m-d')
        : ($i->booking?->delivery_date?->format('Y-m-d') ?? ''),
    'item_code'        => $i->item_code,
    'item_name'        => $i->item_name,
    'location'         => $i->location,
    'price'            => $i->price,
    'demurrage_day'    => $i->demurrage_day,
    'demurrage_amount' => $i->demurrage_amount,
    'disc_percent'     => $i->disc_percent,
    'discount'         => $i->discount,
    'line_amount'      => $i->line_amount,
    'note'             => $i->note,
// The booking's current rate and demurrage go over the billed ones.
], $bookingAmounts[$k]));
@endphp
var existingItems = @json($existingItems);
existingItems.forEach(item => addRow(item));

/* ── Reload Data ── */
$('#btnLoadData').on('click', function () {
    var fromDate = $('#fldFromDate').val();
    var toDate   = $('#fldToDate').val();
    if (!fromDate || !toDate) { Swal.fire({ icon: 'warning', title: 'From Date and To Date are required.' }); return; }
    var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Loading...');
    var $onScreen = bookingRowsOnScreen();
    $.ajax({
        url: '{{ route('nas-freights.customer-bills.load-items') }}',
        method: 'POST',
        data: { _token: CSRF, from_date: fromDate, to_date: toDate, customer_id: $('#fldCustomerId').val(), capacity: $('#fldCapacity').val(), rows: bookingRowsPayload($onScreen) },
    })
    .done(function (r) {
        $('#blockedVansLine').prop('hidden', !r.blocked_count)
            .text(r.blocked_count === 1 ? '1 van not loaded: rejected or refunded' : r.blocked_count + ' vans not loaded: rejected or refunded');
        applyBookingAmounts($onScreen, r.current);
        // Append newly available bookings for the (possibly widened) date
        // range rather than wiping the table — this bill's own items are
        // already loaded above, and the server already excludes anything
        // billed (including this bill's own rows), so there's no overlap.
        // Vans added by an earlier Reload are not billed yet: itemsNotInTable() drops them.
        var fresh = itemsNotInTable(r.items || []);
        if (fresh.length) {
            // The saved bill keeps its own TDS, AIT and VAT %; they apply to the new rows too.
            if (r.delivery_type) $('#fldDeliveryType').val(r.delivery_type);
            fresh.forEach(item => addRow(item));
        }
        applyMasterRates();
        if (!fresh.length) Swal.fire({ icon: 'info', title: 'No new booking items found for this range.' });
    })
    .fail(function (xhr) { Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Failed to load.' }); })
    .always(function () { $btn.prop('disabled', false).html('<i class="fa fa-sync me-1"></i> Reload Data'); });
});

/* ── Clear Data ── */
$('#btnClearData').on('click', function () {
    Swal.fire({ title: 'Clear all rows?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Yes, clear' })
        .then(res => { if (res.isConfirmed) { $('#rowsBody').empty(); rowIdx = 0; recalcBill(); } });
});

/* ── Add Empty Row ── */
$('#btnAddRow').on('click', function () {
    addRow({ booking_date:'', delivery_date:'', item_code:'', item_name:'', location:'', price:0, demurrage_day:0, demurrage_amount:0, disc_percent:0, discount:0, line_amount:0 });
});

/* ── Submit ── */
$('#billForm').on('submit', function (e) {
    e.preventDefault();
    if (!$('#fldBillDate').val())       { Swal.fire({ icon: 'warning', title: 'Bill Date is required.' }); return; }
    if (!$('#fldDeliveryType').val())   { Swal.fire({ icon: 'warning', title: 'Delivery Type is required.' }); return; }
    if (!$('#fldBillType').val())       { Swal.fire({ icon: 'warning', title: 'Bill Type is required.' }); return; }
    if ($('#rowsBody tr').length === 0) { Swal.fire({ icon: 'warning', title: 'Add at least one item row.' }); return; }

    var items = [];
    $('#rowsBody tr').each(function () {
        var $tr = $(this);
        items.push({
            booking_id:      $tr.find('.row-booking-id').val(),
            booking_item_id: $tr.find('.row-booking-item-id').val(),
            booking_date:    $tr.find('.row-bdate').val(),
            delivery_date:   $tr.find('.row-ddate').val(),
            item_code:       $tr.find('.row-icode').val(),
            item_name:       $tr.find('.row-iname').val(),
            location:        $tr.find('.row-loc').val(),
            price:            $tr.find('.row-price').val(),
            demurrage_day:    $tr.find('.row-demday').val(),
            demurrage_amount: $tr.find('.row-demamt').val(),
            disc_percent:     $tr.find('.row-discpct').val(),
            discount:         $tr.find('.row-disc').val(),
            ait_amount:       $tr.find('.row-aitamt').val(),
            vat_amount:       $tr.find('.row-vatamt').val(),
            tds_amount:       $tr.find('.row-tdsamt').val(),
            line_amount:      $tr.find('.row-lineamt').val(),
            note:             $tr.find('.row-note').val(),
        });
    });

    var $btn = $('#btnSave').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

    $.ajax({
        url: '{{ route('nas-freights.customer-bills.update', $customerBill->id) }}',
        method: 'POST',
        data: {
            _token:           CSRF,
            _method:          'PUT',
            from_date:        $('#fldFromDate').val(),
            to_date:          $('#fldToDate').val(),
            customer_id:      $('#fldCustomerId').val(),
            customer_name:    $('#fldCustomerName').val(),
            customer_address: $('#fldBillAddress').val(),
            bill_date:        $('#fldBillDate').val(),
            challan_no:       $('#fldChallanNo').val(),
            delivery_type:    $('#fldDeliveryType').val(),
            tds_percent:      $('#fldTdsPct').val(),
            tds_amount:       $('#fldTdsAmt').val(),
            ait_percent:      $('#fldAitPct').val(),
            ait_amount:       $('#fldAitAmt').val(),
            vat_percent:      $('#fldVatPct').val(),
            vat_amount:       $('#fldVatAmt').val(),
            vat_on_ait:       $('#fldVatOnAit').val(),
            total_amount:     $('#fldTotalAmt').val(),
            bill_type:        $('#fldBillType').val(),
            bill_by:          $('#fldBillByName').val(),
            print_format:     $('#fldPrintFormat').val(),
            note:            $('#fldNote').val(),
            sub_total:        $('#fldSubTotal').val(),
            items:            JSON.stringify(items),
        },
    })
    .done(function (r) {
        Swal.fire({ icon: 'success', title: r.message, timer: 1800, showConfirmButton: false });
        setTimeout(() => window.location.href = r.redirect, 1800);
    })
    .fail(function (xhr) {
        Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Update failed.' });
        $btn.prop('disabled', false).html('<i class="fa fa-save me-1"></i> Update Bill');
    });
});
</script>
@endpush
