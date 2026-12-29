{{--
    Beximco bill, from the sheet Bill of "Beximco CTG new.xlsm" (context/plans/035).
    The sheet has no title, so none is printed; the bill type is in the title of the browser tab.
    Complete in itself: only the page setup in _base is shared with another format.
    Page: paper, margins and printed width are set in _base (plan 089).
    The lines are in two blocks. The block of a line is the value saved on it (plan 092). A line without one is decided
    by its expense head (plan 035, D16, the list is in BillReceiptable): the agency commission and the documentation
    charge are "Non Receiptable", every other line is "Receiptable".
    Under the consignee address, the job's supplier when it has one (context/plans/113).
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

    [$receiptable, $nonReceiptable] = $bill->items->partition(fn ($item) => $item->isReceiptable('beximco'));
    $blocks = ['Receiptable Charge.' => $receiptable, 'Non Receiptable Charge.' => $nonReceiptable];

    // The header box shows the bill's Customs Duty rows. A bill without one shows the duty of its job.
    $dutyItems = $bill->items->filter(fn ($item) => (bool) $item->expenseHead?->is_customs_duty);
    $customsDuty = (float) ($dutyItems->isNotEmpty() ? $dutyItems->sum('amount') : $bill->job?->duty_amount);

    // QUANTITY: the job's Pack Unit without its load note ("PLT-LCL." prints as PLT), else the bill's unit.
    $packUnit = trim(Str::before((string) $bill->job?->pack_unit, '-')) ?: $bill->quantity_unit;

    // No. of Cont.: the job's containers by size in feet (1X40', context/plans/106), else their count, else "LCL" for
    // LCL cargo, else blank.
    $isLcl = str_contains(strtoupper($bill->quantity_unit.' '.$bill->quantity_remark), 'LCL') || $bill->job?->loadCase() === 'LCL';
    $sizeText = collect($bill->job?->containersBySize())->map(fn (int $count, int $size) => $count.'X'.$size."'")->implode(' + ');
    $containers = $sizeText ?: ($bill->job?->containerCount() ?? $bill->job?->textContainerCount() ?? ($isLcl ? 'LCL' : null));

    // With a supplier the address box is two cells of four rows, so the supplier starts beside Invoice No.
    $supplier = $bill->job?->supplier?->name;

    $hasCommission = (float) $bill->commission_amount > 0;
    $extraTotals = ((float) $bill->less_customs_duty_tax > 0 ? 1 : 0) + ((float) $bill->income_tax_cnf_com > 0 ? 1 : 0);
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('sheetWidth', 595.2)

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

/* Totals and words */
.totals td.label { border-left: 1.5pt solid #000; border-top: 1.5pt solid #000; font-weight: bold; }
.totals td.words { border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; border-bottom: 1.5pt solid #000; vertical-align: top; white-space: normal; font-family: 'Times New Roman', Times, serif; font-size: 10pt; font-weight: bold; }
.totals td.tl { border-left: 1.5pt solid #000; border-right: .75pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; }
.totals td.tv { border-left: .75pt solid #000; border-right: 1.5pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; text-align: right; white-space: nowrap; }
.totals tr.first td.tl, .totals tr.first td.tv { border-top: 1.5pt solid #000; }
.totals tr.last td.tl, .totals tr.last td.tv { border-bottom: 1.5pt solid #000; }

.sign td { font-weight: bold; vertical-align: bottom; text-align: right; }
.sign td.center { text-align: center; }
.rule { display: inline-block; border-top: .75pt solid #000; height: 0; }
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
        <td rowspan="{{ $supplier ? 4 : 8 }}" class="addr text" style="border-top:0{{ $supplier ? '; border-bottom:0' : '' }}">{{ $bill->party_address }}</td>
        <td style="border:0"></td>
        <td colspan="2" class="l1">QUANTITY:</td>
        <td class="v1">{{ (float) $bill->quantity > 0 ? $money($bill->quantity).' '.$packUnit : '' }}</td>
        <td class="l2">Gross Weight.</td>
        <td class="v2">{{ (float) $bill->gross_weight > 0 ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">L.C. NO:</td>
        <td class="v1">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
        <td class="l2">Net Weight.</td>
        <td class="v2">{{ (float) $bill->job?->net_weight > 0 ? $money($bill->job->net_weight).' '.($bill->job->gross_weight_unit ?? 'KG') : '' }}</td>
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
        @if ($supplier)
        <td rowspan="4" class="addr text" style="border-top:0"><span class="u">Supplier/Export Name:</span><br><span class="b">{{ $supplier }}</span></td>
        @endif
        <td style="border:0"></td>
        <td colspan="2" class="l1">Invoice No:</td>
        <td class="v1">{{ $bill->invoice_no }}</td>
        <td class="l2">OPC/IV/BC/IC</td>
        <td class="v2">{{ $bill->opc_iv_bc_ic }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Invoice Value</td>
        <td class="v1 grey right">{{ (float) $bill->invoice_value > 0 ? ($bill->currency_type ?: 'USD').' '.$money($bill->invoice_value) : '' }}</td>
        <td class="l2">No. of Cont.</td>
        <td class="v2">{{ $containers }}</td>
    </tr>
    <tr class="f">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Assessable V. In BDT=</td>
        <td class="v1 grey right">{{ (float) $bill->assessable_value > 0 ? $money($bill->assessable_value) : '' }}</td>
        <td class="l2">HS CODE:</td>
        <td class="v2">{{ $bill->hs_code }}</td>
    </tr>
    <tr class="f last">
        <td style="border:0"></td>
        <td colspan="2" class="l1">Customs Duty BDT.</td>
        <td class="v1 right">{{ $customsDuty > 0 ? $money($customsDuty) : '' }}</td>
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
                    @if ((float) $item->rate != 0 && (float) $item->qty != 0)
                        <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                    @endif
                    {{ $item->printNote() }}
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
            <td class="tv">{{ $totalMoney($bill->total_payable) }}</td>
        </tr>
        <tr>
            <td colspan="4" rowspan="{{ 2 + $extraTotals }}" class="words" style="border-top:0">{{ $inWords }}</td>
            <td colspan="2" class="tl">LESS CASH INDENT TK.</td>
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
        <tr><td colspan="7" style="height:var(--sign-space)"></td></tr>
        <tr>
            <td class="center"><span class="rule" style="width:84pt"></span></td>
            <td colspan="3"></td>
            <td colspan="2"><span class="rule" style="width:165pt"></span></td>
            <td></td>
        </tr>
        <tr>
            <td class="center">CHECKED BY</td>
            <td colspan="3"></td>
            <td colspan="2">FOR CHEVRON LINES (C&amp;F) LTD.</td>
            <td></td>
        </tr>
    </tbody>
</table>
@endsection
