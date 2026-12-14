# Chevron job expense: remove `job_no`, and name the bill's party in the job picker

Status: Implemented and verified (2026-12-14)
Date: 2026-12-14
Module: Chevron
Related: [043-chevron-bill-remove-job-and-party-columns.md](043-chevron-bill-remove-job-and-party-columns.md)

## 1. What is asked

`chevron_job_expenses` keeps its own `job_no`, the same copy that plan 043 removed from bills. Remove the column and read the job number from the expense's job. Also bring the bill entry screen in line with plan 043.

## 2. Local data (28,573 job expenses)

| Check | Expenses |
|---|---|
| Without a job | 0 |
| `job_no` differs from the job's | 0 |

## 3. Decisions

| # | Decision |
|---|---|
| D1 | Job number: from the expense's job. |
| D2 | The removing migration stops before dropping anything, and names the expenses, when an expense holds a job number its job does not give. A blank number does not count. |
| D3 | The expense imports keep their duplicate check on job number + date (+ employee); the number is read from the job. Running a file again must not add rows. |
| D4 | The other copied fields (B/E, invoice, invoice value, B/L) stay. They were not asked about. |
| D5 | Bill entry: the job picker shows and searches the name the bill will print (the job's customer, else the job's party name). Before, it showed the job's party name only. |

## 4. Review findings this plan must cover

- View `chevron_job_expense_view` reads `je.job_no`. Recreate it before the column is dropped. (`chevron_job_expense_vs_bill_view` no longer exists.)
- The expense list searches and sorts `job_no` in `chevron_job_expenses`. Both need the job.
- The expense form posts `job_no` in a hidden field. Remove it; `job_id` is enough.
- `CnfJobController` finds a job's expenses by `job_id` or `job_no`. Use `job_id`.
- Screens that list many expenses must load the job together, not one query per row.

## Progress checklist

### Phase 1: Migration
- [x] 1.1 Stop check (D2), recreate the view, drop the column; `down()` puts it back from the job

### Phase 2: Model and writing
- [x] 2.1 `ChevronJobExpense`: read-only job number, removed from `fillable`
- [x] 2.2 `JobExpenseController` store and update; the activity log still shows the job number
- [x] 2.3 Five expense imports stop writing it; duplicate checks read the job's (D3)

### Phase 3: Reading
- [x] 3.1 Expense list: search and sort on Job No
- [x] 3.2 Expense form, approve dialog, summary report filter
- [x] 3.3 Job expense summary, job delete check, ledger job numbers, accounting source

### Phase 4: Bill entry
- [x] 4.1 Job picker shows and searches the bill's party name (D5)

### Phase 5: Tests and checks
- [x] 5.1 Test schemas lose the column, tests follow
- [x] 5.2 New tests: the migration, list search and sort, imports run twice, job picker
- [x] 5.3 Migration run on the local database, job numbers compared before and after
- [x] 5.4 `vendor/bin/pint --dirty`

Verified: Chevron, Accounting, Audit and ActivityLog tests give 1,412 passed and the same 14 failures as before the change; 2 run-twice tests added afterwards pass on their own. On the local database, job numbers are identical for all 28,573 expenses before, after and through a rollback.

Run twice: the first and Chattogram imports have new tests; the Chattogram statement and transport imports have older ones. The Dhaka test file fails on this machine for two older reasons (the importer calls `/usr/bin/python3`, and the test sheet is two columns behind). With both adjusted for one run, all 12 of its tests passed, run twice included; neither change was kept.
