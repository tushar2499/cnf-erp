{{--
    Radiant Group bill, from the sheet Radiant_Group of "Radiant Group CTG -.xlsm" (context/plans/035).
    Complete in itself: nothing here is shared with another format.
    Page: A4, 40 mm on top for the company pad (the six blank rows of the sheet), 10 mm below.
    The lines are in two blocks. The block of a line is decided here by its expense category (plan 035, D16): the
    customs expenses and the customs duty go with the agency commission in "Commission & customs expenses (as per
    agreement)", every other line is in "Other's expenses". The note of a line prints in the column of the notes.
    "MINIMUM" beside the commission is printed only when the commission is more than its rate on its base.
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
    $commissionBase = match ($bill->commission_on) {
        'ASSESSABLE'    => ['ASSESSABLE VALUE', $bill->assessable_value],
        'INVOICE VALUE' => ['INVOICE VALUE', $bill->invoice_value_bdt],
        default         => null,
    };
    $commissionIsMinimum = $commissionBase
        && (float) $bill->commission_rate > 0
        && (float) $bill->commission_amount > round((float) $commissionBase[1] * (float) $bill->commission_rate / 100, 2);

    $agreementCategories = ['CUSTOMS EXPENSE', 'CUSTOMS EXPENSES'];

    $agreement = collect();
    $others = collect();
    foreach ($bill->items as $item) {
        $category = strtoupper(trim($item->expenseCategory?->name ?? ''));
        $headName = strtoupper(trim($item->expenseHead?->name ?? ''));
        if (in_array($category, $agreementCategories, true) || str_contains($headName, 'CUSTOMS DUTY')) {
            $agreement->push($item);
        } else {
            $others->push($item);
        }
    }
    $blocks = [
        'COMMISSION & CUSTOMS EXPENSES (As per agreement)' => $agreement,
        "OTHER'S EXPENSES" => $others,
    ];

    $hasCommission = (float) $bill->commission_amount > 0;
    $extraTotals = ((float) $bill->less_customs_duty_tax > 0 ? 1 : 0) + ((float) $bill->income_tax_cnf_com > 0 ? 1 : 0);
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('styles')
<style>
@page { margin: 40mm 5mm 10mm 8.1mm; }

body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11pt; }

.sheet { width: 518.4pt; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 14.4pt; vertical-align: bottom; line-height: 1.2; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }

.b { font-weight: bold; }
.u { text-decoration: underline; }
.right { text-align: right; }
.center { text-align: center; }
.open { white-space: nowrap; }

.title-cell { font-weight: bold; text-align: center; border: 1.5pt solid #000; }

/* Address and goods box */
.addr { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; }
.addr.top { border-top: 1.5pt solid #000; }
.addr.text { vertical-align: top; white-space: pre-line; border-bottom: 1.5pt solid #000; }
.sheet td.goods-label { text-align: center; vertical-align: middle; white-space: normal; border-left: 1.5pt solid #000; border-top: 1.5pt solid #000; border-bottom: .75pt solid #000; border-right: .75pt solid #000; }
.sheet td.goods-value { vertical-align: top; white-space: normal; border-top: 1.5pt solid #000; border-bottom: .75pt solid #000; border-right: 1.5pt solid #000; }
.f td { border-top: .75pt solid #000; border-bottom: .75pt solid #000; }
.f td.l1 { border-left: 1.5pt solid #000; }
.f td.v1 { border-left: .75pt solid #000; border-right: .75pt solid #000; padding-left: 4pt; white-space: normal; overflow-wrap: anywhere; }
.f td.l2 { border-left: .75pt solid #000; }
.f td.v2 { border-left: .75pt solid #000; border-right: 1.5pt solid #000; padding-left: 4pt; white-space: normal; overflow-wrap: anywhere; }
.f.last td { border-bottom: 1.5pt solid #000; }
.grey { background: #e1ecee; }

/* Particulars */
.lines td.pl { border-left: 1.5pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: .75pt solid #000; white-space: normal; }
.lines td.pn { border-left: .75pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: .75pt solid #000; white-space: normal; }
.lines td.pa { border-left: .75pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: 1.5pt solid #000; text-align: right; white-space: nowrap; }
.lines tr.head td.pl, .lines tr.head td.pa { border-top: 1.5pt solid #000; font-weight: bold; text-align: center; }
.lines .rq { font-size: 9pt; }
.lines td.base { border-left: .75pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: .75pt solid #000; text-align: right; white-space: nowrap; }
.lines td.min { border: .75pt solid #000; text-align: center; font-size: 10pt; }
.lines td.min.on { background: #c5d9f1; }

/* Totals and words */
.totals td.label { border-left: 1.5pt solid #000; border-top: 1.5pt solid #000; border-right: 1.5pt solid #000; font-weight: bold; }
.totals td.words { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; border-bottom: 1.5pt solid #000; vertical-align: top; white-space: normal; font-weight: bold; }
.totals td.tl { border-left: 1.5pt solid #000; border-right: .75pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; }
.totals td.tv { border-left: .75pt solid #000; border-right: 1.5pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; white-space: nowrap; }
.totals tr.first td.tl, .totals tr.first td.tv { border-top: 1.5pt solid #000; }
.totals tr.last td.tl, .totals tr.last td.tv { border-bottom: 1.5pt solid #000; }

.sign td { font-weight: bold; vertical-align: bottom; text-align: center; }
.rule { display: inline-block; border-top: .75pt solid #000; height: 0; }
</style>
@endsection

@section('content')
<table class="sheet">
    <colgroup>
        <col style="width:178.8pt"><col style="width:13.8pt"><col style="width:13.8pt"><col style="width:82.8pt">
        <col style="width:81pt"><col style="width:62.4pt"><col style="width:85.8pt">
    </colgroup>

    {{-- Title, date, bill number, job number --}}
    <tr><td colspan="7" style="height:19.2pt"></td></tr>
    <tr>
        <td colspan="2"></td>
        <td colspan="2" class="title-cell">{{ $title }}</td>
        <td colspan="3"></td>
    </tr>
    <tr>
        <td colspan="4"></td>
        <td colspan="3" class="b right open">DT: {{ $date($bill->bill_date) }}</td>
    </tr>
    <tr>
        <td colspan="4" class="b open">BILL NO: {{ $bill->bill_no }}</td>
        <td colspan="3" class="b right open">JOB NO: {{ $bill->job_no }}</td>
    </tr>

    {{-- Address and goods --}}
    <tr>
        <td class="addr top"></td>
        <td></td>
        <td colspan="2" rowspan="2" class="goods-label">DESCRIPTION OF GOODS:</td>
        <td colspan="3" rowspan="2" class="goods-value">{{ $bill->goods_description }}</td>
    </tr>
    <tr>
        <td class="addr b">ADDRESS:</td>
        <td></td>
    </tr>
    <tr class="f">
        <td class="addr b" style="border-top:0">{{ $bill->party_name }}</td>
        <td style="border:0"></td>
        <td colspan="2" class="l1">QUANTITY:</td>
        <td class="v1">{{ $bill->quantity ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
        <td class="l2">WEIGHT:</td>
        <td class="v2">{{ $bill->gross_weight ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
    </tr>
    <tr class="f">
        <td rowspan="5" class="addr text" style="border-top:0">{{ $bill->party_address }}</td>
        <td style="border:0"></td>
        <td colspan="2" class="l1">B/E NO:</td>
        <td class="v1">{{ $bill->be_no }}</td>
        <td class="l2">DT:</td>
        <td class="v2">{{ $date($bill->be_date) }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">L.C. NO.</td>
        <td class="v1">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
        <td class="l2"></td>
        <td class="v2"></td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">ASSESSABLE VALUE:</td>
        <td class="v1 grey right" style="white-space:nowrap">{{ $bill->assessable_value ? $money($bill->assessable_value) : '' }}</td>
        <td class="l2"></td>
        <td class="v2"></td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">M.A.W. &amp; B/L NO:</td>
        <td class="v1">{{ $bill->bl_no }}{{ $bill->bl_ref ? ($bill->bl_no ? ' / ' : '').$bill->bl_ref : '' }}</td>
        <td class="l2"></td>
        <td class="v2"></td>
    </tr>
    <tr class="f last">
        <td style="border:0"></td>
        <td colspan="2" class="l1">INVOICE NO:</td>
        <td class="v1">{{ $bill->invoice_no }}</td>
        <td class="l2">DT:</td>
        <td class="v2">{{ $date($bill->invoice_date) }}</td>
    </tr>

    <tr><td colspan="7" style="height:15pt"></td></tr>

    {{-- Particulars --}}
    <tbody class="lines">
        <tr class="head">
            <td colspan="6" class="pl">PARTICULAR</td>
            <td class="pa">TAKA</td>
        </tr>
        @foreach ($blocks as $name => $items)
            @if ($items->isNotEmpty() || ($loop->first && $hasCommission))
            <tr>
                <td colspan="6" class="pl b u">{{ $name }}</td>
                <td class="pa"></td>
            </tr>
            @foreach ($items as $item)
            <tr>
                <td colspan="4" class="pl">
                    {{ $item->expenseHead?->name ?? '—' }}
                    @if ($item->rate && $item->qty)
                        <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                    @endif
                </td>
                <td colspan="2" class="pn">{{ filled($item->note) ? '('.trim($item->note, '() ').')' : '' }}</td>
                <td class="pa">{{ $money($item->amount) }}</td>
            </tr>
            @endforeach
            @if ($loop->first && $hasCommission)
            <tr>
                <td colspan="4" class="pl">{{ $bill->commission_rate ? '@'.$money($bill->commission_rate).'% ' : '' }}AGENCY COMMISSION{{ $commissionBase ? ' ON '.$commissionBase[0].'=' : '' }}</td>
                <td class="base">{{ $commissionBase ? $money($commissionBase[1]) : '' }}</td>
                <td class="min {{ $commissionIsMinimum ? 'on' : '' }}">{{ $commissionIsMinimum ? 'MINIMUM' : '' }}</td>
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
    </tbody>

    {{-- Totals and words --}}
    <tbody class="totals">
        <tr class="first">
            <td colspan="4" class="label">TAKA IN WORD:</td>
            <td colspan="2" class="tl">TOTAL TK.</td>
            <td class="tv">{{ $money($bill->total_payable) }}</td>
        </tr>
        <tr>
            <td colspan="4" rowspan="{{ 2 + $extraTotals }}" class="words" style="border-top:0">{{ $inWords }}</td>
            <td colspan="2" class="tl">LESS ADVANCE TK.</td>
            <td class="tv">{{ (float) $bill->advance_amount > 0 ? $money($bill->advance_amount) : '' }}</td>
        </tr>
        @if ((float) $bill->less_customs_duty_tax > 0)
        <tr>
            <td colspan="2" class="tl">LESS CUSTOMS DUTY &amp; TAX TK.</td>
            <td class="tv">{{ $money($bill->less_customs_duty_tax) }}</td>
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
        <tr><td colspan="7" style="height:42pt"></td></tr>
        <tr>
            <td><span class="rule" style="width:84pt"></span></td>
            <td colspan="3"></td>
            <td colspan="3"><span class="rule" style="width:141pt"></span></td>
        </tr>
        <tr>
            <td>CHECKED BY</td>
            <td colspan="3"></td>
            <td colspan="3">FOR CHEVRON LINES (C&amp;F) LTD.</td>
        </tr>
    </tbody>
</table>
@endsection
