@php
    $billRelation = $direction->allocationBillRelation();
    $bookingRelation = $direction->allocationBookingRelation();
    $bookingNo = $direction->bookingNoColumn();
    $extraColumns = collect(['ait_amount' => 'AIT', 'vat_amount' => 'VAT', 'settled_amount' => 'Settled'])
        ->filter(fn ($label, $column) => (float) $billRows->sum($column) > 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Money Receipt {{ $receipt->receipt_no }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 0; }
        .company { text-align: center; border-bottom: 2px solid #111; padding-bottom: 8px; }
        .company h1 { font-size: 20px; margin: 0 0 3px; }
        h2 { font-size: 14px; text-align: center; margin: 10px 0; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .grid th, .grid td { border: 1px solid #444; padding: 4px 6px; text-align: left; }
        .meta td { padding: 2px 0; vertical-align: top; }
        .num { text-align: right !important; }
        .signatures { display: flex; justify-content: space-between; margin-top: 55px; }
        .signatures div { border-top: 1px solid #111; padding-top: 4px; width: 200px; text-align: center; }
        .toolbar { text-align: right; padding: 8px; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        <button type="button" onclick="window.close()">Close</button>
    </div>

    <div class="company">
        <h1>{{ $company?->name ?? 'NAS Freights' }}</h1>
        <div>{{ $company?->address }}</div>
        @if($company?->phone)<div>Phone: {{ $company->phone }}</div>@endif
    </div>

    <h2>{{ $direction->title() }}</h2>

    <table class="meta">
        <tr>
            <td style="width:110px">Receipt No</td><td><strong>{{ $receipt->receipt_no }}</strong></td>
            <td style="width:110px">Date</td><td>{{ $receipt->receipt_date->format('d M Y') }}</td>
        </tr>
        <tr>
            <td>Received From</td><td><strong>{{ $receipt->party_name }}</strong></td>
            <td>Receipt For</td><td>{{ $receipt->receipt_type }}</td>
        </tr>
        <tr>
            <td>Amount</td><td><strong>{{ $receipt->currency }} {{ number_format((float) $receipt->total_amount, 2) }}</strong></td>
            @if($receipt->currency !== 'BDT')
                <td>Rate / BDT</td><td>{{ (float) $receipt->exchange_rate }} / {{ number_format($receipt->totalBdt(), 2) }}</td>
            @endif
        </tr>
        <tr><td>In Words</td><td colspan="3">{{ $amountInWords }}</td></tr>
        @if($receipt->description)
            <tr><td>Description</td><td colspan="3">{{ $receipt->description }}</td></tr>
        @endif
    </table>

    @if($billRows->isNotEmpty())
        <table class="grid">
            <thead>
                <tr>
                    <th>Bill No</th><th>Booking/Job No</th><th class="num">Bill Amount</th><th class="num">Received Now</th>
                    @foreach($extraColumns as $label)<th class="num">{{ $label }}</th>@endforeach
                    <th class="num">Balance</th>
                </tr>
            </thead>
            <tbody>
                @foreach($billRows as $row)
                    @php $bill = $row->{$billRelation}; @endphp
                    <tr>
                        <td>{{ $bill->bill_no.$bill->bill_prefix_ref }}</td>
                        <td>{{ $bill->jobRefNo() ?? '—' }}</td>
                        <td class="num">{{ number_format($bill->collectableAmount(), 2) }}</td>
                        <td class="num">{{ number_format((float) $row->amount, 2) }}</td>
                        @foreach($extraColumns as $column => $label)<td class="num">{{ number_format((float) $row->{$column}, 2) }}</td>@endforeach
                        <td class="num">{{ number_format($bill->balance, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif($advanceRows->isNotEmpty())
        <table class="grid">
            <thead><tr><th>Advance Against</th><th class="num">Amount</th></tr></thead>
            <tbody>
                @foreach($advanceRows as $row)
                    <tr>
                        <td>{{ $row->{$bookingRelation}?->{$bookingNo} ?? 'General advance (no job)' }}</td>
                        <td class="num">{{ number_format((float) $row->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($receipt->items->isNotEmpty())
        <table class="grid">
            <thead><tr><th>Payment</th><th>Bank</th><th>Cheque/Card No</th><th>Cheque Date</th><th class="num">Amount</th></tr></thead>
            <tbody>
                @foreach($receipt->items as $item)
                    <tr>
                        <td>{{ $item->payment_type }}</td>
                        <td>{{ $item->bank?->bank_name ?? '—' }}</td>
                        <td>{{ $item->cheque_card_no ?: '—' }}</td>
                        <td>{{ $item->cheque_date?->format('d M Y') ?? '—' }}</td>
                        <td class="num">{{ number_format((float) $item->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="signatures">
        <div>Received By</div>
        <div>Authorised Signature</div>
    </div>
</body>
</html>
