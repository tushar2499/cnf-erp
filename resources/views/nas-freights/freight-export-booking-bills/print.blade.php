<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Freight Invoice — {{ $bill->bill_no }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: Arial, sans-serif;
            font-size: 13px;
            color: #000;
            background: #fff;
        }

        .no-print {
            margin: 10px;
            display: flex;
            gap: 8px;
        }

        .no-print button,
        .no-print a {
            text-decoration: none;
            padding: 6px 18px;
            font-size: 13px;
            cursor: pointer;
            border-radius: 4px;
            border: 1px solid #333;
        }

        .btn-print { background: #1a6b60; color: #fff; border-color: #1a6b60; }
        .btn-pdf { background: #b91c1c; color: #fff; border: 1px solid #b91c1c; }
        .btn-close  { background: #6c757d; color: #fff; border-color: #6c757d; }

        .page {
            width: 210mm;
            margin: 0 auto;
            padding: 0 8mm;
        }

        .to-section {
            font-size: 13px;
            line-height: 1.7;
            margin-bottom: 10px;
        }

        /* Long addresses wrap at commas, not mid-word */
        .to-address { max-width: 72mm; }
        .to-address .addr-part { display: inline-block; max-width: 100%; }

        .bill-title {
            text-align: center;
            font-size: 18px;
            font-weight: 700;
            text-decoration: underline;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .ref-date-line {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        /* Main two-column invoice table */
        table.inv {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            border: 1px solid #000;
        }

        table.inv th {
            font-size: 13px;
            font-weight: 700;
            padding: 4px 6px;
            text-align: center;
            border: 1px solid #000;
        }

        table.inv td {
            border: 1px solid #000;
            vertical-align: top;
            padding: 0;
        }

        /* Shipment details nested table inside left cell */
        table.ship {
            width: 100%;
            border-collapse: collapse;
        }

        table.ship tr td {
            border: none;
            border-bottom: 1px solid #ddd;
            padding: 2.5px 5px;
            font-size: 12px;
            vertical-align: top;
        }

        table.ship tr:last-child td {
            border-bottom: 1px solid #ddd;
        }

        table.ship td.k {
            font-weight: 700;
            white-space: nowrap;
            width: 44%;
        }

        table.ship td.sep {
            width: 4%;
            white-space: nowrap;
        }

        /* Right-side nested table (items + summary) */
        table.items-inner {
            width: 100%;
            border-collapse: collapse;
        }

        table.items-inner tr td {
            border: none;
            border-bottom: 1px solid #ddd;
            padding: 2.5px 5px;
            font-size: 12px;
        }

        table.items-inner tr:last-child td {
            border-bottom: none;
        }

        table.items-inner td.amt {
            text-align: right;
            white-space: nowrap;
        }

        table.items-inner tr.sub-row td,
        table.items-inner tr.total-row td {
            font-weight: 700;
            font-size: 13px;
            border-top: 1px solid #000;
        }

        table.items-inner tr.words-row td {
            font-weight: 700;
            font-size: 12.5px;
            border-top: 1px solid #000;
            padding: 5px;
            line-height: 1.6;
        }

        /* Bank details block below the authorized signature (reuses the nested "ship" row styling) */
        table.bank-block {
            width: 84mm;
            margin-top: 20mm; /* clear gap between "Authorized Signature" and the bank details */
            border: 1px solid #000;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        table.bank-block td.bank-title {
            font-weight: 700;
            font-size: 12px;
            text-decoration: underline;
            letter-spacing: .5px;
        }

        table.bank-block td.k { width: 36%; }
        table.bank-block tr:last-child td { border-bottom: none; }

        .footer-ref {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            margin-top: 4px;
            margin-bottom: 2px;
        }

        .company-name {
            font-size: 13px;
            font-weight: 700;
            text-decoration: underline;
            margin-top: 3px;
        }

        .sig-wrap { margin-top: 30px; }

        .sig-block { width: 180px; }

        .sig-dots {
            font-size: 13px;
            letter-spacing: 1px;
            color: #333;
        }

        .page-footer {
            border-top: 1px solid #bbb;
            padding: 4px 0;
            font-size: 11px;
            color: #666;
            margin-top: 10px;
        }

        .page-footer table { width: 100%; border-collapse: collapse; }

        @media print {
            .no-print { display: none !important; }
            body { margin: 0; background: #fff; }

            @page {
                size: A4 portrait;
                margin: 51mm 0 28mm 0;
            }
        }
    </style>
    @if($isPdf ?? false)
    <style>
        /* PDF download: the same pad margins and spacing as the browser print, which the PDF library cannot read */
        html { margin: 51mm 0 28mm 0; }
        body { line-height: 1.1; }
        .page { width: auto; }
        .no-print { display: none; }
        .to-address .addr-part { display: inline; }
        .ref-date-line { display: block; }
        .ref-date-line span + span { float: right; }
        table.right { width: 100%; border-collapse: collapse; }
        table.inv table.right td { border-width: 0 0 1px 0; }
        table.inv table.right td + td { border-left-width: 1px; }
        table.inv table.right tr:last-child td { border-bottom-width: 0; }
        table.right td[colspan] { width: auto; }
    </style>
    @endif
</head>

<body>

    <div class="no-print">
        <button class="btn-print" onclick="window.print()">&#128424; Print</button>
        @if($bill->exists)
        <a class="btn-pdf" href="{{ route('nas-freights.freight-export-booking-bills.pdf', $bill->id) }}">Download PDF</a>
        @endif
        <button class="btn-close" onclick="window.close()">Close</button>
    </div>

    @php
        $booking = $bill->exportBooking;
        $items   = $bill->items;

        /* Cargo totals: one weight unit on every weighed row → total keeps that unit; mixed units → total converted to KGS */
        $weightToKgs = ['KG' => 1, 'MT' => 1000, 'LB' => 0.45359237];
        $weightUnitLabels = ['KG' => 'KGS', 'LB' => 'LBS'];
        $weightTotal = function (string $column) use ($booking, $weightToKgs, $weightUnitLabels): array {
            $rows  = $booking->items->filter(fn ($cargo) => (float) $cargo->{$column} > 0);
            $units = $rows
                ->map(fn ($cargo) => strtoupper(trim((string) $cargo->weight_unit)) ?: 'KG')
                ->unique()
                ->values();

            if ($units->count() === 1) {
                return [
                    'value' => (float) $rows->sum(fn ($cargo) => (float) $cargo->{$column}),
                    'unit'  => $weightUnitLabels[$units->first()] ?? $units->first(),
                ];
            }

            return [
                'value' => (float) $rows->sum(
                    fn ($cargo) => (float) $cargo->{$column} * ($weightToKgs[strtoupper(trim((string) $cargo->weight_unit))] ?? 1)
                ),
                'unit'  => 'KGS',
            ];
        };
        /* Quantity = packages (package_qty, else quantity), totalled per package type (BAG, CARTON, CRATE …) */
        $quantityByType = $booking->items
            ->map(fn ($cargo) => [
                'type'  => strtoupper(trim((string) $cargo->package_type)),
                'count' => (int) ($cargo->package_qty ?: $cargo->quantity),
            ])
            ->groupBy('type')
            ->map(fn ($rows) => $rows->sum('count'))
            ->filter(fn ($count) => $count > 0);
        $grossWeightTotal      = $weightTotal('gross_weight');
        $chargeableWeightTotal = $weightTotal('chargeable_weight');
        $totalCbm      = (float) $booking->items->sum('volume_cbm');

        /* Containers: "CONTAINER NO/SIZE" per container row (e.g. 112233/40GP), comma-separated; rows without a container no. are skipped */
        $containerLabels = $booking->items
            ->filter(fn ($cargo) => $cargo->item_type === 'container' && trim((string) $cargo->container_no) !== '')
            ->map(fn ($cargo) => trim((string) $cargo->container_no).(trim((string) $cargo->container_size) !== '' ? '/'.trim((string) $cargo->container_size) : ''))
            ->unique()
            ->values();

        /* Address → HTML: each saved line break stays a separate line; comma-separated parts wrap as whole units */
        $formatAddress = fn (?string $address): string => collect(preg_split('/\R/', (string) $address))
            ->map(fn ($line) => collect(explode(',', $line))
                ->map(fn ($part) => trim($part))
                ->filter()
                ->map(fn ($part) => '<span class="addr-part">'.e($part).'</span>')
                ->implode(', '))
            ->filter()
            ->implode('<br>');

        /* Bill Ref / Job Ref: base value, with the bill's own prefix text appended when it has one */
        $billRefBase = $booking->party_bill_ref_no ?: $bill->bill_no;
        $billRefNo   = $bill->bill_prefix_ref ? $billRefBase.$bill->bill_prefix_ref : $billRefBase;
        $jobRefNo    = $bill->jobRefNo();

        $isOverseas  = $bill->bill_type === 'Overseas Agent';
        $isForeign   = $bill->currency !== 'BDT';
        $showForeign = $isForeign;       // customer+foreign or overseas
        $showBdt     = ! $isOverseas;   // customer bills only
        $dualCols    = $showForeign && $showBdt; // customer + foreign → both columns

        $grandTotalBdt     = (float) ($bill->total_bdt_amount + $bill->vat_amount_bdt);
        $grandTotalForeign = (float) ($bill->total_amount + $bill->vat_amount);
        /* VAT shows only with an amount. Sub-Total shows only beside the VAT row: without VAT it would equal Total Amount. */
        $hasVat            = (float) $bill->vat_amount > 0;

        /* Exchange rate line: bill's own rate when the bill is foreign; else the booking/job rate when the booking/job currency is not BDT */
        $bookingIsForeign = $booking->currency && $booking->currency !== 'BDT' && $booking->exchange_rate !== null;
        $exchangeRateLine = match (true) {
            $isForeign        => ['currency' => $bill->currency, 'rate' => $bill->exchange_rate],
            $bookingIsForeign => ['currency' => $booking->currency, 'rate' => $booking->exchange_rate],
            default           => null,
        };

        /* Amount in words (BDT — only used for customer bills) */
        $ones   = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
        $tnsArr = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
        $hunds  = function (int $n) use ($ones, $tnsArr): string {
            $o = '';
            if ($n >= 100) { $o .= $ones[(int)($n/100)].' Hundred '; $n %= 100; }
            if ($n >= 20)  { $o .= $tnsArr[(int)($n/10)].($n%10 ? ' '.$ones[$n%10] : '').' '; $n = 0; }
            if ($n > 0)    { $o .= $ones[$n].' '; }
            return $o;
        };
        $takaInt  = (int) floor($grandTotalBdt);
        $paisaInt = (int) round(($grandTotalBdt - $takaInt) * 100);
        $n = $takaInt; $w = '';
        if ($n >= 10000000) { $w .= $hunds((int)($n/10000000)).'Crore ';  $n %= 10000000; }
        if ($n >= 100000)   { $w .= $hunds((int)($n/100000)).'Lakh ';     $n %= 100000; }
        if ($n >= 1000)     { $w .= $hunds((int)($n/1000)).'Thousand ';   $n %= 1000; }
        if ($n > 0)         { $w .= $hunds((int)$n); }
        $w = trim($w).' Taka';
        if ($paisaInt > 0) { $w .= ' and '.trim($hunds($paisaInt)).' Paisa'; }
        $amountInWords = $w.' Only';

        /* "Name: note" — a colon or dash already typed at the end of the name is not doubled */
        $itemLabel = fn ($item): string => $item->note
            ? preg_replace('/[\s:\-–]+$/u', '', (string) $item->name).':'
            : (string) $item->name;

        /* Rowspan: items(≥1) + (subtotal + vat — only with VAT) + total + (words? — customer only) */
        $itemCount      = $items->count();
        $totalRightRows = max($itemCount, 1) + ($hasVat ? 2 : 0) + 1 + ($showBdt ? 1 : 0);

        /* The PDF library makes rows too tall beside a merged cell when one row (amount in words) has many lines,
           so a customer bill's PDF puts the amount rows in their own table. That table cannot break across pages,
           so a long bill (about 30 characters to a line) keeps the merged cell, which can */
        $itemLines = $items->sum(fn ($item) => max(1, (int) ceil(mb_strlen($item->name.' '.$item->note) / 30)));
        $nested = ($isPdf ?? false) && $showBdt && $itemLines <= 18;
    @endphp

    <div class="page">

        {{-- To: the customer, on both bill types --}}
        <div class="to-section">
            <strong>To,</strong><br>
            <strong>{{ $booking->customer?->name ?? '—' }}</strong><br>
            @if(!empty($booking->customer?->address))
                <div class="to-address">{!! $formatAddress($booking->customer->address) !!}</div>
            @endif
            @if($bill->attention || $bill->designation)
                <div>
                    <strong>@if($bill->attention)ATTN: {{ $bill->attention }}@endif{{ $bill->attention && $bill->designation ? ', ' : '' }}{{ $bill->designation }}</strong>
                </div>
            @endif
        </div>

        {{-- Title --}}
        <div class="bill-title">Freight Invoice</div>

        {{-- Bill Ref / Date --}}
        <div class="ref-date-line">
            <span>BILL REF NO: {{ $billRefNo }}</span>
            <span>DATE: {{ ($booking->party_bill_date ?? $bill->bill_date)?->format('d.m.Y') }}</span>
        </div>

        {{-- Main invoice table --}}
        <table class="inv">
            <thead>
                <tr>
                    <th style="width:44%">Shipment Details</th>
                    <th style="{{ $dualCols ? 'width:28%' : 'width:38%' }}">Description</th>
                    @if($showForeign)
                        <th style="width:{{ $dualCols ? '14%' : '18%' }}">Amount ({{ $bill->currency }})</th>
                    @endif
                    @if($showBdt)
                        <th style="width:{{ $dualCols ? '14%' : '18%' }}">Amount {{ $dualCols ? '(BDT)' : 'in BDT' }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>

                @if($nested)
                <tr>
                    <td>@include('nas-freights.freight-export-booking-bills._print-shipment')</td>
                    <td colspan="{{ $dualCols ? 3 : 2 }}">
                        <style>
                            table.right td:first-child { width: {{ $dualCols ? '50%' : '67.86%' }}; }
                            table.right td + td { width: {{ $dualCols ? '25%' : '32.14%' }}; }
                        </style>
                        <table class="right">
                @endif

                {{-- First row: shipment cell spans all right rows --}}
                <tr>
                    @unless($nested)
                    <td rowspan="{{ $totalRightRows }}" style="vertical-align:top">
                        @include('nas-freights.freight-export-booking-bills._print-shipment')
                    </td>
                    @endunless

                    {{-- First item row (or blank placeholder) --}}
                    @if($itemCount > 0)
                        @php $it = $items->first(); @endphp
                        <td style="padding:2.5px 5px;font-size:12px;">1. {{ $itemLabel($it) }}@if($it->note) <span style="font-size:10.5px;">{{ $it->note }}</span>@endif</td>
                        @if($showForeign)
                            <td style="padding:2.5px 5px;font-size:12px;text-align:right;white-space:nowrap;">{{ number_format($it->amount, 2) }}</td>
                        @endif
                        @if($showBdt)
                            <td style="padding:2.5px 5px;font-size:12px;text-align:right;white-space:nowrap;">{{ number_format($it->amount_bdt, 2) }}</td>
                        @endif
                    @else
                        <td style="padding:2.5px 5px;">&nbsp;</td>
                        @if($showForeign)<td></td>@endif
                        @if($showBdt)<td></td>@endif
                    @endif
                </tr>

                {{-- Remaining item rows --}}
                @foreach($items->slice(1)->values() as $item)
                <tr>
                    <td style="padding:2.5px 5px;font-size:12px;border-top:1px solid #ddd;">{{ $loop->iteration + 1 }}. {{ $itemLabel($item) }}@if($item->note) <span style="font-size:10.5px;">{{ $item->note }}</span>@endif</td>
                    @if($showForeign)
                        <td style="padding:2.5px 5px;font-size:12px;text-align:right;white-space:nowrap;border-top:1px solid #ddd;">{{ number_format($item->amount, 2) }}</td>
                    @endif
                    @if($showBdt)
                        <td style="padding:2.5px 5px;font-size:12px;text-align:right;white-space:nowrap;border-top:1px solid #ddd;">{{ number_format($item->amount_bdt, 2) }}</td>
                    @endif
                </tr>
                @endforeach

                {{-- Sub-Total + VAT: printed together, only when the bill has VAT --}}
                @if($hasVat)
                <tr>
                    <td style="padding:3px 5px;font-weight:700;font-size:13px;text-align:right;border-top:2px solid #000;">Sub-Total</td>
                    @if($showForeign)
                        <td style="padding:3px 5px;font-weight:700;font-size:13px;text-align:right;white-space:nowrap;border-top:2px solid #000;">{{ number_format($bill->total_amount, 2) }}</td>
                    @endif
                    @if($showBdt)
                        <td style="padding:3px 5px;font-weight:700;font-size:13px;text-align:right;white-space:nowrap;border-top:2px solid #000;">{{ number_format($bill->total_bdt_amount, 2) }}</td>
                    @endif
                </tr>

                <tr>
                    <td style="padding:3px 5px;font-size:12.5px;text-align:right;border-top:1px solid #ddd;">{{ $bill->vat_title ?: 'VAT' }}</td>
                    @if($showForeign)
                        <td style="padding:3px 5px;font-size:12.5px;text-align:right;white-space:nowrap;border-top:1px solid #ddd;">{{ number_format($bill->vat_amount, 2) }}</td>
                    @endif
                    @if($showBdt)
                        <td style="padding:3px 5px;font-size:12.5px;text-align:right;white-space:nowrap;border-top:1px solid #ddd;">{{ number_format($bill->vat_amount_bdt, 2) }}</td>
                    @endif
                </tr>
                @endif

                {{-- Total Amount (takes the heavy rule under the items when there is no Sub-Total row) --}}
                @php $totalRule = $hasVat ? '1px solid #000' : '2px solid #000'; @endphp
                <tr>
                    <td style="padding:3px 5px;font-weight:700;font-size:13px;text-align:right;border-top:{{ $totalRule }};"><strong>Total Amount</strong></td>
                    @if($showForeign)
                        <td style="padding:3px 5px;font-weight:700;font-size:13px;text-align:right;white-space:nowrap;border-top:{{ $totalRule }};"><strong>{{ number_format($grandTotalForeign, 2) }}</strong></td>
                    @endif
                    @if($showBdt)
                        <td style="padding:3px 5px;font-weight:700;font-size:13px;text-align:right;white-space:nowrap;border-top:{{ $totalRule }};"><strong>{{ number_format($grandTotalBdt, 2) }}</strong></td>
                    @endif
                </tr>

                {{-- Total Receivable in words (customer bills only) --}}
                @if($showBdt)
                <tr>
                    <td colspan="{{ $dualCols ? 3 : 2 }}" style="padding:5px 6px;font-weight:700;font-size:12.5px;border-top:2px solid #000;line-height:1.6;">
                        Total Receivable Taka {{ number_format($grandTotalBdt, 2) }}<br>
                        <span style="font-weight:400">({{ $amountInWords }})</span>
                        @if($exchangeRateLine)
                            <br><span style="font-weight:700;">Exchange Rate: 1 {{ $exchangeRateLine['currency'] }} = BDT {{ number_format((float) $exchangeRateLine['rate'], 2) }}</span>
                        @endif
                    </td>
                </tr>
                @elseif($exchangeRateLine)
                <tr>
                    <td colspan="{{ $showForeign ? 3 : 2 }}" style="padding:5px 6px;font-weight:700;font-size:12.5px;border-top:2px solid #000;">
                        Exchange Rate: 1 {{ $exchangeRateLine['currency'] }} = BDT {{ number_format((float) $exchangeRateLine['rate'], 2) }}
                    </td>
                </tr>
                @endif

                @if($nested)
                        </table>
                    </td>
                </tr>
                @endif

            </tbody>
        </table>

        {{-- Footer ref line --}}
        <div class="footer-ref" style="margin-top:5px;">
            <span>JOB REF NO: {{ $jobRefNo }}</span>
        </div>

        {{-- Company --}}
        <div class="company-name">NAS FREIGHTS AND LOGISTICS LTD.</div>

        {{-- Signature --}}
        <div class="sig-wrap">
            <div class="sig-block">
                <div class="sig-dots">.................................</div>
                <div style="font-size:13px;margin-top:2px;">Authorized Signature</div>
            </div>
        </div>

        {{-- Bank details: below the signature, only when a bank is chosen on the bill --}}
        @if($bill->bank)
        <table class="ship bank-block">
            <tr><td colspan="3" class="bank-title">BANK DETAILS</td></tr>
            <tr><td class="k">ACCOUNT NAME</td><td class="sep">:</td><td>{{ $bill->bank->account_name }}</td></tr>
            <tr><td class="k">ACCOUNT NO</td><td class="sep">:</td><td>{{ $bill->bank->account_no }}</td></tr>
            @if($bill->bank->account_category)
            <tr><td class="k">ACCOUNT TYPE</td><td class="sep">:</td><td>{{ $bill->bank->account_category }}</td></tr>
            @endif
            <tr><td class="k">BANK</td><td class="sep">:</td><td>{{ $bill->bank->bank_name }}</td></tr>
            @if($bill->bank->branch_name)
            <tr><td class="k">BRANCH</td><td class="sep">:</td><td>{{ $bill->bank->branch_name }}</td></tr>
            @endif
            @if($bill->bank->routing_number)
            <tr><td class="k">ROUTING NO</td><td class="sep">:</td><td>{{ $bill->bank->routing_number }}</td></tr>
            @endif
        </table>
        @endif


    </div>

</body>

</html>
