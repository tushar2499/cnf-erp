<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice — {{ $bill->billRefNo() }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: Calibri, Carlito, Arial, sans-serif;
            font-size: 13.5px;
            line-height: 1.35;
            font-variant-numeric: tabular-nums;
            color: #000;
            background: #fff;
        }

        .no-print { margin: 10px; display: flex; gap: 8px; }
        .no-print button { padding: 6px 18px; font-size: 13px; cursor: pointer; border-radius: 4px; border: 1px solid #333; }
        .btn-print { background: #1a6b60; color: #fff; }
        .btn-close { background: #6c757d; color: #fff; }

        .page { width: 210mm; margin: 0 auto; padding: 0 13mm; }
        .upper { text-transform: uppercase; }

        .title { text-align: center; font-size: 23px; text-decoration: underline; text-underline-offset: 3px; margin-bottom: 6mm; }
        .meta { text-align: right; font-size: 14.5px; margin-bottom: 4mm; }

        .receiver { display: flex; gap: 6px; margin-bottom: 3mm; }
        .receiver-to { max-width: 110mm; }
        /* Long addresses wrap at commas, not mid-word */
        .addr-part { display: inline-block; max-width: 100%; }

        .box { border: 1px solid #000; }

        /* Shipment on the left, charge columns on the right. The last row takes the free height, so the column lines run to the totals. */
        .note { display: grid; grid-template-columns: 43fr 21fr minmax(max-content, 11fr) minmax(max-content, 10fr) minmax(max-content, 15fr); min-height: 66mm; }
        .note > div { padding: 2px 6px; min-width: 0; overflow-wrap: break-word; }
        .note > .head { font-weight: 700; text-align: center; white-space: nowrap; padding: 2px; border-bottom: 1px solid #000; }
        /* A foreign currency bill also shows each line in BDT: "Total" over "Freight" and "BDT", the other heads fill both rows */
        .note.with-bdt { grid-template-columns: 36fr 19fr repeat(2, minmax(max-content, 10fr)) minmax(max-content, 12fr) minmax(max-content, 13fr); }
        .note.with-bdt > .tall { grid-row: span 2; display: flex; align-items: center; justify-content: center; }
        .note.with-bdt > .group { grid-column: span 2; }
        .line { border-right: 1px solid #000; }
        .shipment { grid-column: 1; }
        .money { padding-left: 12px !important; white-space: nowrap; }
        .qty { text-align: center; white-space: nowrap; }

        .totals > div { border-top: 1px solid #000; padding: 2px 6px; text-align: right; }

        .terms { margin: 1mm 0 0 16px; }

        .closing { break-inside: avoid; page-break-inside: avoid; }
        .bank { margin: 4mm 0 0 6px; }
        .signature { margin: 20mm 0 0 6px; width: 46mm; padding-top: 2px; border-top: 1px solid #000; text-align: center; }

        @media print {
            .no-print { display: none !important; }

            /* The company pad's printed header and footer */
            @page {
                size: A4 portrait;
                margin: 51mm 0 28mm 0;
            }
        }
    </style>
</head>

<body>

    <div class="no-print">
        <button class="btn-print" onclick="window.print()">&#128424; Print</button>
        <button class="btn-close" onclick="window.close()">Close</button>
    </div>

    @php
        $booking = $bill->freightBooking;
        $items = $bill->items;

        /* At least 2 decimals, up to 4 when the value has them */
        $decimals = fn (float $value): string => preg_replace('/(\.\d{2}\d*?)0+$/', '$1', number_format($value, 4, '.', ''));

        /* Whole quantities with two digits ("01"), fractions trimmed ("1209.5") */
        $quantity = function (float|string $value): string {
            $trimmed = \App\Helpers\NumberHelper::trimDecimals($value, 3);

            return str_contains($trimmed, '.') ? $trimmed : str_pad($trimmed, 2, '0', STR_PAD_LEFT);
        };

        /* [total, unit]. One weight unit on every weighed row → total keeps that unit; mixed units → total converted to KGS */
        $weighed = function (string $column) use ($booking): ?array {
            $rows = $booking->items->filter(fn ($cargo) => (float) $cargo->{$column} > 0);

            if ($rows->isEmpty()) {
                return null;
            }

            $unitOf = fn ($cargo): string => strtoupper(trim((string) $cargo->weight_unit)) ?: 'KG';
            $units = $rows->map($unitOf)->unique();
            $mixed = $units->count() > 1;
            $total = $rows->sum(fn ($cargo) => (float) $cargo->{$column} * ($mixed ? (['MT' => 1000, 'LB' => 0.45359237][$unitOf($cargo)] ?? 1) : 1));
            $unit = $mixed ? 'KG' : $units->first();

            return [$total, ['KG' => 'KGS', 'LB' => 'LBS'][$unit] ?? $unit];
        };

        $weight = function (string $column) use ($weighed, $decimals): ?string {
            $total = $weighed($column);

            return $total ? $decimals($total[0]).' '.$total[1].'.' : null;
        };

        /* Packages totalled per package type: "03 PALLETS". A container row counts only the packages typed inside it */
        $packages = $booking->items
            ->groupBy(fn ($cargo) => strtoupper(trim((string) $cargo->package_type)))
            ->map(fn ($rows) => $rows->sum(fn ($cargo) => (int) ($cargo->item_type === 'container'
                ? $cargo->package_qty
                : ($cargo->package_qty ?: $cargo->quantity))))
            ->filter()
            ->map(function (int $count, string $type): string {
                if ($count > 1 && $type !== '' && ! str_ends_with($type, 'S')) {
                    $type = \Illuminate\Support\Str::plural($type);
                }

                return trim(str_pad((string) $count, 2, '0', STR_PAD_LEFT).' '.$type);
            })
            ->implode(', ');

        /* Containers counted by size: "3X40'HQ" */
        $containerRows = $booking->items->where('item_type', 'container');
        $containers = $containerRows
            ->groupBy(fn ($cargo) => trim((string) $cargo->container_size))
            ->map(fn ($rows, $size): string => (string) $size === ''
                ? $quantity($rows->sum('quantity'))
                : $rows->sum('quantity').'X'.$size)
            ->implode(', ');

        $mode = in_array($booking->service_type, \App\Models\NasFreights\NasFreightsFreightBooking::shipmentModes(), true)
            ? $booking->service_type
            : null;
        /* A job saved with another service type has no tab of its own; it prints the Sea rows */
        $layout = $mode ?? 'Sea';

        /* Sea cargo without a container (LCL) is billed by its CBM */
        $cbm = (float) $booking->items->sum('volume_cbm');
        $looseCargo = $layout === 'Sea' && $containerRows->isEmpty() && $cbm > 0;
        $cbmText = \App\Helpers\NumberHelper::trimDecimals($cbm, 3, true).' CBM';

        $shipmentType = match (true) {
            $mode === 'Sea' && in_array($booking->cargo_service_type, ['FCL', 'LCL'], true) => $booking->cargo_service_type.' Shipment',
            $mode !== null => $mode.' Shipment',
            default => null,
        };

        /* One row per type. A value saved without a type prints as "Ref No" */
        $refs = $booking->paymentRefs
            ->groupBy(fn ($ref) => $ref->type ? $ref->type.' No' : 'Ref No')
            ->map(fn ($rows) => $rows->pluck('ref_no')->implode(', '));
        $references = [
            'LC No' => $refs->get('LC No'),
            'TT No' => $refs->get('TT No'),
            'CAD No' => $refs->get('CAD No'),
            'Ref No' => $refs->isEmpty() ? $booking->lc_tt_cad_no : $refs->get('Ref No'),
        ];

        $date = fn ($value): ?string => $value?->format('d.m.Y');
        $route = [
            'Port of Loading' => $booking->pol,
            'Port of Discharge' => $booking->pod,
            'Terms' => implode(' / ', array_filter([$booking->incoterms, $shipmentType])),
        ];
        $goods = [
            'Commodity' => $booking->commodity_description,
            'Shipper' => $booking->overseasAgent?->name,
        ];
        $masterNo = $booking->mbl_mawb_no ?: $booking->bl_no;

        /* Each mode has its own rows, in the order of its sample bill. Only the rows the job has a value for */
        $shipment = array_filter(match ($layout) {
            'Air' => [
                'HAWB No' => $booking->hbl_hawb_no,
                'HAWB Date' => $date($booking->hbl_hawb_date),
                'MAWB No' => $masterNo,
                'MAWB Date' => $date($booking->mbl_mawb_date),
            ] + $references + $route + [
                'Airline' => $booking->shippingCarrier?->name,
                'Package' => $packages,
                'Gross Weight' => $weight('gross_weight'),
                'Chargeable Weight' => $weight('chargeable_weight'),
            ] + $goods,
            'Road' => [
                'Consignment Note No' => $booking->consignment_note_no,
                'Consignment Note Date' => $date($booking->consignment_note_date),
            ] + $references + [
                'No. of Packages' => $packages,
            ] + $route + [
                'Net Weight' => $weight('net_weight'),
                'Gross Weight' => $weight('gross_weight'),
            ] + $goods,
            default => [
                'HBL No' => $booking->hbl_hawb_no,
                'HBL Date' => $date($booking->hbl_hawb_date),
                'MBL No' => $masterNo,
                'MBL Date' => $date($booking->mbl_mawb_date),
            ] + $references + [
                'No. of Container' => $containers,
                'CBM' => $looseCargo ? $cbmText : null,
            ] + $route + [
                'Shipping Line' => $booking->shippingCarrier?->name,
                'Package' => $packages,
                'Gross Weight' => $weight('gross_weight'),
            ] + $goods,
        }, fn ($value) => filled($value));

        /* A freight line billed by the job's CBM or chargeable weight shows that unit: "9.758 CBM", "61 KGS" */
        $measure = match (true) {
            $looseCargo => [$cbm, 'CBM'],
            $layout === 'Air' => $weighed('chargeable_weight'),
            default => null,
        };
        $chargeQuantity = function ($item) use ($quantity, $measure): string {
            $isMeasured = $measure !== null
                && stripos($item->name, 'freight') !== false
                && abs((float) $item->quantity - $measure[0]) < 0.0005;

            return $quantity($item->quantity).($isMeasured ? ' '.$measure[1] : '');
        };

        $formatAddress = fn (?string $address): string => collect(preg_split('/\R/', (string) $address))
            ->map(fn ($line) => collect(explode(',', $line))
                ->map(fn ($part) => trim($part))
                ->filter()
                ->map(fn ($part) => '<span class="addr-part">'.e($part).'</span>')
                ->implode(', '))
            ->filter()
            ->implode('<br>');

        $isForeign = $bill->currency !== 'BDT';
        $symbol = ['USD' => '$ ', 'EUR' => '€ ', 'GBP' => '£ '][$bill->currency] ?? ($isForeign ? $bill->currency.' ' : '');
        $money = fn ($value): string => $symbol.number_format((float) $value, 2);
        $hasVat = (float) $bill->vat_amount > 0;

        /* The bill's own rate; a BDT bill shows the job's rate when the job is in another currency */
        $rate = match (true) {
            $isForeign => 'BDT '.$decimals((float) $bill->exchange_rate),
            $booking->currency && $booking->currency !== 'BDT' && $booking->exchange_rate !== null
                => '1 '.$booking->currency.' = BDT '.$decimals((float) $booking->exchange_rate),
            default => null,
        };

        /* "BDT EIGHTY-FOUR THOUSAND ... TAKA FIFTY PAISA ONLY." */
        $words = preg_replace(
            ['/ TAKA AND /', '/\b(TWENTY|THIRTY|FORTY|FIFTY|SIXTY|SEVENTY|EIGHTY|NINETY) (?=(ONE|TWO|THREE|FOUR|FIVE|SIX|SEVEN|EIGHT|NINE)\b)/'],
            [' TAKA ', '$1-'],
            \App\Helpers\NumberHelper::amountInWords($bill->totalWithVatBdt())
        ).'.';

        $licenseNo = $bill->branch?->licenseNoFor($booking->service_type);

        /* The print is numbered and dated as the customer's invoice; the bill's own when the job has none.
           A Bill Ref that already starts with the invoice number is printed alone, so the number is not repeated */
        $invoiceNo = (string) $booking->customer_invoice_no;
        $printedBillNo = match (true) {
            blank($invoiceNo) => $bill->billRefNo(),
            str_starts_with((string) $bill->bill_prefix_ref, $invoiceNo) => $bill->bill_prefix_ref,
            default => $invoiceNo.$bill->bill_prefix_ref,
        };
        $printedDate = $booking->customer_invoice_date ?? $bill->bill_date;

        $bank = $bill->bank;
        $bankBranch = trim((string) $bank?->branch_name);
        if ($bankBranch !== '' && ! str_contains(strtoupper($bankBranch), 'BRANCH')) {
            $bankBranch .= ' Branch';
        }
    @endphp

    <div class="page">

        <h1 class="title">INVOICE</h1>

        <div class="meta">
            <div><strong>BILL NO: {{ $printedBillNo }}</strong></div>
            <div>Date: {{ $printedDate?->format('d/m/Y') }}</div>
            <div>SHIPMENT REF. NO: {{ $bill->jobRefNo() }}</div>
        </div>

        <div class="receiver upper">
            <span>Invoice Receiver:</span>
            <div class="receiver-to">
                <strong>{{ $booking->customer?->name ?? '—' }}</strong>
                @if(filled($booking->customer?->address))
                    <div>{!! $formatAddress($booking->customer->address) !!}</div>
                @endif
                @if($bill->attention || $bill->designation)
                    <div>ATTN: {{ implode(', ', array_filter([$bill->attention, $bill->designation])) }}</div>
                @endif
            </div>
        </div>

        <div class="box upper">
            <div @class(['note', 'with-bdt' => $isForeign]) style="grid-template-rows: auto auto {{ str_repeat('auto ', $items->count() + ($isForeign ? 1 : 0)) }}1fr;">
                <div class="head line shipment">Shipment Details</div>
                <div class="head" style="grid-column: 2 / -1;">Charge Details</div>

                <div class="line shipment" style="grid-row: 2 / span {{ $items->count() + ($isForeign ? 3 : 2) }};">
                    @foreach($shipment as $label => $value)
                        <div><strong>{{ $label }}:</strong> {{ $value }}</div>
                    @endforeach
                </div>

                <div @class(['head', 'line', 'tall' => $isForeign])>Description</div>
                <div @class(['head', 'line', 'tall' => $isForeign])>Rate</div>
                <div @class(['head', 'line', 'tall' => $isForeign])>Quantity</div>
                @if($isForeign)
                    <div class="head group">Total</div>
                    <div class="head line">Freight</div>
                    <div class="head">BDT</div>
                @else
                    <div class="head">Total Freight</div>
                @endif

                {{-- A bill line's amount is its quantity × rate --}}
                @foreach($items as $item)
                    <div class="line">{{ $item->name }}@if($item->note) – {{ $item->note }}@endif</div>
                    <div class="line money">{{ $money($item->rate) }}</div>
                    <div class="line qty">{{ $chargeQuantity($item) }}</div>
                    <div @class(['money', 'line' => $isForeign])>{{ $money($item->amount) }}</div>
                    @if($isForeign)
                        <div class="money">{{ (float) $item->amount_bdt !== 0.0 ? number_format((float) $item->amount_bdt, 2) : '' }}</div>
                    @endif
                @endforeach

                <div class="line"></div>
                <div class="line"></div>
                <div class="line"></div>
                <div @class(['line' => $isForeign])></div>
                @if($isForeign)
                    <div></div>
                @endif
            </div>

            <div class="totals">
                @if($hasVat)
                    <div><strong>Sub Total in {{ $bill->currency }}:</strong> {{ $money($bill->total_amount) }}</div>
                    <div><strong>{{ $bill->vat_title ?: 'VAT' }}:</strong> {{ $money($bill->vat_amount) }}</div>
                @endif
                @if($isForeign)
                    <div><strong>Total Amount in {{ $bill->currency }}:</strong> {{ $money($bill->totalWithVat()) }}</div>
                @endif
                @if($rate)
                    <div><strong>Rate of Exchange:</strong> {{ $rate }}</div>
                @endif
                <div><strong>Total Amount in BDT: {{ number_format($bill->totalWithVatBdt(), 2) }}</strong></div>
                <div><strong>In Words:</strong> {{ $words }}</div>
            </div>
        </div>

        <ol class="terms">
            <li>Payment for this Invoice must be effected immediately upon receipt of the Invoice and payment is strictly by cash or pay order unless otherwise arranged.</li>
            <li>All cheques and Pay Order must be payable in favor of NAS FREIGHTS AND LOGISTICS LTD<span>@if(filled($licenseNo)) (<strong>LICENSE NO: {{ $licenseNo }}</strong>)@endif</span>.</li>
            <li>All transactions are subject to NAS FREIGHTS AND LOGISTICS LTD. Standard terms and conditions, copies available upon request.</li>
        </ol>

        <div class="closing">
            @if($bank)
                <div class="bank">
                    <div><strong>Bank Details:</strong></div>
                    <div>ACCOUNT NAME: <strong class="upper">{{ $bank->account_name }}</strong></div>
                    <div>NAME OF THE BANK: <strong class="upper">{{ $bank->bank_name }}{{ $bankBranch !== '' ? ' ('.$bankBranch.')' : '' }};</strong></div>
                    @if(filled($bank->bank_address))
                        <div>BANK ADDRESS: <strong class="upper">{{ $bank->bank_address }}</strong></div>
                    @endif
                    <div>ACCOUNT NO: <strong>{{ $bank->account_no }}</strong>;@if($bank->swift_code) SWIFT CODE: <strong>{{ $bank->swift_code }}</strong>;@endif @if($bank->routing_number) ROUTING: <strong>{{ $bank->routing_number }}</strong>;@endif</div>
                </div>
            @endif

            <div class="signature">Authorized Signature</div>
        </div>

    </div>

</body>

</html>
