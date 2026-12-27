# 087 — NAS Freights: quantity and rate on import bill items

Status: Built and tested 2026-12-27; local migrations and browser click-through open
Date: 2026-12-27
Module: NAS Freights (Import)
Related: `065-nas-freights-import-job-bills.md`, `066-nas-freights-import-bill-debit-note-print.md`

## 1. What is wanted

Each import bill item has a quantity and a rate. The quantity starts from the job's cargo rows (Sea, Air or Road) and the user can change it. Amount = rate × quantity. The debit note prints rate, quantity and amount.

## 2. Decisions (defaults)

| # | Decision |
|---|---|
| D1 | Job quantity = sum of `quantity` over all the job's cargo rows, for Sea, Air and Road ("transport"). Air uses PKGS / PCS. Containers count as containers, not as the packages inside. No rows, or a sum of 0, gives 1. |
| D2 | Every new bill row starts with the job quantity. The user can change it. |
| D3 | When another job is picked, rows whose quantity the user did not type take the new job's quantity. A typed or saved quantity is never changed. |
| D4 | The server computes `amount = round(quantity × rate, 2)` and `amount_bdt = round(amount × exchange rate, 2)`. A posted amount is ignored. |
| D5 | New columns on the item table: `quantity` decimal(12,3), default 1; `rate` decimal(15,2), default 0. `amount` stays the line total, so bill totals, VAT, money receipts and accounting do not change. |
| D6 | Existing bill rows get quantity 1 and rate = amount, so they print as they do today. |
| D7 | VAT stays a typed amount. |
| D8 | Print quantity: whole numbers with two digits (`01`, `03`), fractions trimmed (`1209.5`). |
| D9 | A saved bill keeps its quantity when the job's cargo changes later. |
| D10 | Added beyond the request: the Note input moves under Description, so the new columns fit beside the booking panel. |

Out of scope: export and transport bills, the bill view page, Excel imports.

## 3. Review of the current code

- `FreightImportBookingBillController.php:L304-308`: missing: `itemRows()` takes a typed `amount`. Read `quantity` and `rate`, round them, compute `amount`.
- `FreightImportBookingBillController.php:L242`: `branchBooking()` does not load `items`. Add it for the job quantity.
- `ValidatesFreightImportBookingBill.php:L35`: replace the `items.*.amount` rule with `items.*.quantity` and `items.*.rate`, both `required|numeric|min:0`.
- `LogsImportBookingBill.php:L24`: the activity snapshot would miss the new values. Add `quantity` and `rate`.
- `create.blade.php:L812-825`: `recalc()` reads a typed amount. Compute it from quantity × rate.
- `create.blade.php:L356-389`: footer `colspan` values depend on the column count. Update them.
- `print.blade.php:L223-229`: quantity is hardcoded `01` and Rate prints the amount. Print the saved values.
- `print.blade.php:L44`: 🟡 risk: `.money` never wraps, so a large BDT rate can run into the next column. Check with the longest real value.
- `FreightImportBookingBillTest.php:L138` and `L199`: the form data posts `amount`. Post `quantity` and `rate`.
- `create.blade.php:L438`: 🟡 risk, already there: rows come from the saved bill only, not `old('items')`, so a failed save loses typed rows. Not part of this plan.

## 4. Bill form

Columns: `#`, Description (Note below), Qty, Rate, Amount, Amount (BDT), remove.

| Column | Input | Placeholder | Notes |
|---|---|---|---|
| Qty | number, `min="0"`, `step="0.001"`, required, 90px | `e.g. 2` | `aria-label="Quantity"` |
| Rate (currency badge) | number, `min="0"`, `step="0.01"`, required, 100px | `e.g. 450.00` | `aria-label="Rate"`; the badge moves here from Amount |
| Amount | read-only, `tabindex="-1"` | `0.00` | grey `ro-field`, right aligned |
| Amount (BDT) | read-only, `tabindex="-1"` | `0.00` | as today, plus `tabindex` |

- The header reads `Description / Name`, with `Note (optional)` on a second line. The Note placeholder is `Note, e.g. 1 x 40HC`.
- The description dropdown's minimum width is 150px (was 220px), so the table fits at laptop width.
- Tab order per row: Description, Note, Qty, Rate, then the next row.
- Amounts update on every keystroke in Qty, Rate or Exchange Rate.
- The table stays inside `table-responsive`, so a narrow screen scrolls the table and not the page.

Script:

- `_booking-info.blade.php`: add `data-job-qty` to `#bookingPrefixData`, which is already reloaded when the job changes.
- `addRow(name, qty, rate, note)`: an empty `qty` takes the job quantity and marks the input as automatic.
- Typing in Qty removes the mark.
- After a job loads, and in `clearBooking()`, set the marked inputs and recalculate.
- Round with `Math.round(value * 100 * (1 + Number.EPSILON)) / 100`, so the screen matches PHP (200,000 cases compared, none differ).

## 5. Phases

### Phase 1: Data
- [x] Migration `add_quantity_and_rate_to_nas_freights_freight_import_booking_bill_items_table` (after `note`; `down()` drops both).
- [x] Migration `backfill_quantity_and_rate_on_nas_freights_freight_import_booking_bill_items` (D6), kept apart from the schema change.
- [x] `NasFreightsFreightImportBookingBillItem`: add both to `$fillable` and `casts()`.
- [x] `NasFreightsFreightBooking`: add `billQuantity()` (D1).

### Phase 2: Save
- [x] Request trait: new rules, and attribute names `quantity` and `rate` for error messages.
- [x] Controller `itemRows()`: D4.
- [x] Controller `branchBooking()`: load `items`.
- [x] Activity snapshot: add `quantity` and `rate`.

### Phase 3: Bill form
- [x] `_booking-info.blade.php`: `data-job-qty`.
- [x] `create.blade.php` table: headers, footer `colspan`, Note under Description.
- [x] `create.blade.php` script: rows with quantity and rate, automatic quantity, calculation, `reindex()` names.

### Phase 4: Debit note
- [x] Print view: rate from `rate`, quantity formatted as in D8, amount from `amount`. Replace the comment that says a line has only an amount.
- [x] Print view: Rate and Total Freight columns grow to fit, so `1,250,000.00` no longer runs into Qty.

### Phase 5: Verify
- [x] Test helpers post `quantity` and `rate`; add the two migrations to `MIGRATIONS`.
- [x] Test: amount is quantity × rate, a posted amount is ignored, BDT and totals follow.
- [x] Test: 0.5 × 2.01 saves 1.01.
- [x] Test: the job quantity is 5 for 2 containers and 3 packages, and 1 with no cargo.
- [x] Test: update keeps a typed quantity; a missing quantity or rate is rejected.
- [x] Test: print shows rate, `03` and the total; 1209.5 prints trimmed.
- [x] Test: the backfill gives an old row quantity 1 and rate = amount.
- [x] `php artisan test --compact tests/Feature/NasFreights/FreightImportBookingBillTest.php`, then the import money receipt and import booking tests.
- [x] `vendor/bin/pint --dirty --format agent`
- [ ] Run the two migrations locally (ask first).
- [x] Headless check on pages rendered from the test database: quantity filling, calculation, job cleared, print columns, table width.
- [ ] Browser check: new bill, change quantity, change job, edit an old bill, print with a large BDT rate.

## 6. Questions (answered 2026-12-27: use the defaults)

1. Air quantity is PKGS / PCS, not the chargeable weight.
2. The bill view page does not show Qty and Rate.
