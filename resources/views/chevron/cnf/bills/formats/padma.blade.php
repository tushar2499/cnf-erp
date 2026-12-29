{{--
    Padma bill, from the sheet "BILL (2)" of "PADMA CTG.xlsm", used by every PADMA company.
    Complete in itself: only the page setup in _base is shared with another format.
    Page: paper, margins and printed width are set in _base (plan 089).
    The block of a line is decided by its expense category, the last block takes every other line (plan 035, D16).
    A block with no line is not printed. VAT is the bill's own line or the bill's saved VAT, never calculated here.
    TRANSPORTATION prints above the last block, and the commission is the first line of the last block (plan 118).
    The commission line says MINIMUM or MAXIMUM when it is a taka or more away from its rate on its base,
    and the label then drops the rate, as the sheet does.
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
        'ASSESSABLE'    => ['ASSESSABLE VALUE', (float) $bill->assessable_value],
        'INVOICE VALUE' => ['INVOICE VALUE', (float) $bill->invoice_value_bdt],
        default         => null,
    };
    $commissionLabel = 'AGENCY COMMISSION';
    if ($commissionLimit !== '') {
        $commissionLabel .= ' @'.$commissionLimit;
    } elseif ((float) $bill->commission_rate > 0) {
        $commissionLabel .= ' @ '.$money($bill->commission_rate).'%'.($commissionBase ? ' ON '.$commissionBase[0] : '');
    }

    $blockCategories = [
        'CUSTOMS'          => ['CUSTOMS'],
        'CUSTOMS EXPENSES' => ['CUSTOMS EXPENSE', 'CUSTOMS EXPENSES'],
        'PORT & JETTY'     => ['PORT & JETTY', 'PORT', 'PORT CHARGE', 'DEPOT CHARGE'],
        'JETTY EXPENSES'   => ['JETTY EXPENSES', 'JETTY EXPENSE', 'SHIPPING EXPENSES'],
        'TRANSPORTATION'   => ['TRANSPORTATION'],
    ];
    $lastBlock = 'MISCELLENEOUS.';

    $blocks = [];
    foreach ([...array_keys($blockCategories), $lastBlock] as $name) {
        $blocks[$name] = collect();
    }
    foreach ($bill->items as $item) {
        $category = strtoupper(trim($item->expenseCategory?->name ?? ''));
        $name = $lastBlock;
        foreach ($blockCategories as $blockName => $categories) {
            if (in_array($category, $categories, true)) {
                $name = $blockName;
            }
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
body { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 9.5pt; }

.sheet { width: 100%; border-collapse: collapse; table-layout: fixed; }
.sheet td { padding: 0 2pt; height: 13pt; vertical-align: bottom; line-height: 1.2; overflow-wrap: anywhere; }
.sheet tr { page-break-inside: avoid; }

.b { font-weight: bold; }
.u { text-decoration: underline; }
.right { text-align: right; }
.ref-right { margin-left: auto; width: max-content; min-width: 190pt; max-width: 100%; }
.ref-right span { display: inline-block; width: 91pt; padding-right: 2pt; text-align: right; font-weight: bold; }
.center { text-align: center; }

.title-box { margin-left: 265pt; width: 105pt; border: 1.5pt solid #000; text-align: center; font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; font-weight: bold; }

/* Box of the shipment fields */
.info { border: 1.5pt solid #000; }
.info td { border: .75pt solid #000; }
.info td.label { text-align: right; white-space: nowrap; }

/* Particulars */
.lines { border: 1.5pt solid #000; }
.lines td { border: .75pt solid #000; }
.lines td.amount { text-align: right; border-left-width: 1.5pt; white-space: nowrap; }
.lines tr.head td { font-weight: bold; text-align: center; border-bottom-width: 1.5pt; }
.lines td.base { background: #f2f2f2; border-width: 1.5pt; text-align: right; }

/* Totals and words */
.totals { border: 1.5pt solid #000; }
.totals td { font-weight: bold; }
.totals td.label { text-align: right; white-space: nowrap; }
.totals td.value { text-align: right; border: .75pt solid #000; border-left-width: 1.5pt; }
.totals td.words { vertical-align: top; border-right: 1.5pt solid #000; }

.sign div { border-top: .75pt solid #000; font-weight: bold; white-space: nowrap; padding-top: 1pt; }
</style>
@endsection

@section('content')
<table class="sheet">
    <colgroup>
        <col style="width:104pt"><col style="width:183pt"><col style="width:84pt"><col style="width:91pt"><col style="width:99pt">
    </colgroup>

    {{-- Title and bill head --}}
    <tbody>
        <tr><td colspan="5"><div class="title-box">{{ $title }}</div></td></tr>
        <tr><td colspan="5"></td></tr>
        <tr>
            <td class="b right">BILL NO:</td>
            <td class="b">{{ $bill->bill_no }}</td>
            <td colspan="3" class="b"><div class="ref-right" style="white-space:nowrap"><span>JOB NO:</span>{{ $bill->job_no }}</div></td>
        </tr>
        <tr>
            <td class="right">Bill Date:</td>
            <td class="b">{{ $date($bill->bill_date) }}</td>
            <td colspan="3"><div class="ref-right"><span>LC No:</span>{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</div></td>
        </tr>
        <tr>
            <td class="right">Party Name:</td>
            <td colspan="4" class="b">{{ $bill->party_name }}</td>
        </tr>
        <tr>
            <td class="right">Address:</td>
            <td colspan="4">{{ $bill->party_address }}</td>
        </tr>
        <tr><td colspan="5"></td></tr>
    </tbody>

    <tbody class="info">
        <tr>
            <td class="label">Description of Goods :</td>
            <td colspan="4">{{ $bill->goods_description }}</td>
        </tr>
        <tr>
            <td class="label">P/O No :</td>
            <td>{{ $bill->po_no }}</td>
            <td></td>
            <td colspan="2"></td>
        </tr>
        <tr>
            <td class="label">Mate Code :</td>
            <td>{{ $bill->mate_code }}</td>
            <td class="label">B.E No :</td>
            <td colspan="2">{{ $bill->be_no }}</td>
        </tr>
        <tr>
            <td class="label">Quantity :</td>
            <td>{{ (float) $bill->quantity > 0 ? $money($bill->quantity).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
            <td class="label">B.E Date :</td>
            <td colspan="2">{{ $date($bill->be_date) }}</td>
        </tr>
        <tr>
            <td class="label">Weight :</td>
            <td>{{ (float) $bill->gross_weight > 0 ? $money($bill->gross_weight).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
            <td class="label">Invoice No :</td>
            <td colspan="2">{{ $bill->invoice_no }}</td>
        </tr>
        <tr>
            <td class="label">MAWB. B.L No :</td>
            <td>{{ $bill->bl_no ?: $bill->bl_ref }}</td>
            <td class="label">Invoice Date :</td>
            <td colspan="2">{{ $date($bill->invoice_date) }}</td>
        </tr>
        <tr>
            <td class="label">Assessable Value :</td>
            <td>{{ (float) $bill->assessable_value > 0 ? $money($bill->assessable_value) : '' }}</td>
            <td></td>
            <td colspan="2"></td>
        </tr>
        <tr>
            <td class="label">Remarks :</td>
            <td colspan="4">{{ $bill->remarks }}</td>
        </tr>
    </tbody>

    <tbody><tr><td colspan="5"></td></tr></tbody>

    {{-- Particulars --}}
    <tbody class="lines">
        <tr class="head">
            <td colspan="4">PARTICULAR</td>
            <td class="amount center">TAKA</td>
        </tr>
        @foreach ($blocks as $name => $items)
            @if ($items->isNotEmpty() || ($name === $lastBlock && $hasCommission))
            <tr>
                <td colspan="4" class="b u">{{ $name }}</td>
                <td class="amount"></td>
            </tr>
            @if ($name === $lastBlock && $hasCommission)
            <tr>
                <td colspan="2">{{ $commissionLabel }}</td>
                <td class="base">{{ $commissionValue !== null ? $money($commissionValue) : '' }}</td>
                <td class="center"></td>
                <td class="amount">{{ $money($bill->commission_amount) }}</td>
            </tr>
            @endif
            @foreach ($items as $item)
            <tr>
                <td colspan="4">
                    {{ $item->expenseHead?->name ?? '—' }}
                    @if ((float) $item->rate != 0 && (float) $item->qty != 0)
                        <span class="rq">({{ $money($item->rate) }} × {{ rtrim(rtrim(number_format((float) $item->qty, 3), '0'), '.') }})</span>
                    @endif
                    {{ $item->printNote() }}
                </td>
                <td class="amount">{{ $money($item->amount) }}</td>
            </tr>
            @endforeach
            @endif
        @endforeach
        @if ((float) $bill->vat_amount > 0)
        <tr>
            <td colspan="4">ADD VAT {{ $bill->vatRateText }}%</td>
            <td class="amount">{{ $money($bill->vat_amount) }}</td>
        </tr>
        @endif
    </tbody>

    {{-- Totals and words --}}
    <tbody class="totals">
        <tr>
            <td colspan="3" class="words">TAKA IN WORD:</td>
            <td class="label">TOTAL TK.</td>
            <td class="value">{{ $totalMoney($bill->total_payable) }}</td>
        </tr>
        <tr>
            <td colspan="3" rowspan="{{ 2 + $extraTotals }}" class="words">{{ $inWords }}</td>
            <td class="label">LESS ADVANCE TK.</td>
            <td class="value">{{ (float) $bill->advance_amount > 0 ? $money($bill->advance_amount) : '-' }}</td>
        </tr>
        @if ((float) $bill->less_customs_duty_tax > 0)
        <tr>
            <td class="label">LESS DUTY &amp; TAX TK.</td>
            <td class="value">{{ $money($bill->less_customs_duty_tax) }}</td>
        </tr>
        @endif
        @if ((float) $bill->income_tax_cnf_com > 0)
        <tr>
            <td class="label">LESS INCOME TAX TK.</td>
            <td class="value">{{ $money($bill->income_tax_cnf_com) }}</td>
        </tr>
        @endif
        <tr>
            <td class="label">BALANCE TK.</td>
            <td class="value">{{ $totalMoney($bill->due_amount) }}</td>
        </tr>
    </tbody>

    {{-- Signatures --}}
    <tbody class="sign sign-block">
        <tr><td colspan="5" style="height:var(--sign-space)"></td></tr>
        <tr>
            <td colspan="2"><div style="margin-left:79pt; width:80pt">CHECKED BY</div></td>
            <td colspan="3"><div style="margin-left:39pt; width:135pt">FOR CHEVRON LINES (C&amp;F) LTD.</div></td>
        </tr>
    </tbody>
</table>
@endsection
