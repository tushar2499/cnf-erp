{{--
    British American Tobacco bill, from the sheet "BILL" of "BRITISH AMERICAN TOBBACCO.xlsm" (context/plans/035).
    Complete in itself: nothing here is shared with another format.
    Page: A4, 33 mm on top for the company pad (the blank rows of the sheet), 10 mm below.
    The sheet holds two bills, C & F BILL and TRANSPORT BILL; in the ERP they are two bills, so this view prints the one
    it is given: a Transport bill prints the TRANSPORT BILL layout, every other type the C & F BILL layout.
    The bank, vendor code, VAT registration, "Attn", the document bank and the two signatories are written here (plan 035, D15).
    Part A of the C & F bill is the agreement charges, part B the charges "as per receipt": a line is in B when its category
    is a customs, port, jetty, shipping or depot category or its head is one of the receipt heads (welfare fund, survey,
    on chassis container, wharf rent, shipping, freight, NOC, empty container, DF VAT); every other line is in A (plan 035, D16).
    The 15% of the sheet is inside its rates, so no VAT is worked out here: a line whose head starts with "VAT ON" is a plain
    line (plan 035, Q3). The rate and quantity columns print only what the bill line holds.
--}}
@extends('chevron.cnf.bills.formats._base')

@php
    $isTransportBill = $bill->bill_type === 'Transport';
    $title = match ($bill->bill_type) {
        'Transport' => 'TRANSPORT BILL',
        'Advance'   => 'ADVANCE BILL',
        'Others'    => 'OTHERS BILL',
        default     => 'C & F BILL',
    };
    $money = fn ($value) => number_format((float) $value, 2);
    $date = fn ($value) => $value?->format('d-M-Y');
    $quantity = fn ($value) => rtrim(rtrim(number_format((float) $value, 3), '0'), '.');

    $isVat = fn ($item) => str_starts_with(strtoupper(trim($item->expenseHead?->name ?? '')), 'VAT ON');
    $receiptCategories = ['CUSTOMS', 'PORT CHARGE', 'PORT & JETTY', 'PORT', 'JETTY EXPENSES', 'JETTY EXPENSE', 'SHIPPING EXPENSES', 'DEPOT CHARGE'];
    $receiptHeads = ['WELFARE', 'SURVEY', 'CHASIS CONTAINER', 'CHASSIS CONTAINER', 'WHARF', 'SHIPPING', 'FREIGHT', 'NOC', 'EMPTY CONTAINER', 'DF VAT'];
    $isReceipt = function ($item) use ($isVat, $receiptCategories, $receiptHeads) {
        if ($isVat($item)) {
            return false;
        }
        $category = strtoupper(trim($item->expenseCategory?->name ?? ''));
        $headName = strtoupper(trim($item->expenseHead?->name ?? ''));

        return in_array($category, $receiptCategories, true)
            || collect($receiptHeads)->contains(fn (string $word) => str_contains($headName, $word));
    };

    $hasCommission = (float) $bill->commission_amount > 0;
    $partA = $bill->items->reject($isReceipt)->values();
    $partB = $bill->items->filter($isReceipt)->values();
    $vatLines = $bill->items->filter($isVat)->values();
    $transportLines = $bill->items->reject($isVat)->values();

    // The bill's VAT (plan 079) prints in the part of the lines it was ticked on, its percentage under "Quan/Vat".
    $vatShare = $bill->vatShares([
        'a' => $partA->where('apply_vat', true)->sum('amount'),
        'b' => $partB->where('apply_vat', true)->sum('amount'),
    ]);
    $partATotal = $partA->sum('amount') + ($hasCommission ? (float) $bill->commission_amount : 0) + $vatShare['a'];
    $partBTotal = $partB->sum('amount') + $vatShare['b'];
    $transportTotal = $bill->items->isEmpty() ? $bill->sub_total : $transportLines->sum('amount');

    $deductions = array_values(array_filter([
        ['LESS ADVANCE TK.', $bill->advance_amount],
        ['LESS CUSTOMS DUTY & TAX TK.', $bill->less_customs_duty_tax],
        ['LESS INCOME TAX TK.', $bill->income_tax_cnf_com],
    ], fn (array $row) => (float) $row[1] > 0));
    $wordsRows = 2 + max(count($deductions), 1);

    $commissionRate = (float) $bill->commission_rate > 0 ? rtrim(rtrim(number_format((float) $bill->commission_rate, 4), '0'), '.').'%' : '';
    $containers = (int) ($bill->job?->no_of_container ?? 0);
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('styles')
<style>
@page { margin: 33mm 17mm 10mm 9.1mm; }

body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 11pt; }

.sheet { width: 598.8pt; zoom: .87; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 14.4pt; vertical-align: bottom; line-height: 1.15; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }

.b { font-weight: bold; }
.u { text-decoration: underline; }
.right { text-align: right; }
.center { text-align: center; }
.sheet td.wrap { white-space: normal; overflow-wrap: anywhere; }

.title-box { text-align: center; font-weight: bold; border: 1.5pt solid #000; overflow: visible !important; }

/* The two boxes: address on the left, goods on the right */
.addr { border: 1.5pt solid #000; vertical-align: top !important; white-space: pre-line !important; padding-left: 2pt; }
.g { border: .75pt solid #000; }
.g.top { border-top: 1.5pt solid #000; }
.g.bottom { border-bottom: 1.5pt solid #000; }
.g.left { border-left: 1.5pt solid #000; }
.g.right-edge { border-right: 1.5pt solid #000; }
.g.val { white-space: normal; overflow-wrap: anywhere; }
.g.amount { text-align: right; padding-right: 3pt; }

/* Particulars */
.sub { border-bottom: 1.5pt solid #000; }
.l td.cell { border: .75pt solid #000; }
.l td.first { border-left: 1.5pt solid #000; }
.l td.last { border-right: 1.5pt solid #000; text-align: right; padding-right: 3pt; }
.l td.rate { text-align: right; padding-right: 3pt; }
.l td.qty { text-align: center; }
.l td.name { white-space: normal; overflow-wrap: anywhere; }
.l tr.head td { font-weight: bold; text-align: center; border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; border-right: .75pt solid #000; }
.l tr.head td.first { border-left: 1.5pt solid #000; }
.l tr.head td.last { border-right: 1.5pt solid #000; text-align: center; padding-right: 2pt; }
.l tr.part td { font-weight: bold; text-decoration: underline; border-top: 1.5pt solid #000; border-bottom: .75pt solid #000; }
.l tr.total td { font-weight: bold; border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; }
.l tr.total td.last { border-right: 1.5pt solid #000; text-align: right; padding-right: 3pt; }
.l tr.vat td { border-bottom: 0; }
.l tr.gap td { border: 0; height: 7.8pt; }

/* Totals */
.t td.words { border: 1.5pt solid #000; vertical-align: top; font-weight: bold; white-space: normal; }
.t td.words .text { font-family: 'Times New Roman', Times, serif; font-size: 10pt; display: block; margin-top: 4pt; padding-left: 4pt; }
.t td.label { font-weight: bold; text-align: right; border-left: 1.5pt solid #000; border-right: .75pt solid #000; white-space: normal; }
.t td.value { font-weight: bold; text-align: right; border-left: .75pt solid #000; border-right: 1.5pt solid #000; padding-right: 3pt; }
.t tr.first td.label, .t tr.first td.value { border-top: 1.5pt solid #000; }
.t tr.last td.label, .t tr.last td.value { border-bottom: 1.5pt solid #000; }
.t tr.first td.value, .t tr.last td.value { border-top-width: .75pt; }

/* Document dates and signatures */
.dates td.label { text-align: right; }
.sign td { vertical-align: bottom; }
</style>
@endsection

@section('content')
<table class="sheet">
    <colgroup>
        <col style="width:131.4pt"><col style="width:57pt"><col style="width:18pt"><col style="width:16.2pt"><col style="width:16.8pt">
        <col style="width:75.6pt"><col style="width:86.4pt"><col style="width:62.4pt"><col style="width:57pt"><col style="width:78pt">
    </colgroup>

    {{-- Title --}}
    <tr><td colspan="4" style="height:15pt"></td><td colspan="2" class="title-box">{{ $title }}</td><td colspan="4"></td></tr>
    <tr><td colspan="10" style="height:14.4pt"></td></tr>

    {{-- Bank --}}
    <tr><td colspan="5">Bank Name: Mercantile Bank PLC</td><td colspan="5">Branch Name: Tejgaon Gulshan Link Road.</td></tr>
    <tr><td colspan="5">A/C Name: CHEVRON LINES (C&amp;F) LTD.</td><td colspan="5">Routing No: &nbsp; 140260939</td></tr>
    <tr><td colspan="5">A/C No: &nbsp; &nbsp; 1111 00133 6301</td><td colspan="5">PO No: {{ $bill->po_no }}</td></tr>
    <tr><td colspan="10">Vendor Code: 11883081</td></tr>
    <tr>
        <td colspan="3" class="b" style="padding-left:12pt">BILL NO: {{ $bill->bill_no }}</td>
        <td colspan="2" class="b right">DATE:</td>
        <td class="b" style="padding-left:4pt">{{ $bill->bill_date?->format('M d Y') }}</td>
        <td class="b right">JOB NO:</td>
        <td colspan="3" class="b" style="padding-left:4pt">{{ $bill->job_no }}</td>
    </tr>
    <tr><td colspan="10" style="height:22.8pt"></td></tr>

    {{-- Address and goods --}}
    <tr>
        <td colspan="3" rowspan="8" class="addr">ADDRESS:
{{ $bill->party_name }}
{{ $bill->party_address }}

Attn: Mr. Ahmed Issa Jahangir Naveed</td>
        <td rowspan="8"></td>
        <td colspan="2" rowspan="2" class="g top left center wrap" style="vertical-align:top; color:#333">DESCRIPTION OF GOODS:</td>
        <td colspan="4" rowspan="2" class="g top right-edge val" style="vertical-align:top">{{ $bill->goods_description }}</td>
    </tr>
    <tr style="height:14.4pt"></tr>
    <tr>
        <td colspan="2" class="g left">QUANTITY:</td>
        <td class="g val">{{ $bill->quantity ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
        <td class="g">WEIGHT:</td>
        <td colspan="2" class="g right-edge val">{{ $bill->gross_weight ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
    </tr>
    <tr>
        <td colspan="2" class="g left">B/E NO:</td>
        <td class="g val">{{ $bill->be_no }}</td>
        <td class="g">DT:</td>
        <td colspan="2" class="g right-edge">{{ $date($bill->be_date) }}</td>
    </tr>
    <tr>
        <td colspan="2" class="g left">L.C. NO.</td>
        <td colspan="4" class="g right-edge val">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
    </tr>
    <tr>
        <td colspan="2" class="g left">{{ $bill->currency_type ?: 'USD' }}</td>
        <td class="g amount">{{ $bill->invoice_value ? $money($bill->invoice_value) : '' }}</td>
        <td class="g">Vat Reg. No:</td>
        <td colspan="2" class="g right-edge">000323122-0503</td>
    </tr>
    <tr>
        <td colspan="2" class="g left">Bill of Lading No:</td>
        <td class="g val">{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td class="g">DT:</td>
        <td colspan="2" class="g right-edge"></td>
    </tr>
    <tr>
        <td colspan="2" class="g left bottom">Invoice NO:</td>
        <td class="g bottom val">{{ $bill->invoice_no }}</td>
        <td class="g bottom">DT:</td>
        <td colspan="2" class="g bottom right-edge">{{ $date($bill->invoice_date) }}</td>
    </tr>
    <tr><td colspan="10" style="height:14.4pt"></td></tr>
    <tr><td colspan="10" class="sub">Sub: Bill for Import Clearance of{{ $containers > 0 ? ' ('.$containers.' Container)' : '' }}</td></tr>
</table>

@if (! $isTransportBill)
{{-- C & F bill: agreement charges (A) and charges as per receipt (B) --}}
<table class="sheet l">
    <colgroup>
        <col style="width:131.4pt"><col style="width:57pt"><col style="width:18pt"><col style="width:16.2pt"><col style="width:16.8pt">
        <col style="width:75.6pt"><col style="width:86.4pt"><col style="width:62.4pt"><col style="width:57pt"><col style="width:78pt">
    </colgroup>
    <tr class="head">
        <td colspan="7" class="first">PARTICULAR</td><td>RATE</td><td>Quan/Vat</td><td class="last">TAKA</td>
    </tr>

    @if ($partA->isNotEmpty() || $hasCommission)
    <tr class="part"><td colspan="7" class="first">Non Receiptable Charge (AS per Agreement/Approved quotation) A.</td><td class="cell"></td><td class="cell"></td><td class="last cell" style="text-decoration:none"></td></tr>
    @if ($hasCommission)
    <tr>
        <td colspan="7" class="cell first name">Agency Commission{{ $commissionLimit !== '' ? ' @'.ucfirst(strtolower($commissionLimit)) : ($commissionRate !== '' ? ' @'.$commissionRate : '') }}</td>
        <td class="cell rate"></td><td class="cell qty"></td>
        <td class="cell last">{{ $money($bill->commission_amount) }}</td>
    </tr>
    @endif
    @foreach ($partA as $item)
    <tr>
        <td colspan="7" class="cell first name">{{ $item->expenseHead?->name ?? '—' }}{{ filled($item->note) ? ' ('.trim($item->note, '() ').')' : '' }}</td>
        <td class="cell rate">{{ $item->rate && $item->qty ? $money($item->rate) : '' }}</td>
        <td class="cell qty">{{ $item->rate && $item->qty ? $quantity($item->qty) : '' }}</td>
        <td class="cell last">{{ $money($item->amount) }}</td>
    </tr>
    @endforeach
    @if ($vatShare['a'] > 0)
    <tr>
        <td colspan="7" class="cell first name">VAT</td>
        <td class="cell rate"></td>
        <td class="cell qty">{{ $bill->vatRateText }}%</td>
        <td class="cell last">{{ $money($vatShare['a']) }}</td>
    </tr>
    @endif
    <tr class="total"><td colspan="9" class="first">TOTAL TK=</td><td class="last">{{ $money($partATotal) }}</td></tr>
    <tr class="gap"><td colspan="10"></td></tr>
    @endif

    @if ($partB->isNotEmpty())
    <tr class="part"><td colspan="7" class="first">Receiptable Charge B.</td><td class="cell"></td><td class="cell"></td><td class="last cell" style="text-decoration:none"></td></tr>
    @foreach ($partB as $item)
    <tr>
        <td colspan="7" class="cell first name">{{ $item->expenseHead?->name ?? '—' }}{{ filled($item->note) ? ' ('.trim($item->note, '() ').')' : '' }}</td>
        <td class="cell rate">{{ $item->rate && $item->qty ? $money($item->rate) : '' }}</td>
        <td class="cell qty">{{ $item->rate && $item->qty ? $quantity($item->qty) : '' }}</td>
        <td class="cell last">{{ $money($item->amount) }}</td>
    </tr>
    @endforeach
    @if ($vatShare['b'] > 0)
    <tr>
        <td colspan="7" class="cell first name">VAT</td>
        <td class="cell rate"></td>
        <td class="cell qty">{{ $bill->vatRateText }}%</td>
        <td class="cell last">{{ $money($vatShare['b']) }}</td>
    </tr>
    @endif
    <tr class="total"><td colspan="9" class="first">TOTAL TK=</td><td class="last">{{ $money($partBTotal) }}</td></tr>
    <tr class="gap"><td colspan="10"></td></tr>
    @endif
</table>
@else
{{-- Transport bill --}}
<table class="sheet l">
    <colgroup>
        <col style="width:131.4pt"><col style="width:57pt"><col style="width:18pt"><col style="width:16.2pt"><col style="width:16.8pt">
        <col style="width:75.6pt"><col style="width:86.4pt"><col style="width:62.4pt"><col style="width:57pt"><col style="width:78pt">
    </colgroup>
    <tr class="head">
        <td colspan="9" class="first">PARTICULAR</td><td class="last">TAKA</td>
    </tr>
    <tr class="part"><td colspan="9" class="first" style="border-right:.75pt solid #000">TRANSPORT: AS Per Agreement</td><td class="cell last" style="text-decoration:none"></td></tr>
    @foreach ($transportLines as $item)
    <tr>
        <td colspan="6" class="cell first name">{{ $item->expenseHead?->name ?? '—' }}{{ filled($item->note) ? ' ('.trim($item->note, '() ').')' : '' }}</td>
        <td class="cell rate">{{ $item->rate && $item->qty ? $money($item->rate) : '' }}</td>
        <td colspan="2" class="cell qty">{{ $item->rate && $item->qty ? $quantity($item->qty) : '' }}</td>
        <td class="cell last">{{ $money($item->amount) }}</td>
    </tr>
    @endforeach
    <tr class="total"><td colspan="9" class="first">TOTAL TK=</td><td class="last">{{ $money($transportTotal) }}</td></tr>
    @foreach ($vatLines as $vatLine)
    <tr class="vat">
        <td colspan="9" class="first" style="border-right:.75pt solid #000; border-left:1.5pt solid #000">{{ $vatLine->expenseHead?->name }}</td>
        <td class="cell last">{{ $money($vatLine->amount) }}</td>
    </tr>
    @endforeach
    @if ((float) $bill->vat_amount > 0)
    <tr class="vat">
        <td colspan="9" class="first" style="border-right:.75pt solid #000; border-left:1.5pt solid #000">VAT {{ $bill->vatRateText }}%</td>
        <td class="cell last">{{ $money($bill->vat_amount) }}</td>
    </tr>
    @endif
</table>
@endif

{{-- In words and totals --}}
<table class="sheet t">
    <colgroup>
        <col style="width:131.4pt"><col style="width:57pt"><col style="width:18pt"><col style="width:16.2pt"><col style="width:16.8pt">
        <col style="width:75.6pt"><col style="width:86.4pt"><col style="width:62.4pt"><col style="width:57pt"><col style="width:78pt">
    </colgroup>
    <tr class="first">
        <td colspan="7" rowspan="{{ $wordsRows }}" class="words">TAKA IN WORD:<span class="text">{{ $inWords }}</span></td>
        <td colspan="2" class="label">GRAND TOTAL TK.</td>
        <td class="value">{{ $money($bill->total_payable) }}</td>
    </tr>
    @foreach ($deductions as [$deductionLabel, $deductionAmount])
    <tr>
        <td colspan="2" class="label">{{ $deductionLabel }}</td>
        <td class="value">{{ $money($deductionAmount) }}</td>
    </tr>
    @endforeach
    @if (count($deductions) === 0)
    <tr>
        <td colspan="2" class="label">LESS ADVANCE TK.</td>
        <td class="value"></td>
    </tr>
    @endif
    <tr class="last">
        <td colspan="2" class="label">BALANCE TK.</td>
        <td class="value">{{ $money($bill->due_amount) }}</td>
    </tr>
</table>

{{-- Document dates --}}
<table class="sheet dates">
    <colgroup>
        <col style="width:131.4pt"><col style="width:57pt"><col style="width:18pt"><col style="width:16.2pt"><col style="width:16.8pt">
        <col style="width:75.6pt"><col style="width:86.4pt"><col style="width:62.4pt"><col style="width:57pt"><col style="width:78pt">
    </colgroup>
    <tr><td colspan="10" style="height:21.6pt"></td></tr>
    <tr><td colspan="2" class="label">Bank Name</td><td></td><td colspan="4" style="padding-left:12pt">Standard Chartered Bank</td><td colspan="3"></td></tr>
    <tr><td colspan="2" class="label">Original Document Received On</td><td></td><td colspan="4" style="padding-left:12pt">{{ $date($bill->job?->copy_doc_received_date) }}</td><td colspan="3"></td></tr>
    <tr><td colspan="2" class="label">Arrived On</td><td></td><td colspan="4" style="padding-left:12pt">{{ $date($bill->job?->arrived_date) }}</td><td colspan="3"></td></tr>
    <tr><td colspan="2" class="label">Shipment Cleared On</td><td></td><td colspan="4" style="padding-left:12pt"></td><td colspan="3"></td></tr>
    <tr><td colspan="2" class="label">Delivery On</td><td></td><td colspan="4" style="padding-left:12pt">{{ $date($bill->delivery_date) }}</td><td colspan="3"></td></tr>
    <tr><td colspan="10" style="height:14.4pt"></td></tr>
</table>

{{-- Signatures --}}
<table class="sheet sign">
    <colgroup>
        <col style="width:131.4pt"><col style="width:57pt"><col style="width:18pt"><col style="width:16.2pt"><col style="width:16.8pt">
        <col style="width:75.6pt"><col style="width:86.4pt"><col style="width:62.4pt"><col style="width:57pt"><col style="width:78pt">
    </colgroup>
    <tr>
        <td class="b right">CHECKED BY</td><td colspan="4"></td>
        <td colspan="3" class="b right">FOR CHEVRON LINES (C&amp;F) LTD.</td><td colspan="2"></td>
    </tr>
    <tr>
        <td class="b right" style="font-size:10pt">Md. Mamun</td><td colspan="5"></td>
        <td colspan="2" class="b center" style="font-size:12pt">Farhad Munshi</td><td colspan="2"></td>
    </tr>
    <tr>
        <td class="right" style="font-size:8pt">Assistant Manager</td><td colspan="5"></td>
        <td colspan="2" class="center" style="font-size:8pt">Senior Accountant.</td><td colspan="2"></td>
    </tr>
</table>
@endsection
