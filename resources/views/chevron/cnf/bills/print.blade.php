<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>C &amp; F Bill — {{ $bill->bill_no }}</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    font-family: Arial, sans-serif;
    font-size: 11px;
    color: #000;
    background: #fff;
}

/* Screen toolbar */
.no-print {
    padding: 8px 16px;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
    background: #f1f5f9;
    border-bottom: 1px solid #cbd5e1;
}
.no-print button {
    padding: 5px 20px;
    font-size: 12px;
    cursor: pointer;
    border-radius: 4px;
    font-weight: 600;
}
.btn-print { background: #1a4a6b; color: #fff; border: 1px solid #1a4a6b; }
.btn-back  { background: #fff;    color: #374151; border: 1px solid #9ca3af; }
.btn-print:focus-visible, .btn-back:focus-visible { outline: 2px solid #1a4a6b; outline-offset: 2px; }

.page { padding: 20px 30px; }

.bill-title {
    text-align: center;
    font-size: 16px;
    font-weight: bold;
    text-decoration: underline;
    letter-spacing: .08em;
    margin-bottom: 10px;
}
.bill-meta {
    display: flex;
    justify-content: space-between;
    margin-bottom: 4px;
    font-size: 11px;
}
.bill-meta-left, .bill-meta-right { width: 48%; }
.bill-meta-row { display: flex; margin-bottom: 2px; }
.bill-meta-label { font-weight: bold; min-width: 90px; }
.bill-meta-value { flex: 1; min-width: 0; overflow-wrap: anywhere; }

.party-block { margin-bottom: 8px; font-size: 11px; }
.party-block .row { display: flex; margin-bottom: 2px; }
.party-block .lbl { font-weight: bold; min-width: 90px; }

/* Info grid table */
.info-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 10px;
    font-size: 10.5px;
}
.info-table td {
    border: 1px solid #555;
    padding: 2px 5px;
    vertical-align: top;
}
.info-table .lbl {
    font-weight: bold;
    background: #f5f5f5;
    width: 130px;
    white-space: nowrap;
}
.info-table .wide-lbl { font-weight: bold; background: #f5f5f5; width: 130px; }

/* Charge table */
.charge-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 6px;
    font-size: 10.5px;
}
.charge-table th {
    border: 1px solid #555;
    padding: 3px 6px;
    background: #e8e8e8;
    font-weight: bold;
    text-align: left;
}
.charge-table th.text-right { text-align: right; }
.charge-table td {
    border: 1px solid #aaa;
    padding: 2px 6px;
    vertical-align: middle;
}
.charge-table td.amount { text-align: right; white-space: nowrap; }
.charge-table .cat-row td {
    font-weight: bold;
    text-decoration: underline;
    background: #f9f9f9;
    border-color: #555;
    color: #000;
    padding: 3px 6px;
}
.charge-table .total-row td {
    font-weight: bold;
    background: #f1f1f1;
    border-top: 2px solid #000;
}
.charge-table .less-row td {
    font-weight: bold;
}
.charge-table .balance-row td {
    font-weight: bold;
    font-size: 12px;
    border-top: 2px solid #000;
    border-bottom: 2px solid #000;
}
.in-words {
    border: 1px solid #555;
    padding: 4px 6px;
    font-size: 10.5px;
    font-weight: bold;
    margin-bottom: 16px;
    background: #fafafa;
}
.signatures {
    display: flex;
    justify-content: space-between;
    margin-top: 30px;
    font-size: 11px;
    font-weight: bold;
}
.sig-block { text-align: center; }
.sig-line { border-top: 1px solid #000; width: 160px; margin: 0 auto 4px; }

@media print {
    .no-print { display: none !important; }
    .page { padding: 10px 18px; }
    @page { size: A4 portrait; margin: 10mm 12mm; }
}
</style>
</head>
<body>

<div class="no-print">
    <button type="button" class="btn-print" onclick="window.print()">&#128424;&nbsp; Print</button>
    <button type="button" class="btn-back" onclick="window.close()">&#10005;&nbsp; Close</button>
    @include('chevron.cnf.bills._format-picker')
</div>

<div class="page">

<div class="bill-title">C &amp; F BILL</div>

<div class="bill-meta">
    <div class="bill-meta-left">
        <div class="bill-meta-row"><span class="bill-meta-label">Bill No :</span> <span class="bill-meta-value">{{ $bill->bill_no }}</span></div>
        <div class="bill-meta-row"><span class="bill-meta-label">Bill Date :</span> <span class="bill-meta-value">{{ $bill->bill_date?->format('d M Y') }}</span></div>
        <div class="bill-meta-row"><span class="bill-meta-label">Party Name :</span> <span class="bill-meta-value">{{ $bill->party_name }}</span></div>
        <div class="bill-meta-row"><span class="bill-meta-label">Address :</span> <span class="bill-meta-value">{{ $bill->party_address }}</span></div>
    </div>
    <div class="bill-meta-right">
        <div class="bill-meta-row"><span class="bill-meta-label">Job No :</span> <span class="bill-meta-value">{{ $bill->job_no }}</span></div>
        <div class="bill-meta-row"><span class="bill-meta-label">L.C No :</span> <span class="bill-meta-value">{{ $bill->lc_no }}{{ $bill->lc_ref ? ($bill->lc_no ? ' / ' : '').$bill->lc_ref : '' }}</span></div>
    </div>
</div>

{{-- Info Grid --}}
<table class="info-table">
    <tr>
        <td class="lbl">Description of Goods</td>
        <td colspan="3">{{ $bill->goods_description }}</td>
    </tr>
    <tr>
        <td class="lbl">P/O No</td>
        <td>{{ $bill->po_no }}</td>
        <td class="lbl">Origin. Doc. Rec Date</td>
        <td>{{ $bill->job?->copy_doc_received_date?->format('d M Y') }}</td>
    </tr>
    <tr>
        <td class="lbl">Mate Code</td>
        <td>{{ $bill->mate_code }}</td>
        <td class="lbl">ETB Date</td>
        <td>{{ $bill->job?->etb_date?->format('d M Y') }}</td>
    </tr>
    <tr>
        <td class="lbl">Quantity</td>
        <td>{{ $bill->quantity ? number_format($bill->quantity, 2).' '.($bill->quantity_unit ?? '') : '' }}{{ $bill->quantity_remark ? ' '.$bill->quantity_remark : '' }}</td>
        <td class="lbl">Delivery Date</td>
        <td>{{ $bill->delivery_date?->format('d M Y') }}</td>
    </tr>
    <tr>
        <td class="lbl">Weight</td>
        <td>{{ (float) $bill->gross_weight > 0 ? number_format($bill->gross_weight, 2).' '.($bill->gross_weight_unit ?? 'KG') : '' }}</td>
        <td class="lbl">Invoice No</td>
        <td>{{ $bill->invoice_no }}</td>
    </tr>
    <tr>
        <td class="lbl">MAWB. B.L No</td>
        <td>{{ $bill->bl_no ?: $bill->bl_ref }}</td>
        <td class="lbl">Invoice Date</td>
        <td>{{ $bill->invoice_date?->format('d M Y') }}</td>
    </tr>
    <tr>
        <td class="lbl">B.E No</td>
        <td>{{ $bill->be_no }}</td>
        <td class="lbl">Invoice Value</td>
        <td>{{ $bill->invoice_value ? number_format($bill->invoice_value, 2) : '' }}</td>
    </tr>
    @php
        $currencyName = $bill->job?->currency_type;
        $currencyRate = $bill->job?->currency_rate;
    @endphp
    <tr>
        <td class="lbl">B.E Date</td>
        @if($currencyRate)
        <td>{{ $bill->be_date?->format('d M Y') }}</td>
        <td class="lbl">{{ $currencyName ? $currencyName.' Rate' : 'Currency Rate' }}</td>
        <td>{{ number_format($currencyRate, 2) }}</td>
        @else
        <td colspan="3">{{ $bill->be_date?->format('d M Y') }}</td>
        @endif
    </tr>
    <tr>
        <td class="lbl">Assessable Value</td>
        <td>{{ $bill->assessable_value ? number_format($bill->assessable_value, 2) : '' }}</td>
        <td class="lbl">Invoice Value BDT</td>
        <td>{{ $bill->invoice_value_bdt ? number_format($bill->invoice_value_bdt, 2) : '' }}</td>
    </tr>
    <tr>
        <td class="lbl">Remarks</td>
        <td colspan="3">{{ $bill->remarks }}</td>
    </tr>
</table>

{{-- Charge Table --}}
<table class="charge-table">
    <thead>
        <tr>
            <th>Particulars</th>
            <th class="text-right" style="width:160px;">Amount (TK)</th>
        </tr>
    </thead>
    <tbody>
        @foreach($grouped as $catName => $items)
        <tr class="cat-row">
            <td colspan="2">{{ strtoupper($catName) }}</td>
        </tr>
        @foreach($items as $item)
        <tr>
            <td style="padding-left:16px;">
                {{ $item->expenseHead?->name ?? '—' }}
                @if($item->note)<span style="color:#555;"> &mdash; {{ $item->note }}</span>@endif
                @if($item->rate && $item->qty)
                    <span style="color:#555;font-size:9.5px;"> ({{ number_format($item->rate,2) }} × {{ rtrim(rtrim(number_format($item->qty,3),'0'),'.') }})</span>
                @endif
            </td>
            <td class="amount">{{ number_format($item->amount, 2) }}</td>
        </tr>
        @endforeach
        @endforeach

        {{-- Commission under Miscellaneous --}}
        @if($bill->commission_amount > 0)
        <tr class="cat-row">
            <td colspan="2">MISCELLANEOUS</td>
        </tr>
        <tr>
            <td style="padding-left:16px;">
                @if($commissionLimit !== '')
                    @php $commLabel = 'Agency Commission @'.ucfirst(strtolower($commissionLimit)); @endphp
                @elseif($bill->commission_on === 'ASSESSABLE')
                    @php $commLabel = '@'.number_format($bill->commission_rate,2).'% Commission on Assessable Value'; @endphp
                @elseif($bill->commission_on === 'INVOICE VALUE')
                    @php $commLabel = '@'.number_format($bill->commission_rate,2).'% Commission on Invoice Value'; @endphp
                @elseif($bill->commission_on === 'FIXED')
                    @php $commLabel = 'Agency Commission'; @endphp
                @else
                    @php $commLabel = $bill->commission_on.' Commission'; @endphp
                @endif
                {{ $commLabel }}
            </td>
            <td class="amount">{{ number_format($bill->commission_amount, 2) }}</td>
        </tr>
        @endif

        @if((float) $bill->vat_amount > 0)
        <tr>
            <td style="padding-left:16px;">VAT @ {{ $bill->vatRateText }}%</td>
            <td class="amount">{{ number_format($bill->vat_amount, 2) }}</td>
        </tr>
        @endif

        @php $showTotal = round((float) $bill->total_payable, 2) !== round((float) $bill->due_amount, 2); @endphp
        @if($showTotal)
        <tr class="total-row">
            <td class="text-right" style="text-align:right;"><strong>TOTAL</strong></td>
            <td class="amount"><strong>{{ number_format($bill->total_payable, 2) }}</strong></td>
        </tr>
        @endif
        @if($bill->less_customs_duty_tax > 0)
        <tr class="less-row">
            <td><strong>LESS CUSTOMS DUTY &amp; TAX</strong></td>
            <td class="amount"><strong>{{ number_format($bill->less_customs_duty_tax, 2) }}</strong></td>
        </tr>
        @endif
        @if($bill->income_tax_cnf_com > 0)
        <tr class="less-row">
            <td><strong>LESS INCOME TAX C&amp;F</strong></td>
            <td class="amount"><strong>{{ number_format($bill->income_tax_cnf_com, 2) }}</strong></td>
        </tr>
        @endif
        @if((float) $bill->advance_amount > 0)
        <tr class="less-row">
            <td>
                <strong>LESS ADVANCE PAYMENT</strong>
                @foreach($advanceCollections as $advance)
                <div style="color:#555;font-size:9.5px;font-weight:normal;padding-left:12px;">
                    Received {{ $advance['receipt_date']?->format('d M Y') }} &mdash; {{ $advance['receipt_no'] }}: {{ number_format($advance['amount'], 2) }}
                </div>
                @endforeach
            </td>
            <td class="amount"><strong>{{ number_format($bill->advance_amount, 2) }}</strong></td>
        </tr>
        @endif
        <tr class="balance-row">
            <td style="text-align:right;"><strong>BALANCE</strong></td>
            <td class="amount"><strong>{{ number_format($bill->due_amount, 2) }}</strong></td>
        </tr>
    </tbody>
</table>

<div class="in-words">
    TK IN WORD: {{ $inWords }}
</div>

<div class="signatures">
    <div class="sig-block">
        <div class="sig-line"></div>
        Prepared By
    </div>
    <div class="sig-block">
        <div class="sig-line"></div>
        CHECKED BY
    </div>
</div>

</div>
</body>
</html>
