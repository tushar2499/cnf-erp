# 153 NAS Freights: Export Job Expense report

Status: built and tested 2026-12-31 with the D1-D5 defaults; local migrations ran. Expense No column removed on request.
Date: 2026-12-31
Module: NAS Freights (export only)
Related: `107-nas-freights-export-expense-import.md`, `149-nas-freights-export-booking-partial-job.md`

## Request

An Export Job Expense report like the Chevron Job Expense report, from the export job expense data.

Chosen on 2026-12-31: **expense lines only**. Export bill amounts are not shown.

## Report

One row per export expense line of the active branch.

| Column | Source |
|---|---|
| SL | row number |
| Branch | branch of the expense |
| Job No | the job's current Booking/Job No; the expense's saved copy when the job was deleted |
| Party Name | the job's customer |
| Expense Date | date of the line |
| Expense By | NAS Freights employee of the expense |
| Expense Category | category of the head |
| Expense Head | head |
| Receiptable | Yes / No |
| Amount | expense amount of the line, BDT |

`—` shows for an empty value.

## Screen

Same page as Chevron Job Expense:

| Part | Rule |
|---|---|
| Filters | From Date, To Date, Job No (search box); Filter, Reset, Print, Export |
| Before a filter | "Select filters above and click Filter." No rows load |
| Date filter | On the line's Expense Date |
| Job No filter | Contains match, so a job's `_PJ` partial jobs are included |
| Job No search | Export jobs of the active branch only, any status, by Job No or customer name |
| Table | Server side, 100 rows, sorted by Job No then Expense Date; search box under each heading; Receiptable is a dropdown |
| Totals | Total in the Amount heading and footer; box with total amount, expense rows, jobs covered. All follow the searches, across all pages |
| Print | New tab, A4 portrait, filters in the header, total and summary |
| Export | CSV, Excel, PDF, Print buttons |
| Menu | Reports > Export Job Expense; also in the menu search |
| Permission | New `freight.report.export-job-expense` |

## UI rules

- Table scrolls both ways, one line per row, heading and footer stay in place.
- Each search box has an example placeholder and an `aria-label`, for example `e.g. NF_EXDHK-2026-800001` for Job No.
- Amounts align right. Receiptable shows the word, not colour alone.
- Print cells wrap. Nothing is cut off.

## Decisions (defaults; change before the yes)

- D1: Export buttons take **all filtered rows**: the page loads every row first, then exports. Chevron's buttons export only the rows on the current page.
- D2: Print applies the column searches and the search box, so its total equals the screen total. Chevron's print ignores them.
- D3: The date search box matches what is shown (`25 Nov 2026`). Chevron's matches only `2026-11-25`.
- D4: Expenses of deleted jobs stay in the report, with the saved job number and no party. The local database has 2 (FBE000001, FBE000002, BDT 22,000).
- D5: Only the active branch, with no "All Branches" choice.

## Findings

- `resources/views/chevron/reports/job-expense.blade.php:L356`: 🟡 risk: server-side table, so export buttons get only the loaded page. Handled for NAS by D1.
- `app/Http/Controllers/Chevron/ReportController.php:L86`: 🟡 risk: print ignores table searches. Handled for NAS by D2.
- `app/Http/Controllers/Chevron/ReportController.php:L30`: 🔵 nit: date search matches the stored format only. Handled for NAS by D3.
- `app/Http/Controllers/Chevron/ReportController.php:L141`: 🔵 nit: job search has no branch filter. NAS filters by branch.
- `app/Http/Controllers/NasFreights/FreightExportBookingController.php:L308`: 🟡 risk: deleting a job leaves its expense behind. Source of the D4 rows. Not changed here.
- `app/Http/Controllers/NasFreights/FreightExportBookingExpenseController.php:L81`: ❓ q: expense branch comes from the session, not the job. No mismatch today. The report uses the expense branch, as Chevron does. Not changed here.
- Data: 152 of 159 export expense lines have a head with no category, so Expense Category is mostly `—`.

No Chevron file and no export expense or bill code changes.

## Design

New export-only files.

| File | Content |
|---|---|
| migration `create_nas_freights_export_job_expense_view` | View `nas_freights_export_job_expense_view`, `SQL SECURITY INVOKER` on MySQL |
| migration `add_export_job_expense_report_permission` | Permission row for NAS Freights, module Reports, order 133 |
| `database/seeders/PermissionSeeder.php` | Same permission |
| `app/Http/Requests/NasFreights/Report/ExportJobExpenseRequest.php` | Permission check |
| `app/Http/Controllers/NasFreights/ExportJobExpenseReportController.php` | `index` (page and table data), `print`, `searchJobs` |
| `routes/nas-freights.php` | `reports/export-job-expense`, `/print`, `/search-jobs` |
| `resources/views/nas-freights/reports/export-job-expense.blade.php` | Copy of the Chevron page |
| `resources/views/nas-freights/reports/export-job-expense-print.blade.php` | Copy of the Chevron print, NAS Freights company name |
| `resources/views/nas-freights/layouts/app.blade.php` | Menu link and menu search entry |

View joins:

- expense lines to expenses, `booking_type = 'export'` only (import shares these tables)
- left join: branch, export booking, customer, expense head, expense category
- left join `nas_freights_employees` for Expense By, not the central `employees` table (ids overlap)

D1 method: on an export click the table switches to "All" rows, exports, then returns to the old page size.

## Phases

### Phase 1: data

- [x] View migration
- [x] Permission migration and seeder line
- [x] Run both migrations on the local database (ask first)

### Phase 2: screen

- [x] Request, controller, routes
- [x] Report page: filters, table, totals, summary
- [x] Export buttons with all rows (D1)
- [x] Menu link and menu search entry

### Phase 3: print

- [x] Print page with the same filters and searches (D2)

### Phase 4: verify

- [x] `tests/Feature/NasFreights/ExportJobExpenseReportTest.php` passes
- [x] `vendor/bin/pint --dirty --format agent`
- [x] Page total equals the database sum of export expense lines for the same filters
- [x] Browser check: page, each export button, print with the longest job number and party name

## Verification (2026-12-31)

- 9 report tests pass. NAS Freights folder: 953 pass, 2 fail (bill print tests in classes already known to fail; not from this plan).
- Browser check on a private SQLite copy of the data: 159 rows, total 19,903,349.34 (same as MySQL), 53 jobs; CSV, Excel, PDF and Print hold all rows.
- Fixed after the browser check, both also present on the Chevron page: the search-box row was exported as a second heading row; the page bar covered the Total footer.
- PDF export is set to landscape so no column is cut.

## Tests

- Without the permission: 403 on page, print and job search.
- No filter: no rows.
- Only export expense lines; no import lines.
- Only the active branch.
- From, To and Job No filters; Job No includes `_PJ` jobs.
- Column search and date search change rows and totals.
- Totals cover all pages.
- Print shows the same rows and total as the table.
- Job search returns only export jobs of the active branch.
- A deleted job's expense shows with its saved number.
- An employee with the same id in the central table does not show as Expense By.
