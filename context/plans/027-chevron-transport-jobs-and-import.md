# 027 Chevron transport jobs: Job Category, own job number series, Excel import

Status: Implemented and verified on 2026-12-06 (revision 2). The local database is migrated (column `chevron_jobs.job_category` added). The real workbook has not been imported: that is done by hand, jobs first, then expenses
Date: 2026-12-06
Module: Chevron (Jobs, Job Expenses, API imports)
Related: 026-chevron-simple-commission-table.md (same review format), 019-admin-audit-created-by-updated-by.md (`created_by` and `updated_by` are set by every import), 014-admin-user-activity-log.md (every import is logged)

Revision note: revision 1 added "Transport" as a third job type with a "Transport For" select (Import or Export) on the job form. That was too complicated. Revision 2 replaces it: Job Type stays Import or Export, and a new first field, Job Category (Regular or Transport), decides the job number series. The Transport job type, its guard in Settings and the `service_id` direction field of revision 1 are gone.

## 1. What is asked

Chevron now runs transport jobs next to its regular C&F jobs (Excel file `2026.12.05 SMC Other's Transport Job Exp & Information.xlsx`).

1. The job create form asks first whether the job is Regular or Transport. Job Type (Import or Export) stays as it is.
2. The category decides the job number series. Both series are saved in the same `chevron_jobs.job_no` column.
   - Regular (as now): `CF_IMDHK-2026-100001`, `CF_IMCTG-2026-000001`
   - Transport (new): `TR_IMCTG-2026-200001`. `TR` is transport, `IM` is import or export (the Job Type), `CTG` is the branch, `2026` is the year, `200001` is the first serial.
3. A user can create a new transport job in the form.
4. Every job Excel import follows the same model: a `TR_` job number is a transport job, anything else is a regular job.
5. The workbook is uploaded through the import API, with the same preview first, then import, as the existing job imports (`routes/api.php`).

## 2. What the Excel file holds (read on 2026-12-06)

The user described two sheets. The workbook has three; `Sheet1` is empty. The importers find sheets by name.

| Sheet | Header row | Content |
|---|---|---|
| `Sheet1` | none | empty |
| `Transport_Job_D` | 4 | 73 jobs, `TR_IMCTG-2026-200001` to `TR_IMCTG-2026-200073`, no gaps and no repeats. All Type `Import`, Port `CTG`, Customer `SMC ENTERPRISE LTD.`, all job dates in 2026. Only Job No, Job Date, Type, Port and Customer are filled (one row also has Unit, Gross Weight 0, Total Payable 0, Status `Confirmed`). Two blank rows at the end hold only a serial number. |
| `Transport_Statement` | 3 | 163 expense rows over 55 of the 73 jobs (18 jobs have no expense). 181 rows in all; 18 hold only an `SL NO` and are blank. Rows group into 151 expense headers (job + date + transporter) on 141 job + date pairs. Amounts add up to 9,557,360, equal to the sheet's own total in cell `I2`. |

In `Transport_Statement`: `EXP. BY` holds 5 transporters (HAQ TRANSPORT 142 rows, SAHARA TRANSPORT, MAVIS CARRIER, SARKAR TRANSPORT, RISHAN TRANSPORT). `EXPENSE HEAD` holds 3 heads (COVER VEN, DEMURAGE, POLY PURCHASE). `RECEIPTABLE` is YES on every row. Columns `Complition`, `Complition Date`, `M` and `O` are empty or helper formulas (`O` reads `CF_IMCTG-TR_IMCTG-...`) and are ignored.

Checked against the local database:

- No `TR_` job and no `TR_` expense exists yet.
- All 5 transporters exist as central `employees` rows (ids 125, 130, 131, 135, 145). All 3 heads exist in `chevron_expense_heads` (ids 721, 716, 1047). Port `CTG` is `chevron_ports` id 5, branch 6.
- The customer exists as `SMC  ENTERPRISE   LTD.` (id 154), with doubled spaces. The file says `SMC ENTERPRISE LTD.`. The existing job importer compares `lower(trim(name))`, so it would not match. The new importers collapse spaces before comparing.
- Regular serials do not share one start. Existing data: `CF_IMCTG` starts at 000001 (now 2633), `CF_IMDHK` at 100001, `CF_EXDHK` at 110001, `CF_EXCTG` at 800001. The generator takes the highest serial of the prefix plus one, so each series simply continues.

## 3. Review of the code this plan touches (caveman-review)

- `ChevronJob.php` `generateJobNo()`: 🔴 knows only `CF_` and starts every prefix at 1. Add the category: prefix `TR_` and a floor of 200000 for transport.
- `StoreJobRequest.php`, `UpdateJobRequest.php`: 🔴 `goods_name` and `hbi_hawb_no` are required, and `hbi_hawb_no` is unique. A transport job has neither, so the form refuses it. Make both required unless the category is Transport.
- `create.blade.php` HBL/HAWB input: 🔴 has the HTML `required` attribute. Remove it for Transport.
- `create.blade.php` submit script: 🔴 blocks an empty Goods Name. Skip it for Transport.
- `UpdateJobRequest.php`: 🟡 an edit could change the category while the number keeps its `CF_` or `TR_` series. The category is fixed at create: refuse a changed value, and decide required fields from the stored category, not from the posted one.
- `CnfJobController.php` `prepareData()`: 🟡 passes the whole request into `create` and `update`. A posted `job_category` on an edit would be saved. Drop it in `update()`.
- Seven code paths create jobs from a job number: `JobImportController`, `CtgJobImportController`, `DhkJobImportController` and the job-creating step of `JobExpenseImportController`, `CtgJobExpenseImportController`, `CtgJobExpenseStatementImportController`, `DhkJobExpenseImportController`. 🟡 None sets a category, so a `TR_` job would be saved as regular. Set it from the job number in all seven.
- `CtgJobImportController.php`: 🟡 customers are matched on `lower(trim(name))` only. Doubled spaces in a stored name never match (section 2). The transport importer collapses spaces in both the stored name and the file value. The existing importer is not changed.
- `CtgJobImportController.php`: 🔵 a port or job type missing from the lookup is created on the fly. For transport, a typo would add a junk port. The new importers report it and save the field empty.
- `CtgJobExpenseStatementImportController.php`: 🟡 it creates missing jobs, employees and heads, and its job guard allows any job. Do not subclass it for transport; write a stricter controller (section 6.2).
- `ChevronJob.php` `lockForUpdate()->max()`: ❓ the only guard against two users saving at once is the `job_no` unique index. The create action keeps the query and retries once on `UniqueConstraintViolationException`.

## 4. Design: category and job number

### 4.1 Category column

- Migration `2026_12_06_150000_add_job_category_to_chevron_jobs_table`: `chevron_jobs.job_category` string(20), default `regular`, after `job_type_id`. Jobs whose number starts with `TR_` are set to `transport`. A job type row named Transport with code `TR` left by revision 1 is deleted when no job uses it.
- `ChevronJob::CATEGORY_REGULAR`, `CATEGORY_TRANSPORT`, `categories()`, `categoryForJobNo(string)` (a `TR_` prefix, case and spaces ignored, is transport) and `isTransport()`.
- Job Type is not touched: Import and Export only. `service_id` is not used for the category. The importers keep filling `service_id` from the job number as before.

### 4.2 Job number

`ChevronJob::generateJobNo(int $jobTypeId, int $branchId, string $category = 'regular')`:

| | Regular (unchanged) | Transport |
|---|---|---|
| Prefix | `CF_{IM or EX}{branch}-{year}-` | `TR_{IM or EX}{branch}-{year}-` |
| IM or EX | Job Type code | Job Type code |
| Serial | highest serial with that prefix + 1, 6 digits | same, but never below 200001 |
| Series | per type, branch and year | per type, branch and year |

- The first transport job of a prefix in a year gets `200001`. After the file import the highest is `200073`, so the next new job is `TR_IMCTG-2026-200074`. In 2027 it restarts at `TR_IMCTG-2027-200001`, as the regular series restarts.
- The two series never read each other: the `LIKE` patterns start with `CF\_` and `TR\_`. Partial jobs (`parent_job_id` set) are not counted.
- The call in `CnfJobController::store()` stays inside its `DB::transaction()`. A duplicate number triggers one retry.

## 5. Design: the create and edit form (ui-ux-pro-max)

Guidelines used from the skill (`--domain ux`, `--stack laravel`): visible label on every field (no placeholder-only); the most common choice preselected; progressive disclosure, so what does not apply is not asked; repopulate with `old()` after a failed save; keyboard order follows reading order.

```
 Job Header
 Job Category *        Job Type *           Port *
 [ Regular       v ]   [ Import       v ]   [ ...          v ]
 Country of Origin     Job Date *           Status
 [ ...           v ]   [ 2026-12-06     ]   [ Active        v ]
 Remark
 [ ................................................................ ]   (full width)
```

- Job Category is the first field of the Job Header card, a select of Regular and Transport, Regular preselected (the usual case, one decision fewer). It is a Select2 like its neighbours, without the clear button and without a search box, because it has two options and is required.
- Job Type stays as it is. Remark takes the full width of the card so the last row has no gap.
- With Transport chosen, the red star leaves Goods Name and HBL/HAWB No, and the HTML `required` on HBL/HAWB is removed. Switching back restores both. Party name, Port and Job Date stay required for every job.
- On Edit the category shows read-only: a disabled select plus a hidden input that carries the value. The job number never changes on edit, as now.
- Server rules: `StoreJobRequest` accepts `job_category` in (`regular`, `transport`) and refuses anything else, including an empty value, with the message "Choose whether this is a regular job or a transport job."; a request that sends no category (an older client) is a regular job; `goods_name` and `hbi_hawb_no` are required unless Transport. `UpdateJobRequest` refuses a changed category ("The job category cannot be changed after the job is created.") and decides the required fields from the stored category. Errors show in the existing error list at the top of the form.
- Not changed: customs, vessel, charge and tax sections stay on the form for transport jobs. Hiding them is a separate request.

## 6. Design: import API

### 6.1 Existing job imports follow the same model

`JobImportController`, `CtgJobImportController`, `DhkJobImportController` and the four expense importers that create a missing job set `job_category` from the job number with `ChevronJob::categoryForJobNo()`. Their routes, columns, skip rules and responses do not change. A `TR_` number in any of these files is saved as a transport job; a `CF_` number is saved as regular.

### 6.2 New transport imports

Two pairs of routes in `routes/api.php`, inside the existing `chevron` group, behind the same rate limit and `AuthenticateImportRequest` (HTTP Basic login of an active super user). The user uploads the same workbook to both pairs, jobs first.

| Route | Controller | Sheet read |
|---|---|---|
| `POST /api/chevron/jobs/ctg/transport/import/preview` and `.../import` | `Api\Chevron\TransportJobImportController` | `Transport_Job_D` |
| `POST /api/chevron/job-expenses/ctg/transport/import/preview` and `.../import` | `Api\Chevron\TransportJobExpenseImportController` | `Transport_Statement` |

Both controllers are self-contained, modelled on `CtgJobImportController` and `CtgJobExpenseStatementImportController`: file check (xlsx or xls, size cap, zip extension), header row found by name, `preview` writes nothing, `import` repeats the parse and writes in chunked transactions, and the response lists skipped rows by reason (`count` and sample row numbers). A missing sheet gives a clear error naming the sheet. Each `import` writes one activity log entry through `ActivityLogService::logImport()`.

#### Job import (`Transport_Job_D`)

Columns read by header name: Job No, Job Date, Type, Port, Customer, Goods Name, B/E, B/E Date, B/L, Lc, Invoice, M B L/M A W B, Gross Weight, Qty, Unit, Assessable Value, Currency Name, Currency Rate, Invoice Value B D T, Total Payable, Remarks, Status. Only the first five hold data in this file; the rest are read so a later transport file with details works.

Each new job is saved with: branch 6 (CTG), `job_category` `transport`, job type from the job number (`TR_IM` is Import, `TR_EX` is Export), `service_id` from the job number when the services exist, status from the Status column (blank or `Confirmed` is Active, same map as the CTG importer), `created_by` and `updated_by` set to the logged-in user. The import is refused with a clear message when the Import or Export job type is missing.

Rules, in the order they apply:

1. A row with no Job No is ignored. A blank row with only a serial number is ignored without a report.
2. A job number must match `TR_(IM|EX)CTG-<year>-<digits>`. Anything else is skipped as `invalid_job_no`, so a regular number or another branch cannot enter through this route.
3. A job number repeated in the file is imported once; the repeats are reported (`duplicate_in_file`).
4. A job number that already exists in `chevron_jobs` (any branch, case and spaces ignored) is skipped and counted (`existing_jobs`). Chunks are saved in one transaction each and the unique `job_no` index is caught, so a second upload imports nothing and a failed upload can be re-sent.
5. Customer is matched by name with spaces collapsed and case ignored. No match: the name is saved as `party_name` only, with a warning. Port is matched by name or code. No match: the port stays empty, with a warning. No customer or port is created. A Type column that disagrees with the job number gets a warning; the number wins.
6. Dates accept an Excel date or text (`2026-01-03`, `3/1/2026`, `3 Jan 2026`), years 2000 to 2100. A bad date is saved empty with a warning.

Preview response: `summary` (`rows_in_file`, `new_jobs`, `existing_jobs`, `duplicate_in_file`, `invalid_job_no`, `unmatched_customers`, `unmatched_ports`), `skipped_rows`, and `preview` (first 100 rows with `exists` and `warnings`). Import response: `message`, `inserted`, `skipped_existing`, `skipped_rows`.

Expected on the real file against the current database: 73 rows, 73 new, 0 existing, 0 skipped, 0 unmatched.

#### Expense import (`Transport_Statement`)

Columns read by header name: Job NO:, EXP DATE, EXP. BY, EXPENSE HEAD, RECEIPTABLE, AMOUNT, Remarks. Only columns A to L are read, so the formula columns are never touched.

Rows are grouped by job + date + transporter into one `chevron_job_expenses` header with its `chevron_job_expense_items`, the shape the CTG statement importer writes: status `Approved`, approved amount equal to the amount, `expense_no` continuing the `EXP` sequence, `employee_id` from the central `employees` table, `job_id` and `job_no` filled, receiptable `Yes` or `No`, the Remarks text as the item note. The `chevron_expense_head_employees` pairs are added with `insertOrIgnore`, as the statement importer does, so the head is offered to that transporter on the edit form.

The unit of work is the job + date bucket (all transporters of one job on one date). A bucket is imported whole or skipped whole, so a re-upload after a fix never leaves half a day.

Rules:

1. A row with no Job NO, no head and no amount is ignored silently (the 18 blank rows).
2. The job must already exist, in branch 6, with `job_category` `transport`. Else the bucket is skipped: `job_not_found` or `not_transport_job`. Nothing creates a job, so the job file must be imported first.
3. The transporter must match an existing central employee (same name rules as the statement importer: case, dots, spaces). Else `unknown_employee`. The head must match an existing head by name, case and spaces ignored. Else `unknown_expense_head`. Nothing is created.
4. An invalid date is `invalid_date`, a non-numeric amount is `invalid_amount`, a blank head is `missing_expense_head`.
5. A job + date that already has an expense in branch 6 is skipped as existing, whoever the transporter is, which is the guard the statement importer uses. The check is repeated inside the transaction after the `expense_no` counter is locked, so two uploads at the same moment do not duplicate.
6. Any bad row in a bucket skips the whole bucket and is reported with its sheet row.

Preview response: `summary` (`rows_in_file`, `total_groups`, `total_items`, `total_amount`, `job_date_buckets`, `expenses_to_insert`, `existing_expenses`, skipped counts by reason), `skipped_rows`, `preview` (first 100 groups with job, date, transporter, items, total). Import response: `inserted_expenses`, `inserted_items`, `skipped_existing`, `skipped_rows`.

Expected on the real file after the job import: 151 groups, 163 items, total 9,557,360 (matches `I2`), 0 skipped, 0 existing. Before the job import, the preview reports all rows as `job_not_found`.

## 7. Tests

PHPUnit feature tests with small workbooks built in the test (no personal data), following `CtgJobImportTest` and `CtgJobExpenseStatementImportTest`.

- `TransportJobNumberTest`: first transport job is `TR_IMCTG-<year>-200001`, next continues after the highest; Export type has its own series; branch code in the prefix; regular and transport series never read each other; regular numbering unchanged and without a floor; new year restarts; a low transport serial never pulls the series under 200001; partial jobs are not counted; `categoryForJobNo()` and `isTransport()`; the migration adds the column, backfills `TR_` jobs and removes an unused revision 1 Transport job type but keeps a used one.
- `TransportJobFormTest`: create form shows Job Category before Job Type with Regular chosen and Job Type unchanged; category limited to two values when sent, and a job sent without one is regular; Transport needs no goods name or HAWB but still needs customer, port and date; Regular still needs both; store creates `CF_` and `TR_` numbers with the right category and job type and keeps separate serials; the retry on a duplicate number and a second duplicate not hidden; an edit cannot change the category, decides required fields from the stored category and never writes the category; edit page locks the category with a hidden input.
- `TransportJobImportTest`: preview writes nothing and returns the counts; import saves category, job type, service, branch, customer match with doubled spaces and status; a second upload inserts 0; invalid number, repeated number, existing number, blank rows; a missing sheet; refused without the Import and Export job types; works without the services; activity log entry.
- `TransportJobExpenseImportTest`: preview counts and total; import writes headers, items, head-employee pairs, `Approved`; a second upload inserts 0; each skip reason skips the whole bucket; a regular job number in the file is skipped as `not_transport_job`; activity log entry.
- `CtgJobImportTest`, `DhkJobImportTest`, `CtgJobExpenseStatementImportTest`: one test each that a `CF_` number is saved as regular and a `TR_` number as transport (their test tables got the new column).

## 8. Not in this plan

- A Job Category column or filter in the job list.
- Hiding customs, vessel, charge and tax sections for transport jobs.
- Transport reports, bills or a separate list.
- Changing the category of a job that exists.
- Changes to the existing importers' routes, columns, skip rules or the regular numbering.
- Import of Dhaka transport files (the new importers are fixed to Chittagong, like the existing CTG ones).

## 9. Decisions (defaults applied)

1. The category is a column on `chevron_jobs`, not a job type and not `service_id`. Job Type stays Import or Export.
2. Regular is preselected on the form; the category cannot change after the job is created.
3. The transport serial restarts at 200001 each year, per job type and branch, like the regular series. The regular series has no floor, because the existing prefixes start at different numbers.
4. Any importer that creates a job sets the category from the job number prefix.
5. Imported transport expenses are `Approved`, not posted; the accountant posts them from the list, as with the CTG statement import.
6. The new importers never create customers, ports, employees or heads; unknown values are reported. This file needs none.
7. Two upload pairs (jobs, then expenses), not one combined call.

## 10. Progress checklist

Phase 1: category and number
- [x] Migration adds `chevron_jobs.job_category`, backfills `TR_` jobs
- [x] `ChevronJob` category constants, `categoryForJobNo()`, `isTransport()`, `generateJobNo()` with the transport series, retry on a duplicate
- [x] `TransportJobNumberTest` passes

Phase 2: form
- [x] Job Category first in the Job Header, Job Type unchanged, Remark full width
- [x] Goods Name and HBL/HAWB not required for Transport (view, script, `StoreJobRequest`, `UpdateJobRequest`)
- [x] Edit page: category read-only, never changed by an update
- [x] `TransportJobFormTest` passes
- [x] Headless browser check of the form (create, edit, switching category, validation)

Phase 3: job imports
- [x] All seven job-creating importers set the category from the job number
- [x] `TransportJobImportController` (preview and import) and its two routes
- [x] `TransportJobImportTest` passes; category tests in the existing importer tests pass
- [x] Preview run on the real file shows 73 new jobs, nothing skipped

Phase 4: expense import
- [x] `TransportJobExpenseImportController` (preview and import) and its two routes
- [x] `TransportJobExpenseImportTest` passes
- [x] Preview run on the real file, after the job import inside a rolled-back transaction, shows 151 groups, 163 items, 9,557,360

Phase 5: finish
- [x] `vendor/bin/pint --dirty --format agent` clean
- [x] Related existing tests still pass or fail as before (section 11)
- [x] Index in `README.md` updated, status set

## 11. Result (2026-12-06, revision 2)

- Tests: `TransportJobNumberTest` (16), `TransportJobFormTest` (19), `TransportJobImportTest` (16), `TransportJobExpenseImportTest` (19) pass, and so do the three category tests added to `CtgJobImportTest`, `DhkJobImportTest` and `CtgJobExpenseStatementImportTest`.
- Test helpers: `tests/CreatesChevronTransportSchema.php` (tables and lookup rows, a MySQL-style `LIKE` and `SUBSTRING_INDEX` for SQLite) and the four route entries in `ActivityLogRouteCoverageTest`.
- Full suite: 72 failures, the same classes and counts as before this work (BillItemDescription 19, DhkJobExpenseImport 10, EmployeeImport 9, Profile 5, the Auth classes, ImportRouteSecurity 4, and single failures in FreightExportBooking, CustomerBillPrintFormat, Example, SettingsRolePermission, MoneyReceipt, ActivityLogRouteCoverage). `ActivityLogRouteCoverageTest` fails on routes of two other controllers, not on the four new ones. The one failure this work caused on the way (`ChevronTransactionAuditTest` posts the job form with no category) is why a missing category means a regular job.
- Real workbook, run against the local database inside a transaction that was rolled back (nothing kept):
  - Job preview: 73 rows, 73 new, 0 existing, 0 skipped, 0 unmatched customers or ports (customer id 154 matched despite the doubled spaces; port id 5).
  - Expense preview before the job import: all 163 rows `job_not_found`, as designed.
  - After the job import: 73 jobs with category `transport`, job type Import, service Import, branch 6. Expense preview: 151 groups, 163 items, total 9,557,360, 141 job + date buckets, 0 skipped. Expense numbers `EXP027762` to `EXP027912`; the five transporters and three heads all matched.
  - A second run of both imports inserted nothing (73 and 151 skipped as existing). The next new transport job would be `TR_IMCTG-2026-200074`.
- Headless Chrome check of the form on rendered pages: Job Category is the first field and shows Regular; it has no clear button; Job Type lists Export and Import only; Remark spans the full card width; Regular without goods is blocked with the inline error; choosing Transport removes the stars and the HAWB `required` and lets the save through; switching back restores both; the edit pages of a transport job and a regular job show the category read-only and post the category and job type.
- Order to run: `POST /api/chevron/jobs/ctg/transport/import/preview`, then `.../import`, then `POST /api/chevron/job-expenses/ctg/transport/import/preview`, then `.../import`, each with the same file in the `file` field.
