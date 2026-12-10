# 036 — Export booking/job bill: Save button, New Bill button, and print totals

Status: Implemented and verified (2026-12-09)
Date: 2026-12-09
Module: NAS Freights (Export Booking/Job Bills)
Related: `030-nas-freights-customer-bill-print-page-setup.md` (the margins of this print are not touched), `017-nas-freights-party-bill-summary-net-amount.md` (VAT is kept apart from the net amount in reports; this plan keeps VAT apart on the print too)

Skills used for this plan: `caveman-review` (every finding below is written as location, problem, fix) and `ui-ux-pro-max` (action hierarchy, loading state, flash message, print layout).

## 1. Request

Three changes around the export booking/job bill, controller `FreightExportBookingBillController`:

1. **Edit page: a second save button.** It saves the bill and stays on the same edit page. Today there is only "Update Bill", which saves and goes to the bill list.
2. **Edit page: a "New Bill" button in the top bar**, next to View and Print. It opens a new bill page with the current bill's booking/job already selected, so the user does not search for it again.
3. **Print: show Sub-Total only when it is needed.** With VAT, show Sub-Total, VAT, then Total Amount. Without VAT, show Total Amount only. Never print the same value as both Sub-Total and Total Amount.

Nothing else changes. No new table, column, route or permission.

## 2. What the code does today

| Item | Where | Today |
|---|---|---|
| Edit page and create page | `resources/views/nas-freights/freight-export-booking-bills/create.blade.php` (one view for both, `isset($bill)` tells them apart) | Top bar (lines 106-122) has View, Print, Back To List. Bottom panel (lines 398-407) has Cancel and one submit button, "Update Bill" or "Save Bill" |
| Update | `FreightExportBookingBillController::update()` | Always `redirect()->route('...index')` with flash `success` |
| Create page with a booking | `FreightExportBookingBillController::create()` | Already reads `?booking_id=`, loads the booking with customer, agent, carrier, items, bills and expense (branch checked), and the view shows the Booking/Job Details panel and job expense panel |
| Bill print | `resources/views/nas-freights/freight-export-booking-bills/print.blade.php` | Lines 539-548 always print a Sub-Total row. Lines 551-561 print a VAT row when `vat_amount > 0` or a `vat_title` exists. Lines 564-572 print Total Amount. Line 316 sets the left cell's `rowspan` and counts the Sub-Total row as fixed (`+ 2`) |
| Flash message on the edit page | the view | None. `index.blade.php` shows `session('success')` but the bill form view does not. A save that stays on the page needs it |

Findings (caveman-review style), all fixed by the steps below:

- `create.blade.php:403`: the only submit goes to the list. A user who wants to keep working must reopen the bill. Add a stay-on-page save.
- `create.blade.php:398-407`: no flash message exists on this view, so a stay-on-page save gives no feedback. Add the same `alert-success` block that `expense.blade.php` uses.
- `FreightExportBookingBillController.php:286`: `update()` has one redirect target. Choose it from the clicked button.
- `print.blade.php:540`: Sub-Total prints even with no VAT, where it equals Total Amount. Print it only with VAT.
- `print.blade.php:283`: `$hasVat` is also true for a VAT title with amount 0. The VAT row then prints `0.00` and Sub-Total equals Total. Decide by amount (D2).
- `print.blade.php:316`: `rowspan` counts Sub-Total as always present. It must follow the new rule or the Shipment Details cell breaks the table.

## 3. Decisions (defaults are built unless you say otherwise)

| # | Decision | Default |
|---|---|---|
| D1 | Name of the new save button | "Save", with the hover text "Save and stay on this page". "Update Bill" keeps its name and gets the hover text "Save and go to the bill list". No relabel of the old button |
| D2 | VAT shown on the print when the VAT amount is 0 but a VAT title is typed | Treated as no VAT: no VAT row, no Sub-Total. Rule: Sub-Total and VAT rows show together, only when `vat_amount > 0` |
| D3 | "New Bill" clicked while the edit form has unsaved changes | Ask first ("Leave without saving?"). With no change, go straight away. Other option: open New Bill in a new tab (no question needed, but tabs pile up) |
| D4 | Where New Bill opens | The same tab, like View |
| D5 | Who sees New Bill | Users with `freight.export-booking-bill.create`. The page it opens needs that permission anyway |
| D6 | Double-click protection | On the edit page only: after the first valid submit, both save buttons are disabled so one click cannot send two updates. The create page is not touched |
| D7 | What the new bill copies from the current bill | Only the booking/job. No items, no currency, no VAT. Bill Ref / Job No shows by itself when the job already has a Customer bill |
| D8 | Bill Summary on screen: the `show` page and the edit form total block still print "Items Subtotal" and "Grand Total" | Not changed. The request names the print only. Say so if the same rule should apply there |

## 4. Design

### 4.1 Edit page: Save (stay) button

Bottom panel of `create.blade.php`, edit mode only, in this order: **Cancel**, **Save**, **Update Bill**.

- Save: `type="submit"`, `name="save_action"`, `value="stay"`, class `btn btn-outline-success px-4`, icon `fa-floppy-disk`. It is the secondary action, so it is outlined.
- Update Bill: `type="submit"`, `name="save_action"`, `value="list"`, class `btn btn-success px-4` (unchanged look). It stays the solid, primary action.
- On the create page the single "Save Bill" button stays as it is, with no `save_action`.
- Pressing Enter in a text field clicks the first submit button in the form, which is Save. That is the safe one: it does not leave the page.
- Both buttons are normal-size buttons in the existing panel, so touch size and spacing stay as they are now.

Controller: `update()` reads `$request->input('save_action')`. When it is `stay`, redirect to `route('nas-freights.freight-export-booking-bills.edit', $bill)`. Any other value, or none, redirects to the index as today. The same flash message (`Bill updated successfully.`) is used. The value is only read, never stored, so `UpdateFreightExportBookingBillRequest` needs no new rule. A failed validation behaves as it does today (back to the edit page with input and errors).

View: add a flash block above the error block, copied from `freight-export-bookings/expense.blade.php`:

```blade
@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show py-2 mb-2">
        {{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
```

This block is also shown on the create page, but it is empty there because `store()` redirects to the index.

Double-click guard (D6), in the existing `#billForm` submit handler, edit mode only: after all current checks pass, set a flag and disable both save buttons on the next tick (not inside the event, because a disabled submit button is dropped from the form data in some browsers). A second submit while the flag is set is stopped.

### 4.2 Edit page: New Bill button

Top bar of `create.blade.php`, inside `@if(isset($bill))`, after Print and before Back To List:

```blade
@if(auth()->user()->hasPermission('freight.export-booking-bill.create'))
    <a href="{{ route('nas-freights.freight-export-booking-bills.create', ['booking_id' => $bill->export_booking_id]) }}"
       id="btnNewBill" class="btn btn-sm btn-outline-primary">
        <i class="fa fa-plus me-1"></i> New Bill
    </a>
@endif
```

- It uses the `booking_id` query the create page already supports. No controller change. The create page shows the Booking/Job Details panel and the job expense panel straight away and the booking select already holds the job.
- The page opened is checked by the branch rule in `create()` (`findOrFail` on the session branch), so a booking from another branch cannot be opened this way.
- If the job already has an Overseas Agent bill, that type shows "(already exists)" on the new page, as it does today.
- Unsaved-change question (D3): a small script marks the form changed on `input` and `change` inside `#billForm` and on a row remove click, and clears the mark when the page has finished loading (so the start-up `change` events of Select2 do not count). On a click of `#btnNewBill`, if the mark is set, `Swal.fire` asks "Leave without saving?" with "Leave" and "Stay". Leave goes to the link. No `beforeunload` handler is added.
- The search of `ui-ux-pro-max` for an unsaved-change rule found no verified match, so D3 follows the general rule "never lose the user's typing without asking". It is the one part of this plan that rests on general guidance.

### 4.3 Print: totals rule

One value in the `@php` block of `print.blade.php` decides both rows (built this way; no second variable was needed):

```php
$hasVat = (float) $bill->vat_amount > 0;   // was: amount > 0 or a title. Sub-Total shows only beside the VAT row
```

Rows on the right side, from top: items, then:

| Case | Rows after the items |
|---|---|
| No VAT | Total Amount, then the words row (customer bill) or exchange-rate row |
| VAT | Sub-Total, VAT (title or "VAT"), Total Amount, then the words row |

Details:

- Remove the always-printed Sub-Total row. Print it inside `@if($hasVat)` together with the VAT row, so the two cannot be apart.
- The Sub-Total row carries the heavy `2px` rule that separates the items from the totals. When it is absent, the Total Amount row takes that `2px` rule. When it is present, Total Amount keeps its `1px` rule.
- `rowspan` of the Shipment Details cell (line 316): `max($itemCount, 1) + ($hasVat ? 2 : 0) + 1 + ($showBdt ? 1 : 0)`. Items, then Sub-Total and VAT only with VAT, then Total Amount, then the words row for a customer bill.
- Dual columns (customer bill in a foreign currency) and the Overseas Agent bill use the same rule. The check is on the foreign `vat_amount`, which is the source of `vat_amount_bdt`.
- The Total Amount value, the words, the exchange-rate line, the bank block and the page margins are not changed.
- A bill with a single item and no VAT still shows that item's amount and the Total Amount. That is a line and its total, not a Sub-Total and its total, so it stays.

## 5. Files

| File | Change |
|---|---|
| `app/Http/Controllers/NasFreights/FreightExportBookingBillController.php` | `update()`: redirect to the edit page when `save_action` is `stay` |
| `resources/views/nas-freights/freight-export-booking-bills/create.blade.php` | Flash block, New Bill link, second save button with `save_action`, unsaved-change question, double-click guard (edit mode) |
| `resources/views/nas-freights/freight-export-booking-bills/print.blade.php` | `$hasVat` by amount, `$showSubTotal`, Sub-Total moved into the VAT block, `rowspan`, top rule of Total Amount |
| `tests/Feature/NasFreights/FreightExportBookingBillEditLinksTest.php` | New tests for the New Bill link and the two buttons (section 6) |
| `tests/Feature/NasFreights/FreightExportBookingBillPrintTotalsTest.php` (new) | Print totals cases (section 6) |
| `tests/Feature/NasFreights/FreightExportBookingBillBankTest.php` | Redirect after update, both targets, failed save, edit page buttons, New Bill page (this file already holds the update and edit HTTP set-up, so no second copy of the schema) |
| `context/plans/README.md` | Index row for 036 |

No migration. No route change. No change to `UpdateFreightExportBookingBillRequest`.

## 6. Tests

Follow the existing PHPUnit style of these files (views rendered with built models; HTTP `put` for the update, as in `FreightExportBookingBillBankTest`).

Edit links (`FreightExportBookingBillEditLinksTest`):

- Edit page with the create permission shows a link to `create?booking_id=77` labelled "New Bill".
- Edit page without the create permission does not show it.
- Create page (no bill) does not show it.
- Edit page has one submit with `name="save_action" value="stay"` and one with `value="list"`; the create page has neither.
- The flash block renders a `success` session message.

Update redirect (HTTP):

- `put` with `save_action=stay` redirects to the edit route of the same bill and flashes the success message.
- `put` with `save_action=list` and `put` with no `save_action` redirect to the index (today's behaviour).
- An invalid `put` with `save_action=stay` returns to the edit page with the errors and keeps the input.
- The bill is saved the same way with either button (items, VAT, activity log entry written once).

Print totals (`FreightExportBookingBillPrintTotalsTest`), each rendering `print.blade.php`:

- No VAT, customer bill: the page has no "Sub-Total", has one "Total Amount", and the Shipment Details `rowspan` equals items + 1 + 1.
- VAT 10 on items 100: "Sub-Total", "100.00", the VAT title, "10.00", "Total Amount", "110.00" appear in this order, and the `rowspan` equals items + 2 + 1 + 1.
- VAT title typed with amount 0: no "Sub-Total" and no VAT row (D2).
- Customer bill in a foreign currency with VAT: both columns show Sub-Total, VAT and Total; without VAT, neither column shows Sub-Total.
- Overseas Agent bill: with VAT the rule holds, and without VAT there is no Sub-Total; the `rowspan` has no words row.
- No case prints the same figure for Sub-Total and Total Amount.
- Existing print tests (`PrintExchangeRate`, `PrintContainer`, `PrintHawbHbl`, `PrintExpDate`, `PrintAttentionDesignation`) still pass.

Commands:

```bash
php artisan test --compact tests/Feature/NasFreights/FreightExportBookingBillPrintTotalsTest.php
php artisan test --compact tests/Feature/NasFreights/FreightExportBookingBillEditLinksTest.php
php artisan test --compact --filter=FreightExportBookingBill
vendor/bin/pint --dirty --format agent
```

Then open the edit page and a print in a browser once: the three buttons in the bottom panel, the New Bill link and its question, the saved message after Save, and a print with and without VAT.

## 7. Not changed

- The `show` page and the edit form total block ("Items Subtotal", "Grand Total") on screen (D8).
- The create page's single "Save Bill" button and its redirect to the list.
- Print margins (51 mm top, 28 mm bottom, see plan 030), the bank block, the amount in words.
- Other prints: customer bills, supplier bills, booking print, the reports.

## 8. Verification (2026-12-09)

- `php artisan test --compact --filter=FreightExportBookingBill`: 73 passed (258 assertions). New: 11 print-totals tests, 7 edit-page tests, 7 update and edit HTTP tests.
- The 11 print-totals tests were also run against the old `print.blade.php`: 7 fail there, so they do test the change.
- `vendor/bin/pint --dirty --format agent`: passed.
- Headless Chrome on the rendered edit page (temporary probe, removed afterwards): the New Bill link points to `create?booking_id=77`; the two save buttons are `save_action=stay` (Save) then `save_action=list` (Update Bill); New Bill on a clean form is not stopped and shows no question; after a change it is stopped and shows "Leave without saving?" with focus on Stay, and Stay closes it without leaving the page; two submits in a row: the first goes through, the second is stopped, both buttons become disabled; a cache restore (`pageshow` persisted) unlocks the buttons.
- Headless Chrome screenshots of the print: no VAT (items, Total Amount, words), BDT with VAT (Sub-Total, VAT 15%, Total Amount), USD with VAT (both columns). The Shipment Details cell fills the table in all three.
- Not part of this change: `tests/Feature/ActivityLog/ActivityLogRouteCoverageTest.php`, `NasFreightsActivityLogTest.php` and `BillItemDescriptionTest.php` have 20 failures with and without these changes (same list, checked by stashing the work). See the known failures memo.

Seen while checking, not changed (outside the request): the print numbers the second and later items from the collection key, so the second item prints as "3." instead of "2." (`print.blade.php`, the "Remaining item rows" loop uses `$i + 2` on `$items->slice(1)`, which keeps keys that start at 1).

## 9. Progress checklist

- [x] Controller: `update()` redirects by `save_action`
- [x] Edit view: flash block
- [x] Edit view: Save button and Update Bill hover text
- [x] Edit view: New Bill link in the top bar, permission check
- [x] Edit view: unsaved-change question on New Bill
- [x] Edit view: double-click guard (edit mode)
- [x] Print: `$hasVat` by amount, Sub-Total inside the VAT block
- [x] Print: `rowspan` and Total Amount top rule
- [x] Tests: edit links, update redirect, print totals
- [x] Pint run, related tests pass
- [x] Browser check of the edit page and of a print with and without VAT
- [x] Plan status and README row updated
