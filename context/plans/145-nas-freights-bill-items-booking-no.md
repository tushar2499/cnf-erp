# 145: NAS Freights customer and supplier bill: show Booking No on item rows

**Status:** built and checked 2026-12-30. No migration.

## Goal

Create and Edit pages of the customer bill and the supplier bill show each row's booking number, so a user can check a bill and find the booking to correct.

## Facts

- Booking number = `nas_freights_bookings.job_no` ("Job No" on the booking list).
- Bill item rows already store `booking_id`. No migration, no change to save or print.
- Local data: all 1,921 customer and 1,385 supplier bill items have a booking, all in the bill's branch.
- The booking page returns 404 for another branch and needs `freight.booking.view`.

## Design

| Point | Choice |
|---|---|
| Column | `Booking No`, after the × column, so it is visible without scrolling sideways |
| Cell | Plain text, not an input: Ctrl+F finds it; `text-nowrap` keeps one line |
| Link | Opens the booking page in a new tab, so unsaved bill edits are not lost |
| No access or other branch | Number without a link |
| Row added by hand | `—` |
| Escaping | Set with `.text()` / `.attr()`, never inside the row's template string |
| Reload Data on Edit | Adds only vans not already in the table; never removes a row |

## Phase 1: data

- [x] `NasFreightsBooking::openUrl(): ?string`: show-page URL, or null when the session branch differs or the user lacks `freight.booking.view`.
- [x] `CustomerBillController::loadItems`: add `job_no`, `booking_url`.
- [x] `SupplierBillController::loadItems`: add `job_no`, `booking_url`.
- [x] `customer-bills/edit.blade.php` `$existingItems`: add both.
- [x] `SupplierBillController::edit`: `load('items.booking')`; add both to `$existingItems`.

## Phase 2: screens

- [x] New partial `resources/views/nas-freights/partials/_bill-booking-rows.blade.php`: `bindBookingRow($tr, item)` and `itemsNotInTable(items)`.
- [x] `customer-bills/create.blade.php` and `edit.blade.php`: header, cell, call, footer `colspan` 7 to 8.
- [x] `supplier-bills/create.blade.php` and `edit.blade.php`: same, footer `colspan` 10 to 11.

## Phase 3: Reload Data bugs

- [x] Supplier bill edit: Reload no longer empties the table, so saved rows are not lost on Update.
- [x] Customer bill edit: a second Reload no longer adds the same unsaved vans again.

## Phase 4: verify

- [x] New `tests/Feature/NasFreights/BillItemBookingNoTest.php`: 9 tests pass.
- [x] Related bill and booking tests: 228 pass, 1 known failure in `CustomerBillPrintFormatTest` (failing before this plan).
- [x] Pint on the changed PHP files.
- [x] Headless Chrome on the four pages with stubbed load-items: repeat Reload adds nothing, saved rows stay, a removed van comes back once, footer aligned.

## Not in scope

Show and print pages. The customer bill show page has no booking number today.

## Still open (found in review, not built)

- `customer-bills/edit.blade.php`: 🟡 risk: changing Dem. Days does not recalculate Dem. Amount (create does). Add the rate field and `rowDemRecalc`.
- `supplier-bills/{create,edit}.blade.php`: 🟡 risk: rows post as nested inputs; at `max_input_vars=1000` (local value) rows past about 82 are dropped. Largest saved bill has 38. Post `items` as JSON, as the customer bill does.
- All four views, row template: 🟡 risk: `value="${item.location||''}"` is not escaped; a `"` cuts the value. Set values with `.val()`.
- `supplier-bills/create.blade.php`: ❓ q: Entry Date is filled from `booking_date`, not `entry_date`. Intended?
