{{--
    Syngenta bill, from the sheet "Bill Template_Chevron Lines" of "Syngenta CTG.xlsx" (context/plans/035).
    Complete in itself: only the page setup in _base is shared with another format.
    Page: paper, margins and printed width are set in _base (plan 089).
    The bank details, the vendor code and the finance PO are written here (plan 035, D15). Product type, shipment mode,
    container type and number of trucks are not on a bill, so their boxes print empty (plan 035, Q4).
    The lines are in blocks by expense category, numbered in the order they print; a line whose head says Irregular,
    Demurrage or Detention is shaded blue as in the sheet. A block with no line is not printed.
    The box "For FINANCE USE" splits the total as the sheet does: freight is the transport lines, demurrage the
    irregular lines, duty the customs duty lines, the rest is "C&F Commission and Others".
--}}
@extends('chevron.cnf.bills.formats._base')

@php
    $title = match ($bill->bill_type) {
        'Transport' => 'Transport Bill',
        'Advance'   => 'Advance Bill',
        'Others'    => 'Others Bill',
        default     => 'C & F Bill',
    };
    // A zero amount stays blank (context/plans/096).
    $money = fn ($value) => round((float) $value, 2) != 0 ? number_format((float) $value, 2) : '';
    $moneyOrDash = fn ($value) => (float) $value != 0.0 ? number_format((float) $value, 2) : '-';
    $date = fn ($value) => $value?->format('d-M-y');

    $irregularWords = ['IRREGULAR', 'DEMURRAGE', 'DETENTION'];
    $isIrregular = fn ($item) => collect($irregularWords)->contains(fn (string $word) => str_contains(strtoupper($item->expenseHead?->name ?? ''), $word));

    $blockNames = ['CUSTOMS', 'CUSTOMS EXPENSES', 'SHIPPING EXPENSES', 'PORT CHARGE', 'DEPOT CHARGE', 'TRANSPORT', 'MISCELLANEOUS'];
    $blocks = collect($blockNames)->mapWithKeys(fn (string $name) => [$name => collect()])->all();

    foreach ($bill->items as $item) {
        $category = strtoupper(trim($item->expenseCategory?->name ?? ''));
        $headName = strtoupper(trim($item->expenseHead?->name ?? ''));
        $name = match (true) {
            $category === 'CUSTOMS'                                            => 'CUSTOMS',
            in_array($category, ['CUSTOMS EXPENSE', 'CUSTOMS EXPENSES'], true) => 'CUSTOMS EXPENSES',
            $category === 'SHIPPING EXPENSES' || str_contains($headName, 'SHIPPING') => 'SHIPPING EXPENSES',
            in_array($category, ['PORT CHARGE', 'PORT & JETTY', 'PORT', 'JETTY EXPENSES', 'JETTY EXPENSE'], true) => 'PORT CHARGE',
            $category === 'DEPOT CHARGE'                                       => 'DEPOT CHARGE',
            $category === 'TRANSPORTATION'                                     => 'TRANSPORT',
            default                                                            => 'MISCELLANEOUS',
        };
        $blocks[$name]->push($item);
    }

    $hasCommission = (float) $bill->commission_amount > 0;
    $commissionBase = match ($bill->commission_on) {
        'ASSESSABLE'    => 'Assessable Value',
        'INVOICE VALUE' => 'Invoice Value',
        default         => null,
    };

    $deductions = array_values(array_filter([
        ['Less: Advance Duty Paid by SYNGENTA', $bill->less_customs_duty_tax],
        ['Less: Advance Paid', $bill->advance_amount],
        ['Less: Income Tax On C&F Com.', $bill->income_tax_cnf_com],
    ], fn (array $row) => (float) $row[1] > 0));

    $freight = $blocks['TRANSPORT']->sum('amount');
    $demurrage = $bill->items->filter($isIrregular)->sum('amount');
    $duty = $blocks['CUSTOMS']->filter(fn ($item) => str_contains(strtoupper($item->expenseHead?->name ?? ''), 'DUTY') || str_contains(strtoupper($item->expenseHead?->name ?? ''), 'DF VAT'))->sum('amount');
    $others = (float) $bill->total_payable - $freight - $demurrage - $duty;

    $number = 0;
@endphp

@section('title', $title.' — '.$bill->bill_no)

@section('sheetWidth', 745.5)

@section('styles')
<style>
body { font-family: Tahoma, Verdana, Geneva, sans-serif; font-size: 11pt; }

.sheet { width: 100%; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 13.8pt; vertical-align: middle; line-height: 1.15; overflow-wrap: break-word; }
.sheet tr { page-break-inside: avoid; }
.sheet td.fl { border-left: 1.5pt solid #000; }
.sheet td.fr { border-right: 1.5pt solid #000; }

.b { font-weight: bold; }
.i { font-style: italic; }
.u { text-decoration: underline; }
.right { text-align: right; }
.center { text-align: center; }
.small { font-size: 10pt; }
.wrap { white-space: normal; overflow-wrap: anywhere; }

.navy { background: #002060; }
.bar { background: #002060; color: #fff; font-weight: bold; text-align: center; border: 1.5pt solid #000; }
.grey { background: #f2f2f2; }
.yellow { background: #ffffcc; }
.blue { background: #b8cce4; }

/* Vendor bank details box */
.bank td.bt { border-top: 1.5pt solid #000; }
.bank td.bb { border-bottom: .75pt solid #000; }
.bank td.bl { border-left: 1.5pt solid #000; }
.bank td.br { border-right: 1.5pt solid #000; }

/* Shipment boxes */
.sheet td.lab { border: .75pt solid #000; font-size: 10pt; }
.sheet td.val { border: .75pt solid #000; font-size: 10pt; padding-left: 4pt; white-space: normal; overflow-wrap: anywhere; }
.sheet td.val.last { border-right: 1.5pt solid #000; }
.sheet td.address { border: .75pt solid #000; vertical-align: top; white-space: pre-line; background: #f2f2f2; }

/* Particulars */
.lines td { border: .75pt solid #000; }
.lines tr.head td { font-weight: bold; text-align: center; background: #f2f2f2; border-top: 1.5pt solid #000; }
.lines td.name { white-space: normal; overflow-wrap: anywhere; }
.lines td.num { text-align: center; }
.lines td.amt { text-align: right; white-space: nowrap; }
.lines tr.block td.name { font-weight: bold; text-decoration: underline; }
.lines tr.line.regular td.fill { background: #ffffcc; }
.lines tr.line.irregular td.fill { background: #b8cce4; }
.lines td.edge { border-right: 1.5pt solid #000; }
.gapline td { border-top: .75pt solid #000; border-bottom: .75pt solid #000; height: 4.8pt !important; }

.totals td { border-top: .75pt solid #000; border-bottom: .75pt solid #000; font-weight: bold; }
.totals td.label { text-align: right; border-left: 1.5pt solid #000; border-right: .75pt solid #000; }
.totals td.value { text-align: right; border-left: .75pt solid #000; border-right: 1.5pt solid #000; white-space: nowrap; }
.totals tr.total td { border-top: 1.5pt solid #000; }
.totals tr.balance td { border-bottom: 1.5pt solid #000; background: #f2f2f2; }
.totals tr.balance td.value { font-size: 12pt; }
.totals tr.plain td { font-weight: bold; }
.totals tr.total td.value, .totals tr.balance td.value { background: transparent; }
.totals tr.balance td.label, .totals tr.total td.label { background: #f2f2f2; }

.words td { border: 1.5pt solid #000; font-weight: bold; font-style: italic; font-size: 10pt; }
.words td.text { vertical-align: top; white-space: normal; }
.words td.fl, .words td.fr { border-top: 0; border-bottom: 0; }
.words td.fl { border-right: 0; }
.words td.fr { border-left: 0; }

.signature td { vertical-align: bottom; }
.signature td.cap { font-weight: bold; text-decoration: underline; text-align: center; border-top: 1.5pt solid #000; }

/* For FINANCE USE */
.finance td { font-size: 10pt; }
.finance td.title { background: #b7dee8; font-weight: bold; text-align: center; border: .75pt solid #000; font-size: 11pt; }
.finance td.gl { border: .75pt solid #000; }
.finance td.amount { border: .75pt solid #000; background: #f2f2f2; font-weight: bold; text-align: right; }
</style>
@endsection

@section('content')
<table class="sheet">
    <colgroup>
        <col style="width:7.8pt"><col style="width:52.2pt"><col style="width:49.2pt"><col style="width:49.2pt"><col style="width:49.2pt">
        <col style="width:99pt"><col style="width:114pt"><col style="width:97.8pt"><col style="width:118.2pt"><col style="width:100.8pt"><col style="width:7.8pt">
    </colgroup>

    {{-- Frame, title --}}
    <tr>
        <td class="navy" style="height:7.2pt; border-top:1.5pt solid #000; border-left:1.5pt solid #000"></td>
        <td colspan="9" style="height:7.2pt; border-top:1.5pt solid #000"></td>
        <td class="navy" style="height:7.2pt; border-top:1.5pt solid #000; border-right:1.5pt solid #000"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td colspan="9" class="bar">{{ $title }}</td>
        <td class="fr"></td>
    </tr>
    <tr><td class="fl" style="height:6.6pt"></td><td colspan="9" style="height:6.6pt"></td><td class="fr" style="height:6.6pt"></td></tr>

    {{-- Vendor bank details --}}
    <tbody class="bank">
        <tr>
            <td class="fl"></td>
            <td colspan="5" class="b small grey bt bl bb">VENDOR BANK DETAILS</td>
            <td colspan="4" class="small bt br"></td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="5" class="small bl">1. ACCOUNT NAME: CHEVRON LINES (C&amp;F) LTD.</td>
            <td colspan="4" class="small br">5. ACCOUNT TYPE: CD</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="5" class="small bl">2. SWIFT CODE: MBLBBDDH</td>
            <td colspan="4" class="small br">6. BANK NAME: Mercantile Bank PLC.</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="5" class="small bl">3. ROUTING NO: 140260939</td>
            <td colspan="4" class="small br">7. BRANCH NAME: Tejgaon Gulshan Link Road.</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="5" class="small bl bb">4. BANK ACCOUNT: 1111001336301</td>
            <td colspan="4" class="small br bb">8. BRANCH ADDRESS: Impetus Center, H.No. 242/B, T/I Area, Dhaka 1208</td>
            <td class="fr"></td>
        </tr>
    </tbody>
    <tr><td class="fl"></td><td colspan="9"></td><td class="fr"></td></tr>

    {{-- Job, bill, shipment --}}
    <tr>
        <td class="fl"></td>
        <td>Job No:</td>
        <td colspan="4" class="yellow">{{ $bill->job_no }}</td>
        <td class="small">Product Type</td>
        <td class="yellow b"></td>
        <td class="small">Shipment Mode:</td>
        <td class="b"></td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td>Bill No:</td>
        <td colspan="4" class="yellow">{{ $bill->bill_no }}</td>
        <td class="small">Vendor Code</td>
        <td class="i">26270744</td>
        <td class="small">Billing Date:</td>
        <td class="yellow">{{ $date($bill->bill_date) }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td colspan="5" rowspan="11" class="address"><span class="b i u">BILLING ADDRESS:</span>

{{ $bill->party_name }}
{{ $bill->party_address }}</td>
        <td class="lab">P.O No.</td>
        <td class="val yellow">{{ $bill->po_no }}</td>
        <td class="lab">Material No.</td>
        <td class="val yellow last">{{ $bill->mate_code }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">Goods/Material Name</td>
        <td colspan="3" class="val yellow last">{{ $bill->goods_description }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">Invoice No.</td>
        <td class="val yellow">{{ $bill->invoice_no }}</td>
        <td class="lab">Invoice Date</td>
        <td class="val yellow last">{{ $date($bill->invoice_date) }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">Invoice Qty.</td>
        <td class="val yellow">{{ (float) $bill->quantity > 0 ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
        <td class="lab">G. Weight (KG/L)</td>
        <td class="val yellow last">{{ (float) $bill->gross_weight > 0 ? $money($bill->gross_weight) : '' }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">Invoice value in FC</td>
        <td class="val yellow b">{{ (float) $bill->invoice_value > 0 ? ($bill->currency_type ?: '').' '.$money($bill->invoice_value) : '' }}</td>
        <td class="lab">Assessed ROE</td>
        <td class="val yellow last">{{ (float) $bill->currency_rate > 0 ? \App\Helpers\NumberHelper::rate($bill->currency_rate) : '' }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">Invoice value in BDT</td>
        <td class="val yellow b">{{ (float) $bill->invoice_value_bdt > 0 ? $money($bill->invoice_value_bdt) : '' }}</td>
        <td class="lab">Assessable value in BDT</td>
        <td class="val yellow last">{{ (float) $bill->assessable_value > 0 ? $money($bill->assessable_value) : '' }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">Bank L/C Ref.</td>
        <td class="val yellow">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</td>
        <td class="lab">B/E No.</td>
        <td class="val yellow last">{{ $bill->be_no }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">AWB or BL No.</td>
        <td class="val yellow">{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td class="lab">B/E Date</td>
        <td class="val yellow last">{{ $date($bill->be_date) }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">Container Type</td>
        <td class="val yellow"></td>
        <td class="lab">Doc. Rec. Date</td>
        <td class="val yellow last">{{ $date($bill->job?->copy_doc_received_date) }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">No of Containers</td>
        <td class="val yellow">{{ $bill->job?->no_of_container }}</td>
        <td class="lab">ATB Date</td>
        <td class="val yellow last">{{ $date($bill->job?->berthing_date ?? $bill->job?->etb_date) }}</td>
        <td class="fr"></td>
    </tr>
    <tr>
        <td class="fl"></td>
        <td class="lab">No of Trucks</td>
        <td class="val yellow"></td>
        <td class="lab">Product Delivery Date</td>
        <td class="val yellow last">{{ $date($bill->delivery_date) }}</td>
        <td class="fr"></td>
    </tr>
    <tr><td class="fl"></td><td colspan="9"></td><td class="fr"></td></tr>

    {{-- Particulars --}}
    <tbody class="lines">
        <tr class="head">
            <td class="fl" style="border:0; border-left:1.5pt solid #000; background:transparent"></td>
            <td colspan="5" style="border-left:1.5pt solid #000">PARTICULAR</td>
            <td>RATE</td>
            <td>Quantity</td>
            <td>Amount in BDT</td>
            <td class="edge">Amount in BDT</td>
            <td class="fr" style="border:0; border-right:1.5pt solid #000; background:transparent"></td>
        </tr>
        @foreach ($blocks as $name => $items)
            @if ($items->isNotEmpty() || ($name === 'MISCELLANEOUS' && $hasCommission))
            <tr class="block">
                <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
                <td colspan="5" class="name" style="border-left:1.5pt solid #000">{{ $name }}</td>
                <td></td><td></td><td></td><td class="edge"></td>
                <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
            </tr>
            @foreach ($items as $item)
            <tr class="line {{ $isIrregular($item) ? 'irregular' : 'regular' }}">
                <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
                <td colspan="5" class="name" style="border-left:1.5pt solid #000">
                    @if ($name !== 'CUSTOMS'){{ ++$number }}. @endif{{ trim(($item->expenseHead?->name ?? '—').' '.$item->printNote()) }}
                </td>
                <td class="fill num">{{ (float) $item->rate != 0 && (float) $item->qty != 0 ? $money($item->rate) : '' }}</td>
                <td class="fill num">{{ (float) $item->rate != 0 && (float) $item->qty != 0 ? rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') : '' }}</td>
                <td class="fill"></td>
                <td class="fill amt edge">{{ $money($item->amount) }}</td>
                <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
            </tr>
            @endforeach
            @if ($name === 'MISCELLANEOUS' && $hasCommission)
            <tr class="line regular">
                <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
                <td colspan="5" class="name" style="border-left:1.5pt solid #000">C&amp;F Commission{{ $commissionLimit !== '' ? ' @'.ucfirst(strtolower($commissionLimit)) : ($commissionBase ? ' on '.$commissionBase : '').((float) $bill->commission_rate > 0 ? ' @ '.$money($bill->commission_rate).'%' : '') }}</td>
                <td class="fill"></td><td class="fill"></td><td class="fill"></td>
                <td class="fill amt edge b" style="background:#ffff00">{{ $money($bill->commission_amount) }}</td>
                <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
            </tr>
            @endif
            @endif
        @endforeach
        {{-- The bill's VAT (plan 079). In the GL block below it is part of "C&F Comission and Others". --}}
        @if ((float) $bill->vat_amount > 0)
        <tr class="line regular">
            <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
            <td colspan="5" class="name" style="border-left:1.5pt solid #000">VAT @ {{ $bill->vatRateText }}%</td>
            <td class="fill"></td><td class="fill"></td><td class="fill"></td>
            <td class="fill amt edge">{{ $money($bill->vat_amount) }}</td>
            <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
        </tr>
        @endif
    </tbody>

    {{-- Totals --}}
    <tbody class="totals">
        <tr class="total">
            <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
            <td colspan="8" class="label">TOTAL COST</td>
            <td class="value">{{ $moneyOrDash($bill->total_payable) }}</td>
            <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
        </tr>
        @foreach ($deductions as [$deductionLabel, $deductionAmount])
        <tr class="plain">
            <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
            <td colspan="8" class="label">{{ $deductionLabel }}</td>
            <td class="value">{{ $money($deductionAmount) }}</td>
            <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
        </tr>
        @endforeach
        @if (count($deductions) === 0)
        <tr class="plain">
            <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
            <td colspan="8" class="label">Less: Advance Duty Paid by SYNGENTA</td>
            <td class="value">-</td>
            <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
        </tr>
        @endif
        <tr class="balance">
            <td class="fl" style="border:0; border-left:1.5pt solid #000"></td>
            <td colspan="8" class="label">Balance Amount - C&amp;F Payment</td>
            <td class="value">{{ $moneyOrDash($bill->due_amount) }}</td>
            <td class="fr" style="border:0; border-right:1.5pt solid #000"></td>
        </tr>
    </tbody>

    {{-- Amount in words --}}
    <tbody class="words">
        <tr>
            <td class="fl"></td>
            <td colspan="2" rowspan="2" class="center" style="height:27.6pt">Amount In Words:</td>
            <td colspan="7" rowspan="2" class="text">{{ $inWords }}</td>
            <td class="fr"></td>
        </tr>
        <tr><td class="fl"></td><td class="fr"></td></tr>
    </tbody>
    <tr><td class="fl" style="height:13.8pt"></td><td colspan="9"></td><td class="fr"></td></tr>

    {{-- Signatures --}}
    <tbody class="signature sign-block">
        <tr>
            <td class="fl"></td>
            <td colspan="5" class="cap" style="border-left:1.5pt solid #000">For Chevron Lines (C&amp;F) Ltd.</td>
            <td class="cap" style="border-top:1.5pt solid #000"></td>
            <td colspan="3" class="cap" style="border-right:1.5pt solid #000">Checked &amp; Recommended by (MaersK 4PL)</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="5" style="height:var(--sign-space); border-left:1.5pt solid #000; border-bottom:1.5pt solid #000"></td>
            <td style="border-bottom:1.5pt solid #000"></td>
            <td colspan="3" style="border-right:1.5pt solid #000; border-bottom:1.5pt solid #000"></td>
            <td class="fr"></td>
        </tr>
        <tr><td colspan="11" style="height:9pt; border-left:1.5pt solid #000; border-right:1.5pt solid #000; border-bottom:1.5pt solid #000"></td></tr>
    </tbody>

    {{-- For FINANCE USE --}}
    <tr><td colspan="11" style="height:27pt"></td></tr>
    <tbody class="finance">
        <tr>
            <td class="fl" style="border-top:1.5pt solid #000"></td>
            <td colspan="9" style="border-top:1.5pt solid #000"></td>
            <td class="fr" style="border-top:1.5pt solid #000"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="9" class="title">For FINANCE USE</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="1" class="b">BILL#</td>
            <td colspan="3" style="white-space:nowrap">{{ $bill->bill_no }}</td>
            <td class="b right">DATE :</td>
            <td>{{ $date($bill->bill_date) }}</td>
            <td class="b right">Vendor Code : </td>
            <td colspan="1">26270744</td>
            <td class="b">PO# <span style="font-weight:normal; float:right">s1041376</span></td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="4" class="gl">GL# 12570000, AIT</td>
            <td class="amount">-</td>
            <td colspan="3" class="gl">GL# 22160112, LC# {{ $bill->lc_no }}, Freight</td>
            <td class="amount">{{ $moneyOrDash($freight) }}</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="4" class="gl">GL# 12570000, AT</td>
            <td class="amount">-</td>
            <td colspan="3" class="gl">GL# 22160112, LC# {{ $bill->lc_no }}, Demurrage</td>
            <td class="amount">{{ $moneyOrDash($demurrage) }}</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="fl"></td>
            <td colspan="4" class="gl">GL# 22160136, Duty</td>
            <td class="amount">{{ $moneyOrDash($duty) }}</td>
            <td colspan="3" class="gl">GL# 22160112, LC# {{ $bill->lc_no }}, C&amp;F Comission and Others</td>
            <td class="amount">{{ $moneyOrDash($others) }}</td>
            <td class="fr"></td>
        </tr>
        <tr>
            <td class="navy" style="border-left:1.5pt solid #000; border-bottom:1.5pt solid #000; height:7.2pt"></td>
            <td colspan="9" style="border-bottom:1.5pt solid #000; height:7.2pt"></td>
            <td class="navy" style="border-right:1.5pt solid #000; border-bottom:1.5pt solid #000; height:7.2pt"></td>
        </tr>
    </tbody>
</table>
@endsection
