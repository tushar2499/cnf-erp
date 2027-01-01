{{--
    Healthcare Group bill, from the sheet PHARMA of "Healthcare Group.xlsx" (context/plans/035).
    The workbook has one sheet for each company of the group (Pharma, Chemical, Diagnostic, Shelaidah Dairy):
    they differ only in the party name and address, which come from the bill.
    Complete in itself: only the page setup in _base is shared with another format.
    Page: paper, margins and printed width are set in _base (plan 089).
    The "as per" column comes from the Receipt value of each line, and the line's note prints beside its head (plan 097).
--}}
@extends('chevron.cnf.bills.formats._base')

@php
    $title = match ($bill->bill_type) {
        'Transport' => 'TRANSPORT BILL',
        'Advance'   => 'ADVANCE BILL',
        'Others'    => 'OTHERS BILL',
        default     => 'C & F BILL',
    };
    // A zero amount stays blank. A total and the balance keep 0.00 (context/plans/096).
    $money = fn ($value) => round((float) $value, 2) != 0 ? number_format((float) $value, 2) : '';
    $totalMoney = fn ($value) => number_format((float) $value, 2);
    $date = fn ($value) => $value?->format('d M Y');
    // Chargeable weight is in the gross weight unit (context/plans/152)
    $weight = fn ($value) => (float) $value > 0 ? $money($value).' '.($bill->gross_weight_unit ?? 'KG') : '';
    $rate = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    $commissionBase = match ($bill->commission_on) {
        'ASSESSABLE'    => ['Assessable Value', $bill->assessable_value],
        'INVOICE VALUE' => ['Invoice Value', $bill->invoice_value_bdt],
        default         => null,
    };
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('sheetWidth', 561)

@section('styles')
<style>
body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11pt; }

.sheet { width: 100%; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 14.4pt; vertical-align: bottom; line-height: 1.2; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }

.small { font-family: Arial, Helvetica, sans-serif; font-size: 8pt; }
.title-cell { font-family: 'Times New Roman', Times, serif; font-size: 10pt; font-weight: bold; text-align: center; border: 1.5pt solid #000; vertical-align: middle; }
.party { font-weight: bold; }
.address { vertical-align: top; white-space: pre-line; }
.shipment-heading { font-family: Arial, Helvetica, sans-serif; font-size: 9pt; font-weight: bold; }
.nowrap { white-space: nowrap; overflow: visible !important; }
.right { text-align: right; }
.center { text-align: center; }

/* "Shipment reference" box */
/* Baseline, so a label stays on the first line of a value that wraps */
.ref td { border-top: .75pt solid #000; border-bottom: .75pt solid #000; overflow-wrap: break-word; vertical-align: baseline; padding-top: 3pt; }
.ref td.first { white-space: nowrap; }
.ref-right { margin-left: auto; width: max-content; min-width: 188.4pt; white-space: nowrap; }
.ref-right span { display: inline-block; width: 81.6pt; }
.ref td.val { padding-left: 5pt; }
.ref td.first { border-left: 1.5pt solid #000; }
.ref td.last { border-right: 1.5pt solid #000; }
.ref.top td { border-top-width: 1.5pt; }
.ref.bottom td { border-bottom-width: 1.5pt; }
.rate-box { border: 1.5pt solid #000 !important; background: #d9e1f2; }
.usd-box { border: 1.5pt solid #000 !important; text-align: center; }

/* Particulars */
.lines td.head { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; text-decoration: underline; border-top: 1.5pt solid #000; border-bottom: .75pt solid #000; }
.lines td.head.l { border-left: 1.5pt solid #000; }
.lines td.head.r { border-right: 1.5pt solid #000; text-align: right; white-space: nowrap; }
.lines td.desc { border-left: 1.5pt solid #000; border-right: .75pt solid #000; border-bottom: .75pt solid #000; white-space: normal; }
.lines td.note { border-right: .75pt solid #000; border-bottom: .75pt solid #000; text-align: right; }
.lines td.amount { border-right: 1.5pt solid #000; border-bottom: .75pt solid #000; text-align: right; white-space: nowrap; }
.lines td.base { border: 1.5pt solid #000; text-align: right; white-space: nowrap; }

/* Totals */
.totals td { border-bottom: .75pt solid #000; }
.totals td.l { border-left: 1.5pt solid #000; }
.totals td.v { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; text-align: right; white-space: nowrap; }
.totals tr.first td { border-top: 1.5pt solid #000; }
.totals tr.last td { border-bottom: 1.5pt solid #000; }
.totals .strong { font-weight: bold; }

.words { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; }
.words td { vertical-align: top; }
.sign td { text-align: center; font-weight: bold; vertical-align: bottom; }
.sign td.line { border-top: .75pt solid #000; }
</style>
@endsection

@section('content')
<table class="sheet">
    <colgroup>
        <col style="width:72.2pt"><col style="width:58.5pt"><col style="width:77.3pt"><col style="width:39.7pt">
        <col style="width:91.7pt"><col style="width:33.2pt"><col style="width:81.6pt"><col style="width:106.8pt">
    </colgroup>

    {{-- To, title, bill number --}}
    <tr>
        <td class="small" style="vertical-align:bottom">TO.</td>
        <td colspan="2"></td>
        <td colspan="3" class="title-cell">{{ $title }}</td>
        <td colspan="2"></td>
    </tr>
    <tr>
        <td colspan="4" class="small party">{{ $bill->party_name }}</td>
        <td colspan="2"></td>
        <td class="small">Bill Date:</td>
        <td class="small">{{ $date($bill->bill_date) }}</td>
    </tr>
    <tr>
        <td colspan="4" rowspan="2" class="small address">{{ $bill->party_address }}</td>
        <td colspan="4" class="small"><div class="ref-right"><span>Bill No:</span>{{ $bill->bill_no }}</div></td>
    </tr>
    <tr>
        <td colspan="4" class="small"><div class="ref-right"><span>Job No:</span>{{ $bill->job_no }}</div></td>
    </tr>
    <tr>
        <td colspan="8" class="shipment-heading center">Shipment reference.</td>
    </tr>

    {{-- Shipment reference box (context/plans/152): the left labels and values, then the right ones in one column --}}
    <tr class="ref top small">
        <td class="first">Supplier:</td>
        <td class="val" colspan="4">{{ $bill->job?->supplier?->name }}</td>
        <td colspan="2">Quantity:</td>
        <td class="last val">{{ (float) $bill->quantity > 0 ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
    </tr>
    <tr class="ref small">
        <td class="first">Name of Item:</td>
        <td class="val" colspan="4">{{ $bill->goods_description }}</td>
        <td colspan="2"></td>
        <td class="last"></td>
    </tr>
    <tr class="ref small">
        <td class="first">BL No:</td>
        <td class="val" colspan="4">{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td colspan="2">Date:</td>
        <td class="last val">{{ $date($bill->bl_date) }}</td>
    </tr>
    <tr class="ref small">
        <td class="first">Gross Weight:</td>
        <td class="val" colspan="4">{{ $weight($bill->gross_weight) }}</td>
        <td colspan="2">Chargeable Weight:</td>
        <td class="last val">{{ $weight($bill->job?->chargeable_weight) }}</td>
    </tr>
    <tr class="ref small">
        <td class="first">Bill of entry No:</td>
        <td class="val" colspan="4">{{ $bill->be_no }}</td>
        <td colspan="2">Date:</td>
        <td class="last val">{{ $date($bill->be_date) }}</td>
    </tr>
    <tr class="ref small">
        <td class="first">Invoice Number:</td>
        <td class="val" colspan="4">{{ $bill->invoice_no }}</td>
        <td colspan="2">Date:</td>
        <td class="last val">{{ $date($bill->invoice_date) }}</td>
    </tr>
    <tr class="ref small">
        <td class="first">LC NO:</td>
        <td class="val" colspan="4">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
        <td colspan="2"></td>
        <td class="last"></td>
    </tr>
    <tr class="ref small">
        <td class="first">Invoice value:</td>
        <td class="usd-box">{{ $bill->currency_type ?: 'USD' }}=</td>
        <td class="right">{{ (float) $bill->invoice_value > 0 ? $money($bill->invoice_value) : '' }}</td>
        <td class="right">RATE:</td>
        <td class="rate-box right">{{ (float) $bill->currency_rate > 0 ? \App\Helpers\NumberHelper::rate($bill->currency_rate) : '' }}</td>
        <td colspan="2">Assessable value in BDT:</td>
        <td class="last right">{{ (float) $bill->assessable_value > 0 ? $money($bill->assessable_value) : '' }}</td>
    </tr>
    <tr class="ref small">
        <td class="first">Shpt arrived:</td>
        <td class="val" colspan="4">{{ $date($bill->job?->arrived_date) }}</td>
        <td colspan="2">Document received date:</td>
        <td class="last val">{{ $date($bill->job?->original_doc_received_date) }}</td>
    </tr>
    <tr class="ref bottom small">
        <td class="first">ETB:</td>
        <td class="val" colspan="4">{{ $date($bill->job?->etb_date) }}</td>
        <td colspan="2">Delivery date:</td>
        <td class="last val">{{ $date($bill->delivery_date) }}</td>
    </tr>

    <tr><td colspan="8" style="height:10pt"></td></tr>

    {{-- Particulars --}}
    <tbody class="lines">
        <tr>
            <td class="head l"></td>
            <td colspan="4" class="head" style="padding-left:0">Particulars</td>
            <td colspan="3" class="head r">Billed amount in BDT</td>
        </tr>
        @foreach ($bill->items as $item)
        <tr>
            <td colspan="5" class="desc">
                {{ $item->expenseHead?->name ?? '—' }}
                @if ((float) $item->rate != 0 && (float) $item->qty != 0)
                    <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                @endif
                {{ $item->printNote(true) }}
            </td>
            <td colspan="2" class="note">{{ $item->asPerText('healthcare-group') }}</td>
            <td class="amount">{{ $money($item->amount) }}</td>
        </tr>
        @endforeach
        @if ((float) $bill->commission_amount > 0)
        <tr>
            <td colspan="4" class="desc right nowrap" style="border-right:0; font-size:10pt">
                @if ($commissionLimit !== '')
                    Agency commission {{ '@'.strtolower($commissionLimit) }}
                @else
                    Agency commission: {{ (float) $bill->commission_rate > 0 ? $rate($bill->commission_rate).'%' : '' }}
                    @if ($commissionBase) On {{ $commissionBase[0] }}= @endif
                @endif
            </td>
            <td class="{{ $commissionValue !== null ? 'base' : 'desc' }}" style="{{ $commissionValue !== null ? '' : 'border-left:0' }}">{{ $commissionValue !== null ? $money($commissionValue) : '' }}</td>
            <td colspan="2" class="note">(As per agreement)</td>
            <td class="amount">{{ $money($bill->commission_amount) }}</td>
        </tr>
        @endif
        @if ((float) $bill->vat_amount > 0)
        <tr>
            <td colspan="7" class="desc">VAT @ {{ $bill->vatRateText }}%</td>
            <td class="amount">{{ $money($bill->vat_amount) }}</td>
        </tr>
        @endif
    </tbody>

    {{-- Totals --}}
    <tbody class="totals">
        <tr class="first strong">
            <td colspan="7" class="l">Total :</td>
            <td class="v">{{ $totalMoney($bill->total_payable) }}</td>
        </tr>
        @if ((float) $bill->less_customs_duty_tax > 0)
        <tr>
            <td colspan="7" class="l">Less -Customs Duty &amp; Tax</td>
            <td class="v">{{ $money($bill->less_customs_duty_tax) }}</td>
        </tr>
        @endif
        @if ((float) $bill->income_tax_cnf_com > 0)
        <tr>
            <td colspan="7" class="l">Less -Income Tax On C&amp;F Com.</td>
            <td class="v">{{ $money($bill->income_tax_cnf_com) }}</td>
        </tr>
        @endif
        <tr>
            <td colspan="7" class="l">Less -Advance</td>
            <td class="v">{{ (float) $bill->advance_amount > 0 ? $money($bill->advance_amount) : '' }}</td>
        </tr>
        <tr class="last strong">
            <td colspan="7" class="l">Total Payble:</td>
            <td class="v">{{ $totalMoney($bill->due_amount) }}</td>
        </tr>
    </tbody>

    <tr><td colspan="8" style="height:10pt"></td></tr>

    <tbody class="words">
        <tr>
            <td colspan="2" style="height:29pt">Total Taka in Word:</td>
            <td colspan="6">{{ $inWords }}</td>
        </tr>
        <tr>
            <td colspan="8" style="font-family:Calibri, Carlito, Arial, sans-serif; font-size:11pt;">Please make all CHEQUE payble to CHEVRON LINES (C&amp;F) LTD.</td>
        </tr>
    </tbody>

    <tbody class="sign sign-block">
        <tr><td colspan="8" style="height:var(--sign-space)"></td></tr>
        <tr>
            <td></td>
            <td colspan="2" class="line">PREPARED BY</td>
            <td colspan="2"></td>
            <td></td>
            <td colspan="2" class="line">CHECKED BY</td>
        </tr>
    </tbody>
</table>
@endsection
