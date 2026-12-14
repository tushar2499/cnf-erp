# NAS Freights supplier bill view: Supplier Payment Order table

Status: Implemented and verified (2026-12-14)
Date: 2026-12-14
Module: NAS Freights

## 1. What is asked

The supplier bill View page shows a Supplier Payment Order table laid out like the supplier bill print, with two more columns before Job No: Supplier Name and Payment Order No.

Assumptions it was built on:

- "View table" means a database view built by a migration, shown as a table on the View page (eye icon). The print does not change. It was first built without the database view and corrected the same day (D4).
- "Payment Order No" is `nas_freights_supplier_bills.pay_order_no` (`SPO-000197`), not the Invoice No field.
- The table shows the rows of the one bill being viewed. It is not a list across bills.

## 2. Columns

Alignment follows the print. The rows come from the database view `nas_freights_transport_supplier_payment_order_view`, one row per bill row. It also gives `id`, `bill_id`, `branch_id` and `supplier_id`.

| Column | View column | Source | Align |
|---|---|---|---|
| SL | | row number | centre |
| **Supplier Name** (new) | `supplier_name` | bill `supplier_name` | left |
| **Payment Order No** (new) | `pay_order_no` | bill `pay_order_no` | left |
| Job No | `job_no` | booking `job_no` | left |
| Delivery Date | `delivery_date` | row `booking_date`, shown `d M Y` | centre |
| Cover Van No | `cover_van_no` | row `item_code` | left |
| Location | `location` | row `location` | left |
| NOD | `nod` | row `b_qty` | centre |
| Rate | `rate` | row `price` | right |
| Dem. Days | `demurrage_days` | row `demurrage_day` | centre |
| Dem. Amount | `demurrage_amount` | row `demurrage_amount` | right |
| Total Amount | `total_amount` | row `line_amount` | right |

Total row: "Total" across the first seven columns, then the same five sums as the print.

## 3. Decisions

| # | Decision |
|---|---|
| D1 | The new table replaces the current Items table, so the rows are not listed twice. The View page no longer shows Entry Date, Item Name, D.Qty, Due Qty and Notes. Locally, 32 of 1,115 rows have a Due Qty other than zero and no row has Notes. |
| D2 | Supplier name and payment order number come from the bill, not from booking items (502 of 1,115 rows point to a booking item that no longer exists). Every row of a bill shows the same two values. |
| D3 | A blank supplier name shows `—` (no local bill has one blank). The payment order number is set when the bill is created. |
| D4 | The table is a database view created by a migration, like the Chevron report views (`SQL SECURITY INVOKER` on MySQL). Every database change has a migration. |

## 4. UI notes (`ui-ux-pro-max`)

- Keep the current `#itemsTable` header colours and the horizontal scroll wrapper (table handling rule). White on `#1a6b60` is about 6.3:1.
- Let Supplier Name, Location and the headings wrap; keep the other cells on one line. With headings on one line, Total Amount was cut off at 1500px wide.
- Use `font-variant-numeric: tabular-nums` on number cells (`number-tabular`).
- Card title becomes "Supplier Payment Order (N)". No other new text.

## 5. Files

| File | Change |
|---|---|
| `database/migrations/2026_12_14_160540_create_nas_freights_transport_supplier_payment_order_view.php` | New. Creates the view; `down()` drops it |
| `app/Http/Controllers/NasFreights/SupplierBillController.php` | `show()` reads the bill's rows from the view |
| `resources/views/nas-freights/supplier-bills/show.blade.php` | Replace the Items card |
| `tests/Feature/NasFreights/SupplierBillShowTest.php` | New |

No table, route or permission change.

## 6. Review findings (`caveman-review`)

Found while reading the code. This plan does not fix them.

- `show.blade.php:L63-69`: 🔴 bug: a `Paid` bill shows the DRAFT badge (`SupplierPaymentController.php:L101` sets `Paid`). Add a `Paid` case.
- `SupplierBillController.php:L208-267`: 🔴 bug: `edit` and `update` have no status check, so an Approved or Paid bill can be opened by URL and its total changed. Allow only `Draft` and `Submitted`.
- `SupplierBillController.php:L269-290`: 🟡 risk: `confirm` sets a `Paid` bill back to `Approved`, and `destroy` deletes a `Paid` bill. Only the buttons are hidden. Check the status on the server.
- `SupplierBillController.php:L140,L221`: 🟡 risk: `total_amount` is the sum of the posted `line_amount` values, and `items.*` has no rules. Validate the rows and compute the amounts on the server.
- `SupplierBillController.php:L95-101`: ❓ q: `loadItems` has no branch filter. Should one branch see another branch's bookings?
- `print.blade.php:L479-480`: ❓ q: "Delivery Date" prints `booking_date`, which is the job date (`SupplierBillController.php:L116`). For 11 of 1,115 local rows the booking's `delivery_date` is different. Which one is wanted?

Access control, 🟡 risk: `index` lists only the session branch's bills (`SupplierBillController.php:L40`), but `show`, `printView`, `edit`, `update`, `confirm` and `destroy` accept any bill by ID and check only the permission. A user with that permission can open or change another branch's bill by changing the number in the URL. The fix is to return 404 when the bill's `branch_id` differs from the session's `nas_freights_branch_id`.

## Progress checklist

### Phase 1: View table
- [x] 1.1 Migration for `nas_freights_transport_supplier_payment_order_view`, run on the local database
- [x] 1.2 `show()` reads the rows from the view
- [x] 1.3 Replace the Items card with the Supplier Payment Order table (section 2)
- [x] 1.4 Wrapping, alignment and number figures (section 4)

### Phase 2: Tests and checks
- [x] 2.1 `SupplierBillShowTest`: column order, supplier name and payment order number on each row, dash for a blank supplier name, totals
- [x] 2.2 Same test file: the print's items table keeps its current columns (its header box already shows Payment Order No)
- [x] 2.3 Run the new test and `SupplierBillLoadItemsOrderTest`
- [x] 2.4 `vendor/bin/pint --dirty`
- [x] 2.5 Browser check of the View page

Verified: 9 tests in the two files pass. Local database: the view has 1,115 rows for 1,115 bill rows, total 18,341,300.00 on both sides. Headless Chrome check of `SPO-000072` (9 rows, local data) at 1366px and 1500px wide: all 12 columns visible, total 90,000.00.
