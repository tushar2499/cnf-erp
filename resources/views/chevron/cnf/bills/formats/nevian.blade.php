{{--
    Nevian Life bill, from the sheet "Dependend Vendor Bill" of "Nevian Life CTG.xlsm" (context/plans/035).
    Complete in itself: only the page setup in _base is shared with another format.
    Page: paper, margins and printed width are set in _base (plan 089).
    The BIN and the cheque line are written here (plan 035, D15). Supplier, hawb number, chargeable weight, the L/C date
    and the assessment and pay order dates are not on a bill, so their boxes print empty (plan 035, Q4).
    The lines are in three blocks, each with a sub total: A is the commission and the port and courier lines, B the other
    charges, C the transport lines. A line prints in the Chargeable Bill and Total Amount columns; a line whose head starts
    with "VAT ON" is the VAT bill line, it prints in the VAT column and its rate (the "15%" of its head name) in column D.
    A VAT row's amount is never worked out here (plan 035, Q3). The bill's own VAT percentage (plan 079) fills column A,
    D and E of each ticked line; without it columns A and D stay empty for every other line.
    "Bill Information (After Deductable)" ends at the bill's own balance: the less-advance row is added when there is an
    advance, and the VDS rows of the sheet are not printed because the bill has no VDS (plan 035, D6, D7).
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
    $moneyOrDash = fn ($value) => (float) $value != 0.0 ? number_format((float) $value, 2) : '-';
    $date = fn ($value) => $value?->format('d-M-Y');

    $portCategories = ['PORT CHARGE', 'PORT & JETTY', 'PORT', 'JETTY EXPENSES', 'JETTY EXPENSE'];
    $transportCategories = ['TRANSPORTATION'];

    $blockA = collect();
    $blockB = collect();
    $blockC = collect();
    foreach ($bill->items as $item) {
        $category = strtoupper(trim($item->expenseCategory?->name ?? ''));
        $headName = strtoupper(trim($item->expenseHead?->name ?? ''));
        if (str_starts_with($headName, 'VAT ON TRANSPORT') || in_array($category, $transportCategories, true)) {
            $blockC->push($item);
        } elseif (! str_starts_with($headName, 'VAT ON') && (in_array($category, $portCategories, true) || str_contains($headName, 'COURIER'))) {
            $blockA->push($item);
        } else {
            $blockB->push($item);
        }
    }

    $isVat = fn ($item) => str_starts_with(strtoupper(trim($item->expenseHead?->name ?? '')), 'VAT ON');
    $vatRate = function ($item) {
        return preg_match('/(\d+(?:\.\d+)?)\s*%/', $item->expenseHead?->name ?? '', $found) ? $found[1].'%' : '';
    };

    $hasCommission = (float) $bill->commission_amount > 0;
    $commissionRate = (float) $bill->commission_rate > 0 ? rtrim(rtrim(number_format((float) $bill->commission_rate, 4), '0'), '.').' %' : '';

    $chargeable = fn ($items) => $items->reject($isVat)->sum('amount');
    $vatAmount = fn ($items) => $items->filter($isVat)->sum('amount');

    $commission = $hasCommission ? (float) $bill->commission_amount : 0.0;
    $blocks = [
        ['Sub Total (A)', $blockA, $commission],
        ['Sub Total (B)  Others Charges', $blockB, 0.0],
        ['Sub Total (C)', $blockC, 0.0],
    ];

    $vatLines = $bill->items->filter($isVat);

    // The bill's VAT (plan 079) by line: each ticked line is its own base and gets its share of the VAT.
    $vatBases = $bill->items->mapWithKeys(fn ($item) => [$item->id => $item->apply_vat ? (float) $item->amount : 0.0])->all();
    $lineVat = $bill->vatShares($vatBases);
    $hasBillVat = (float) $bill->vat_amount > 0;
    $shareOf = fn ($items) => $items->sum(fn ($item) => $lineVat[$item->id]);
    $baseOf = fn ($items) => $items->where('apply_vat', true)->sum('amount');
    $nonChargeable = (float) $bill->less_customs_duty_tax + (float) $bill->income_tax_cnf_com;
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('sheetWidth', 866.4)

@section('styles')
<style>
body { font-family: Arial, Helvetica, sans-serif; font-size: 11pt; }

table.sheet { width: 100%; border-collapse: collapse; table-layout: fixed; margin: 0; }
.sheet td { padding: 0 2pt; height: 14.4pt; vertical-align: middle; line-height: 1.15; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }

.b { font-weight: bold; }
.right { text-align: right; }
.center { text-align: center; }
.cyan { background: #ccffff; }
.peach { background: #fce4d6; }
.grey { background: #e7e6e6; }
.gold { background: #ffe699; }
.wrap { white-space: normal; overflow-wrap: anywhere; }

/* Title and the right-hand block */
.title-box { font-family: 'Times New Roman', Times, serif; font-size: 16pt; font-weight: bold; text-align: center; border: 1.5pt solid #000; height: 22.8pt !important; overflow: visible !important; }
.green { background: #c6e0b4; }

/* Shipment particulars */
.bar { text-align: center; font-weight: bold; font-size: 12pt; background: #ccffff; height: 15.6pt !important; }
.ship td.l { border: .75pt solid #000; }
.ship td.v { border: .75pt solid #000; white-space: normal; overflow-wrap: anywhere; }
.ship tr.first td.l, .ship tr.first td.v { border-top: 1.5pt solid #000; }
.ship tr.last td.l, .ship tr.last td.v { border-bottom: 1.5pt solid #000; }
.ship td.start { border-left: 1.5pt solid #000; }
.ship td.end { border-right: 1.5pt solid #000; }

/* Billing information */
.bill td { border: .75pt solid #000; }
.bill tr.hd td { background: #ffe699; font-weight: bold; text-align: center; border-top: 1.5pt solid #000; white-space: normal; }
.bill tr.hd td.p { vertical-align: middle; }
.bill tr.hd2 td { background: #ffe699; font-weight: bold; text-align: center; }
.bill td.name { border-left: 1.5pt solid #000; padding-left: 3pt; }
.bill td.note { text-align: right; padding-right: 3pt; }
.bill td.num { text-align: right; padding-right: 6pt; white-space: nowrap; }
.bill td.rate { text-align: center; }
.bill td.last { border-right: 1.5pt solid #000; }
.bill tr.sum td { background: #ccffff; font-weight: bold; }
.bill tr.sum td.name { border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; }
.bill tr.sum td { border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; }
.bill tr.all td { background: #ccffff; font-weight: bold; border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; }
.bill tr.gap td { border: 0; height: 13.8pt; }
.bill tr.gap td.name { border-left: 0; }
.bill tr.closing td { border-top: 0; border-left: 0; border-right: 0; border-bottom: 0; height: 0; padding: 0; }

/* Boxes under the lines */
.boxes { width: 100%; border-collapse: collapse; table-layout: fixed; }
.boxes > tbody > tr > td { padding: 0; vertical-align: top; }
table.info { width: 100%; border-collapse: collapse; table-layout: fixed; }
.info td { padding: 0 2pt; height: 14.4pt; vertical-align: middle; border: .75pt solid #000; overflow-wrap: break-word; }
.info td.box-title { font-weight: bold; text-align: center; border: 0; border-top: 1.5pt solid #000; border-left: 1.5pt solid #000; border-right: 1.5pt solid #000; }
.info tr.cols td { font-weight: bold; text-align: center; }
.info td.first { border-left: 1.5pt solid #000; }
.info td.lastc { border-right: 1.5pt solid #000; }
.info td.amt { text-align: right; padding-right: 6pt; white-space: nowrap; }
.info tr.strong td { font-weight: bold; }
.info tr.pay td { background: #fce4d6; font-weight: bold; }
.info tr.net td { font-weight: bold; border-bottom: 1.5pt solid #000; }
.info tr.vtotal td { background: #ccffff; font-weight: bold; border-bottom: 1.5pt solid #000; }

/* In words, cheque line, signatures */
.foot td { padding: 0 2pt; height: 14.4pt; vertical-align: middle; overflow-wrap: break-word; }
.foot td.words { white-space: normal; vertical-align: top; height: 28.8pt; }
.foot td.sign { text-align: center; font-weight: bold; vertical-align: top; }
.foot td.line { border-bottom: .75pt solid #000; }
.foot .cheque { font-size: 12pt; font-weight: bold; }
</style>
@endsection

@section('content')
{{-- Title, party, bill number --}}
<table class="sheet">
    <colgroup>
        <col style="width:355.8pt"><col style="width:153.6pt"><col style="width:26.4pt"><col style="width:92.4pt"><col style="width:13.2pt"><col style="width:225pt">
    </colgroup>
    <tr>
        <td></td>
        <td class="title-box">{{ $title }}</td>
        <td colspan="4"></td>
    </tr>
    <tr>
        <td class="b" style="font-size:12pt">To.</td>
        <td colspan="2"></td>
        <td class="right">Shipment Date</td>
        <td class="b center">:</td>
        <td class="green"></td>
    </tr>
    <tr>
        <td class="b">{{ $bill->party_name }}</td>
        <td colspan="2"></td>
        <td class="right">Bill No</td>
        <td class="b center">:</td>
        <td>{{ $bill->bill_no }}</td>
    </tr>
    <tr>
        <td rowspan="3" style="vertical-align:top; white-space:pre-line; overflow:visible">{{ $bill->party_address }}
BIN:000002089-0102</td>
        <td colspan="2"></td>
        <td class="right">Job No</td>
        <td class="b center">:</td>
        <td>{{ $bill->job_no }}</td>
    </tr>
    <tr><td colspan="5"></td></tr>
    <tr><td colspan="5"></td></tr>
    <tr><td colspan="6" style="height:9.6pt"></td></tr>
</table>

{{-- Shipment particulars --}}
<table class="sheet ship">
    <colgroup>
        <col style="width:132pt"><col style="width:377.4pt"><col style="width:190.8pt"><col style="width:166.2pt">
    </colgroup>
    <tr><td colspan="4" class="bar">Shipment Particulars</td></tr>
    <tr><td colspan="4" style="height:9.6pt"></td></tr>
    <tr class="first">
        <td class="l start">Supplier</td><td class="v"></td>
        <td class="l">Quantity</td><td class="v end">{{ (float) $bill->quantity > 0 ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
    </tr>
    <tr>
        <td class="l start">Name of the Item</td><td class="v">{{ $bill->goods_description }}</td>
        <td class="l"></td><td class="v end"></td>
    </tr>
    <tr>
        <td class="l start">AWB/ BL Number</td><td class="v">{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td class="l">Hawb Number</td><td class="v end"></td>
    </tr>
    <tr>
        <td class="l start">Gross Weight</td><td class="v">{{ (float) $bill->gross_weight > 0 ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
        <td class="l">Chargable Weight</td><td class="v end"></td>
    </tr>
    <tr>
        <td class="l start">B/E Number</td><td class="v">{{ $bill->be_no }}</td>
        <td class="l">B/E Date</td><td class="v end">{{ $date($bill->be_date) }}</td>
    </tr>
    <tr>
        <td class="l start">Invoice Number</td><td class="v">{{ $bill->invoice_no }}</td>
        <td class="l">Invoice Date</td><td class="v end">{{ $date($bill->invoice_date) }}</td>
    </tr>
    <tr>
        <td class="l start">LC Number</td><td class="v">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
        <td class="l">Date</td><td class="v end"></td>
    </tr>
    <tr>
        <td class="l start">Invoice Value</td><td class="v"><span class="grey" style="display:inline-block; min-width:120pt; padding:0 2pt">{{ (float) $bill->invoice_value > 0 ? ($bill->currency_type ?: '').' '.$money($bill->invoice_value) : '' }}</span></td>
        <td class="l">Assessment Value (BDT)</td><td class="v end grey">{{ (float) $bill->assessable_value > 0 ? $money($bill->assessable_value) : '' }}</td>
    </tr>
    <tr>
        <td class="l start">Exchange Rate</td><td class="v">{{ (float) $bill->currency_rate > 0 ? number_format((float) $bill->currency_rate, 4) : '' }}</td>
        <td class="l">Assessment Date</td><td class="v end"></td>
    </tr>
    <tr>
        <td class="l start">Invoice value In BDT</td><td class="v"><span class="grey" style="display:inline-block; min-width:120pt; padding:0 2pt">{{ (float) $bill->invoice_value_bdt > 0 ? $money($bill->invoice_value_bdt) : '' }}</span></td>
        <td class="l">Pay Order Received Date</td><td class="v end"></td>
    </tr>
    <tr>
        <td class="l start">Shpt Arrival Start</td><td class="v">{{ $date($bill->job?->berthing_date ?? $bill->job?->etb_date) }}</td>
        <td class="l">Doc Receive Date</td><td class="v end">{{ $date($bill->job?->copy_doc_received_date) }}</td>
    </tr>
    <tr class="last">
        <td class="l start">Shpt Arrival Complete</td><td class="v">{{ $date($bill->job?->arrived_date) }}</td>
        <td class="l">Delivery Date</td><td class="v end">{{ $date($bill->delivery_date) }}</td>
    </tr>
</table>

{{-- Billing information --}}
<table class="sheet bill">
    <colgroup>
        <col style="width:318.6pt"><col style="width:190.8pt"><col style="width:79.2pt"><col style="width:79.2pt"><col style="width:32.4pt"><col style="width:87pt"><col style="width:79.2pt">
    </colgroup>
    <tr><td colspan="7" class="bar" style="border:0; height:16.2pt !important; padding-top:6pt">Billing Information</td></tr>
    <tr class="hd">
        <td colspan="2" rowspan="2" class="p" style="border-left:1.5pt solid #000; height:47.4pt">Particulars</td>
        <td style="height:33pt">VAT Base Amount</td>
        <td>Chargeable Bill</td>
        <td>VAT</td>
        <td>VAT</td>
        <td style="border-right:1.5pt solid #000">Total Amount</td>
    </tr>
    <tr class="hd2">
        <td>A</td><td>C</td><td>D</td><td>E</td><td style="border-right:1.5pt solid #000">F</td>
    </tr>

    @foreach ($blocks as $blockIndex => [$subTotalLabel, $items, $extra])
        @if ($items->isNotEmpty() || $extra > 0)
        <tr class="gap"><td colspan="7"></td></tr>
        @if ($blockIndex === 0 && $hasCommission)
        <tr>
            <td class="name">Agency Commission{{ $commissionLimit !== '' ? ' @'.ucfirst(strtolower($commissionLimit)) : ':'.($commissionRate !== '' ? ' '.$commissionRate : '') }}</td>
            <td class="note">(As per agreement)</td>
            <td></td>
            <td class="num">{{ $money($commission) }}</td>
            <td></td>
            <td></td>
            <td class="num last">{{ $money($commission) }}</td>
        </tr>
        @endif
        @foreach ($items as $item)
        <tr>
            <td class="name wrap">{{ $item->expenseHead?->name ?? '—' }}@if ((float) $item->rate != 0 && (float) $item->qty != 0) ({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})@endif {{ $item->printNote(true) }}</td>
            <td class="note">{{ $item->asPerText('nevian') }}</td>
            <td class="num">{{ $lineVat[$item->id] > 0 ? $money($item->amount) : '' }}</td>
            <td class="num">{{ $isVat($item) ? '' : $money($item->amount) }}</td>
            <td class="rate">{{ $isVat($item) ? $vatRate($item) : ($lineVat[$item->id] > 0 ? $bill->vatRateText.'%' : '') }}</td>
            <td class="num">{{ $isVat($item) || $lineVat[$item->id] > 0 ? $money(($isVat($item) ? $item->amount : 0) + $lineVat[$item->id]) : '' }}</td>
            <td class="num last">{{ $money($item->amount + $lineVat[$item->id]) }}</td>
        </tr>
        @endforeach
        <tr class="sum">
            <td colspan="2" class="name">{{ $subTotalLabel }}</td>
            <td class="num">{{ $hasBillVat ? $moneyOrDash($baseOf($items)) : '' }}</td>
            <td class="num">{{ $moneyOrDash($chargeable($items) + $extra) }}</td>
            <td></td>
            <td class="num">{{ $moneyOrDash($vatAmount($items) + $shareOf($items)) }}</td>
            <td class="num last">{{ $moneyOrDash($items->sum('amount') + $extra + $shareOf($items)) }}</td>
        </tr>
        @endif
    @endforeach
    <tr class="all">
        <td colspan="2" class="name">Total (A+B+C)</td>
        <td class="num">{{ $hasBillVat ? $moneyOrDash($baseOf($bill->items)) : '' }}</td>
        <td class="num">{{ $moneyOrDash(($bill->items->isEmpty() ? (float) $bill->sub_total : $bill->items->reject($isVat)->sum('amount')) + $commission) }}</td>
        <td></td>
        <td class="num">{{ $moneyOrDash($bill->items->filter($isVat)->sum('amount') + (float) $bill->vat_amount) }}</td>
        <td class="num last">{{ $moneyOrDash($bill->total_payable) }}</td>
    </tr>
</table>

<table class="sheet"><tr><td style="height:13.8pt; border:0"></td></tr></table>

{{-- Bill information and VAT information --}}
<table class="boxes">
    <colgroup>
        <col style="width:13.2pt"><col style="width:417pt"><col style="width:13.2pt"><col style="width:409.8pt"><col style="width:13.2pt">
    </colgroup>
    <tr>
        <td></td>
        <td>
            <table class="info">
                <colgroup><col style="width:235.8pt"><col style="width:90pt"><col style="width:91.2pt"></colgroup>
                <tr><td colspan="3" class="box-title">Bill Information (After Deductable)</td></tr>
                <tr class="cols">
                    <td class="first">Particulars</td><td>Amount</td><td class="lastc">Amount</td>
                </tr>
                <tr>
                    <td class="first">Total Amount (A+B+C)</td><td></td><td class="amt lastc">{{ $totalMoney($bill->total_payable) }}</td>
                </tr>
                @if ((float) $bill->less_customs_duty_tax > 0)
                <tr>
                    <td class="first">Less: Non Chargeable Bill &amp; VAT</td><td class="amt">{{ $money($bill->less_customs_duty_tax) }}</td><td class="lastc"></td>
                </tr>
                @endif
                @if ((float) $bill->income_tax_cnf_com > 0)
                <tr>
                    <td class="first">Less: Income Tax on C&amp;F Comm (as per B/E)</td><td class="amt">{{ $money($bill->income_tax_cnf_com) }}</td><td class="lastc"></td>
                </tr>
                @endif
                @if ($nonChargeable > 0)
                <tr>
                    <td class="first">Total Non Chargeable Amount</td><td></td><td class="amt lastc">{{ $money($nonChargeable) }}</td>
                </tr>
                @endif
                <tr class="pay">
                    <td class="first">Total Payable</td><td></td><td class="amt lastc">{{ $totalMoney($bill->net_payable) }}</td>
                </tr>
                @if ((float) $bill->advance_amount > 0)
                <tr>
                    <td class="first">Less: Advance</td><td></td><td class="amt lastc">{{ $money($bill->advance_amount) }}</td>
                </tr>
                @endif
                <tr class="net">
                    <td class="first">Net Payable</td><td></td><td class="amt lastc">{{ $totalMoney($bill->due_amount) }}</td>
                </tr>
            </table>
        </td>
        <td></td>
        <td>
            @if ($vatLines->isNotEmpty() || $hasBillVat)
            <table class="info">
                <colgroup><col style="width:240.6pt"><col style="width:169.2pt"></colgroup>
                <tr><td colspan="2" class="box-title">VAT Information</td></tr>
                <tr class="cols">
                    <td class="first">Particulars</td><td class="lastc">VAT</td>
                </tr>
                @foreach ($vatLines as $vatLine)
                <tr>
                    <td class="first">{{ $vatLine->expenseHead?->name }}</td><td class="amt lastc">{{ $money($vatLine->amount) }}</td>
                </tr>
                @endforeach
                @if ($hasBillVat)
                <tr>
                    <td class="first">VAT @ {{ $bill->vatRateText }}%</td><td class="amt lastc">{{ $money($bill->vat_amount) }}</td>
                </tr>
                @endif
                <tr class="vtotal">
                    <td class="first">Total</td><td class="amt lastc">{{ $totalMoney($vatLines->sum('amount') + (float) $bill->vat_amount) }}</td>
                </tr>
            </table>
            @endif
        </td>
        <td></td>
    </tr>
</table>

{{-- In words, cheque line, signatures --}}
<table class="sheet foot">
    <colgroup>
        <col style="width:26.4pt"><col style="width:39.6pt"><col style="width:160.2pt"><col style="width:349.2pt"><col style="width:177.6pt"><col style="width:113.4pt">
    </colgroup>
    <tr><td colspan="6" style="height:13.8pt"></td></tr>
    <tr>
        <td colspan="2" style="padding-left:13.2pt">In Word :</td>
        <td colspan="4" class="words">{{ $inWords }}</td>
    </tr>
    <tr><td colspan="6"></td></tr>
    <tr>
        <td colspan="6" style="padding-left:13.2pt">Please make all CHEQUE payable to <span class="cheque">CHEVRON LINES (C&amp;F) LTD.</span></td>
    </tr>
    <tbody class="sign-block">
    <tr>
        <td colspan="6" style="padding-left:13.2pt">For Chevron Lines (C&amp;F) Ltd.</td>
    </tr>
    <tr><td colspan="6" style="height:var(--sign-space)"></td></tr>
    <tr>
        <td colspan="2"></td>
        <td class="line"></td>
        <td></td>
        <td class="line"></td>
        <td></td>
    </tr>
    <tr>
        <td colspan="2"></td>
        <td class="sign">PREPARED BY</td>
        <td></td>
        <td class="sign">CHECKED BY</td>
        <td></td>
    </tr>
    </tbody>
</table>
@endsection
