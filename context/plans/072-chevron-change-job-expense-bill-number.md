# 072 — Chevron: change a wrong Job No, Expense No or Bill No

Status: In progress. Code and tests done 2026-12-26; browser check open.
Date: 2026-12-26
Module: Chevron
Related: `048-chevron-bill-number-fix.md`, `070-chevron-job-type-number-prefixes.md`

## 1. What is wanted

Sometimes a number is generated wrong. On the **edit page only** of a job, a job expense and a bill, the user can
change that number. A number must never be used twice.

A job number can be changed on the **parent job only**. A partial job's number cannot be changed; when the parent's
number changes, every partial job takes it.

```
job      CF_IMDHK-2026-100378      partial: CF_IMDHK-2026-100378_PJ
expense  EXP000123
bill     0015_PB/RPLC/CTG/2026
```

## 2. Review of the code today

- `CtgJobExpenseImportController.php:L389`, `CtgJobExpenseStatementImportController.php:L554`, `DhkJobExpenseImportController.php:L419`, `JobExpenseImportController.php:L353`: 🔴 bug: a job number not found makes a new job. After a number change, an old file makes a second job and repeats its expenses. Turn the old number into the new one first.
- `JobImportController.php:L283`, `CtgJobImportController.php:L674`, `DhkJobImportController.php:L345`, `TransportJobImportController.php:L643`, `BillDetailNewBillRules.php:L226`: 🔴 bug: same, the old number creates the job again. Same fix.
- `ChevronJob.php:L402`, `ChevronJob.php:L282`: 🟡 risk: the next number is highest + 1, so an old number can be given out again. Pass over old numbers.
- `ChevronBill.php:L203`: 🟡 risk: the next bill reads `bill_serial`, not `bill_no`. Save both together, or the next bill repeats the serial.
- `ChevronBill.php:L241`: `seriesTaken` cannot leave out the bill being changed. Add `?int $ignoreId`; same for `nextBillSerial`.
- `ChevronJobExpense.php:L137`, `ChevronJob.php:L402`: 🟡 risk: one typed `109999` moves the series and can fill it. First limited; the limit was removed (D4).
- `BillVoucherService.php:L551`, `JobExpenseVoucherService.php:L145`: 🟡 risk: vouchers keep the number as text. Update that text with the change.
- `BillController.php:L250`: a later job change to another branch or prefix renumbers the bill over a typed number. Kept as is (plan 048).

Already safe: `job_no`, `expense_no` and `bill_no` have unique keys in the database.

## 3. Decisions

These defaults are used unless changed before the build.

| # | Default | Other choice |
|---|---|---|
| D1 | A **Change No** dialog on the edit page, with its own save. | A number field inside the main form |
| D2 | The existing edit permissions (`cnf.job.edit`, `cnf.job-expense.edit`, `cnf.bill.edit`). | A new "change number" permission |
| D3 | **Changed by the user 2026-12-26.** A replaced job number is free for a user to give to another job. Automatic numbering passes over it. An old file then reaches the job that has the number now. | — |
| D4 | **Changed by the user 2026-12-26.** No series limit: any unused number is allowed. The next automatic number goes on after the highest one. | — |
| D5 | A job with posted vouchers can change its number. Voucher text changes, amounts do not. | Refuse |
| D6 | **Confirmed by the user.** Only a parent job can change its number. A partial job, linked or numbered `_PJ`, has no button and the server refuses it. Every partial follows its parent. | — |

A posted bill or expense has no edit page today, so its number cannot be changed. That stays.

## 4. Rules for a new number

Input is trimmed and upper-cased. All checks run again inside the save.

| | Job | Job expense | Bill |
|---|---|---|---|
| Form | `{CF\|TR}_{type}{branch}-{year}-{6 or more digits}` | `EXP` + 6 digits | `{serial}[_suffix]/{prefix}/{branch}/{year}` |
| Must match the record | `CF`/`TR`, job type code, branch code (a job without a type: any type code). `TR` serial starts with `20`. No `_PJ` part. | | Branch part as now |
| Refused as used | Another job's number, also for each partial that follows | Another expense's number | Another bill's `bill_no`; same branch, year, serial and suffix; with no suffix, a serial that is another bill's paper number in that branch |

- Years from `ChevronBill::SERIAL_CONTINUES_FROM` on count as one year, as in `BillNumber::seriesKey()`.
- A bill save writes `bill_no`, `bill_serial`, `bill_suffix` and `bill_year`. `statement_bill_no` does not change, so uploads still know the bill.
- A job change also renames every partial: the linked ones and every job numbered `{old}_PJ…`. A linked one keeps its `_PJ` end, or takes the one of its place under the parent.
- An import that names a partial the ERP does not have yet after the parent's old number gets the new number.

## 5. Screen

Edit pages only: job, job expense, bill.

- A **Change No** button (pencil icon and text) next to the number.
- A Bootstrap dialog: current number as text, one input (**New Job No** / **New Expense No** / **New Bill No**) with an example placeholder, **Cancel**, **Save**. No hint text.
- Save is sent by AJAX. The page does not reload, so unsaved changes on the form stay.
- An error shows under the input (`aria-describedby`, `role="alert"`). The input keeps the text and gets focus.
- While saving, **Save** is disabled and shows a spinner.
- On success the dialog closes, the number changes everywhere on the page, and a short success message shows.
- The dialog sits outside the main form. Enter saves, Esc closes.

## 6. Build

### Phase 1 — Old job numbers

- [x] 1.1 Migration and model `ChevronJobNumberChange`: table `chevron_job_number_changes` (`job_id`, deleted with the job; `old_job_no` unique; `created_by`, `updated_by`; timestamps).
- [x] 1.2 `ChevronJobNumberChange::current($jobNo)`: the job's number today when no job has `$jobNo` and it is an old number; else `$jobNo`. Ignores case and spaces.
- [x] 1.3 `generateJobNo` and `nextPartialSeq` pass over old numbers.

### Phase 2 — Change the number

- [x] 2.1 `app/Services/Chevron/RecordNumberChange.php` with `job()`, `expense()`, `bill()`: transaction, row lock, checks of section 4, save. A unique key error becomes "This number is already used."
- [x] 2.2 Job: rename partials and save each old number. Taking an own old number back removes its row.
- [x] 2.3 In the same service, update `acc_vouchers.source_doc_no`, `narration` and `acc_voucher_lines.narration` of `chevron.%` vouchers. Replace whole numbers only: `…_PJ` contains its parent's number, `10015/…` contains `0015/…`. Cut line narration to 255.
- [x] 2.4 `?int $ignoreId` on `seriesTaken` and `nextBillSerial`.
- [x] 2.5 Form requests `UpdateJobNumberRequest`, `UpdateJobExpenseNumberRequest`, `UpdateBillNumberRequest`: permission and form.
- [x] 2.6 Routes in `routes/chevron.php`: `PATCH /{job}/number`, `/{jobExpense}/number`, `/{bill}/number`, named `number.update`.
- [x] 2.7 Controller actions `updateNumber` with the same branch guard and lock check as `update`. Return JSON.
- [x] 2.8 Activity log for each change: old number and new number.

### Phase 3 — Imports

- [x] 3.1 Job imports pass each job number through `current()`: `JobImport`, `CtgJobImport`, `DhkJobImport`, `TransportJobImport`.
- [x] 3.2 Job expense imports the same: `JobExpenseImport`, `CtgJobExpenseImport`, `CtgJobExpenseStatementImport`, `DhkJobExpenseImport`, `TransportJobExpenseImport`.
- [x] 3.3 Bill imports reach the job by its old number: `BillStatementImport` (job index) and `BillDetailJobFinder`. `BillDetailNewBillRules` needs no change: it registers a job only when the finder knows none.

### Phase 4 — Screen

- [x] 4.1 One dialog partial each in `jobs/`, `job-expenses/`, `bills/` under `resources/views/chevron/cnf/`, and one shared script partial `_change-number-script.blade.php`.
- [x] 4.2 Button and dialog on the three edit forms (`create.blade.php` in edit mode only).

### Phase 5 — Verify

- [x] 5.1 `JobNumberChangeTest`: saves and logs; used number and wrong form refused; any unused number allowed; no permission 403; other branch 404; partials follow; next job passes over old numbers; voucher text of parent and partial stays apart.
- [x] 5.2 `JobExpenseNumberChangeTest`: saves; duplicate and wrong form refused; unused higher number allowed; posted voucher refused.
- [x] 5.3 `BillNumberChangeTest`: serial columns follow; duplicate number, duplicate serial and paper number refused; posted voucher refused; the next new bill does not repeat it.
- [x] 5.4 Import test: after a change, the old file makes no new job and no second expense.
- [x] 5.5 Run the related number, partial job and import tests, then `vendor/bin/pint --dirty`.
- [x] 5.6 Run the new migration locally (done, seen 2026-12-26).
- [ ] 5.7 Check the three dialogs in the browser.

### Phase 6 — Parent job only

- [x] 6.1 `ChevronJob::followsParentNumber()`: linked to a parent, or numbered `_PJ`.
- [x] 6.2 `UpdateJobNumberRequest` and `RecordNumberChange::job()` refuse such a job.
- [x] 6.3 No **Change No** button or dialog on its edit page.
- [x] 6.4 Every partial follows the parent, also a linked one numbered differently.
- [x] 6.5 `ChevronJobNumberChange::current()` also turns `{old}_PJ…` into the new number.
- [x] 6.6 Tests: each kind of partial refused and renamed with its parent; edit pages show the button on the parent only.

### Phase 7 — Only a used number is refused

- [x] 7.1 Remove the series limit for job, job expense and bill.
- [x] 7.2 A user can give another job's old number to a job.
- [x] 7.3 Tests for both.

## 7. Not in this plan

Money receipt numbers, the other two companies, and old activity log entries (they keep the old number).
