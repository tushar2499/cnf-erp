{{--
    Nuvista bill, from the sheet Bill of "Nuvista CTG new.xls" (context/plans/035).
    Same layout as the Beximco sheet, kept as a format of its own so one company can change without the other.
    The sheet has no title, so none is printed; the bill type is in the title of the browser tab.
    Complete in itself: nothing here is shared with another format.
    Page: A4, 33 mm on top for the company pad (the blank rows of the sheet), 10 mm below.
    The lines are in two blocks. The block of a line is decided here by its expense head (plan 035, D16): the agency
    commission, the documentation charge, the on chassis delivery permission and the customs service charges
    (as per agreement) are "Non Receiptable", every other line is "Receiptable".
    Boxes the system has no data for (Supplier) are kept as in the sheet or left out.
--}}
@extends('chevron.cnf.bills.formats._base')

@php
    $title = match ($bill->bill_type) {
        'Transport' => 'TRANSPORT BILL',
        'Advance'   => 'ADVANCE BILL',
        'Others'    => 'OTHERS BILL',
        default     => 'C & F BILL',
    };
    $money = fn ($value) => number_format((float) $value, 2);
    $date = fn ($value) => $value?->format('d/m/Y');

    $nonReceiptableWords = ['DOCUMENTATION', 'ON CHASSIS DELIVERY PERMISSION', 'ON CHASIS DELIVERY PERMISSION', 'CUSTOMS HANDLING', 'SERVICE CHARGE', 'AGENCY COMMISSION'];

    $receiptable = collect();
    $nonReceiptable = collect();
    foreach ($bill->items as $item) {
        $headName = strtoupper(trim($item->expenseHead?->name ?? ''));
        if (collect($nonReceiptableWords)->contains(fn (string $word) => str_contains($headName, $word))) {
            $nonReceiptable->push($item);
        } else {
            $receiptable->push($item);
        }
    }
    $blocks = ['Receiptable Charge.' => $receiptable, 'Non Receiptable Charge.' => $nonReceiptable];

    $hasCommission = (float) $bill->commission_amount > 0;
    $extraTotals = ((float) $bill->advance_amount > 0 ? 1 : 0) + ((float) $bill->income_tax_cnf_com > 0 ? 1 : 0);
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('styles')
<style>
@page { margin: 33mm 6.9mm 10mm 9.1mm; }

body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11pt; }

.sheet { width: 595.2pt; zoom: .92; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 14.4pt; vertical-align: bottom; line-height: 1.2; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }

.b { font-weight: bold; }
.u { text-decoration: underline; }
.right { text-align: right; }
.center { text-align: center; }
.open { white-space: nowrap; }

/* Address and goods box */
.addr { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; vertical-align: top !important; white-space: normal !important; }
.addr.top { border-top: 1.5pt solid #000; }
.sheet td.addr.text { border-bottom: 1.5pt solid #000; white-space: pre-line !important; }
.sheet td.goods-label { text-align: center; vertical-align: top; white-space: normal; border: 1.5pt solid #000; }
.sheet td.goods-value { vertical-align: top; white-space: normal; border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; border-right: 1.5pt solid #000; }
.f td { border-top: .75pt solid #000; border-bottom: .75pt solid #000; }
.f td.l1 { border-left: 1.5pt solid #000; border-right: .75pt solid #000; }
.f td.v1 { border-left: .75pt solid #000; border-right: .75pt solid #000; padding-left: 4pt; white-space: normal; overflow-wrap: anywhere; }
.f td.l2 { border-left: .75pt solid #000; border-right: .75pt solid #000; }
.f td.v2 { border-left: .75pt solid #000; border-right: 1.5pt solid #000; padding-left: 4pt; white-space: normal; overflow-wrap: anywhere; }
.f.last td { border-bottom: 1.5pt solid #000; }
.grey { background: #e1ecee; }

/* Particulars */
.lines td.pl { border-left: 1.5pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: .75pt solid #000; white-space: normal; }
.lines td.pa { border-left: .75pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: 1.5pt solid #000; text-align: right; white-space: nowrap; }
.lines tr.head td.pl, .lines tr.head td.pa { border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; font-weight: bold; text-align: center; }
.lines tr.last td { border-bottom: 1.5pt solid #000; }
.lines .rq { font-size: 9pt; }

/* Totals and words */
.totals td.label { border-left: 1.5pt solid #000; border-top: 1.5pt solid #000; font-weight: bold; }
.totals td.words { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; border-bottom: 1.5pt solid #000; vertical-align: top; white-space: normal; font-family: 'Times New Roman', Times, serif; font-size: 10pt; font-weight: bold; }
.totals td.tl { border-left: 1.5pt solid #000; border-right: .75pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; }
.totals td.tv { border-left: .75pt solid #000; border-right: 1.5pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; white-space: nowrap; }
.totals tr.first td.tl, .totals tr.first td.tv { border-top: 1.5pt solid #000; }
.totals tr.last td.tl, .totals tr.last td.tv { border-bottom: 1.5pt solid #000; }

.sign td { font-weight: bold; vertical-align: bottom; text-align: right; }
</style>
@endsection

@section('content')
<table class="sheet">
    <colgroup>
        <col style="width:201.6pt"><col style="width:5.4pt"><col style="width:26.4pt"><col style="width:73.8pt">
        <col style="width:108.6pt"><col style="width:73.8pt"><col style="width:105.6pt">
    </colgroup>

    {{-- Bill number, date, job number --}}
    <tr>
        <td colspan="7" class="b open">BILL NO: {{ $bill->bill_no }}</td>
    </tr>
    <tr>
        <td colspan="4" class="b open">DT: {{ $date($bill->bill_date) }}</td>
        <td colspan="3" class="b right open">JOB NO: {{ $bill->job_no }}</td>
    </tr>

    {{-- Address and goods --}}
    <tr>
        <td class="addr top u" style="vertical-align:bottom !important">CONSIGNEE ADDRESS:</td>
        <td></td>
        <td colspan="2" rowspan="2" class="goods-label">DESCRIPTION OF GOODS:</td>
        <td colspan="3" rowspan="2" class="goods-value">{{ $bill->goods_description }}</td>
    </tr>
    <tr>
        <td class="addr b">{{ $bill->party_name }}</td>
        <td></td>
    </tr>
    <tr class="f">
        <td rowspan="8" class="addr text" style="border-top:0">{{ $bill->party_address }}</td>
        <td style="border:0"></td>
        <td colspan="2" class="l1">QUANTITY:</td>
        <td class="v1">{{ $bill->quantity ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
        <td class="l2">Gross Weight.</td>
        <td class="v2">{{ $bill->gross_weight ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">L.C. NO:</td>
        <td class="v1">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
        <td class="l2">Net Weight.</td>
        <td class="v2">{{ $bill->job?->net_weight ? $money($bill->job->net_weight).' '.($bill->job->gross_weight_unit ?? 'KG') : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">L.C.A.F NO:</td>
        <td class="v1">{{ $bill->job?->lca_no }}</td>
        <td class="l2">B/E NO:</td>
        <td class="v2">{{ $bill->be_no }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Bill of Lading No:</td>
        <td class="v1">{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td class="l2">B/E DT:</td>
        <td class="v2">{{ $date($bill->be_date) }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Invoice No:</td>
        <td class="v1">{{ $bill->invoice_no }}</td>
        <td class="l2">OPC/IV/BC/IC</td>
        <td class="v2">{{ $bill->opc_iv_bc_ic }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Invoice Value</td>
        <td class="v1 grey right">{{ $bill->invoice_value ? ($bill->currency_type ?: 'USD').' '.$money($bill->invoice_value) : '' }}</td>
        <td class="l2">No. of Cont.</td>
        <td class="v2">{{ $bill->job?->no_of_container }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Assessable V. In BDT=</td>
        <td class="v1 grey right">{{ $bill->assessable_value ? $money($bill->assessable_value) : '' }}</td>
        <td class="l2">HS CODE:</td>
        <td class="v2">{{ $bill->hs_code }}</td>
    </tr>
    <tr class="f last">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Customs Duty BDT.</td>
        <td class="v1 right">{{ (float) $bill->job?->duty_amount > 0 ? $money($bill->job->duty_amount) : '' }}</td>
        <td class="l2">DELIVERED ON:</td>
        <td class="v2">{{ $date($bill->delivery_date) }}</td>
    </tr>

    <tr><td colspan="7" style="height:14.4pt"></td></tr>

    {{-- Particulars --}}
    <tbody class="lines">
        <tr class="head">
            <td colspan="6" class="pl">PARTICULAR</td>
            <td class="pa">TAKA</td>
        </tr>
        @foreach ($blocks as $name => $items)
            @if ($items->isNotEmpty() || ($name === 'Non Receiptable Charge.' && $hasCommission))
            <tr>
                <td colspan="6" class="pl b u">{{ $name }}</td>
                <td class="pa"></td>
            </tr>
            @foreach ($items as $item)
            <tr>
                <td colspan="6" class="pl">
                    {{ $item->expenseHead?->name ?? '—' }}
                    @if ($item->rate && $item->qty)
                        <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                    @endif
                    @if (filled($item->note))
                        ({{ trim($item->note, '() ') }})
                    @endif
                </td>
                <td class="pa">{{ $money($item->amount) }}</td>
            </tr>
            @endforeach
            @if ($name === 'Non Receiptable Charge.' && $hasCommission)
            <tr>
                <td colspan="6" class="pl">Agency Commission{{ $commissionLimit !== '' ? ' @'.ucfirst(strtolower($commissionLimit)) : '' }}</td>
                <td class="pa">{{ $money($bill->commission_amount) }}</td>
            </tr>
            @endif
            @endif
        @endforeach
        @if ((float) $bill->vat_amount > 0)
        <tr>
            <td colspan="6" class="pl">VAT @ {{ $bill->vatRateText }}%</td>
            <td class="pa">{{ $money($bill->vat_amount) }}</td>
        </tr>
        @endif
        <tr class="last"><td colspan="6" class="pl" style="border-top:0"></td><td class="pa" style="border-top:0"></td></tr>
    </tbody>

    {{-- Totals and words --}}
    <tbody class="totals">
        <tr class="first">
            <td colspan="4" class="label" style="border-right:0">TAKA IN WORD:</td>
            <td colspan="2" class="tl">GRAND TOTAL TK.</td>
            <td class="tv">{{ $money($bill->total_payable) }}</td>
        </tr>
        <tr>
            <td colspan="4" rowspan="{{ 2 + $extraTotals }}" class="words" style="border-top:0">{{ $inWords }}</td>
            <td colspan="2" class="tl">LESS Customs Duty TK.</td>
            <td class="tv">{{ (float) $bill->less_customs_duty_tax > 0 ? $money($bill->less_customs_duty_tax) : '' }}</td>
        </tr>
        @if ((float) $bill->advance_amount > 0)
        <tr>
            <td colspan="2" class="tl">LESS ADVANCE TK.</td>
            <td class="tv">{{ $money($bill->advance_amount) }}</td>
        </tr>
        @endif
        @if ((float) $bill->income_tax_cnf_com > 0)
        <tr>
            <td colspan="2" class="tl">LESS INCOME TAX TK.</td>
            <td class="tv">{{ $money($bill->income_tax_cnf_com) }}</td>
        </tr>
        @endif
        <tr class="last">
            <td colspan="2" class="tl">BALANCE TK.</td>
            <td class="tv">{{ $money($bill->due_amount) }}</td>
        </tr>
    </tbody>

    {{-- Signatures --}}
    <tbody class="sign">
        <tr><td colspan="7" style="height:50pt"></td></tr>
        <tr>
            <td colspan="6">FOR CHEVRON LINES (C&amp;F) LTD.</td>
            <td></td>
        </tr>
        <tr><td colspan="7" style="height:34pt"></td></tr>
        <tr>
            <td colspan="6" style="padding-right:60pt">CHECKED BY</td>
            <td></td>
        </tr>
    </tbody>
</table>
@endsection
