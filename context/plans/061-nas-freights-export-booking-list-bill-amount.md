# 061 — Export booking list columns, bill totals with VAT, no HS Code input

Company: NAS Freights. Screens: Freight Export Booking/Jobs (list, create, edit, view).

## Requirement

1. List: do not show Party Invoice No and Party Invoice Date. Show the party reference number, then the party reference date.
2. List: show the total of all bills of the booking, VAT included, before Transport Amt.
3. View and edit pages: the bill totals include VAT.
4. List: do not show Carrier.
5. Booking form: remove the HS Code input.

"Party ref invoice no / date" is read as the form fields **Party Bill Ref No** and **Party Bill Ref Date**. The labels stay as they are on the form and view page.

## Review of current code (caveman-review)

- `FreightExportBookingController.php:L76-81`: 🟡 risk: list shows Party Invoice No/Date and has no Party Bill Ref Date. Swap the columns.
- `FreightExportBookingController.php:L84`: 🔵 nit: Carrier column not wanted. Remove it and the `shippingCarrier` eager load.
- `_bills.blade.php:L12,L70-72,L123`: 🔴 bug: bill amounts and total leave out VAT. Add `vat_amount` / `vat_amount_bdt`, as bill view and print already do.
- `FreightExportBookingController.php:L393`: 🔴 bug waiting: with the input gone, every update would save `hs_codes` as null. Write it only when it is submitted.

## Design

| Item | Decision |
|------|----------|
| "With VAT" rule | One place: `totalWithVat()` and `totalWithVatBdt()` on the export bill model |
| Which bills | All bills of the booking: Customer and Overseas Agent, Draft and Confirmed |
| List column | **Bill Amt (incl. VAT)**, BDT, right aligned like the other amounts, `—` when there is no bill. Bills are eager loaded |
| View and edit | Column header **Total incl. VAT (BDT)**. A muted `VAT 0.00` line under an amount that has VAT, so the figure can be checked |
| HS Code | Input, its script and its styles removed. Saved codes are kept, still shown on the view page and still filled by the Excel import |
| Database | No change, no migration |

Not changed: the Export Booking Bill list and the bill print.

Effect of requirement 1: the list search no longer finds a booking by Party Invoice No.

## Phase 1 — List

- [x] 1.1 Replace Party Invoice No/Date with Party Bill Ref Date after Party Bill Ref No
- [x] 1.2 Add Bill Amt (incl. VAT) before Transport Amt
- [x] 1.3 Remove the Carrier column

## Phase 2 — View and edit bill totals

- [x] 2.1 Add the two total-with-VAT methods to the bill model
- [x] 2.2 Use them for each bill row, the foreign currency line and the total row

## Phase 3 — HS Code input

- [x] 3.1 Remove the input, template, script and styles from the form
- [x] 3.2 Keep saved HS codes on update

## Phase 4 — Verify

- [x] 4.1 Update and add tests in `FreightExportBookingTest`
- [x] 4.2 Run the export booking tests and Pint
- [x] 4.3 Review the diff (caveman-review)

## Result (2026-12-23)

Implemented. Export booking tests: 281 pass, 3 fail. The same 3 fail without this change (two expect a `FEB-` job number, one is a bill print cargo total test). Browser check is open.

Review of the diff (caveman-review): no new finding. Already there before, not changed:

- `index.blade.php` POL → POD column: 🔵 nit: has a search box but the column is not searchable.
- `FreightExportBookingController@index` `expense_amount`: 🔵 nit: one query per row.
