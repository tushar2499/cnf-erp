# Job expense: approve a Draft

Status: In progress. Option 1 (approve button, dialog, permission, status filter) is built and tested. Open: seed the permission, role permission, click-through with real data
Date: 2026-11-30
Module: Chevron

Related: `010-accounting-job-expense-wip-voucher.md`, `013-accounting-bill-voucher-job-cost.md`, `014-admin-user-activity-log.md`, `015-chevron-bill-receiptable-add-all-branch-expenses.md`.

## How the status changed before this plan

- There is no approve button or action. `JobExpenseController::totals()` (lines 321-329) sets the status on create and update: `Approved` when the sum of the rows' approved amounts is above 0, otherwise `Draft`.
- To approve a Draft today: open **Edit**, type the **Approved Amount** on each row, press **Update**.
- The job expense imports write `Approved` directly.
- A job expense has no `Active` status. The column holds `Draft`, `Submitted` and `Approved`. `Active` belongs to jobs and bills. This plan reads "Draft to Active" as **Draft to Approved**.

Local database on 2026-11-30:

| Fact | Value |
|---|---|
| Approved expenses | 26,111 |
| Draft expenses | 655, all Chittagong, dated 18 to 24 Nov 2026, approved amount 0 |
| Draft expenses with a claimed amount | 653, BDT 17,949,941.41 in total |
| Rows of approved expenses where approved equals claimed | 58,065 of 58,069 |

## Review of the current code

- `JobExpenseController.php:L328: 🟡 risk:` status comes only from the typed approved amount, so create or edit permission is enough to approve. Add an approve action with its own permission.
- `StoreJobExpenseRequest.php:L27` and `UpdateJobExpenseRequest.php:L27`: `🔴 bug:` `rows.*.note` has no length rule; the column is `varchar(255)` and strict mode is on, so a long note fails with a server error. Add `['nullable', 'string', 'max:255']`.
- Same lines: `🟡 risk:` `rows.*.receiptable` is not validated. Add `Rule::in(['Yes', 'No'])`.
- `create.blade.php:L146: 🔴 bug:` rows ignore `old('rows')`, so a validation error discards what was typed. Build the rows from `old('rows')` first.
- `JobExpenseController.php:L175: 🟡 risk:` `update()` never checks `job_id`; `store()` does. Check that the job exists, and require `Active` only when the job changed.
- `JobExpenseController.php:L100` and `L191`: `🟡 risk:` `job_no` comes from the browser and can disagree with `job_id`. Read it from the job.
- `JobExpenseController.php:L47: 🔵 nit:` nothing in this module writes `Submitted`.

## Design

### Rules

- Only a `Draft` expense of the active branch, without a posted voucher, can be approved.
- New permission `cnf.job-expense.approve`.
- Each row's approved amount starts equal to its claimed amount and can be changed. At least one row must be above 0.
- An approved amount above the claim is allowed and marked in the dialog (2 such rows exist).
- Approving does not post a voucher. After approval the expense can be posted, and posting a bill of the job also posts it (plan 013).
- Who approved and when is taken from the activity log. No new database columns.

### Server

| Piece | Change |
|---|---|
| `PermissionSeeder` | add `cnf.job-expense.approve`, module `Job Expenses`, sorting order 25 |
| `ChevronJobExpense` | add `canBeApproved()`: status is `Draft` and `lockReason()` is null |
| `routes/chevron.php` | `GET` and `POST /job-expenses/{jobExpense}/approval` (`approval.show`, `approval.store`) |
| Form requests | `PreviewJobExpenseApprovalRequest`, and `ApproveJobExpenseRequest` extending it: `items.*.id` required and distinct, `items.*.approved_amount` required, numeric, 0 or more |
| `JobExpenseController` | `approvalPreview()` and `approve()`, reusing `guardBranch()`, `totals()`, `activitySnapshot()` and `logActivity()` |
| `JobExpenseActivityEnum` | add `APPROVE = 'Approved job expense'` |
| `ActivityLogRouteCoverageTest` | list `Chevron\JobExpenseController@approve` |

`approve()` runs in one transaction: lock the expense row (the same lock as edit, delete and posting), check it can still be approved, check that the sent row ids are exactly the expense's row ids (an edit in between recreates the rows), save the amounts, recompute the totals and status, write the activity log.

### Screens

- **List, Action column:** an Approve button (`fa-circle-check`, with `title` and `aria-label`) on Draft rows for users with the permission. It never appears together with Post voucher.
- **List, Status column:** add a filter (All, Draft, Approved). Without it the 655 Drafts cannot be picked out of the list. Needs `searchable: true` and a `filterColumn('status', ...)`.
- **View page:** an `Approve` button with a text label in the header.
- **Dialog:** SweetAlert2, in the same flow as Post voucher, in a new `job-expenses/_approve-script.blade.php` used by both pages.
  - Columns: Expense Head, Receiptable, Claimed, Approved (number input with its own label for screen readers).
  - The total updates while typing; the table scrolls sideways on a narrow screen.
  - Cancel has the first focus. The confirm button shows a loader and cannot be pressed twice.
  - Errors stay inside the dialog. Success shows a short message; the list reloads on the same page, the view page reloads.

## Optional: approve many at once

For the Draft backlog. Not part of the first build.

- A checkbox column on Draft rows and an `Approve selected (N)` button.
- Each expense is approved at its claimed amounts, in its own transaction.
- The confirmation shows the number of expenses and the total amount.
- The result lists what was skipped and why. Running it again skips what is already approved.
- The new column changes the list's column order, so check `JobExpenseListColumnOrderTest`.

## Open decision

The create and edit form still lets anyone with create or edit permission type an approved amount, which approves without the new permission. **Default: leave the form as it is.** Until this is closed, the new permission is a convenience and not a control. The alternative is to make the Approved Amount column read-only, on screen and on the server, for users without the permission; the roles must then receive the permission before the change is deployed.

## Not included

- A "back to Draft" button: editing the approved amounts to 0 already does it.
- Use of the `Submitted` status.

## Working tree

The work of plan 015 was still uncommitted when this was built. Both plans change `JobExpenseController.php`, `ChevronJobExpense.php` and `job-expenses/show.blade.php`.

## Rollout

1. `php artisan db:seed --class=PermissionSeeder` (adds only what is missing).
2. Give `cnf.job-expense.approve` to the chosen roles.

## Progress checklist

- [x] Permission, model method, routes, form requests
- [x] `approvalPreview()` and `approve()` with the activity log
- [x] Approve button, dialog, status filter
- [x] `tests/Feature/Chevron/JobExpenseApprovalTest.php`: approve at claim and with changed amounts, all zero, invalid amounts, already approved, changed rows, no permission, other branch, button visibility, status filter, approved expense can be posted
- [x] `vendor/bin/pint --dirty --format agent` and the affected tests (40 passed)
- [x] Headless Chrome check of the dialog with a made-up response, at 1440px and 500px
- [ ] `php artisan db:seed --class=PermissionSeeder` (local, then server)
- [ ] Click-through on the list and view page with real data
- [ ] Role permission given
- [ ] Optional: approve many at once
- [ ] Optional: fix the review findings (note length and lost rows first)
