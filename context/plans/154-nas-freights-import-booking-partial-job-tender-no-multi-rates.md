# 154 NAS Freights import booking: partial job, Tender No, several buying and selling rates

Status: Built and tested 2026-12-31 with D1-D7 defaults; 2 local migrations and browser click-through open.
Date: 2026-12-31
Module: NAS Freights (import booking only)
Related: `149-nas-freights-export-booking-partial-job.md` (partial job rules), `110-nas-freights-rfq-form-rates-and-list-status.md` (RFQ rates and Tender No), `102-nas-freights-import-booking-job-number.md`, `065-nas-freights-import-job-bills.md`

## Request

1. Import booking gets the partial job option, like the export booking.
2. On the import booking form, `RFQ/Tender No` becomes `Tender No`, like the RFQ.
3. Import booking gets several Buying Rates like the RFQ, and several Selling Rates the same way.

## Review of current code (caveman-review)

- `freight-import-bookings/_common.blade.php:L116`: 🔵 nit: label says `RFQ/Tender No`; RFQ says `Tender No`. Rename.
- `freight-import-bookings/show.blade.php:L72`: 🔵 nit: same label on the view page. Rename.
- `Concerns/ValidatesShipmentForm.php:L104`: 🔵 nit: no name for `rfq_tender_no`, so an error reads "rfq tender no". Add `tender no`.
- `freight-import-bookings/_script.blade.php:L195`: 🔴 bug risk: any `.buy-rate-row` blanks profit and loss. That is the RFQ rule; limit it to the RFQ form, or the job loses profit as soon as it has company rows.
- `freight-import-bookings/_financial.blade.php:L56`, `L68-74`: 🟡 risk: the `+` button exists on the RFQ only, and Selling Rate has no rows. Add both for the job.
- `database/migrations/2026_12_29_130113_create_nas_freights_rfq_rates_table.php`: 🟡 risk: `rfq_id` is required and there is no job column, so a job cannot own a rate row. Change the table.
- `RfqController.php:L421`: 🔵 nit: `saveRates()` is private and the job needs the same. Move it to `HandlesShipmentForm`.
- `FreightBookingController.php:L222-227`: 🟡 risk: update rewrites cargo, costs and references only. Rate rows must be rewritten there too.
- `FreightBookingController.php:L235`: 🟡 risk: delete does not know partial jobs. Refuse a parent with partials.
- `NasFreightsFreightImportBookingBill.php:L25`: 🟡 risk: an extra bill already prints Job No `{job no}_PJ`, the same text as partial job 1. See D3.
- `NasFreightsFreightBooking.php:L163`: 🔵 nit: the number generator reads `0001_PJ` as 1, so it needs no change. Cover it with a test.

## Decisions (defaults, approved 2026-12-31)

| # | Question | Default |
|---|---|---|
| D1 | Are the company rows **added up** on the job? | **Yes.** The total is the job's Buying Rate or Selling Rate, so profit and loss keep working. The RFQ does not add them up (its rows are competing quotes). If the job must behave exactly like the RFQ, profit and loss show a dash once company rows exist. |
| D2 | Does a partial job copy the Financial Summary amounts? | **No.** Currency and Exchange Rate are copied; rates, commission, D/O charges and other costs start empty. Copying them counts the same profit twice. Export does not copy its transport amount either. |
| D3 | An extra bill of the parent prints Job No `{job no}_PJ`, the same as partial job 1. | **Leave bills as they are.** Two different records can then show the same Job No on a print and in a search. The other choice is a different default suffix for extra bills. |
| D4 | Do the RFQ's company rates go to a job made from that RFQ? | **No**, as today (plan 110, D8). Adding competing quotes would give a wrong total. |
| D5 | A single rate is typed, then `+` is clicked. What happens to the amount? | It moves into the first company row, so nothing typed is lost. |
| D6 | Blue and amber groups like the RFQ? | **Yes** on the job form: blue for buying, amber for selling. Row names stay, so color is not the only sign. |
| D7 | Rename to `Tender No` on the edit and view pages too? | **Yes.** Create and edit share one file. |

## Design

### 1. Tender No

Label only. The column `rfq_tender_no` and the placeholder stay. Changed on the create, edit and view pages.

### 2. Several buying and selling rates

#### Financial Summary on the job form

Without company rows (as today, plus two `+` buttons):

| Description | Amount | Rate | BDT | |
|---|---|---|---|---|
| Buying Rate | input | | value | + |
| Selling Rate | input | | value | + |

With company rows:

| Description | Amount | Rate | BDT | |
|---|---|---|---|---|
| Buying Rate | total, read only | | value | + |
| company, `e.g. Maersk Line` | `e.g. 1000.250` | | value | × |
| company | amount | | value | × |
| Selling Rate | total, read only | | value | + |
| company, `e.g. MSC` | `e.g. 1200.500` | | value | × |

Commission, D/O charges, other costs, Profit and Loss stay as they are.

- Rows use the form's Currency and Exchange Rate. No currency per row.
- Each row input has its own placeholder and `aria-label` ("Buying rate company", "Selling rate amount").
- The total is read only and grey, like Exchange Rate on a BDT job.
- After `+`, focus goes to the new company box. After `×`, focus goes back to that side's `+`.
- Removing the last row makes the single box editable and empty again.
- An error shows under its own row field. `+` and `×` are at least 44px on touch screens (existing style).
- No hint text and no new cards.

#### View page

Company rows are listed under Buying Rate and under Selling Rate, each with its amount and BDT value. The head row shows the total.

#### Data

One table for all rate rows (no new table). Migration on `nas_freights_rfq_rates`:

- `rfq_id` becomes nullable.
- New `freight_booking_id`: nullable, foreign key to `nas_freights_freight_bookings`, cascade on delete.
- `type` is `buy` or `sell` for a job, `buy` or `quote` for an RFQ.

`buy_amount` and `sell_amount` on the job stay. With company rows they hold the totals, so the BDT values, profit and loss, and the current rules need no change. No backfill: existing jobs show the single boxes as today.

#### Server

- `ValidatesFreightImportBooking`: rules for `buy_rates` and `sell_rates` (both name and amount in a row, at most 50 rows). `prepareForValidation()` sets `buy_amount` and `sell_amount` to the row totals, so the posted total is never trusted and a foreign total still requires the Exchange Rate.
- A fully blank row is not saved.
- `NasFreightsFreightBooking::rates()` and `NasFreightsRfqRate::SELL`.
- `FreightBookingController`: save on create and update, load for edit and view, add the rows to the activity log. After a validation error the typed rows come back.

#### Views and scripts

- Job form reuses the row template `rfqs/_buy-rates.blade.php`.
- New `freight-import-bookings/_sell-rates.blade.php` (row template).
- New `freight-import-bookings/_rates-script.blade.php` (rows and totals), loaded before `_script.blade.php`.
- `rfqs/_rates-script.blade.php` is not changed: the RFQ does not total.

### 3. Partial job

#### Rules (same as export)

| Topic | Rule |
|---|---|
| Who | Permission `freight.import-booking.create` |
| Branch | Only a job of the active branch, else 404 |
| Partial of a partial | Refused |
| Number | `{job no}_PJ`, then `_PJ1`, `_PJ2`, after the highest one in use |
| Copied | All job details (dates, parties, status, RFQ link, mode fields, HS codes, currency, exchange rate), cargo rows, LC / TT / CAD / PI / PO numbers |
| Not copied | Bills, expense, money receipts, Financial Summary amounts and rows (D2) |
| After create | The partial opens in edit with a success message (view, without the edit permission) |
| Delete | A parent with partials cannot be deleted. A partial can |

No number change rule is needed: an import job number cannot be edited. No data migration for old numbers: the system is the only source of import job numbers.

#### Screen

| Page | Parent job | Partial job |
|---|---|---|
| View header | `Create Partial Job` button before `Edit`, with a count badge | `Parent {job no}` link |
| Edit header | Same button | Same link |
| View and edit body | List: Job No, Date, Status, view and edit buttons | "This is a partial job of {job no}" |

- Confirm popup: existing partial numbers (first 8, then `+N more`), the next number, "Cargo and LC / TT / CAD / PI / PO numbers are copied. Bills, expense, money receipts and Financial Summary amounts are not copied." On the edit page also "Unsaved changes on this page are not copied."
- After confirm the button is disabled and shows a spinner, so one click makes one job.
- Icons are hidden from screen readers; icon-only buttons have an `aria-label`. The list keeps one line per row and scrolls sideways.
- No new column or button on the import booking list.

#### Data and code

- Migration on `nas_freights_freight_bookings`: `parent_booking_id` (nullable, foreign key to the same table, restrict on delete) and `partial_seq` (nullable small integer), unique together.
- Model: `parent()`, `partials()`, `isPartial()`, `partialNo()`, `nextPartialSeq()`, `createPartial()`. `createPartial()` locks the parent row first.
- Route `POST freight-import-bookings/{freightBooking}/partial`, name `partial.store`; request `StorePartialFreightImportBookingRequest`.
- Controller `storePartial()` in one transaction, activity log `CREATE` with `parent_job`.
- Views `_partial-job-button.blade.php` and `_partial-job-panel.blade.php` in `freight-import-bookings/`. Export files are not touched.

## Not in this plan

- RFQ form and RFQ view. RFQ Selling Rate stays single.
- Export and transport booking.
- Bill, expense and money receipt screens.

## Phase 1: Tender No

- [x] 1.1 Rename the label on the form and the view page
- [x] 1.2 Add the `tender no` error name

## Phase 2: rate data and server

- [x] 2.1 Migration: `rfq_id` nullable, add `freight_booking_id`
- [x] 2.2 Model: job `rates()`, `SELL` type
- [x] 2.3 Move `saveRates()` to `HandlesShipmentForm`
- [x] 2.4 Request rules and totals
- [x] 2.5 Controller: save, load, activity log

## Phase 3: rate screens

- [x] 3.1 `_financial`: `+` on Buying Rate and Selling Rate, sell row template, group colors
- [x] 3.2 Job rates script: add, remove, totals, BDT per row
- [x] 3.3 `_script`: blank profit and loss for company buying rows on the RFQ only
- [x] 3.4 View page: company rows and totals

## Phase 4: partial job data and model

- [x] 4.1 Migration: `parent_booking_id`, `partial_seq`
- [x] 4.2 Model: relations, numbering, `createPartial()`

## Phase 5: partial job screens and rules

- [x] 5.1 Request, route, `storePartial()`
- [x] 5.2 Button with confirm popup on view and edit
- [x] 5.3 Panel and `Parent` link on view and edit
- [x] 5.4 Delete refused for a parent with partials, with the count in the message

## Phase 6: verify

- [x] 6.1 Add the new columns to the hand-built test tables that need them
- [x] 6.2 Tests, label: `Tender No` on create, edit and view
- [x] 6.3 Tests, rates: several rows save and total; BDT values and profit and loss; foreign currency needs the Exchange Rate; name without amount refused (and the reverse); blank row skipped; update and remove all rows; old single-rate job unchanged; job from RFQ has no company rows; RFQ tests still pass
- [x] 6.4 Tests, partial: numbering (`_PJ`, `_PJ1`, after a deleted one); copied and not-copied data; partial of partial refused; other branch 404; no permission 403; delete guard; next normal job number not affected; button and panel render
- [x] 6.5 Run the NAS Freights and Activity Log tests, then Pint on the changed files
- [ ] 6.6 Run the two migrations on the local database (ask first), then click through create, edit, view and delete
