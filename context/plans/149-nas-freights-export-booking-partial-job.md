# 149 NAS Freights export job: create a partial job

Status: built and tested 2026-12-30; local migrations and browser check open.
Date: 2026-12-30
Module: NAS Freights (export only)
Related: `072-chevron-change-job-expense-bill-number.md`, `129-chevron-main-branch-partial-job.md`, `144-nas-freights-export-booking-job-number.md`

## Request

Give the export job a `Create Partial Job` option, with almost the same rules as the Chevron job. The partial job takes all current information of its job. The first is numbered `{job no}_PJ`, the next `{job no}_PJ1`, then `_PJ2`.

## Rules (from Chevron)

| Topic | Rule |
|---|---|
| Who | Permission `freight.export-booking.create` |
| Branch | Only a job of the active branch, else 404 (the main-branch rule of plan 129 is Chevron only) |
| Partial of a partial | Refused. A job linked to a parent, or numbered `_PJ`/`-PJ`, is a partial |
| Copied | Every field of the job, containers and packages, all Party Documents |
| Not copied | Bills, expense, money receipts, transport rows and transport amount |
| Number | `_PJ`, `_PJ1`, ... after the highest one already used. A deleted number in the middle is not reused |
| After create | The new partial opens in edit, with a success message |
| Number change | Only on the parent. Its partials are renamed with it. Refused if a new number is already used |
| Party Bill Ref No, Party Invoice No | Jobs of one family (parent and partials) may hold the same value |
| Delete | A parent with partials cannot be deleted. A partial can |
| Normal job number series | Not affected: the generator already ignores the suffix |

## Decisions (defaults; change before the yes)

- D1: Transport rows and transport amount are not copied. They are costs, like the expense.
- D2: Status is copied as it is, as Chevron does.
- D3: A partial's number is read-only, as Chevron does.
- D4: Old `_PJ` jobs without a parent job stay unlinked. They get no button and their number is read-only. The local database has 16 `_PJ` jobs: 2 link, 14 have no parent job.

## Findings

- `app/Models/NasFreights/NasFreightsFreightExportBooking.php:L47`: 🔴 bug risk: `replicate()` would copy `transport_amount` without its rows. Exclude it.
- `app/Http/Requests/NasFreights/FreightExportBooking/ValidatesPartyReferences.php:L28`, `L59`: 🟡 risk: a partial and its parent hold the same ref and invoice numbers, so a later edit of either can be refused. Ignore family ids.
- `app/Http/Controllers/NasFreights/FreightExportBookingController.php:L246`: 🟡 risk: a parent number change leaves its partials on the old number. Rename them in the same transaction.
- `app/Http/Controllers/NasFreights/FreightExportBookingController.php:L272`: 🟡 risk: delete checks money receipts only. Also refuse a parent with partials.
- `app/Http/Controllers/NasFreights/FreightExportBookingController.php:L211`: ❓ q: show and edit do not check the branch today. Left as is; only the new route checks it.

## Design

### Database (2 migrations)

1. `parent_booking_id` (nullable, foreign key to the same table, restrict on delete) and `partial_seq` (nullable small integer), unique together.
2. Data: link existing `_PJ`/`-PJ` jobs to the job of the same branch whose number is the part before the suffix. `partial_seq` = suffix number + 1. No job number changes. Skip a row whose parent is missing or whose sequence is taken.

### Code (export files only, nothing shared with Chevron, import or transport)

- Model: `parent()`, `partials()`, `isPartial()`, `partialNo($seq)`, `nextPartialSeq()`, `createPartial()`. `createPartial()` locks the parent row, replicates the job without its number, link, audit and transport amount fields, then replicates `items`, `partyInvoices` and `documents`.
- Route: `POST /{exportBooking}/partial`, name `partial.store`.
- Request: `StorePartialFreightExportBookingRequest` (permission only).
- Controller: `storePartial()` in one transaction, activity log `CREATE` with `parent_job`.
- Views: `_partial-job-button.blade.php` and `_partial-job-panel.blade.php` in `freight-export-bookings/`, copied from the Chevron ones.

### Screen

| Page | Parent job | Partial job |
|---|---|---|
| View header | `Create Partial Job` button before `Edit`, with a count badge | `Parent {job no}` link |
| Edit header | Same button | Same link; `Booking/Job No` read-only with the hint "Follows the parent job" |
| View body, under job information | List: Job No, Date, Status, view and edit buttons | "This is a partial job of {job no}" |

- Confirm popup: existing partial numbers (first 8, then `+N more`), the next number, "Cargo and Party Documents are copied. Bills, expense, transport and money receipts are not copied." On the edit page also "Unsaved changes on this page are not copied."
- After confirm the button is disabled and shows a spinner, so one click makes one job.
- Icons are hidden from screen readers; icon-only buttons have an `aria-label`. The list table keeps one line per row and scrolls sideways.
- No new column or button on the export job list.

## Phase 1: database and model

- [x] 1.1 Migration: add `parent_booking_id` and `partial_seq`
- [x] 1.2 Migration: link existing partial numbers
- [x] 1.3 Model: relations, partial checks, numbering, `createPartial()`

## Phase 2: create a partial

- [x] 2.1 Request, route, `storePartial()` with activity log
- [x] 2.2 Button partial with confirm popup; add to view and edit pages
- [x] 2.3 Panel partial and `Parent` link; add to view and edit pages

## Phase 3: rules after creation

- [x] 3.1 Family may share Party Bill Ref No and Party Invoice No
- [x] 3.2 Partial number read-only and refused by the update request
- [x] 3.3 Parent number change renames its partials; used number refused
- [x] 3.4 Delete refused for a parent with partials, with the count in the message

## Phase 4: verify

- [x] 4.1 Partial job tests in `FreightExportBookingTest`: numbering (`_PJ`, `_PJ1`, after a deleted one, after unlinked ones); copied and not-copied data; partial of partial refused; other branch 404; no permission 403; family refs; rename; delete; link migration; button and panel render
- [x] 4.2 Add the two columns to the hand-built export booking table of `FreightExportBookingTest`
- [x] 4.3 Run the export tests (392 pass; 1 cargo totals print test failed before this change too), then Pint on the changed files
- [ ] 4.4 Run the two migrations on the local database (ask first), then click through create, edit and delete
