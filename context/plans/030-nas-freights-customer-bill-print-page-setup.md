# NAS Freights customer bill: print page setup

Status: Implemented
Date: 2026-12-08
Module: NAS Freights

Read this before changing the margins of the customer bill print page.

## Current setup

A4 portrait (210 x 297 mm). The same in both print formats.

| Side | Size | Set by | Before 2026-12-08 |
|---|---|---|---|
| Top | 45 mm | `@page` margin | 51 mm |
| Bottom | 15 mm | `@page` margin | 28 mm |
| Left and right | 6 mm | `.page` padding | 6 mm |

The top and bottom space is left blank for the pre-printed company pad. The bill area is 237 mm high. The page break script uses 221 mm (237 mm less a 16 mm safety buffer).

## Files

- `resources/views/nas-freights/customer-bills/print-general.blade.php` (General format)
- `resources/views/nas-freights/customer-bills/print-renata.blade.php` (Renata format)

`CustomerBillController::printView()` picks the view through `NasFreightsCustomerBill::printViewName()`.

## How to change the top or bottom size

Change all of these together. In the examples, 45 is the top and 15 is the bottom.

1. Both views: `margin: 45mm 0 15mm 0;` inside `@page`.
2. Both views: `(297 - 45 - 15 - 16)` in the pagination script at the end of the file. If this does not match `@page`, rows break at the wrong place and the "Page x of y" count can be wrong.
3. Renata view: the script comment that says "45mm top / 15mm bottom".
4. `tests/Feature/NasFreights/CustomerBillPrintFormatTest.php`, method `test_renata_print_reserves_company_pad_space_like_general`: it asserts both strings above for both formats.

Then run:

```bash
php artisan test --compact tests/Feature/NasFreights/CustomerBillPrintFormatTest.php
```

## Rules to keep

- Left and right spacing stays in `.page` padding, not in the `@page` margin. The script measures row heights on screen, so screen and print must wrap text the same way.
- The browser print dialog must have Margins set to Default. Other choices replace the `@page` margin.
- A larger margin means fewer rows per page.

## Not changed

These other NAS Freights prints still use 51 mm top and 28 mm bottom:

- `resources/views/nas-freights/supplier-bills/print.blade.php`
- `resources/views/nas-freights/freight-export-booking-bills/print.blade.php`
- `resources/views/nas-freights/reports/party-bill-summary-print.blade.php`

The Mushak print (`customer-bills/mushak.blade.php`) was not part of this change.

## Verification

18 tests in `CustomerBillPrintFormatTest` pass and 1 fails. The failure is `test_renata_print_shows_account_officer_name_over_prepared_and_checked_lines`: the test expects the officer name above "Prepared By" and "Checked By", but `print-renata.blade.php` has empty `sig-name` blocks. The empty blocks were already in the last commit, so the margin change did not cause the failure.

The new sizes were not checked on a printed company pad.

## Progress checklist

- [x] 45 mm top and 15 mm bottom in both formats
- [x] Pagination script updated in both formats
- [x] Test updated
