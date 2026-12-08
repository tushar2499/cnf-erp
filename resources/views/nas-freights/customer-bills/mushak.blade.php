<!DOCTYPE html>
<html lang="bn">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mushak-6.3 — {{ $customerBill->bill_no }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;700&display=swap" rel="stylesheet">
    {{-- Layout follows the office workbook Mushak-DEBIT-NOTE.xlsx (A4 portrait, printed at 90%). --}}
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'SolaimanLipi', 'Hind Siliguri', 'Noto Sans Bengali', 'Nirmala UI', sans-serif;
            font-size: 9pt;
            line-height: 1.35;
            color: #000;
            background: #fff;
        }

        .no-print {
            display: flex;
            gap: 8px;
            padding: 10px;
        }

        .no-print button {
            min-height: 44px;
            padding: 0 20px;
            font: 600 14px Arial, sans-serif;
            color: #fff;
            border: 0;
            border-radius: 4px;
            cursor: pointer;
        }

        .no-print button:focus-visible {
            outline: 3px solid #1d4ed8;
            outline-offset: 2px;
        }

        .btn-print {
            background: #1a6b60;
        }

        .btn-close {
            background: #5c636a;
        }

        .sheet-scroll {
            overflow-x: auto;
        }

        .sheet {
            width: 210mm;
            margin: 0 auto;
            padding: 19mm 13.5mm;
        }

        table {
            width: 171.5mm;
            border-collapse: collapse;
            table-layout: fixed;
        }

        td,
        th {
            overflow-wrap: break-word;
        }

        .value {
            font-family: Calibri, Carlito, 'Hind Siliguri', Arial, sans-serif;
            font-size: 9.9pt;
        }

        .center {
            text-align: center;
        }

        .right {
            text-align: right;
        }

        .bold {
            font-weight: 700;
        }

        /* Heading and party details */
        .head td {
            height: 5.15mm;
            vertical-align: top;
        }

        .head .gov {
            font-size: 10.8pt;
        }

        .head .title {
            font-size: 12.6pt;
            font-weight: 700;
        }

        .head .label {
            white-space: nowrap;
        }

        .head .value {
            padding-left: 1mm;
        }

        /* Item table */
        .items {
            margin-top: 7.5mm;
        }

        .items th,
        .items td {
            border: 0.3mm solid #000;
            padding: 0.5mm 1mm;
            text-align: center;
            vertical-align: middle;
        }

        .items th {
            font-size: 9.9pt;
            font-weight: 400;
            line-height: 1.5;
            padding: 0.5mm 0.2mm;
        }

        .items .headings th {
            height: 36.6mm;
        }

        .items .numbers th {
            height: 6.2mm;
        }

        .items tbody td {
            height: 64.5mm;
        }

        .items tfoot td {
            height: 7.6mm;
            font-weight: 700;
        }

        .items tfoot td.total-label {
            padding: 0;
            font-size: 9pt;
            text-align: right;
            white-space: nowrap;
        }

        .items td.value {
            font-size: 9pt;
        }

        .items td.description {
            font-size: 9.9pt;
        }

        .items tfoot td.value {
            text-align: right;
        }

        .items tfoot td.value.rate {
            text-align: center;
        }

        /* Signature block and footnote */
        .signature {
            margin-top: 4mm;
        }

        .signature td {
            height: 5.6mm;
            vertical-align: bottom;
        }

        .signature .name {
            font-size: 10.8pt;
        }

        .footnote {
            width: 43.8mm;
            margin-top: 3mm;
            padding-top: 0.5mm;
            border-top: 0.3mm solid #000;
            font-size: 9.9pt;
            font-weight: 700;
            white-space: nowrap;
        }

        @page {
            size: A4 portrait;
            margin: 19mm 13.5mm;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            .sheet-scroll {
                overflow: visible;
            }

            .sheet {
                width: auto;
                margin: 0;
                padding: 0;
            }
        }
    </style>
</head>

<body>

    {{-- Print / Close buttons (hidden on print) --}}
    <div class="no-print">
        <button type="button" class="btn-print" onclick="window.print()">Print</button>
        <button type="button" class="btn-close" onclick="window.close()">Close</button>
    </div>

    @php
        // Static, NBR-registration details for the issuing company — no such
        // fields exist on the Company model yet, so kept fixed here.
        $companyName = 'NAS Freights and Logistics Ltd.';
        $companyBin = '007485303-0203';
        $companyAddress = '339/B (8th Floor) Impulse Hospital Road, Tejgaon I/A, Dhaka-1208.';

        // Every Mushak shows this issue time; it is not the time of printing.
        $issueTime = '04:00 PM';

        // Buyer name and address: the customer's Mushak value, else the customer's own,
        // else the one saved on the bill (no customer linked, or both left blank).
        $firstFilled = fn (array $values) => collect($values)
            ->map(fn ($value) => trim((string) $value))
            ->first(fn ($value) => $value !== '', '');
        $buyerName = $firstFilled([$customer?->mushak_customer_name, $customer?->name, $customerBill->customer_name]);
        $buyerAddress = $firstFilled([$customer?->mushak_address, $customer?->address, $customerBill->customer_address]);

        $preTaxValue = (float) $customerBill->items->sum('net_amount') + (float) $customerBill->items->sum('demurrage_amount');
        $vatAmt = (float) ($customerBill->vat_amount ?? 0);
        $totalInclVat = $preTaxValue + $vatAmt;
        $vatRate = rtrim(rtrim(number_format((float) $customerBill->vat_percent, 2, '.', ''), '0'), '.').'%';

        // A bill for one site names it; a consolidated bill leaves the field blank.
        $destinations = $customerBill->items
            ->map(function ($item) {
                $location = ' '.$item->location;

                return str_contains($location, ' - ') ? trim(\Illuminate\Support\Str::afterLast($location, ' - ')) : '';
            })
            ->filter()
            ->unique();
        $destination = $destinations->count() === 1 ? $destinations->first() : '';

        // Imported bills have no bill type; the workbook's own wording is the default.
        $vehicleType = str_replace('Se ', 'SE ', \Illuminate\Support\Str::title(strtolower($customerBill->bill_type ?: 'COVER VAN')));

        // The 11 columns of the workbook, in % of the sheet width.
        $columnWidths = [5.33, 13.67, 8.44, 6.33, 6.67, 12.56, 6.33, 6.78, 7.78, 12, 14.11];
    @endphp

    <div class="sheet-scroll">
        <main class="sheet">

            <table class="head" role="presentation">
                <colgroup>
                    @foreach ($columnWidths as $width)
                        <col style="width:{{ $width }}%">
                    @endforeach
                </colgroup>
                <tr>
                    <td colspan="10" class="center gov">গণপ্রজাতন্ত্রী বাংলাদেশ সরকার, জাতীয় রাজস্ব বোর্ড, ঢাকা।</td>
                    <td class="right gov">প্রথম কপি</td>
                </tr>
                <tr>
                    <td colspan="9" class="center title">কর চালানপত্র</td>
                    <td colspan="2" class="right title">মূসক-৬.৩</td>
                </tr>
                <tr>
                    <td colspan="10" class="center gov">[বিধি ৪০ এর উপ-বিধি (১) এর দফা (গ) ও (চ) দ্রষ্টব্য]</td>
                    <td></td>
                </tr>
                <tr>
                    <td colspan="11" style="height:10.3mm"></td>
                </tr>
                <tr>
                    <td colspan="5"></td>
                    <td colspan="3" class="label">নিবন্ধিত ব্যক্তির নাম</td>
                    <td colspan="3" class="value">{{ $companyName }}</td>
                </tr>
                <tr>
                    <td colspan="5"></td>
                    <td colspan="3" class="label">নিবন্ধিত ব্যক্তির বিআইএন</td>
                    <td colspan="3" class="value">{{ $companyBin }}</td>
                </tr>
                <tr>
                    <td colspan="5"></td>
                    <td colspan="3" class="label">চালানপত্রের ইস্যুর ঠিকানা</td>
                    <td colspan="3" class="value">{{ $companyAddress }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="label">ক্রেতার নাম</td>
                    <td colspan="4" class="value" data-field="buyer-name">{{ $buyerName }}</td>
                    <td colspan="2" class="label">চালানপত্রের নম্বর</td>
                    {{-- Typed on the bill form; left blank when none was entered, so it can still be written by hand. --}}
                    <td colspan="3" class="value" data-field="challan-no">{{ $customerBill->challan_no }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="label">ক্রেতার বিআইএন</td>
                    <td colspan="4" class="value">{{ $customer?->tin_bin_nid }}</td>
                    <td colspan="5"></td>
                </tr>
                <tr>
                    <td colspan="2" class="label">ক্রেতার ঠিকানা</td>
                    <td colspan="4" class="value">{!! nl2br(e($buyerAddress)) !!}</td>
                    <td colspan="2" class="label">ইস্যুর তারিখ</td>
                    <td colspan="3" class="value" data-field="issue-date">{{ $customerBill->bill_date?->format('d.m.Y') }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="label">সরবরাহের গন্তব্যস্থল</td>
                    <td colspan="9" class="value" data-field="destination">{{ $destination }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="label">যানবাহনের প্রকৃতি ও নম্বর</td>
                    <td colspan="4" class="value" data-field="vehicle" style="padding-left:3mm">{{ $vehicleType }}</td>
                    <td colspan="2" class="label">ইস্যুর সময়</td>
                    <td colspan="3" class="value" data-field="issue-time">{{ $issueTime }}</td>
                </tr>
            </table>

            <table class="items">
                <colgroup>
                    @foreach ($columnWidths as $width)
                        <col style="width:{{ $width }}%">
                    @endforeach
                </colgroup>
                <thead>
                    <tr class="headings">
                        <th scope="col">ক্রমিক</th>
                        <th scope="col">পণ্য বা সেবার বর্ণনা (প্রযোজ্য ক্ষেত্রে ব্র্যান্ড নামসহ)</th>
                        <th scope="col">সরবরাহের একক</th>
                        <th scope="col">পরিমাণ</th>
                        <th scope="col">একক মূল্য (টাকায়)</th>
                        <th scope="col">মোট মূল্য (টাকায়)</th>
                        <th scope="col">সম্পূরক শুল্কের হার</th>
                        <th scope="col">সম্পূরক শুল্কের পরিমাণ (টাকায়)</th>
                        <th scope="col">মূল্য সংযোজন করের হার/ সুনির্দিষ্ট কর</th>
                        <th scope="col">মূল্য সংযোজন কর/ সুনির্দিষ্ট করের পরিমাণ (টাকায়)</th>
                        <th scope="col">সকল প্রকার শুল্ক ও করসহ মূল্য</th>
                    </tr>
                    <tr class="numbers">
                        @foreach (['১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯', '১০', '১১'] as $number)
                            <th>({{ $number }})</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td></td>
                        <td class="value description">VAT on Transport<br>Bill No:<br>{{ $customerBill->bill_no }}<br>DT:{{ $customerBill->bill_date?->format('d.m.Y') }}</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td class="value">{{ number_format($preTaxValue, 2) }}</td>
                        <td></td>
                        <td></td>
                        <td class="value">{{ $vatRate }}</td>
                        <td class="value">{{ number_format($vatAmt, 2) }}</td>
                        <td class="value">{{ number_format($totalInclVat, 2) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4"></td>
                        <td class="total-label">সর্বমোট</td>
                        <td class="value">{{ number_format($preTaxValue, 2) }}</td>
                        <td></td>
                        <td></td>
                        <td class="value rate">{{ $vatRate }}</td>
                        <td class="value">{{ number_format($vatAmt, 2) }}</td>
                        <td class="value">{{ number_format($totalInclVat, 2) }}</td>
                    </tr>
                </tfoot>
            </table>

            <table class="signature" role="presentation">
                <colgroup>
                    @foreach ($columnWidths as $width)
                        <col style="width:{{ $width }}%">
                    @endforeach
                </colgroup>
                <tr>
                    <td colspan="11">প্রতিষ্ঠানের কর্তৃপক্ষের দায়িত্বপ্রাপ্ত ব্যক্তির নাম: <span class="value name">Pinto Ranjan Das.</span></td>
                </tr>
                <tr>
                    <td colspan="11">পদবী: <span class="value name">Deputy Manager</span></td>
                </tr>
                <tr>
                    <td colspan="9"></td>
                    <td colspan="2">সীল :</td>
                </tr>
                <tr>
                    <td colspan="11" style="height:7mm">স্বাক্ষর :</td>
                </tr>
            </table>

            <div class="footnote"><sup>১</sup> সকল প্রকার কর ব্যতীত মূল্য।</div>

        </main>
    </div>

</body>

</html>
