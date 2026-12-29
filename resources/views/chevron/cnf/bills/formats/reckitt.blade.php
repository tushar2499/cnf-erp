{{--
    Reckitt Benckiser bill, from the sheet RECKITT of "Reckitt Benckiser (BD) Ltd _CTG.xlsm" (context/plans/035).
    Complete in itself: only the page setup in _base is shared with another format.
    Page: paper, margins and printed width are set in _base (plan 089).
    The lines are in three blocks: A. C & F services, B. Transport (each with its total, its VAT and its total with VAT)
    and C. Reimbursement. The block of a line is decided here by its expense category (plan 035, D16), the VAT lines by
    their head (VAT ON C&F SERVICES, VAT ON TRANSPORT); every other line is in C. A VAT line is a line of the bill: it is
    printed with the amount it has (plan 035, Q3). The bill's own VAT percentage (plan 079) goes into the same "ADD VAT"
    rows, by the ticked lines of each block. The sheet has no VAT on C, so a row for it prints only when a reimbursement
    line was ticked. The commission never has VAT.
    The BIN and TIN of the company and of the customer are written here (plan 035, D15).
    The commission line says MINIMUM or MAXIMUM when a limit set the amount.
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

    $servicesCategories = ['CUSTOMS', 'CUSTOMS EXPENSE', 'CUSTOMS EXPENSES', 'JETTY EXPENSES', 'JETTY EXPENSE', 'SHIPPING EXPENSES', 'MISCELLENEOUS', 'MISCELLANEOUS'];
    $transportCategories = ['TRANSPORTATION'];

    $services = collect();
    $servicesVat = collect();
    $transport = collect();
    $transportVat = collect();
    $reimbursement = collect();
    foreach ($bill->items as $item) {
        $category = strtoupper(trim($item->expenseCategory?->name ?? ''));
        $headName = strtoupper(trim($item->expenseHead?->name ?? ''));
        if (str_starts_with($headName, 'VAT ON TRANSPORT')) {
            $transportVat->push($item);
        } elseif (str_starts_with($headName, 'VAT ON')) {
            $servicesVat->push($item);
        } elseif (in_array($category, $transportCategories, true)) {
            $transport->push($item);
        } elseif (in_array($category, $servicesCategories, true)) {
            $services->push($item);
        } else {
            $reimbursement->push($item);
        }
    }
    $vatBase = fn ($lines) => $lines->where('apply_vat', true)->sum('amount');
    $vatShare = $bill->vatShares([
        'services'  => $vatBase($services) + $vatBase($servicesVat),
        'transport' => $vatBase($transport) + $vatBase($transportVat),
        'other'     => $vatBase($reimbursement),
    ]);
    $vatPercent = (float) $bill->vat_amount > 0 ? $bill->vatRateText : '15';
    $sections = [
        ['A. C & F SERVICES', $services, $servicesVat, "ADD VAT {$vatPercent}%", $vatShare['services']],
        ['B. TRANSPORT', $transport, $transportVat, "ADD VAT-{$vatPercent}%", $vatShare['transport']],
    ];

    $hasCommission = (float) $bill->commission_amount > 0;
    $deductions = array_values(array_filter([
        ['LESS ADVANCE TK.', $bill->advance_amount],
        ['LESS CUSTOMS DUTY & TAX TK.', $bill->less_customs_duty_tax],
        ['LESS INCOME TAX TK.', $bill->income_tax_cnf_com],
    ], fn (array $row) => (float) $row[1] > 0));
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('sheetWidth', 580.8)

@section('styles')
<style>
body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11pt; }

.sheet { width: 100%; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 15pt; vertical-align: bottom; line-height: 1.2; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }

.b { font-weight: bold; }
.u { text-decoration: underline; }
.right { text-align: right; }
.center { text-align: center; }
.open { white-space: nowrap; }

.title-cell { font-size: 12pt; font-weight: bold; text-align: center; border: 1.5pt solid #000; overflow: visible !important; }

/* Address and goods box */
.addr { font-size: 12pt; border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; }
.addr.top { font-weight: bold; border-top: 1.5pt solid #000; }
.addr.name { font-weight: bold; }
.addr.text { vertical-align: top; white-space: pre-line; border-bottom: 1.5pt solid #000; }
.sheet td.goods-label { text-align: center; vertical-align: top; white-space: normal; border-left: 1.5pt solid #000; border-top: 1.5pt solid #000; border-bottom: .75pt solid #000; border-right: .75pt solid #000; }
.sheet td.goods-value { vertical-align: top; white-space: normal; border-left: .75pt solid #000; border-top: 1.5pt solid #000; border-bottom: .75pt solid #000; border-right: 1.5pt solid #000; }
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
.lines tr.sum td.pa { border: 1.5pt solid #000; font-weight: bold; }
.lines tr.sum td.pl { font-weight: bold; }
.commission td { border-top: .75pt solid #000; border-bottom: 1.5pt solid #000; }
.commission td.pl { border-right: 0; border-left: 1.5pt solid #000; }
.commission td.min { border: 1.5pt solid #000; }
.commission td.base { border: 1.5pt solid #000; text-align: right; }
.commission td.gap { border-right: .75pt solid #000; }
.commission td.pa { border-bottom: 1.5pt solid #000; }

/* Totals and words */
.totals td.label { border-left: 1.5pt solid #000; border-top: 1.5pt solid #000; font-weight: bold; }
.totals td.words { border-left: 1.5pt solid #000; border-right: .75pt solid #000; border-bottom: 1.5pt solid #000; vertical-align: top; white-space: normal; font-size: 12pt; font-weight: bold; }
.totals td.tl { border-left: .75pt solid #000; border-right: .75pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; }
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
        <col style="width:207.6pt"><col style="width:24pt"><col style="width:24.6pt"><col style="width:73.2pt">
        <col style="width:109.8pt"><col style="width:45pt"><col style="width:96.6pt">
    </colgroup>

    {{-- Company BIN, title, date, bill number, job number --}}
    <tr><td colspan="7" class="center" style="height:18pt; font-weight:normal">BIN NO: 000323122-0510</td></tr>
    <tr><td colspan="7" style="height:18.6pt"></td></tr>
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
        <td class="addr top">ADDRESS:</td>
        <td></td>
        <td colspan="2" rowspan="2" class="goods-label">DESCRIPTION OF GOODS:</td>
        <td colspan="3" rowspan="2" class="goods-value">{{ $bill->goods_description }}</td>
    </tr>
    <tr>
        <td class="addr name">{{ $bill->party_name }}</td>
        <td></td>
    </tr>
    <tr class="f">
        <td rowspan="6" class="addr text" style="border-top:0">{{ $bill->party_address }}
BIN:001035855-0505
TIN:861868921167</td>
        <td style="border:0"></td>
        <td colspan="2" class="l1">QUANTITY:</td>
        <td class="v1">{{ (float) $bill->quantity > 0 ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
        <td class="l2">WEIGHT:</td>
        <td class="v2">{{ (float) $bill->gross_weight > 0 ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">B/E NO:</td>
        <td class="v1">{{ $bill->be_no }}</td>
        <td class="l2">DT:</td>
        <td class="v2">{{ $date($bill->be_date) }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">L.C. NO.</td>
        <td colspan="3" class="v2">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">ASSESSABLE VALUE:</td>
        <td class="v1 right">{{ (float) $bill->assessable_value > 0 ? $money($bill->assessable_value) : '' }}</td>
        <td colspan="2" class="v2"></td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">M.A.W. &amp; B/L NO:</td>
        <td class="v1">{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td colspan="2" class="v2"></td>
    </tr>
    <tr class="f last">
        <td style="border:0"></td>
        <td colspan="2" class="l1">INVOICE NO:</td>
        <td class="v1">{{ $bill->invoice_no }}</td>
        <td class="l2">DT:</td>
        <td class="v2">{{ $date($bill->invoice_date) }}</td>
    </tr>

    <tr><td colspan="7" style="height:15.6pt"></td></tr>

    {{-- Particulars --}}
    <tbody class="lines">
        <tr class="head">
            <td colspan="6" class="pl">PARTICULAR</td>
            <td class="pa">TAKA</td>
        </tr>
        @foreach ($sections as [$name, $items, $vat, $vatLabel, $billVat])
            @if ($items->isNotEmpty() || $vat->isNotEmpty() || $billVat > 0)
            <tr>
                <td colspan="6" class="pl b u">{{ $name }}</td>
                <td class="pa"></td>
            </tr>
            @foreach ($items as $item)
            <tr>
                <td colspan="6" class="pl">
                    {{ $item->expenseHead?->name ?? '—' }}
                    @if ((float) $item->rate != 0 && (float) $item->qty != 0)
                        <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                    @endif
                    {{ $item->printNote() }}
                </td>
                <td class="pa">{{ $money($item->amount) }}</td>
            </tr>
            @endforeach
            <tr class="sum">
                <td colspan="6" class="pl">TOTAL=</td>
                <td class="pa">{{ $totalMoney($items->sum('amount')) }}</td>
            </tr>
            @if ($vat->isNotEmpty() || $billVat > 0)
            <tr>
                <td colspan="6" class="pl">{{ $vatLabel }}</td>
                <td class="pa">{{ $money($vat->sum('amount') + $billVat) }}</td>
            </tr>
            <tr class="sum">
                <td colspan="6" class="pl">TOTAL=</td>
                <td class="pa">{{ $totalMoney($items->sum('amount') + $vat->sum('amount') + $billVat) }}</td>
            </tr>
            @endif
            @endif
        @endforeach
        @if ($reimbursement->isNotEmpty())
        <tr>
            <td colspan="6" class="pl b u">C. REIMBURSEMENT</td>
            <td class="pa"></td>
        </tr>
        @foreach ($reimbursement as $item)
        <tr>
            <td colspan="6" class="pl">
                {{ $item->expenseHead?->name ?? '—' }}
                @if ((float) $item->rate != 0 && (float) $item->qty != 0)
                    <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                @endif
                {{ $item->printNote() }}
            </td>
            <td class="pa">{{ $money($item->amount) }}</td>
        </tr>
        @endforeach
        @endif
        @if ($vatShare['other'] > 0)
        <tr>
            <td colspan="6" class="pl">ADD VAT {{ $vatPercent }}% ON REIMBURSEMENT</td>
            <td class="pa">{{ $money($vatShare['other']) }}</td>
        </tr>
        @endif
        @if ($hasCommission)
        <tr class="commission">
            <td colspan="3" class="pl">AGENCY COMMISSION{{ $commissionLimit !== '' ? ' @'.$commissionLimit : ((float) $bill->commission_rate > 0 ? ' @ '.$money($bill->commission_rate).'%' : '').($commissionBase ? ' ON '.$commissionBase[0].' =' : '') }}</td>
            <td class="min"></td>
            <td class="base">{{ $commissionValue !== null ? $money($commissionValue) : '' }}</td>
            <td class="gap"></td>
            <td class="pa">{{ $money($bill->commission_amount) }}</td>
        </tr>
        @endif
    </tbody>

    {{-- Totals and words --}}
    <tbody class="totals">
        <tr class="first">
            <td colspan="4" class="label">TAKA IN WORD:</td>
            <td colspan="2" class="tl">TOTAL TK.</td>
            <td class="tv">{{ $totalMoney($bill->total_payable) }}</td>
        </tr>
        @foreach ($deductions as [$deductionLabel, $deductionAmount])
        <tr>
            @if ($loop->first)
            <td colspan="4" rowspan="{{ count($deductions) + 1 }}" class="words" style="border-top:0">{{ $inWords }}</td>
            @endif
            <td colspan="2" class="tl">{{ $deductionLabel }}</td>
            <td class="tv">{{ $money($deductionAmount) }}</td>
        </tr>
        @endforeach
        <tr class="last">
            @if (count($deductions) === 0)
            <td colspan="4" class="words" style="border-top:0">{{ $inWords }}</td>
            @endif
            <td colspan="2" class="tl">BALANCE TK.</td>
            <td class="tv">{{ $totalMoney($bill->due_amount) }}</td>
        </tr>
    </tbody>

    {{-- Signatures --}}
    <tbody class="sign sign-block">
        <tr><td colspan="7" style="height:var(--sign-space)"></td></tr>
        <tr>
            <td><span class="rule" style="width:84pt"></span></td>
            <td colspan="3"></td>
            <td colspan="3"><span class="rule" style="width:142pt"></span></td>
        </tr>
        <tr>
            <td>CHECKED BY</td>
            <td colspan="3"></td>
            <td colspan="3">FOR CHEVRON LINES (C&amp;F) LTD.</td>
        </tr>
    </tbody>
</table>
@endsection
