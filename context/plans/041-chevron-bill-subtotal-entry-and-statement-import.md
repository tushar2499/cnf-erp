# Chevron bill: sub total only entry, and bill statement import by API

Status: Implemented and verified (2026-12-14)
Date: 2026-12-14
Module: Chevron
Related: [034-chevron-customer-code-and-bill-number.md](034-chevron-customer-code-and-bill-number.md), [035-chevron-customer-bill-print-formats.md](035-chevron-customer-bill-print-formats.md), [021-accounting-customer-ledgers-from-excel.md](021-accounting-customer-ledgers-from-excel.md), [027-chevron-transport-jobs-and-import.md](027-chevron-transport-jobs-and-import.md)

## 1. What is asked

1. On bill create and edit, allow a bill to be entered by its sub total only.
2. Upload the CNF statement workbook by API, with one preview route and one import route, like the job expense imports. Only the sheets `CTG`, `DK` and `Other_Transport` are read.
3. The import takes its money from the `NET Bill Amount` column only.

## 2. Security: fix first

`routes/api.php:24` has no `import.auth`. Commit `cdff0d9` (2026-12-03) removed it. Every import route can be called by anyone who can reach the server, with no login, and each one writes data in bulk. `ImportRouteSecurityTest` fails today (4 failed, 4 passed).

The fix is to put `'import.auth'` back on the route group. After that, every import call needs the HTTP Basic login of an active super user.

## 3. Part A: sub total only entry

### Behaviour

A bill can be saved with **no bill item**, only a sub total. No row is stored in `chevron_bill_items`. No new column and no mode switch: the **Sub Total** field in Summary works like this.

| Bill items on the form | Sub Total field |
|---|---|
| None | Typed by the user |
| One or more | Read only, the sum of the rows (as today) |

- Commission, deductions, advance and due work on the sub total as they do now.
- Edit of a bill without rows shows the saved sub total, ready to change.
- Adding a row (by **Add Row**, a job expense or customer charges) makes the field read only again, and the rows win.

### Server

- `StoreBillRequest`: `rows` is no longer required. When every posted row is blank, `rows` becomes empty. `UpdateBillRequest` inherits this.
- With no rows, `sub_total` is required and greater than 0. Error: "Add a bill item or enter the sub total."
- `BillController::prepareData()`: take the typed `sub_total` when there are no rows. With rows, keep adding them up; the browser's sub total is not trusted.
- `store()` and `update()`: pass an empty array to `saveItems()` when no `rows` are posted.

### UI rules (ui-ux-pro-max: form labels, error near field, keyboard access)

- The field keeps its visible label. When it can be typed in, it looks like an input, has a placeholder and `inputmode="decimal"`.
- The error shows under the field and is tied to it with `aria-describedby`.
- Removing the last row sets the field to 0, so an old total is not saved by mistake.
- The empty items message reads: "No bill items. Use Add Row, add from Job Expenses, or type the Sub Total in Summary."
- The totals and the bottom bar update as the amount is typed.

### What must also change for a bill without rows

| Place | Today | Change |
|---|---|---|
| Voucher posting, `BillVoucherService::total()` | Blocked: "The charge rows add up to 0.00 but the sub total is ..." | With no rows, use `sub_total`. Bills with rows are checked as before |
| Job Bill report, view `chevron_job_bill_view` | Starts from item rows, so the bill is **missing** | New migration: start from bills; a bill without rows gives one line with `bill_amount` = sub total and empty head |
| Prints and show page | Totals come from the saved bill; no particulars line | No line is added. In BAT, Nevian and Reckitt, part totals are added from rows, so they show the sub total instead of zero |

## 4. Part B: what is in the workbook

File measured: `2026_12_08_CNF Statement_Latest File.xlsx`. Data is in Excel tables with the header on row 5. Rows after the table hold totals and scratch figures.

| Sheet | Rows with a bill number | Bills (grouped by Bill Number) | ERP branch |
|---|---|---|---|
| CTG | 3,749 | 3,616 | CTG |
| DK | 554 | 553 | DK |
| Other_Transport | 40 | 40 | CTG |
| Total | 4,343 | 4,209 | |

Rows with a job number and no bill number are jobs not billed yet. They are ignored.

Facts that decide the design:

1. **One bill can be on several rows.** 116 bills have an `IMPORT` row and an `IMPORT_C&F_Transport` row. Some bills have two rows of the same type, split into a paid part and a due part (the cell formulas show it, for example `=297534.68-2747.8` and `=92534.68-89786.88`). The `NET Bill Amount` of all rows of one bill must be **added together**.
2. `NET Bill Amount = Gross - Income tax - TDS - VDS - Advance`. It already has tax and advance taken off.
3. **Job numbers differ from the ERP's** but map exactly (table below).
4. **The importer cell starts with the ledger code** (`0102040024_...`). That code is the ERP ledger code, and matches 4,341 of 4,343 rows to one customer.
5. **The billed customer is not always the job's customer** (207 rows). Example: export bills are billed to NAS Freights while the job's party is the exporter. The workbook's customer is the one to bill.
6. Some dates are text (`29-11-2026`, `01/12/2026`, `07.02.2026`, `N/A`), all day first.

### Job number mapping

| Sheet and type | Excel | ERP `job_no` |
|---|---|---|
| CTG import | `2025/0001` | `CF_IMCTG-2025-000001` |
| CTG export | `2026/8001` | `CF_EXCTG-2026-800001` (800000 + number - 8000) |
| DK import | `2026/100001` | `CF_IMDHK-2026-100001` |
| DK export | `2026/110001` | `CF_EXDHK-2026-110001` |
| Other_Transport | `2026/200001` | `TR_IMCTG-2026-200001` |

A `_PJ`, `_PJ1` suffix is kept. Compare the parsed parts (number as an integer), not the text.

### Expected result

Measured against the local dump of 2026-12-08:

| Result | CTG | DK | Other_Transport |
|---|---|---|---|
| Will import | 3,430 | 383 | 40 |
| Net amount zero or below, or empty | 173 | 46 | 0 |
| Job not found | 11 | 123 | 0 |
| Customer not found | 1 | 1 | 0 |
| No bill date | 1 | 0 | 0 |

Total: 3,853 to import, 356 skipped. Of the 219 net amount skips, 97 have no gross amount either, 90 net to exactly zero and 32 are negative. Most DK job skips are jobs the ERP does not have yet: the dump ends at `100276` (import) and `110098` (export), the statement goes to `100336` and `110167`. The DK job import has to run before this one.

## 5. Part B: the import

### Routes

In `routes/api.php`, under `chevron`, behind `throttle:60,1` and `import.auth`:

```
POST /api/chevron/bills/import/preview   -> BillStatementImportController@preview
POST /api/chevron/bills/import           -> BillStatementImportController@import
```

Multipart field `file`. Same shape as `CtgJobExpenseStatementImportController`: preview writes nothing and returns `summary`, `skipped_rows` (reason, count, sample `Sheet!row`) and the first 100 bills; import returns counts and writes an activity log entry. A missing sheet is a 422.

### Reading

- Load only the three sheets, columns A to AL, values only. Use the cached value of formula cells (the table formulas cannot be calculated on load).
- Find the header row by the cells `Job Number` and `Bill Number`; find every column by header name.

### Matching

| Item | Rule | Not found |
|---|---|---|
| Job | Mapping table in section 4. Never created. A partial job is not attached to its parent. | skip `job_not_found` |
| Customer | First 10 digits of Importer Name, `acc_accounts.code`, `acc_party_ledgers` (Chevron, customer). No matching by name. Nothing created. | skip `customer_not_found` |
| Branch | By branch code: CTG sheet and Other_Transport to `CTG`, DK sheet to `DK` | |

### Fields

| ERP `chevron_bills` | From |
|---|---|
| `bill_no` | Excel Bill Number, unchanged. `bill_serial` stays empty, so the ERP's own series is not touched |
| `bill_date` | Bill Date |
| `bill_type` | `Transport` when every row of the bill is a transport row, else `C&F` |
| `job_id`, `job_no` | matched job |
| `customer_id`, `party_name`, `party_address` | matched customer |
| print header fields | `BillHeaderFields::copyFromJob()`; a filled Excel cell wins for LC Number, HBL/MAWB (`bl_no`), B/E No and Date, Description of Goods |
| `sub_total`, `total_payable`, `net_payable`, `due_amount` | **NET Bill Amount**, added over the rows of the bill |
| `commission_on`, `commission_amount` | `FIXED`, 0 |
| `income_tax_cnf_com`, `less_customs_duty_tax`, `advance_amount` | 0 |
| `status` | `Active` |
| `remarks` | Remarks, as text |

Items: **none**. The bill is saved with the sub total only, as in Part A. So Part A, including the report view and voucher changes, is built first.

No other money column is read: Gross, Commission, Income Tax, TDS, VDS, Advance, Deduction Amount and Payment Amount are all ignored.

### Safe to upload again

- A `bill_no` that already exists is skipped (`bill_exists`). It is never updated, so later edits in the workbook are not picked up.
- A job that already has a bill made in the ERP (one with a `bill_serial`) is skipped (`job_billed_in_erp`).
- Save in chunks of 200 bills, one transaction each, and check `bill_no` again inside it.

### Needed with it

**Keep the billed customer on edit.** `BillController::reserveAdvance()` sets the customer from the job on every save, which would move an imported bill to the wrong customer. When the job is unchanged, keep the bill's saved customer, in `reserveAdvance()` and `advanceInfo()`.

The import posts no voucher.

## 6. Not in this plan: payments

The import creates no money receipt. Every imported bill shows its full net amount as due, including **2,592 bills the workbook marks PAID**. Due lists and customer balances will be too high until the payments are entered. A payment import can be planned later if wanted.

## 7. Review of the code this plan touches

Written with `caveman-review`.

- `routes/api.php:L24`: 🔴 bug: import routes have no login. Add `import.auth` back to the group.
- `BillController.php:L706-732`: 🔴 bug for imported bills: `resolveCustomer($job)` overwrites `customer_id` on every update. Keep the saved customer when the job is unchanged.
- `BillController.php:L302-328`: 🟡 risk: `advanceInfo()` shows the job customer's advance, not the billed customer's. Use the same helper.
- `StoreBillRequest.php:L36,L56-64`: `rows` is `required|min:1` and an `after()` check demands an item. Replace both with the "item or sub total" rule.
- `BillController.php:L122,L189`: 🔴 bug if missed: `saveItems($bill, $request->rows)` gets `null` with no rows and fails. Pass `$request->input('rows', [])`.
- `BillVoucherService.php:L375-378`: 🔴 bug if missed: a bill without rows can never be posted.
- View `chevron_job_bill_view`: 🔴 bug if missed: `INNER JOIN` from items hides the bill from the report.
- `_scripts.blade.php:L1190-1195,L1428`: submit is blocked without an item, and `recalcAll()` overwrites the sub total with the row sum. Do both only when rows exist.
- `BillEntryFormTest.php:L642`: asserts "Add at least one bill item." Update it to the new rule.

## 8. Decisions

D1 is confirmed. The others are the defaults the build uses.

| # | Decision | Other choice |
|---|---|---|
| D1 | The import takes money from NET Bill Amount only (confirmed 2026-12-14) | |
| D2 | Customer by ledger code only | Fall back to the customer name |
| D3 | Net amount 0: saved as a bill of 0 (changed 2026-12-14 on request). Below 0: skip and report. A bill saved at 0 can be edited and saved again without an amount; a later upload does not update it | Skip the zero ones |
| D4 | Missing partial job: skip | Attach to the parent job |
| D5 | An existing bill is never updated | Update unposted bills from the workbook |
| D6 | Imported bills are not posted. Their amount is after tax and advance, so posting would record less revenue than was billed | Post them |
| D7 | On edit, an unchanged job keeps the saved customer. So a customer corrected on the job no longer moves to old bills by itself | Keep the customer only for imported bills |
| D8 | A bill without rows prints totals only, with no particulars line | Print one line "Bill Amount" (not saved) |

## Progress checklist

### Phase 1: Login on import routes
- [x] 1.1 Put `import.auth` back on the group in `routes/api.php`
- [x] 1.2 `ImportRouteSecurityTest` passes

### Phase 2: Sub total only entry
- [x] 2.1 `StoreBillRequest`: rows optional, sub total required without rows
- [x] 2.2 `prepareData()`, `store()`, `update()`: save a bill without rows
- [x] 2.3 Summary Sub Total editable without rows; script, error and empty message
- [x] 2.4 Voucher posting accepts a bill without rows
- [x] 2.5 Migration: `chevron_job_bill_view` includes bills without rows
- [x] 2.6 Check the general print, show page and 13 formats without rows; fix part totals in BAT, Nevian, Reckitt
- [x] 2.7 Feature tests: create, edit, rows removed, rows added back, validation, voucher preview and post, Job Bill report

### Phase 3: Bill import API
- [x] 3.1 Keep the saved customer when the job is unchanged, with a test
- [x] 3.2 `BillStatementImportController`: read and group the three sheets
- [x] 3.3 Job, customer and branch matching, skip reasons
- [x] 3.4 `preview` and `import`, routes, activity log
- [x] 3.5 Tests with a small generated workbook: mapping, rows added together, only NET used, no item rows saved, skips, second upload adds nothing, login required
- [x] 3.6 Preview of the real workbook on the local database matches section 4

## Verification (2026-12-14)

- Affected suites (`tests/Feature/Chevron`, `BillVoucherTest`, `ImportRouteSecurityTest`, `tests/Feature/ActivityLog`): 911 passed, 13 failed. All 13 failed before this work too: `DhkJobExpenseImportTest` (10), `MoneyReceiptTest` (1), `SettingsRolePermissionTest` (1), `ActivityLogRouteCoverageTest` (1, three routes of other features).
- Login on the import routes is covered by `ImportRouteSecurityTest`, which checks every API POST route.
- Real workbook preview on the local database: 4,209 bills, 3,845 to import. Skips: net zero or below 219, job not found 134, job already billed in the ERP 8, customer not found 2, no bill date 1. This is section 4 except for the 8, which come from the bills made by hand in the local database.
- Real workbook import on local MySQL inside a rolled-back transaction: 3,845 bills, BDT 431,198,348.91, no item rows. Show, print and edit render for imported bills. Nothing was kept.
- Remarks cells holding a date are saved as `dd-mm-yyyy`, not as the Excel day number.
- Known limit: on edit of an imported bill, the bill rules card and the commission suggestion still follow the job's customer. The advance and the saved customer follow the bill.

### Change of D3 (2026-12-14)

- The first upload saved 3,853 bills. A second upload tried on the local database and rolled back adds 150 bills of 0; amount skips left are the 32 below zero.
- The other 37 bills with a net amount of 0 have a second reason: job not found (35) or no bill date (2).
- Section 4 and the preview figures above were measured with the first rule.
- Phase 1 is not in place any more: `import.auth` was taken off the group in `routes/api.php` later on 2026-12-14, so 4 `ImportRouteSecurityTest` tests fail.
