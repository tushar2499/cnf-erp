# NAS Freights: Mushak-6.3 print in the Excel format

Status: In progress
Date: 2026-11-30
Module: NAS Freights

Related: [017-nas-freights-party-bill-summary-net-amount.md](017-nas-freights-party-bill-summary-net-amount.md) (Mushak amounts: VAT counted once).

## Goal

The Mushak-6.3 print of a customer bill must look like the office workbook `Mushak-DEBIT-NOTE.xlsx` (45 sheets, one per bill). Only the print view changes, plus the one controller method that feeds it.

Files: `resources/views/nas-freights/customer-bills/mushak.blade.php`, `CustomerBillController::mushakView`.

## Review findings (view before this change)

- `mushak.blade.php:L247-263`: 🔴 format: government line on two lines, boxed `মূসক` mark, underlined title, `প্রথম কপি` missing.
- `mushak.blade.php:L265-284`: 🔴 format: registered person block is on the left. The workbook puts it on the right half.
- `mushak.blade.php:L330-343`: 🔴 format: column number row `(১)`…`(১১)` missing; column widths differ.
- `mushak.blade.php:L346-373`: 🔴 format: serial `১` printed, `Tk.` prefix, no decimals, 8 ruled blank rows with a peach fill. The workbook has one tall box, two decimals, no prefix.
- `mushak.blade.php:L380`: 🔴 format: `Tk. -` printed in the supplementary duty total. The workbook leaves it blank.
- `mushak.blade.php:L234-236`: 🟡 risk: database query inside the view.
- `mushak.blade.php:L237-238`: 🟡 risk: van number and destination come from the first row only. Wrong on a bill with many vans (140 of 410 local bills have more than one row).
- `mushak.blade.php:L206`: 🔵 nit: print margins differ from the workbook page setup.
- `mushak.blade.php:L213`: 🔵 nit: emoji used as a button icon, buttons have no visible focus ring or `type`.
- `mushak.blade.php:L229`: ❓ q: stored VAT is not charged on demurrage, so column 10 is not column 6 × column 9 when a bill has demurrage. Not changed here.

## Layout (measured from the workbook exported to PDF)

- A4 portrait, margins 19 mm top and bottom, 13.5 mm left. Content width 171.5 mm.
- One 11-column grid shared by the header fields and the item table, in % of width: 5.33, 13.67, 8.44, 6.33, 6.67, 12.56, 6.33, 6.78, 7.78, 12.00, 14.11.
- Font sizes (workbook sizes at its 90% print scale): title 12.6 pt bold, government line 10.8 pt, labels 9 pt, column headings 9.9 pt, amounts 9 pt.
- Bangla font: SolaimanLipi, then Hind Siliguri (Google Fonts, what the workbook falls back to). Values: Calibri.
- Item table: heading row 36.6 mm, number row 6.2 mm, one item box 64.5 mm, total row 7.6 mm.

## Field mapping

| Field | Value |
|---|---|
| নিবন্ধিত ব্যক্তির নাম, বিআইএন, ঠিকানা | Fixed text, as in the workbook |
| ক্রেতার নাম | Customer Mushak name, else customer name, else the bill's name (plan 029) |
| ক্রেতার ঠিকানা | Customer Mushak address, else customer address, else the bill's address |
| ক্রেতার বিআইএন | Customer `tin_bin_nid` |
| চালানপত্রের নম্বর | Blank (see decision 1) |
| ইস্যুর তারিখ | Bill date, `d.m.Y` |
| ইস্যুর সময় | Fixed `04:00 PM`, not the print time |
| সরবরাহের গন্তব্যস্থল | Destination (text after ` - ` in the row location) when all rows share one, otherwise blank |
| যানবাহনের প্রকৃতি ও নম্বর | Bill type (`Cover Van`); no van number |
| Description | `VAT on Transport Bill No:{bill_no} DT:{d.m.Y}` |
| Column 6 | Net amount + demurrage |
| Column 9 | VAT %, trailing zeros removed |
| Column 10, 11 | Bill VAT amount; column 6 + column 10 |
| Columns 1, 3, 4, 5, 7, 8 | Blank |

## Decisions (recommended defaults apply unless changed)

1. **Challan number stays blank**, to be written by hand as today. The workbook numbers (210 to 254) are their own series, not the bill number, and the ERP does not store it. Printing it needs a new column and a numbering rule.
2. **No van number**, as in the workbook.
3. **Bills without a bill type print `Cover Van`** (198 imported bills locally).
4. **Footnote** drops the stray `''` found in the workbook cell.
5. The signatory name label prints in full. The workbook cuts it off.

## Tests

In `tests/Feature/NasFreights/CustomerBillReportAmountTest.php`, which already holds the Mushak amount tests.

- [x] Amounts with two decimals and no `Tk.`; VAT counted once on both kinds of bill.
- [x] Fixed texts, column numbers, bill line, issue date and time.
- [x] Destination shown for one destination, blank for several.
- [x] Vehicle type from bill type, with the `Cover Van` default; VAT % such as 7.5.

Result: 13 tests in this file pass. `CustomerBillPrintFormatTest` keeps its 1 failure noted in plan 017.

Print check: the view was printed with headless Chrome using the figures of sheet `393`. Every rule of the item table and the footnote line is within 0.4 mm of the workbook, on one page. A long customer name and address with 8-digit amounts also stays on one page.

## Review of the diff

- `mushak.blade.php:L243`: 🟡 risk: rows without a destination are skipped, so one named row decides the field for the whole bill.
- `mushak.blade.php:L8`: 🟡 risk: SolaimanLipi and Calibri come from the computer. Without them and without internet, line breaks may differ.
- `mushak.blade.php:L237`: ❓ q: VAT is not charged on demurrage (see the finding above). For the accountant.
- `mushak.blade.php:L233`, `L391`: 🔵 nit: company details and signatory are fixed text, as before.

## Deploy

Code only, no migration. Run `php artisan view:clear` on the server afterwards.

## Progress checklist

- [x] Compare the workbook and the current view
- [x] Rewrite the view and trim the controller
- [x] Tests and Pint
- [x] Print comparison with the workbook
- [x] Review of the diff
- [ ] Browser print check by the user and deploy
