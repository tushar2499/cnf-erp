# 107 — Export job expense: allow no lines, approved = expense

**Module:** NAS Freights, export booking/job expense
**Status:** Built and tested 2026-12-29 with the D1-D3 defaults. Open: run the migration locally, browser check.

## Request

1. The expense form may be saved with no expense lines. Every saved line can be deleted.
2. Approved Amount is not shown. It is always equal to Expense Amount, until the approval process is built.

## Current problems (caveman-review)

- `UpdateFreightExportBookingExpenseRequest.php:L20`: 🔴 bug: `rows` is `required|min:1`, so zero lines cannot be saved. Use `nullable|array`.
- `_job-form.blade.php:L273`: 🔴 bug: `delRow` refuses to remove the last row. Drop the guard.
- `_job-form.blade.php:L350`: 🔴 bug: a saved expense with zero lines reopens with a blank row. Add the blank row only when nothing is saved yet.
- `FreightExportBookingExpenseController.php:L102`: 🔴 bug: `foreach ($request->rows)` fails on null once zero rows are allowed (the browser sends no `rows` key). Use `input('rows', [])`.
- `FreightExportBookingExpenseController.php:L65,L108`: 🟡 risk: approved amount comes from the browser. Set it from the expense amount on the server.

## Decisions (change before approval if wrong)

| # | Question | Default |
|---|----------|---------|
| D1 | Import job expense too? | No. Export only |
| D2 | Existing export expenses: set approved = expense by migration? (local: 37 lines have approved 0) | Yes |
| D3 | Expense Excel upload: also set approved = expense, ignoring its Approved Amount / Completion columns? | Yes |

`_job-form` and `_job-summary` are shared with import. For D1 = No, export gets its own copies and import is not touched. For D1 = Yes, the shared files are edited instead, with the import controller and request.

## Phase 1 — Save logic

- [x] Request: `rows` becomes `nullable|array`; remove the `approved_amount` rule.
- [x] Controller `update()`: read `input('rows', [])`; line `approved_amount` = `expense_amount`; `total_approved_amount` = total expense; status `Approved` when total > 0, else `Draft`.
- [x] Controller `edit()`: drop `approved_amount` from `existingRows`.
- [x] Zero lines keeps the expense record (same expense number, date, employee, remarks, activity log) with total 0.

## Phase 2 — Screens (export)

- [x] Own form partial `freight-export-bookings/_expense-form.blade.php`: no Total Approved box, Approved column or footer total.
- [x] Any row can be removed, including the last one.
- [x] Empty table shows "No expense lines. Save to keep this job with no expense." (Add Row stays in the header).
- [x] One confirm before saving when saved lines are all removed: "Remove all expense lines?" (added beyond the request, to stop an accidental wipe).
- [x] Own summary partial `freight-export-bookings/_expense-summary.blade.php`: no Approved badge, column or total on the booking page.
- [x] Bill form job expense panel (`freight-export-booking-bills/_booking-expense.blade.php`): remove the Approved column.

## Phase 3 — Existing data and Excel upload (D2, D3)

- [x] Migration `2026_12_29_113718_approve_nas_freights_export_expense_amounts`, export rows only: line approved = expense; header approved total = expense total; status by the same rule as Phase 1.
- [ ] Run that migration locally (only after a yes).
- [x] Expense upload controller: approved = amount; update its tests.

## Phase 4 — Verify

- [x] Tests in `FreightExportBookingTest`: save zero lines over a saved expense; save zero lines on a new job; approved follows expense even when another value is posted; form and booking page show no Approved.
- [x] Run `FreightExportBookingTest`, `NasFreightsActivityLogTest`, `FreightExportBookingExpenseImportTest`; run Pint.
- [x] caveman-review of the diff.

## Effects to know

- Every export expense above 0 becomes `Approved`, so it appears in the accounting posting list. With D2, this includes the old `Draft` ones.
- If an expense already posted to a voucher is later emptied, the voucher stays posted and must be cancelled by hand. The local database has no such voucher.
- The `approved_amount` columns stay for the future approval process.
