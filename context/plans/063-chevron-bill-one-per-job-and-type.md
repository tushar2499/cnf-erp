# 063 — One bill per job and bill type (Chevron)

Status: Implemented and tested 2026-12-23; browser check open
Date: 2026-12-23
Module: Chevron
Related: `040-chevron-bill-job-print-header-fields.md`, `046-chevron-bill-details-workbook-upload.md`, `048-chevron-bill-number-by-party-and-job-branch.md`

## Rule

A job can have one bill of each bill type. `job + bill type` is unique. Example: one job may have one C&F bill and one Transport bill, but not two C&F bills.

## Current data (local, 2026-12-23)

- 4,349 bills: 3,551 C&F, 798 Transport. Every bill has a job.
- 2 jobs already have two C&F bills, all four imported from paper:
  - `CF_IMCTG-2026-002236`: `2685/APL/CTG/2026`, `3035/APL/CTG/2026`
  - `CF_IMCTG-2026-002414`: `3111/BAT/CTG/2026`, `3111_PB1/BAT/CTG/2026`

## Review (caveman-review)

- `app/Http/Controllers/Chevron/BillController.php:L167-188`: 🔴 bug: `store()` never checks for a bill with the same `job_id` and `bill_type`. Validate in the form request.
- `app/Http/Controllers/Chevron/BillController.php:L217-272`: 🔴 bug: `update()` can move a bill onto a job and type already billed. Same validation when job or type changes.
- `app/Http/Requests/Chevron/Bill/StoreBillRequest.php:L26`: 🟡 risk: `bill_type` is only `required`, so any text passes and avoids the rule. Add `Rule::in(ChevronBill::billTypes())`.
- `resources/views/chevron/cnf/bills/create.blade.php:L56-63`: 🟡 risk: every type is offered for a billed job; the user learns only after filling the whole bill. Disable taken types.
- `resources/views/chevron/cnf/bills/create.blade.php:L23`: 🔵 nit: errors show only at the top. Add an inline error under Bill Type.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L1238`: 🟡 risk: a double click submits twice; with the rule the user would see "already billed" for their own save. Disable Save on a valid submit.
- `app/Http/Controllers/Api/Chevron/BillStatementImportController.php:L350`: ❓ q: two statement rows of one job and type both import. See D1.
- `app/Services/Chevron/BillDetails/BillDetailNewBillRules.php:L194`: ❓ q: same job and type is allowed when the amount differs. See D1.

## Decisions (recommended defaults)

| # | Question | Default |
|---|----------|---------|
| D1 | Do the two bill imports follow the rule? | No. The rule applies to the bill screen (create and edit). Imports record bills already issued on paper, including part bills. If yes, both imports skip the row with the reason "job already billed for this type". |
| D2 | Which types? | All four: C&F, Transport, Advance, Others. So one Advance and one Others bill per job. |
| D3 | The 2 existing doubles? | Kept. They can be edited and saved while job and type stay the same. |
| D4 | Where is the rule? | In the form requests only. No database key, no row lock, no migration. Two saves in the same instant can both pass. |
| D5 | Across branches? | Yes. A bill made by the main branch also blocks the job's own branch. |

## Phase 1 — Request validation

No check in the controller, no row lock, no database key.

- `StoreBillRequest`: `bill_type` is `bail`, `required`, `Rule::in(ChevronBill::billTypes())`, then `oneBillPerJobType()`, which returns `Rule::unique(ChevronBill::class, 'bill_type')->where('job_id', ...)`.
- `UpdateBillRequest` overrides `oneBillPerJobType()`: no check when job and type are the saved ones.
- Message: `This job already has a :input bill. Choose another bill type or edit that bill.`

- [x] 1.1 Add the rule and message to `StoreBillRequest`.
- [x] 1.2 Override it in `UpdateBillRequest`.

## Phase 2 — Bill form

No new route. `jobHeader()` already receives `job_id` and `bill_id` on every job choice and on page load.

- Add `billed` to its JSON: `{ "C&F": { "bill_no": "...", "url": "..." } }`. `url` is null when the user or branch may not open that bill. The script ignores the edited bill's saved job and type, as the request rule does.
- Option of a taken type: disabled, text `C&F — already billed`.
- Note under Bill Type (`#billTypeNote`): `Already billed: C&F (2685/APL/CTG/2026)`, the number linking to the bill in a new tab. `aria-live="polite"`; the select points to it with `aria-describedby`.
- If the chosen type becomes taken after a job change, clear the choice (a disabled option is not submitted).
- No job, or another job: reset the options and the note first.
- Server error: `is-invalid` and `invalid-feedback` on the select, and focus it. Typed rows already come back through `old('rows')`.
- Save: after the existing checks pass, disable the button and show a spinner.

If the header request fails, the options stay enabled and the request rule still applies.

- [x] 2.1 Add `billed` to `jobHeader()`.
- [x] 2.2 Disable taken types and show the note (`_scripts.blade.php`, `create.blade.php`).
- [x] 2.3 Inline error under Bill Type.
- [x] 2.4 Disable Save while submitting.

## Phase 3 — Tests

New `tests/Feature/Chevron/BillOnePerJobTypeTest.php`:

- second bill of the same job and type is rejected and not saved
- same job with another type, and another job with the same type, are allowed
- edit cannot move a bill onto a taken job and type
- an existing double can be edited without changing job or type
- a bill of another branch on the job also blocks
- after the bill is deleted, the type is free again
- unknown bill type is rejected
- `jobHeader` lists the billed types

- [x] 3.1 Write the tests and run the new file.
- [x] 3.2 Run `tests/Feature/Chevron`, `tests/Feature/Accounting/BillVoucherTest.php` and `tests/Feature/Audit/ChevronTransactionAuditTest.php`. Fix fixtures that save two bills of one job and type.
- [x] 3.3 Run `vendor/bin/pint --dirty --format agent`.
- [ ] 3.4 Check the form in the browser: create, edit, job change, failed save.

## Progress checklist

The task boxes under each phase are the checklist.
