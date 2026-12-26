# 075 — NAS Freights transport: booking view page, cover van totals, no cover van quantity

Status: In progress. Code and tests done 2026-12-26; defaults D1 to D5 confirmed. Open: local migration, browser check.
Date: 2026-12-26
Module: NAS Freights (transport)

## 1. What is wanted

1. A view page for transport bookings, with its own permission.
2. Totals of the amount columns under Cover Van Details, on booking create and edit.
3. No quantity on booking create, edit and view. A cover van row is always quantity 1.
4. No quantity on transport customer bills and supplier bills.

Export and import transport screens are not part of this plan.

## 2. Decisions (defaults confirmed 2026-12-26)

| # | Question | Default |
|---|----------|---------|
| D1 | Product Details also has Qty and Qty Unit. Remove them? | **Keep.** They count goods (cartons, bags), not cover vans. |
| D2 | Remove cover van quantity from the list, the prints and the bill Excel too? | **Yes.** List "T. Qty" and its row panel, booking print, customer bill print and Excel. |
| D3 | The supplier payment order shows the same number as "NOD". Remove it? | **Yes**, on the view page and the print. The database view keeps the `nod` column. |
| D4 | Give `freight.booking.view` to existing roles automatically? | **No.** It is added to the role form; tick it per role. |
| D5 | How are the demurrage charge columns totalled? | Plain column sum, the same as the booking print. |

## 3. Data (local database, 2026-12-26)

- No schema change. `qty`, `b_qty`, `d_qty`, `due_qty` stay and are saved as 1 (`due_qty` 0).
- All 1921 customer bill rows are 1 / 1 / 0.
- All 1385 supplier bill rows have `b_qty` 1. 32 of them have `d_qty` 0; amounts use `b_qty`, so totals do not move. Saving such a bill sets 1.
- One of 2163 booking rows is not 1: `TMS-DK-2026-0000542` has 11500 (Draft, customer rate 0). Saving the booking sets 1. No data change is planned.

## 4. Review of the current code

| Where | Finding | Fix |
|-------|---------|-----|
| `routes/nas-freights.php:130` | 🔴 gap: no `show` route for bookings. | Add route, request, view, permission. |
| `bookings/create.blade.php:307`, `edit.blade.php:186` | 🔴 gap: only a row count, no amount totals. | `<tfoot>` total row. |
| `CustomerBillController.php:588,646` | 🔴 bug after change: `d_qty ?? 0` makes every amount 0 once the input is gone. | Default 1. |
| `SupplierBillController.php:175,257` | 🟡 risk: `b_qty ?? 0` saves 0. | Default 1. |
| `customer-bills/create.blade.php:513` | 🟡 risk: a manual row starts with `d_qty` 0, so its amount stays 0 until typed. | Gone with the input: amount = price. |
| `BookingController.php:203,286` | 🔵 ok: already `qty ?? 1`. | No change. |

## 5. Design

### 5.1 View page

- Route `GET /nas-freights/bookings/{booking}`, name `nas-freights.bookings.show`, after `/create` and the search routes.
- `ShowBookingRequest`: permission `freight.booking.view`. Another branch's booking gives 404, as the print does.
- `bookings/show.blade.php`, same layout as `customer-bills/show.blade.php`:
  - Header: job no, status badge, Print (`freight.booking.print`), Edit (`freight.booking.edit`, not when Approved or Rejected), Back.
  - Booking details card.
  - Product Details table.
  - Cover Van table: the edit page columns without Qty, with the total row.
  - Financial summary, then `shared.audit._info`.
- List: eye button with `title="View"` and `aria-label="View booking {job_no}"`, shown only with the permission, for every status.
- The page shows supplier rates, as the edit page does.

UI rules (ui-ux-pro-max): money right-aligned with 2 decimals, table inside a horizontal scroll wrapper, empty value `—`, status shown as text and not colour alone.

### 5.2 Total row (create, edit, view)

| Column | Total |
|--------|-------|
| Supplier Rate | sum |
| Customer Rate | sum |
| Dem. Days | blank |
| Cus. Demurrage Charge | sum |
| Sup. Demurrage Charge | sum |
| Amount | sum |

- The first cell reads `Total` and spans SL to Supplier.
- On create and edit, `recalc()` fills the row and runs on input in all four rate and charge fields, on row add and on row delete.
- `amount` = customer rate. The financial summary does not change.

### 5.3 Booking: remove quantity

| File | Change |
|------|--------|
| `bookings/create.blade.php` L294, L436, L591, L625 | Remove Qty header, input and binding; `amt = rate`. |
| `bookings/edit.blade.php` L173, L264, L375, L412 | Same. |
| `bookings/index.blade.php` L239, L377-386, L522 | Remove "T. Qty" and the panel Qty; panel `colspan` 7 to 6. |
| `bookings/print.blade.php` L403, L584, L601, L609, L614 | Remove Qty; `colspan` 12 to 11 and 7 stays; give the 5% to Supplier. |
| `BookingController.php` L75, L387 | Remove `t_qty` and `qty` from the list JSON. |

### 5.4 Customer bill: remove B.Qty, D.Qty, Due Qty

| File | Change |
|------|--------|
| `customer-bills/create.blade.php`, `edit.blade.php` | Remove the three columns, their JS and posted fields; gross = price. |
| `customer-bills/show.blade.php` | Remove the three columns; `colspan` 18 to 15. |
| `customer-bills/print-general.blade.php` L408, L445, L454, L554 | Remove Qty; `colspan` 9 to 8 and 13 to 12; give the 4% to Destination. |
| `CustomerBillController.php` L158-168 | `loadItems`: drop the quantity keys; `line_amount` = customer rate. |
| `CustomerBillController.php` L392-492 | Excel: 12 columns (A to L). Move the `J`, `L`, `M` formats, totals, merges, widths and borders one letter left. |
| `CustomerBillController.php` L588, L646-647 | Default `d_qty` and `b_qty` to 1. |

"Qty & N.Weight" in the print and Excel header is the goods quantity and stays (D1). The Mushak 6.3 quantity column is a government form column, already empty, and stays.

### 5.5 Supplier bill: remove quantity and NOD

| File | Change |
|------|--------|
| `supplier-bills/create.blade.php`, `edit.blade.php` | Remove the three columns, their JS and posted fields; line amount = price + demurrage; footer `colspan` 13 to 10. |
| `supplier-bills/show.blade.php` | Remove NOD header, cell and total. |
| `supplier-bills/print.blade.php` L322, L467-493, L576 | Remove NOD; total `colspan` 5 stays, footer 10 to 9; give the 6% to Location. |
| `SupplierBillController.php` L123-130 | `loadItems`: drop the quantity keys; line amount = supplier rate + demurrage. |
| `SupplierBillController.php` L175-176, L257-258 | Default `b_qty` and `d_qty` to 1. |

### 5.6 Permission

- Migration adds `freight.booking.view` (company 2, module `Transport Bookings`, sorting order 47), same pattern as `2026_12_24_100007_add_nas_freights_transport_money_receipt_permissions.php`.
- Same line in `PermissionSeeder`.

## 6. Out of scope

Data upload screens, activity log fields, database columns, export and import transport.

## 7. Progress checklist

### Phase 1: View page and permission

- [x] Permission migration and `PermissionSeeder` line
- [x] Route, `ShowBookingRequest`, `BookingController::show`
- [x] `bookings/show.blade.php`
- [x] View button on the list
- [x] `BookingViewTest`: allowed, 403 without permission, 404 other branch, totals shown, no cover van Qty
- [ ] Run the migration on the local database (ask first)

### Phase 2: Booking totals and quantity

- [x] Total row on create and edit
- [x] Remove Qty from create and edit
- [x] Remove Qty from list, row panel and print (D2)
- [x] Test: saving without `qty` stores 1 and `amount` as sent; product quantity is kept
- [x] Update `BookingListItemDetailsTest` and `BookingPrintTest`

### Phase 3: Customer bill

- [x] Remove quantity from create, edit and view
- [x] Remove Qty from print and Excel
- [x] Controller: `loadItems` and save defaults
- [x] Test: saving without quantity fields stores 1 / 1 / 0 and the right total

### Phase 4: Supplier bill

- [x] Remove quantity from create and edit
- [x] Remove NOD from view and print (D3)
- [x] Controller: `loadItems` and save defaults
- [x] Test: saving without quantity fields stores 1 / 1 / 0 and the right total; update `SupplierBillShowTest`

### Phase 5: Verify

- [x] `php artisan test --compact tests/Feature/NasFreights` and `tests/Feature/Admin/RolePermissionBusinessTest.php`
- [x] `vendor/bin/pint --dirty --format agent`
- [ ] Browser check: booking create, edit, view, list, print; customer bill and supplier bill create, edit, view, print, Excel
