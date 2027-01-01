{{--
    Renata bill, from the sheet BIL of "RENATA PLC.xlsm".
    The sheet holds a C&F bill and a transport bill one under the other. Here a bill prints as one of them:
    the title and the blocks follow the bill, a block with no line is not printed.
    Complete in itself: only the page setup in _base is shared with another format.
    Page: paper, margins and printed width are set in _base (plan 089).
    The block of a line is decided by its expense category, the last block takes every other line (plan 035, D16).
    A transport bill is the exception: the sheet has the one block TRANSPORTATION, and the imported bills hold its
    lines under other categories, so every line goes there. It totals them before the VAT line, as the sheet does.
    VAT is never calculated: it is the bill's own line whose head starts with "VAT" or "ADD VAT".
    The commission line says MINIMUM or MAXIMUM when a limit set the amount.
--}}
@extends('chevron.cnf.bills.formats._base')

@php
    $title = match ($bill->bill_type) {
        'Transport' => 'TRANSPORT BILL',
        'Advance'   => 'ADVANCE BILL',
        'Others'    => 'OTHERS BILL',
        default     => 'C&F BILL',
    };
    // A zero amount stays blank. A total and the balance keep 0.00 (context/plans/096).
    $money = fn ($value) => round((float) $value, 2) != 0 ? number_format((float) $value, 2) : '';
    $totalMoney = fn ($value) => number_format((float) $value, 2);
    $date = fn ($value) => $value?->format('d/m/Y');
    $commissionBase = match ($bill->commission_on) {
        'ASSESSABLE'    => ['ASSESSABLE VALUE', $bill->assessable_value],
        'INVOICE VALUE' => ['INVOICE VALUE', $bill->invoice_value_bdt],
        default         => null,
    };
    // Under a minimum or maximum the cell shows the invoice value in BDT, not the assessable value
    if ($commissionLimit !== '') {
        $commissionValue = (float) $bill->invoice_value_bdt > 0 ? (float) $bill->invoice_value_bdt : null;
    }

    $blockCategories = [
        'CUSTOMS'          => ['CUSTOMS'],
        'CUSTOMS EXPENSES' => ['CUSTOMS EXPENSE', 'CUSTOMS EXPENSES'],
        'PORT & JETTY'     => ['PORT & JETTY', 'PORT', 'PORT CHARGE', 'DEPOT CHARGE'],
        'JETTY EXPENSES'   => ['JETTY EXPENSES', 'JETTY EXPENSE', 'SHIPPING EXPENSES'],
        'TRANSPORTATION'   => ['TRANSPORTATION'],
    ];
    $miscellaneous = ['MISCELLENEOUS', 'MISCELLANEOUS'];

    $blocks = [];
    foreach (array_keys($blockCategories) as $name) {
        $blocks[$name] = collect();
    }
    $blocks['OTHER'] = collect();
    $blocks['MISCELLENEOUS'] = collect();
    $vat = collect();

    foreach ($bill->items as $item) {
        if ($bill->bill_type === 'Transport') {
            $isVat = preg_match('/^(ADD )?VAT\b/i', trim($item->expenseHead?->name ?? '')) === 1;
            $isVat ? $vat->push($item) : $blocks['TRANSPORTATION']->push($item);

            continue;
        }

        $category = strtoupper(trim($item->expenseCategory?->name ?? ''));
        $name = 'OTHER';
        foreach ($blockCategories as $blockName => $categories) {
            if (in_array($category, $categories, true)) {
                $name = $blockName;
            }
        }
        if (in_array($category, $miscellaneous, true)) {
            $name = 'MISCELLENEOUS';
        }
        $blocks[$name]->push($item);
    }

    $hasCommission = (float) $bill->commission_amount > 0;
    $extraTotals = ((float) $bill->less_customs_duty_tax > 0 ? 1 : 0) + ((float) $bill->income_tax_cnf_com > 0 ? 1 : 0);
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('sheetWidth', 561)

@section('styles')
<style>
body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11pt; }

.sheet { width: 100%; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 14.4pt; vertical-align: bottom; line-height: 1.2; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }

.b { font-weight: bold; }
.u { text-decoration: underline; }
.right { text-align: right; }
.center { text-align: center; }
.open { white-space: nowrap; }
.ref-right { margin-left: auto; width: max-content; min-width: 169.3pt; white-space: nowrap; }
.ref-right span { display: inline-block; width: 67.8pt; padding-right: 2pt; text-align: right; }

.title-cell { font-family: 'Times New Roman', Times, serif; font-size: 12pt; font-weight: bold; text-align: center; border: 1.5pt solid #000; vertical-align: middle; }

/* Address and goods box */
.addr { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; }
.addr.top { font-size: 12pt; font-weight: bold; border-top: 1.5pt solid #000; }
.addr.name { font-weight: bold; }
.sheet td.addr.text { vertical-align: top; white-space: pre-line; border-bottom: 1.5pt solid #000; }
.sheet td.goods-label { font-weight: bold; text-align: center; vertical-align: top; white-space: normal; border: 1.5pt solid #000; }
.sheet td.goods-value { font-weight: bold; vertical-align: top; white-space: normal; border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; border-right: 1.5pt solid #000; }
.f td { border-top: .75pt solid #000; border-bottom: .75pt solid #000; }
.f td.l1 { border-left: 1.5pt solid #000; border-right: .75pt solid #000; }
.f td.v1 { border-left: .75pt solid #000; border-right: .75pt solid #000; padding-left: 4pt; white-space: normal; overflow-wrap: anywhere; }
.f td.l2 { border-left: .75pt solid #000; border-right: .75pt solid #000; }
.f td.v2 { border-left: .75pt solid #000; border-right: 1.5pt solid #000; padding-left: 4pt; white-space: normal; overflow-wrap: anywhere; }
.f.last td { border-bottom: 1.5pt solid #000; }

/* Particulars */
.lines td.pl { border-left: 1.5pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: .75pt solid #000; white-space: normal; }
.lines td.pa { border-left: .75pt solid #000; border-top: .75pt solid #000; border-bottom: .75pt solid #000; border-right: 1.5pt solid #000; text-align: right; white-space: nowrap; }
.lines tr.head td.pl, .lines tr.head td.pa { border-top: 1.5pt solid #000; font-weight: bold; text-align: center; }
.lines tr.sum td { font-weight: bold; }
.commission td { border-top: .75pt solid #000; border-bottom: 1.5pt solid #000; }
.commission td.pl { border-left: 1.5pt solid #000; border-right: .75pt solid #000; text-align: center; }
.commission td.base { border: .75pt solid #000; border-bottom: 1.5pt solid #000; text-align: right; }
.commission td.min { border-right: .75pt solid #000; text-align: center; }
.commission td.pa { border-left: .75pt solid #000; border-right: 1.5pt solid #000; text-align: right; }

/* Totals and words */
.totals td.label { border-left: 1.5pt solid #000; border-top: 1.5pt solid #000; font-weight: bold; }
.sheet .totals td.words { border-left: 1.5pt solid #000; border-bottom: 1.5pt solid #000; vertical-align: top; white-space: normal; font-weight: bold; }
.totals td.tl { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; font-weight: bold; text-align: right; }
.totals td.tv { border-right: 1.5pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; }
.totals tr.first td.tl, .totals tr.first td.tv { border-top: 1.5pt solid #000; }
.totals tr.last td.tl, .totals tr.last td.tv { border-bottom: 1.5pt solid #000; }

.sign td { font-weight: bold; vertical-align: bottom; }
.rule { display: inline-block; border-top: .75pt solid #000; height: 0; }
</style>
@endsection

@section('content')
<table class="sheet">
    <colgroup>
        <col style="width:164.4pt"><col style="width:11pt"><col style="width:66.6pt"><col style="width:33.6pt">
        <col style="width:94.1pt"><col style="width:22pt"><col style="width:67.8pt"><col style="width:101.5pt">
    </colgroup>

    {{-- Title, date, bill number --}}
    <tr>
        <td colspan="2"></td>
        <td colspan="3" class="title-cell">{{ $title }}</td>
        <td colspan="3"></td>
    </tr>
    <tr>
        <td colspan="6"></td>
        <td class="b right">DT:</td>
        <td class="b">{{ $date($bill->bill_date) }}</td>
    </tr>
    <tr>
        <td colspan="4" class="b open">BILL NO: {{ $bill->bill_no }}</td>
        <td colspan="4" class="b"><div class="ref-right"><span>JOB NO:</span>{{ $bill->job_no }}</div></td>
    </tr>

    {{-- Address and goods --}}
    <tr>
        <td class="addr top">ADDRESS:</td>
        <td></td>
        <td colspan="2" rowspan="2" class="goods-label">DESCRIPTION OF GOODS:</td>
        <td colspan="4" rowspan="2" class="goods-value">{{ $bill->goods_description }}</td>
    </tr>
    <tr>
        <td class="addr name">{{ $bill->party_name }}</td>
        <td></td>
    </tr>
    <tr class="f">
        <td rowspan="6" class="addr text" style="border-top:0">{{ $bill->party_address }}</td>
        <td style="border:0"></td>
        <td colspan="2" class="l1">QUANTITY:</td>
        <td colspan="2" class="v1">{{ (float) $bill->quantity > 0 ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
        <td class="l2">WEIGHT:</td>
        <td class="v2">{{ (float) $bill->gross_weight > 0 ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">B/E NO:</td>
        <td colspan="2" class="v1">{{ $bill->be_no }}</td>
        <td class="l2">DT:</td>
        <td class="v2">{{ $date($bill->be_date) }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">L.C. NO.</td>
        <td colspan="2" class="v1">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
        <td class="l2">{{ $bill->currency_type ?: 'USD' }} :</td>
        <td class="v2 right">{{ (float) $bill->invoice_value > 0 ? $money($bill->invoice_value) : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">ASSESSABLE VALUE:</td>
        <td colspan="2" class="v1 right">{{ (float) $bill->assessable_value > 0 ? $money($bill->assessable_value) : '' }}</td>
        <td class="l2">RATE:</td>
        <td class="v2 right">{{ (float) $bill->currency_rate > 0 ? \App\Helpers\NumberHelper::rate($bill->currency_rate) : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">M.A.W. &amp; B/L NO:</td>
        <td colspan="2" class="v1">{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td class="l2">IN BDT:</td>
        <td class="v2 right">{{ (float) $bill->invoice_value_bdt > 0 ? $money($bill->invoice_value_bdt) : '' }}</td>
    </tr>
    <tr class="f last">
        <td style="border:0"></td>
        <td colspan="2" class="l1">INVOICE NO:</td>
        <td colspan="2" class="v1">{{ $bill->invoice_no }}</td>
        <td class="l2">DT:</td>
        <td class="v2">{{ $date($bill->invoice_date) }}</td>
    </tr>

    <tr><td colspan="8" style="height:14.4pt"></td></tr>

    {{-- Particulars --}}
    <tbody class="lines">
        <tr class="head">
            <td colspan="7" class="pl">PARTICULAR</td>
            <td class="pa">TAKA</td>
        </tr>
        @foreach ($blocks as $name => $items)
            @if ($items->isNotEmpty() || ($name === 'MISCELLENEOUS' && $hasCommission) || ($name === 'TRANSPORTATION' && $vat->isNotEmpty()))
            <tr>
                <td colspan="7" class="pl b u">{{ $name }}</td>
                <td class="pa"></td>
            </tr>
            @foreach ($items as $item)
            <tr>
                <td colspan="7" class="pl">
                    {{ $item->expenseHead?->name ?? '—' }}
                    @if ((float) $item->rate != 0 && (float) $item->qty != 0)
                        <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                    @endif
                    {{ $item->printNote() }}
                </td>
                <td class="pa">{{ $money($item->amount) }}</td>
            </tr>
            @endforeach
            @if ($name === 'TRANSPORTATION' && $bill->bill_type === 'Transport')
            @if ($items->isNotEmpty())
            <tr class="sum">
                <td colspan="7" class="pl">TOTAL=</td>
                <td class="pa">{{ $totalMoney($items->sum('amount')) }}</td>
            </tr>
            @endif
            @foreach ($vat as $item)
            <tr>
                <td colspan="7" class="pl">{{ trim($item->expenseHead->name.' '.$item->printNote()) }}</td>
                <td class="pa">{{ $money($item->amount) }}</td>
            </tr>
            @endforeach
            @endif
            @if ($name === 'MISCELLENEOUS' && $hasCommission)
            <tr class="commission">
                <td colspan="4" class="pl">AGENCY COMMISSION{{ $commissionLimit !== '' ? ' @'.$commissionLimit : ((float) $bill->commission_rate > 0 ? ' @ '.$money($bill->commission_rate).'%' : '').($commissionBase ? ' ON '.$commissionBase[0] : '') }}</td>
                <td class="base">{{ $commissionValue !== null ? $money($commissionValue) : '' }}</td>
                <td colspan="2" class="min"></td>
                <td class="pa">{{ $money($bill->commission_amount) }}</td>
            </tr>
            @endif
            @endif
        @endforeach
        @if ((float) $bill->vat_amount > 0)
        <tr>
            <td colspan="7" class="pl">ADD VAT {{ $bill->vatRateText }}%</td>
            <td class="pa">{{ $money($bill->vat_amount) }}</td>
        </tr>
        @endif
    </tbody>

    {{-- Totals and words --}}
    <tbody class="totals">
        <tr class="first">
            <td colspan="5" class="label">TAKA IN WORD:</td>
            <td colspan="2" class="tl">TOTAL TK.</td>
            <td class="tv">{{ $totalMoney($bill->total_payable) }}</td>
        </tr>
        <tr>
            <td colspan="5" rowspan="{{ 2 + $extraTotals }}" class="words">{{ $inWords }}</td>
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
            <td class="tv">{{ $totalMoney($bill->due_amount) }}</td>
        </tr>
    </tbody>

    {{-- Signatures --}}
    <tbody class="sign sign-block">
        <tr><td colspan="8" style="height:var(--sign-space)"></td></tr>
        <tr>
            <td class="center"><span class="rule" style="width:100pt"></span></td>
            <td colspan="3"></td>
            <td colspan="3" class="center"><span class="rule" style="width:165pt"></span></td>
            <td></td>
        </tr>
        <tr>
            <td class="center">CHECKED BY</td>
            <td colspan="3"></td>
            <td colspan="3" class="center">FOR CHEVRON LINES (C&amp;F) LTD.</td>
            <td></td>
        </tr>
    </tbody>
</table>
@endsection
