# 110 — NAS Freights RFQ: form changes, buy and quote rates, list status

**Status:** Built 2026-12-29 with D1-D8, change 2 included. Tests pass; the rates migration ran locally; click-through open.
**Date:** 2026-12-29
**Module:** NAS Freights, RFQ
**Related:** `058-nas-freights-rfq-master-booking-jobs.md` (the shipment form shared by RFQ and job)

## Request

1. Remove Place of Receipt and Place of Delivery.
2. Common Details order: Shipment Mode dropdown (Sea, Air, Road), Incoterms, Cargo Service Type, then the rest.
3. Remove Customer Invoice No, Customer Invoice Date, Agent Invoice No, Country of Origin.
4. Sea/Air/Road sections: keep the cargo rows only. No header fields, no Container No, no Seal No.
5. LC / TT / CAD also takes PI and PO.
6. "RFQ/Tender No" becomes "Tender No".
7. Financial Summary: a list of buying rates and a separate list of quote rates, each row a typed company name and a rate.
8. RFQ list: three status options as buttons in the Action column.

## Decisions (change before approval if wrong)

| # | Question | Default |
|---|---|---|
| D1 | What do the rate totals do? | Total of buy rows is the Buying Rate. Total of quote rows is shown only. Selling Rate stays typed, so profit and loss work as today. |
| D2 | Export RFQ? | Its short form gets items 1 and 8 only. Items 2 to 7 are about the import RFQ form. |
| D3 | Booking job form? | Unchanged. Only PI and PO appear there too, because the job copies the RFQ's numbers. |
| D4 | Do the removed header fields include Shipping Line, Airline and Transporter? | Yes. |
| D5 | Old values of removed fields? | Kept in the database and still copied to a job. No column is dropped. |
| D6 | Which three statuses? | Pending, Win, Lose. Draft is the starting status. |

## Review of current code (caveman-review)

- `RfqController.php:L309-310`: 🔴 bug: with the inputs gone, `prepareData` writes null over saved places. Delete both lines.
- `HandlesShipmentForm.php:L128,L140`: 🔴 bug: same for invoice, origin and mode header fields. Drop those keys in the RFQ path only; the job still needs the trait as it is.
- `HandlesShipmentForm.php:L229-230`: 🟡 risk: cargo rows are deleted and recreated on update. Hide Container No and Seal No with `d-none`, so saved values are posted back.
- `_script.blade.php:L321`: 🔴 bug: `.fb-mode:checked` finds nothing on a `<select>`. Read the select value.
- `_script.blade.php:L483`: 🟡 risk: mode error is appended to `.mode-switch`, which the RFQ form will not have. Fall through to the normal field path.
- `NasFreightsPaymentRef.php:L21`: 🟡 risk: types are shared with the job. Add `PI`, `PO` here, or a job made from the RFQ fails validation. Column `string(3)` holds them.
- `RfqController.php:L211`: 🟡 risk: `updateStatus` returns `back()`. The list needs a JSON answer.

## Design

### RFQ form (import)

```
Common Details
  Shipment Mode *  | Incoterms        | Cargo Service Type
  Customer                            | Salesperson | Overseas Agent
  POL | POD | ETD | ETA
  Tender No        | LC / TT / CAD / PI / PO No
  Commodity Description               | HS Code
  Remarks
Sea / Air / Road      cargo rows only, for the chosen mode
Financial Summary     (table below)
```

- New partial `rfqs/_common.blade.php`, so the job's `_common` is not filled with conditions. The job's `_common` loses its `$isRfqForm` branches.
- The payment ref and HS code `<template>`s move to `freight-import-bookings/_row-templates.blade.php`, used by both.
- Changing Shipment Mode keeps today's "Change shipment mode?" question.

### Financial Summary (import RFQ)

| Company | Amount | BDT | |
|---|---|---|---|
| **Buying Rates** | | | |
| text, `e.g. Maersk Line` | `e.g. 1000.250` | calculated | × |
| + Add Buying Rate | | | |
| Buying Rate (total, read only) | | | |
| **Quote Rates** | | | |
| text, `e.g. MSC` | `e.g. 1200.500` | calculated | × |
| + Add Quote Rate | | | |
| Quote Rate (total, read only) | | | |
| Selling Rate, Commission, D/O, other costs, Profit, Loss (as today) | | | |

- Rates are in the form's Currency and Exchange Rate. No currency per row.
- Each input has its own `aria-label` and placeholder.
- A row with both boxes empty is not saved. A company without an amount is refused.
- The job gets the total Buying Rate, as today. The rate rows stay on the RFQ.

### Data

One new table `nas_freights_rfq_rates`: `id`, `rfq_id` (cascade delete), `type` (`buy` / `quote`), `company_name` (nullable), `amount` decimal(16,3), timestamps.

- `nas_freights_rfqs.buy_amount` stays the buy total.
- The migration backfills one buy row (no company) for every RFQ that already has a `buy_amount`, so editing it does not clear the total.
- `ValidatesRfq::prepareForValidation()` sets `buy_amount` to the sum of `buy_rates`, so the existing rate, size and BDT rules apply unchanged.

### RFQ view

Same removals and renames as the form, plus the buy and quote rows with their totals. For an import RFQ also hide Shipping Carrier and the Origin column of the cargo table. An export RFQ keeps both.

### RFQ list

Action column: View, Edit, **Pending, Win, Lose**, Delete.

- Status buttons show only with `freight.rfq.edit`. Each is an icon with `title` and `aria-label`; the current status is disabled.
- Click asks to confirm. Lose asks for the Lost Reason in the same popup and requires it.
- Saved by AJAX to the existing `rfqs.update-status`; success message; the table reloads on the same page.

## Phases

### Phase 1 — Data

- [x] Migrations: create `nas_freights_rfq_rates` (`2026_12_29_130113`), then backfill buy rows (`2026_12_29_130114`, deleted by change 2 before it ran).
- [x] Model `NasFreightsRfqRate` and `NasFreightsRfq::rates()`.
- [x] Add `PI`, `PO` to `NasFreightsPaymentRef::types()`.

### Phase 2 — Server

- [x] `ValidatesRfq`: rules for `buy_rates` / `quote_rates`, buy total in `prepareForValidation()`, drop the place rules.
- [x] `RfqController`: stop writing places; keep stored invoice, origin and mode header values (a mode change still clears the old mode's fields, carrier included).
- [x] `RfqController`: save, reload on edit, show and log the rate rows.
- [x] `updateStatus` answers JSON to an AJAX request.

### Phase 3 — RFQ form

- [x] `rfqs/_common.blade.php` and `_row-templates.blade.php`; `create-import` uses them and loses the two place inputs.
- [x] `_modes`, `_sea`, `_air`, `_road`: on the RFQ no mode tabs and no header fields; Container No and Seal No hidden.
- [x] `_script`: read the mode from the dropdown.
- [x] `_financial` with `rfqs/_rates.blade.php` and its script: the two lists, totals and add / remove.
- [x] Label "LC / TT / CAD / PI / PO No" on RFQ and job pages.
- [x] Export form `rfqs/create.blade.php`: remove the two place inputs.

### Phase 4 — View and list

- [x] `rfqs/show` and `_booking-information`: removals, "Tender No", rate rows.
- [x] `_source.blade.php`: remove the two place lines.
- [x] `rfqs/index`: status buttons and popup.

### Phase 5 — Verify

- [x] Add the new table to the test schemas that build RFQ tables.
- [x] Tests: removed inputs absent; update keeps hidden stored values; rates save, total, skip blank rows, refuse company without amount; backfill; PI / PO on RFQ and on the job made from it; status by AJAX, Lose without reason refused; list buttons.
- [x] Update the existing assertions for the removed places and the new label.
- [x] `php artisan test --compact` on `FreightImportBookingTest`, `NasFreightsActivityLogTest`, `CustomerBusinessTypeTest`, `RfqNumberTest`; `vendor/bin/pint --dirty --format agent`.

## Result

- `FreightImportBookingTest`, `NasFreightsActivityLogTest`, `CustomerBusinessTypeTest`, `RfqNumberTest`: 201 pass.
- All of `tests/Feature/NasFreights` and `tests/Feature/ActivityLog`: 925 of 930 pass. The 5 failures are in export booking numbering, two print tests and unclassified Chevron routes.
- RFQ edit, job create and RFQ list pages were run in headless Edge from test data: no script errors, rate totals and mode change correct.
- Not run: the migrations on the local database (needs a yes), so the RFQ pages there fail until they run.

## Change 2 — company rates (2026-12-29)

**Status:** Built 2026-12-29, 202 tests pass, add and remove checked in headless Edge. Replaces D1 and the "Financial Summary (import RFQ)" design above.

### Request

1. Financial Summary looks as it did before plan 110.
2. Company rates are never added up.
3. Company rows present: no single rate for that side. No company rows: one Buying Rate, one Quote Rate.

### Review of current code (caveman-review)

- `_rates-script.blade.php:L64`: 🔴 bug: buy rows are summed into Buying Rate. Stop summing.
- `ValidatesRfq.php:L30`: 🔴 bug: same sum on the server. Set `buy_amount` to null when company rows exist.
- `_rates-script.blade.php:L70`: 🟡 risk: a blank company row is added on load, so the single rate is never the default. Start with none.
- `_buy-rates.blade.php:L3`, `_quote-rates.blade.php:L3`: 🔵 nit: group headings are not in the old layout. Remove.
- `_quote-rates.blade.php:L33`: 🔴 bug: Quote Rate is a total only; it cannot be typed. Make it an input.
- `2026_12_29_130114` backfill: 🔴 bug: turns the single Buying Rate into a company row with no name, which hides the input. Delete it; it has not run.
- `NasFreightsFreightBooking.php:L145`: 🟡 risk: a null Buying Rate counts as 0, so profit is too high. Show a dash when company buy rows exist.

### Layout

No company rows:

| Description | Amount | Rate | BDT | |
|---|---|---|---|---|
| Buying Rate | input | | value | + |
| Quote Rate | input | | value | + |
| Selling Rate, Commission, D/O, other costs, Profit, Loss | as before | | | |

With company buy rows:

| Description | Amount | Rate | BDT | |
|---|---|---|---|---|
| Buying Rate | | | | + |
| company | amount | | value | × |
| company | amount | | value | × |
| Quote Rate | input | | value | + |

- `+` adds a company row (`aria-label` "Add company buying rate" / "Add company quote rate").
- Removing the last company row brings the single input back.
- A company row needs both name and amount.
- The RFQ view follows the same rule, with no totals.

### Data

No new column. Single Buying Rate stays in `buy_amount`. Single Quote Rate is one `quote` row with no company. Company rows are rows with a company.

### Decisions (change before approval if wrong)

| # | Question | Default |
|---|---|---|
| D7 | Profit and loss when company buy rows exist? | Shown as a dash: there is no one buying figure. |
| D8 | Buying Rate of a job made from such an RFQ? | Empty; typed on the job. |

### Phases

#### Phase 6 — Server and data

- [x] Delete the backfill migration and its test.
- [x] `ValidatesRfq`: company name and amount both required in a company row; `buy_amount` null when company rows exist.
- [x] `RfqController`: save and load the single Quote Rate.

#### Phase 7 — Form and view

- [x] `_financial`, `_buy-rates`, `_quote-rates`, `_rates-script`: layout above, no totals, dash for profit and loss.
- [x] `_booking-information`: same rule.

#### Phase 8 — Verify

- [x] Update the rate tests; run the four RFQ test files and Pint.
- [x] Headless browser check: add and remove rows, single input returns.

## Change 3 — Financial Summary lines and rate groups (2026-12-29)

**Status:** Built 2026-12-29, 126 tests pass, checked by screenshot. CSS and row classes; no data or logic change.

### Request

1. A visible line under every row.
2. The Buying Rate and Quote Rate rows stand apart from the others.

### Review (caveman-review)

- `_styles.blade.php:L409`: 🔴 bug: the row line is `#f0f0f0` on a `#f0f2f5` page, so it does not show. Use `#dee2e6`.
- `_financial.blade.php`, `_buy-rates`, `_quote-rates`: 🟡 risk: rate rows carry no class of their own. Add `fin-buy` and `fin-quote`.

### Design

| Group | Rows | Background | Left bar (3px) | Label |
|---|---|---|---|---|
| Buying | Buying Rate and its company rows | `#e7f0fd` | `#1d4ed8` | `#1e3a8a` |
| Quote | Quote Rate and its company rows | `#fdf3dc` | `#b45309` | `#78350f` |

- Blue and amber, because green and red already mean Profit and Loss.
- The row names stay, so the groups do not rely on color alone. Label contrast is above 4.5:1.

### Decision (change before approval if wrong)

| # | Question | Default |
|---|---|---|
| D9 | Where? | The import RFQ form only. The job form and the view pages stay as they are. |

### Phase 9 — Style

- [x] `_styles`: rules under a class that only the RFQ form's summary has.
- [x] `_financial`, `_buy-rates`, `_quote-rates`: add `fin-buy` / `fin-quote`.
- [x] Run `FreightImportBookingTest`; screenshot in headless Edge.

## Change 4 — status popup on the RFQ list (2026-12-29)

**Status:** Built 2026-12-29. No migration. 286 of 287 tests pass (the one failure is unclassified Chevron routes); Win and Lose driven in headless Edge.

### Request

1. A professional way to change an RFQ's status from the list.
2. A popup shows the RFQ's information. Win is chosen there; Lose also asks for the reason.

### Review of current code (caveman-review)

- `RfqController.php:L129`: 🟡 risk: three icon-only buttons; meaning rests on color and icon, and a disabled one only looks faded. Use one button labelled "Status".
- `rfqs/index.blade.php:L333`: 🟡 risk: the confirm popup shows only the RFQ number, so the status is chosen blind. Show the record.
- `UpdateStatusRfqRequest.php`: 🟡 risk, older than this plan: no branch check, so an RFQ of another branch can be changed by its id. Not part of this change.

### Popup

```
Update Status · RFQ260001                         (current status)  ×
---------------------------------------------------------------------
Customer      RFQ Date / Valid Until     Type / Mode     POL → POD
Salesperson   Overseas Agent             Incoterms       Tender No
Cargo rows
Financial Summary (import): buying and quote rates, selling, profit / loss
Booking jobs already made
---------------------------------------------------------------------   <- footer, always in view
New status   ( Pending )  ( Win )  ( Lose )
Lost Reason *  [ select ]                         only for Lose
                                        [ Cancel ]  [ Update Status ]
```

- Bootstrap popup, standard large size; the information scrolls, the footer does not.
- Each status has a name, an icon and a color. "Update Status" is off until the choice differs from the current status.
- A missing Lost Reason is said under the field. The button shows a spinner while saving.
- Saved by AJAX to `rfqs.update-status`; the list reloads on the same page.

### Design

- One new route `GET rfqs/{rfq}/status` returns the popup's information as HTML; needs `freight.rfq.edit`.
- New partial `rfqs/_status-info.blade.php`. For an import RFQ it includes `_booking-information`, so rates follow the same rules as the view page.
- The list's Action column: View, Edit, Status, Delete.

### Decisions (change before approval if wrong)

| # | Question | Default |
|---|---|---|
| D10 | Export RFQ? | Same popup, without the Financial Summary. |
| D11 | What does Win add? | After saving, an import RFQ offers "Create Booking Job" (with the permission to create jobs). |
| D12 | The status bar on the RFQ view page? | Stays as it is. |

### Phase 10 — Popup

- [x] Route, request and `RfqController` method for the information.
- [x] `_status-info` partial and the popup in `rfqs/index`.
- [x] One "Status" button in the Action column.
- [x] Tests: information and permission; Lose without reason; list button. Screenshot in headless Edge.
