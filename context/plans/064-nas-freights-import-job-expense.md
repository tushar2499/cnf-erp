# 064 — Import job expense, made the same way as export

Status: Implemented and tested; browser check open
Date: 2026-12-23
Module: NAS Freights
Related: [061](061-nas-freights-export-booking-list-bill-amount.md)

## Requirement

Freight Import expense must work like Freight Export expense.

1. The import job list shows an Expense button.
2. One job has one expense. The expense has many expense lines.
3. The job list shows the job's total expense amount.

## Review of current code (caveman-review)

- `routes/nas-freights.php:L61-72`: 🔴 gap: import job has no expense route. Export has `/{exportBooking}/expense`.
- `FreightBookingController.php:L84`: 🔴 gap: no Expense button and no expense amount in the list.
- `FreightBookingExpenseController.php:L149`: 🔴 bug: nothing stops a second expense for the same job.
- `FreightExportBookingController.php:L90`: 🟡 risk: expense amount is queried once per row. Import uses one `withSum` instead. Export not changed.
- `FreightExportBookingExpenseController.php:L23,L61`: 🟡 risk: no branch check. Import adds one. Export not changed.
- `FreightExportBookingExpenseController.php:L29`: 🟡 risk: a job with two expense rows shows only the first. Export not changed.

## Design

| Item | Decision |
|------|----------|
| Screen | `freight-import-bookings/{job}/expense`, same form as export: job summary, employee, date, remarks, expense lines, AJAX save, back to the job view |
| One job, one expense | The job page updates the job's expense when it exists and creates it when it does not. The job row is locked while saving |
| Old import expense menu | Removed in Phase 6: menu, search entry, routes, controller, requests and views. The job is the only place to enter import expense |
| Job with several old expenses | View totals them all. The expense page edits the first; links on it open each of the others (`?expense=`) |
| Shared UI | Form and read-only summary move to shared partials used by import and export. Export looks and behaves as before |
| Permissions | No new permission. `freight.import-expense.create` to add, `.edit` to change, `.view` to read. `.list` and `.delete` are dropped from the seeder |
| List column | **Expense Amt**, right aligned, `—` when zero, before Status |
| View and edit job | Expense Details section with every line and both totals |
| Database | No migration. Uses `nas_freights_freight_booking_expenses` with `booking_type = import` |
| Accounting | No change. Approved import expenses are already a voucher source |
| Delete job | The job's import expense is deleted with it, and the confirm dialog says so. Without the old menu it could not be reached |

## Phases

### Phase 1: Data and rules

- [x] `expenses()` relation and `expensePermission()` on the import booking model
- [x] Edit and update requests for the job expense

### Phase 2: Job expense page

- [x] Shared form partial taken from the export expense page
- [x] Import controller, routes and view

### Phase 3: List, view and edit

- [x] Expense button and Expense Amt column in the job list
- [x] Shared summary partial, shown on the job view and edit pages

### Phase 4: Old import expense menu

- [x] No second expense for one job

### Phase 5: Verify

- [x] Feature tests
- [x] Pint
- [x] Review of the diff (caveman-review)

### Phase 6: Remove the old Import Expenses module (added 2026-12-23)

The user asked: import expense is now entered in the job, so the separate module is not needed. It replaces Phase 4.

- [x] Remove menu, search entry, routes, controller, requests, views and the two unused permissions
- [x] Delete the job's expense with the job
- [x] Edit older extra records from the job expense page
- [x] Tests

## Progress checklist

- [x] All phases above ticked
- [ ] Browser check by the user

## Result

- Import booking and activity log tests pass. Failures left in `tests/Feature/NasFreights` and `tests/Feature/ActivityLog`, none in this change: 3 export booking tests, 1 Renata bill print test, and the route coverage test (Chevron import and accounting routes are unclassified).
- Review of the diff (caveman-review):
  - `FreightBookingController.php`, delete: 🟡 risk: an expense already posted to accounting keeps its voucher, as the old delete did.
  - 🟡 risk: an import expense saved earlier without a job is on no screen now. The record stays in the database and in accounting. The local database has none.
  - 🔵 nit: one expense can no longer be deleted on its own, as for export.
  - `freight-import-bookings/show.blade.php`, Financial Summary: ❓ q: profit and loss do not subtract the job expense. Should they?
