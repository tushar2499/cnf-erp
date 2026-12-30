# 144 — NAS Freights export booking: new Booking/Job No series

**Status:** Implemented 2026-12-30. D1–D3 confirmed as recommended. The migrations ran on the local database.
**Date:** 2026-12-30
**Module:** NAS Freights

## Request

Export booking number: `NF_EX{branch code}-{current year}-{serial}`, serial from `800001`, for example `NF_EXDHK-2026-800001`. The create page shows the next number in `Booking/Job No`.

## Current code (review)

- `NasFreightsFreightExportBooking.php:L190-199`: 🔴 bug: makes `NASEXP{yy}{nnn}` with no branch. Build the new series per branch.
- `NasFreightsFreightExportBooking.php:L207-212`: 🔴 bug: list sort ranks only `NASEXP`, so `NF_EX` numbers would fall to the bottom. Rank `NF_EX` first.
- `freight-export-bookings/create.blade.php:L183-187`: 🟡 risk: field is blank, user cannot see the next number. Show it.
- `FreightExportBookingController.php:L182`: 🟡 risk: no retry when two users save together. `DB::transaction(..., 3)`.

## Decisions (all three: recommended)

| # | Question | Recommended | Other choice |
|---|---|---|---|
| D1 | Head Office branch code is `DK`, not `DHK`. Where does `DHK` come from? | New branch column `export_job_code` (`DHK` for Head Office; blank means branch code). Nothing else changes. | Rename branch code to `DHK`: new `TMS-` and `NAS-L-` numbers restart at `000001` (1227 and 291 use `DK` today). Or keep `DK`: `NF_EXDK-…`. |
| D2 | First DHK number of 2026? | `800379`: continue after `NASEXP26378`. | `800001`: see warning below. |
| D3 | New year? | Serial restarts at `800001`. | Serial keeps running. |

**Warning for D2.** The expense import treats `NF_EXDHK-2026-800038` and `NASEXP26038` as the same job. If new numbers start at `800001`, an expense sheet row for an old job can land on the new job with that number.

Counts and numbers above are from the local database on 2026-12-30.

## Design

### Number

- `NF_EX{code}-{year}-{serial}`, one series per branch per year. Year is the current year.
- Next serial = highest of: `800000`; the highest serial in this series; with D2 recommended, `800000` + the branch's highest `NASEXP{yy}` serial. Then add 1.
- A suffix such as `_PJ1` is ignored when reading serials.
- A typed number is kept as typed and must be unique, as now. A very high typed number in this format moves the series up to it.
- Existing numbers never change.

### Field (create page only)

```
Booking/Job No                 [✎ Edit]
[ NF_EXDHK-2026-800379     (grey)      ]   next number, read only

Booking/Job No                 [↻ Auto]
[ NF_EXDHK-2026-800379                 ]   typed by hand
```

The button sits beside the label, like the page's `+ New` buttons: inside the field it cut the number off. The column is one step wider on create and edit.

- Auto state: the preview is **not sent**. The number is made at save, so two users never get "already taken".
- `Edit` makes the field writable; `Auto` goes back to the preview. Buttons carry text, not only an icon.
- After a validation error, a typed number stays in the typed state.
- The success message names the number actually given, because it can differ from the preview.

The UX data search found no match for an auto-filled field; this layout is general guidance.

## Phases

### Phase 1 — number

- [x] 1.1 Migration and model for `export_job_code` (only with D1 recommended).
- [x] 1.2 Booking model: one method for the preview and for the locked number at save.
- [x] 1.3 Controller `store()`: use the session branch, retry on deadlock, number in the success message.
- [x] 1.4 `jobNumberOrderSql()`: `NF_EX` by year and serial, above `NASEXP`.

### Phase 2 — form

- [x] 2.1 Controller `create()`: pass the next number.
- [x] 2.2 `create.blade.php`: preview field with the `Edit` / `Auto` button.

### Phase 3 — verify

- [x] 3.1 Tests: first number of a year; continue after `NASEXP`; each branch its own series; suffix ignored; typed number kept; create page preview; list order.
- [x] 3.2 Run Pint; check the create page in a browser.

## Phase 4 — convert existing numbers (requested 2026-12-30)

This replaces "Existing numbers never change" above.

`NASEXP26038` becomes `NF_EXDHK-2026-800038`: the last 3 digits and a partial suffix are kept, the year is the booking date's. Other shapes, and a number whose new form is taken, stay. Old numbers are kept in `nas_freights_export_booking_no_changes`, which the rollback uses.

- [x] 4.1 Migration: change log table.
- [x] 4.2 Migration: convert the bookings and their expense copies.
- [x] 4.3 Test, and a dry run on a copy of the local data: 298 of 308 converted, 53 expense copies, rollback restores all.

Open: the booking import compares exact numbers, so uploading an old sheet again after the conversion would create duplicate jobs.

## Phase 5 — no database unique on the number (requested 2026-12-30)

Only the create and edit requests refuse a repeated number. The table's own create migration now makes a plain index; there is no separate migration, so a database built earlier keeps its unique index. The local one no longer has it. Two saves of the same typed number at the same instant are not stopped.

- [x] 5.1 Create migration and test.

## Verification (2026-12-30)

- Four affected test files: 290 pass, 2 fail. The failures are a bill print cargo total and a missing bank settings route; neither file is part of this change.
- Two old tests expected a `FEB-` job number and now expect `NF_EX`.
- Headless Chrome: the whole number shows; `Edit` and `Auto` switch the field and what is sent.
- The new sort SQL runs on the local MySQL.

## Known limit, not changed

The expense import compares only the year and the last 3 digits when a number has no exact match. The same digits in two branches are reported as "matches several bookings", and the digits repeat after 999 jobs.

## Not included

- Edit page: the saved number stays as it is.
- Import booking, transport booking and bill numbers.
- A branch screen field for `export_job_code`.
