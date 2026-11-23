@php
    $packQty = $job->pack_quantity ? rtrim(rtrim(number_format($job->pack_quantity, 3), '0'), '.') : null;
    $stc = collect([
        $packQty ? trim($packQty.' '.($job->pack_unit ?? '')) : null,
        $job->no_of_container ? $job->no_of_container.' Container(s)' : null,
    ])->filter()->implode(' - ');
    $assessable = $job->assessable_value_bdt ?: $job->assessable_value;
    $blNo = $job->hbi_hawb_no ?: $job->bl_no;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Job Expense Summary — {{ $job->job_no }}</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    font-family: 'Arial', sans-serif;
    font-size: 10.5px;
    color: #000;
    background: #fff;
}

/* ── Screen toolbar ───────────────────────────────────────────── */
.no-print {
    padding: 8px 16px;
    display: flex;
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

/* ── Page wrapper ─────────────────────────────────────────────── */
.page {
    width: 210mm;
    margin: 0 auto;
    padding: 10mm 14mm 14mm;
    background: #fff;
}

/* ── Letterhead ───────────────────────────────────────────────── */
.letterhead {
    text-align: center;
    padding-bottom: 6px;
    margin-bottom: 8px;
}
.co-name {
    font-size: 18px;
    font-weight: 700;
    letter-spacing: .03em;
    line-height: 1.15;
    text-transform: uppercase;
}
.co-sub {
    font-size: 9px;
    color: #444;
    letter-spacing: .05em;
    text-transform: uppercase;
    margin-top: 3px;
}

/* ── Document title ───────────────────────────────────────────── */
.doc-title {
    text-align: center;
    font-size: 12.5px;
    font-weight: 700;
    letter-spacing: .15em;
    text-transform: uppercase;
    text-decoration: underline;
    margin: 0 0 8px;
}

/* ── Job information ──────────────────────────────────────────── */
.job-info { display: flex; gap: 12px; align-items: flex-start; }
.job-info .left  { flex: 1; }
.job-info .right { width: 240px; flex-shrink: 0; }

.info-tbl {
    width: 100%;
    border-collapse: collapse;
    font-size: 10px;
}
.info-tbl td {
    border: 1px solid #000;
    padding: 3px 6px;
    vertical-align: top;
}
.info-tbl .lbl {
    font-weight: 700;
    width: 120px;
    white-space: nowrap;
    text-transform: uppercase;
}
.info-tbl .num { text-align: right; }
.info-tbl .emph { font-size: 12px; font-weight: 700; }
.info-tbl.importer { margin-top: -1px; }

/* ── Expense table ────────────────────────────────────────────── */
.exp-tbl {
    width: 100%;
    border-collapse: collapse;
    font-size: 10px;
    margin-top: 12px;
}
.exp-tbl thead { display: table-header-group; }
.exp-tbl th,
.exp-tbl td {
    border: 1px solid #000;
    padding: 3px 6px;
    vertical-align: middle;
}
.exp-tbl thead th {
    font-weight: 700;
    font-size: 9px;
    text-transform: uppercase;
    letter-spacing: .04em;
    text-align: center;
}
.exp-tbl tbody tr { page-break-inside: avoid; }
.exp-tbl .c { text-align: center; }
.exp-tbl .r { text-align: right; }
.exp-tbl .nowrap { white-space: nowrap; }
.exp-tbl .empty { text-align: center; color: #666; padding: 12px; }

/* ── Receiptable summary (Type | Quantity | Amount) ───────────────
   Right edge + column widths mirror the expense table so the Amount
   figures sit directly under the Amount column above. */
.split {
    width: 50%;
    table-layout: fixed;
    margin: 10px 0 0 auto;
    border-collapse: collapse;
    font-size: 10px;
    page-break-inside: avoid;
}
.split th,
.split td { border: 1px solid #000; padding: 3px 6px; }
.split thead th {
    font-weight: 700;
    font-size: 9px;
    text-transform: uppercase;
    letter-spacing: .04em;
    text-align: center;
}
.split .c { text-align: center; }
.split .r { text-align: right; font-weight: 700; }
.split tr.grand td { border-top: 1.5px solid #000; font-weight: 700; }

/* ── Signature block ──────────────────────────────────────────── */
.sig-strip {
    display: flex;
    justify-content: space-around;
    margin-top: 60px;
    padding-top: 10px;
    page-break-inside: avoid;
}
.sig-block { text-align: center; width: 160px; }
.sig-line  { border-top: 1px solid #000; margin-bottom: 4px; }
.sig-lbl   { font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }

/* ── Print overrides ──────────────────────────────────────────── */
@media print {
    .no-print { display: none !important; }
    body { margin: 0; background: #fff; }
    .page { width: 100%; margin: 0; padding: 0; }
    @page { size: A4 portrait; margin: 12mm 14mm 14mm; }
}
</style>
</head>
<body>

<div class="no-print">
    <button class="btn-print" onclick="window.print()">&#128424;&nbsp; Print</button>
    <button class="btn-back"  onclick="window.close()">&#10005;&nbsp; Close</button>
</div>

<div class="page">

    <div class="letterhead">
        <div class="co-name">Chevron Lines (C &amp; F) Ltd</div>
        <div class="co-sub">Aziz Court (5th Floor), 88-90 Agrabad C/A, Chittagong- 4100, Bangladesh</div>
    </div>

    <div class="doc-title">Job Expense Summary</div>

    <div class="job-info">
        <div class="left">
            <table class="info-tbl">
                <tr><td class="lbl">Print Date</td><td>{{ now()->format('d/M/Y') }}</td></tr>
                <tr><td class="lbl">Job Date</td><td>{{ $job->job_date?->format('d/M/Y') ?? '—' }}</td></tr>
                <tr><td class="lbl">Job No</td><td class="emph">{{ $job->job_no }}</td></tr>
                <tr><td class="lbl">Export/Import</td><td>{{ $job->jobType?->name ?? '—' }}</td></tr>
                <tr><td class="lbl">STC</td><td>{{ $stc !== '' ? $stc : '—' }}</td></tr>
                <tr><td class="lbl">Desc. of Goods</td><td>{{ $job->goods_name ?: '—' }}</td></tr>
            </table>
        </div>
        <div class="right">
            <table class="info-tbl">
                <tr><td class="lbl">B/L</td><td>{{ $blNo ?: '—' }}</td></tr>
                <tr><td class="lbl">Assessable Value</td><td class="num">{{ $assessable ? number_format($assessable, 2) : '—' }}</td></tr>
                <tr><td class="lbl">Invoice Value</td><td class="num">{{ $job->invoice_value_1 ? number_format($job->invoice_value_1, 2) : '—' }}</td></tr>
            </table>
        </div>
    </div>
    <table class="info-tbl importer">
        <tr><td class="lbl">Importer Name</td><td class="emph">{{ $job->party_name ?: '—' }}</td></tr>
        <tr><td class="lbl">Address</td><td>{{ $job->party_address ?: '—' }}</td></tr>
    </table>

    <table class="exp-tbl">
        <thead>
            <tr>
                <th style="width:5%">SL No</th>
                <th style="width:12%">Expense No</th>
                <th style="width:11%">Exp. Date</th>
                <th style="width:20%">Exp. By</th>
                <th>Expense Head</th>
                <th style="width:12%">Remarks</th>
                <th style="width:9%">Receiptable</th>
                <th style="width:11%">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td class="c">{{ $loop->iteration }}</td>
                    <td class="c nowrap">{{ $row['expense_no'] ?: '—' }}</td>
                    <td class="c nowrap">{{ $row['expense_date']?->format('j/M/Y') ?? '—' }}</td>
                    <td>{{ $row['expense_by'] ?: '—' }}</td>
                    <td>{{ $row['expense_head'] ?: '—' }}</td>
                    <td>{{ $row['remarks'] ?: '' }}</td>
                    <td class="c">{{ $row['receiptable'] ? 'Yes' : 'No' }}</td>
                    <td class="r">{{ number_format($row['amount'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">No expenses recorded against this job.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if($rows->isNotEmpty())
        <table class="split">
            <colgroup>
                <col style="width:60%">
                <col style="width:18%">
                <col style="width:22%">
            </colgroup>
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Quantity</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Receiptable</td>
                    <td class="c">{{ $receiptableCount }}</td>
                    <td class="r">{{ number_format($receiptableAmount, 2) }}</td>
                </tr>
                <tr>
                    <td>Non-Receiptable</td>
                    <td class="c">{{ $nonReceiptableCount }}</td>
                    <td class="r">{{ number_format($nonReceiptableAmount, 2) }}</td>
                </tr>
                <tr class="grand">
                    <td>Total</td>
                    <td class="c">{{ $rows->count() }}</td>
                    <td class="r">{{ number_format($totalAmount, 2) }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <div class="sig-strip">
        <div class="sig-block">
            <div class="sig-line"></div>
            <div class="sig-lbl">Checked By</div>
        </div>
        <div class="sig-block">
            <div class="sig-line"></div>
            <div class="sig-lbl">Authorized By</div>
        </div>
    </div>

</div>
</body>
</html>
