# 065 NAS Freights: bills on an import booking/job

Status: In progress (code and tests done; local migration and browser check open)
Date: 2026-12-23
Module: NAS Freights
Related: `061-nas-freights-export-booking-list-bill-amount.md`, `064-nas-freights-import-job-expense.md`

## Goal

An import job gets the same bill options an export job has: bill list, create, edit, view, print, a Bills section on the job, a bill amount column on the job list, and accounting posting.

Differences from export:

- There is one kind of bill. No Customer / Overseas Agent choice. The bill is addressed to the job's customer.
- A job can have many bills. Extra bills are marked the way export marks them ("PB").

## What "like PB" means

In the local export data, a job's first Customer bill has no suffix. Each extra bill has `bill_prefix_ref` = `_PB` and `bill_prefix_job` = `_PJ`, both typed by the user. The print appends them:

- BILL REF NO = the job's party bill ref (or the bill number) + `_PB`
- JOB REF NO = the job number + `_PJ`

Import jobs have no party bill ref field, so an import extra bill prints as `FIB-BILL-2026-0002_PB` and `FIB-0001_PJ`.

Confirmed by the user on 2026-12-23: the prefix marks a partial bill of a job.

## Decisions

| # | Decision | Default | Alternative |
|---|---|---|---|
| D1 | Suffix rule | At most one bill per job may have both Bill Ref and Job No blank. Checked on create and on edit. A partial bill is prefilled with `_PB` / `_PJ`; the user can change them. | |
| D2 | Printed BILL REF NO | Each bill's own number + suffix | Extra bills reuse the first bill's number (`FIB-BILL-2026-0001_PB`) |
| D3 | Storage | New import bill tables. Export tables and code are not touched. | Add a booking type to the export tables |
| D4 | Bill number | `FIB-BILL-YYYY-NNNN` | |
| D5 | Deleting a job | Its bills are deleted too, as its expense is. The confirm message says so and each bill delete is logged. | Block deleting a job that has bills |
| D6 | Accounting | New source "Freight Import — Bill" with Charges and VAT | Leave accounting for later |
| D7 | Overseas agent on print | Not printed. On export it is the CONSIGNEE; on import the customer is the consignee. | Print it under another label |

Not included: dashboard figures (there is no import dashboard), party bill ref/date fields on the import job, changes to export.

## Review of the export bill code being copied

The import copy must not repeat these. Export is not changed by this plan.

`FreightExportBookingBillController.php`

- `L198-322: 🔴 bug:` show, edit, update, print, destroy do not check the bill's branch. A user in another branch can open it by id. Import: check the branch in all five.
- `L222-245: 🔴 bug:` update does not re-check the suffix, so both fields can be blanked or a bill moved to another job. Import: apply D1 on update.
- `L136, L243: 🟡 risk:` `exchange_rate` is trusted when the currency is BDT. Import: force 1.

`freight-export-booking-bills/create.blade.php`

- `L872: 🔴 bug:` clearing the job select leaves the old `#hidBookingId`, so the bill saves to the cleared job. Import: handle `select2:clear`.
- `L891: 🟡 risk:` `loadBookingInfo` has no `.fail()`, so the old job's details stay under the new id. Import: show an error and reset.
- `L932: 🟡 risk:` create does not lock the save button, so a double click can save twice. Import: lock it on create and edit.
- `L615: 🟡 risk:` the remove-row button is an icon with no `aria-label`. Import: add one.
- `L161-341: 🔵 nit:` labels have no `for`. Import: add `for` and `id`.

Other

- `FreightExportBookingController.php:L246-255: 🟡 risk:` deleting a job removes its bills by database cascade with no bill log. Import: D5.
- `❓ q:` there is no confirm route for export bills, so status is always Draft. Import keeps the same column; say if it should be dropped.

## Data

`nas_freights_freight_import_booking_bills`

- `bill_no` (unique), `freight_booking_id` (cascade delete), `branch_id`
- `bill_prefix_ref`, `bill_prefix_job` (100, nullable)
- `bill_date`, `attention`, `designation` (150, nullable), `bank_id` (null on delete)
- `currency` (default BDT), `exchange_rate` (12,4)
- `total_amount`, `total_bdt_amount`, `vat_title`, `vat_amount`, `vat_amount_bdt`
- `status` (default Draft), `remarks`, `created_by`, `updated_by`, timestamps

`nas_freights_freight_import_booking_bill_items`

- `bill_id` (cascade delete), `name`, `note` (500), `amount`, `amount_bdt`, `sort_order`, timestamps

Use short foreign key names (`nf_fib_bills_booking_fk`, `nf_fib_bill_items_bill_fk`).

## Screens

Same Bootstrap theme and layout as the export pages. No new colours or fonts.

**Bill form**

- Left: job search, job details, job expense (only with import expense permission).
- Right: suffix panel, bill date, currency, attention, designation, bank, remarks, items with notes, VAT, grand total. Reuses the saved bill item descriptions and banks.
- The suffix panel shows when the job already has another bill, or this bill has a saved suffix.
- Every input has a placeholder, and fields are written out, not built by a loop.
- Errors appear under their field, linked with `aria-describedby`, with `role="alert"`.
- The job panel shows a spinner while loading and a message if loading fails.
- Edit keeps the two buttons: Save (stay) and Update Bill (go to list).

**Job view and edit pages:** a Bills section with "No bill created yet" or the count, a Create Bill button, and one row per bill (number with suffix under it, date, total with VAT in BDT, status, view/print/edit). Stacks on small screens like export.

**Job list:** a Bill Amount column (BDT, VAT included) next to Expense Amt.

**Print:** a copy of the export customer print. Shipment rows come from the import job:

| Export row | Import source |
|---|---|
| MAWB / B/L NO, DATE | `mbl_mawb_no`, `mbl_mawb_date` |
| HAWB/HBL NO, DATE | `hbl_hawb_no`, `hbl_hawb_date` |
| (none) | `consignment_note_no` and date, Road jobs only |
| EXP NO | `lc_tt_cad_no`, labelled LC/TT/CAD NO |
| INVOICE NO, DATE | `customer_invoice_no`, `customer_invoice_date` |
| S.B. NO, S.B. DATE, EXP DATE, CONSIGNEE | not printed |

Port, commodity, quantity, weights, CBM and containers print as on export. No other rows or labels are added.

## Files

The bill screens get their own controller, as on export. `FreightBookingController` only gets the list column, the Bills section data and the delete handling.

New:

- Three migrations: the two tables and the permissions
- Models `NasFreightsFreightImportBookingBill`, `NasFreightsFreightImportBookingBillItem`
- `FreightImportBookingBillController` and its form requests in `FreightImportBookingBill/`
- Views `freight-import-booking-bills/` (`index`, `create`, `show`, `print`, `_booking-info`, `_booking-expense`) and `freight-import-bookings/_bills`
- `Services/Accounting/Sources/NasFreights/ImportBookingBillSource`

Changed:

- `routes/nas-freights.php`, `PermissionSeeder`, `ActivityLogNameEnum`, `SourceRegistry`, `nas-freights/layouts/app.blade.php`
- `NasFreightsFreightBooking` (`bills()`), `FreightBookingController`
- `freight-import-bookings/` `index`, `show`, `create`

## Progress checklist

### Phase 1: data

- [x] Migrations for the bill and bill item tables
- [x] Permission migration and seeder rows: `freight.import-booking-bill.list|view|create|edit|delete|print`, module "Import Booking Bills"
- [x] Models, bill number generator, `bills()` on the job
- [x] Activity log name for import bills
- [ ] Run the migrations on the local database (ask first)

### Phase 2: save, edit, delete

- [x] Routes, form requests, controller
- [x] D1 suffix rule on create and update
- [x] Branch check on every bill and job lookup
- [x] BDT exchange rate forced to 1, totals and VAT calculated on the server
- [x] Activity log on create, update, delete
- [x] Tests in `FreightImportBookingBillTest`: permissions, branch, suffix rule, totals, delete

### Phase 3: list, form, view

- [x] Bill list with date filters and column search
- [x] Create and edit form with the job search and the fixes from the review
- [x] View page
- [x] Sidebar entry and menu search entry
- [x] Tests for the three pages

### Phase 4: print

- [x] Print view with the row mapping above
- [x] Tests: suffixes, BDT and foreign currency, VAT, bank block

### Phase 5: on the job

- [x] Bills section on the job view and edit pages
- [x] Bill Amount column on the job list
- [x] Job delete removes and logs bills, confirm message updated
- [x] Tests

### Phase 6: accounting

- [x] `ImportBookingBillSource` registered, with Charges and VAT
- [x] Test that a bill appears as an entry with the right amounts and party

### Phase 7: verify

- [x] `vendor/bin/pint --dirty --format agent`
- [x] New tests, `FreightImportBookingTest`, export bill tests and accounting tests pass (compare against the known full-suite failures)
- [ ] Browser check: create two bills on one job, edit, print, delete the job
