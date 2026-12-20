# 048 — Chevron bill numbers: customer prefix, job branch, serial

Status: Implemented. Browser check 7.5 is open.
Date: 2026-12-19
Module: Chevron
Related: `034-chevron-customer-code-and-bill-number.md` (replaced in part), `041-chevron-bill-subtotal-entry-and-statement-import.md`, `046-chevron-bill-details-workbook-and-import.md`, `047-chevron-all-bill-files-to-excel-master-prompt.md`

## 1. What is wrong

Checked on the local `cnf_erp` database on 2026-12-19.

| Problem | Fact |
|---|---|
| Uploaded numbers have the statement form | 4,343 of 4,345 bills are like `2026/002405` |
| No serial | `bill_serial` is NULL on those 4,343 bills, so a new bill starts again at 0001 |
| Customer prefix | `chevron_customers.prefix` is empty on 24 of 392 customers, may be NULL, and has no unique key |
| Branch in the number | It comes from the bill's branch, not the job's branch |
| Migrations | All from `2026_12_08_171553` on show Pending although their columns exist, so `php artisan migrate` fails |

## 2. The number

```
0001 / EPL / DK / 2026
 |      |     |    └ year
 |      |     └ branch of the job (chevron_branches.code)
 |      └ customer prefix (chevron_customers.prefix)
 └ serial, at least 4 digits
```

- The serial of an uploaded bill is the one on the paper bill. The statement adds 100,000 to Dhaka numbers and 200,000 to SMC transport numbers. Both offsets are removed.
- The year is the year in the old number. A new bill takes the current year.
- A new bill takes a serial from one series for all branches, which a new year does not restart (changed 2026-12-20). No bill of any branch or year may already have it. Old bills keep their shared serials. The code checks this; there is no database key for it.

| Now | After |
|---|---|
| `2026/000501_PB` | `0501_PB/BPL/CTG/2026` |
| `2026/100235` (Dhaka job) | `0235/BAT/DK/2026` |
| `2026/200044` (SMC transport) | `0044_T/SMCE/CTG/2026` |
| `3120/BPL/DK/2026` (made in the ERP, CTG job) | `3120/BPL/CTG/2026` |
| `0002/EPL/DK/2026` (made in the ERP, CTG job) | `3121/EPL/CTG/2026` |

Next new bill after the fix: `3122/…/CTG/2026` and `0514/…/DK/2026`.

A read-only dry run of the rule over the 4,343 uploaded bills gave no two bills with the same branch, year, serial and suffix.

## 3. Decisions

These defaults are used unless changed before the build.

| # | Default | Other choice |
|---|---|---|
| D1 | One series for all branches, not restarted by a new year from 2026 on (changed 2026-12-20; it was one for each branch and year). | One series for each job branch |
| D2 | `prefix` is the only short name. The form field "Customer Code" becomes "Prefix". The `code` column stays in the table, unused. | Keep using `code` |
| D3 | Everest gets `EPL` and Aristopharma gets `APL` (your typed codes, same as paper). Transcom stays `TDCL`, Renata stays `RPLC` (paper shows `RP`). | Change the values in section 4 |
| D4 | A suffix stays (`_PB`, `_PB1`, `_PB2`, `_PJ`). `-PB` becomes `_PB`. SMC transport bills get `_T`. | |
| D5 | `3120` is kept as typed. `0002` becomes `3121`. | Delete both if they are test bills |
| D6 | Bill `2026/002678` moves from the customer "845" to Barind Medical College (the job's customer, and `BMCH` on paper). | Leave it |
| D7 | The statement number stays in `statement_bill_no` and `old_bill_no`, and the bill list search finds it. Receipt descriptions and the activity log keep the old number. | |
| D8 | A bill moved to a job of another branch takes a new serial. | |

## 4. Prefix values

The prefix migration sets these before any bill is renumbered. Customers are found by `customer_id`, not by `id`.

Three customers hold a prefix that another customer needs. None of them has a bill or a job.

| Customer ID | Name | Now | New |
|---|---|---|---|
| CUS-000297 | EON PHARMACEUTICAL LTD. | EPL | EONPL |
| CUS-000269 | AGROMED PTE LTD. | APL | AGPL |
| CUS-000158 | MINISO BANGLADESH LIMITED. | MBL | MINBL |

| Customer ID | Name | Now | New |
|---|---|---|---|
| CUS-000021 | EVEREST PHARMACEUTICALS LTD. | EVPL | EPL |
| CUS-000303 | ARISTOPHARMA LIMITED | APLD | APL |

The 24 empty ones:

| Customer ID | Name | New | Bills | From |
|---|---|---|---|---|
| CUS-000387 | NAS Freights & Logistics Ltd. | NFL | 263 | paper |
| CUS-000370 | NAS TRADING | NAS | 37 | paper |
| CUS-000384 | HEALTHCARE LIFE SCIENCE LTD | HLSL | 8 | initials (paper shows HPL, already used) |
| CUS-000396 | SOUTH EAST TEXTILE (PVT) LTD | SETPL | 7 | paper |
| CUS-000406 | GRAMEEN SHAKTI | GMS | 3 | paper |
| CUS-000409 | CREDO GLOBAL LIMITED | CGL | 3 | paper |
| CUS-000378 | HENGCHEN CONSTRUCTION | HCE | 2 | paper |
| CUS-000385 | INTERSTOFF APPARELS LIMITED | IAL | 2 | initials |
| CUS-000407 | MARICO BANGLADESH LTD | MBL | 2 | paper |
| CUS-000413 | MALIK NUR MOHAMMAD | MNM | 2 | paper |
| CUS-000403 | 845 | C845 | 1 | made up |
| CUS-000410 | SOCIAL MARKETING COMPANY | SMC | 1 | initials |
| CUS-000001 | Dhaka ICE Cream Industries Limited (Polar) | DICP | 0 | made up |
| CUS-000398 | ESKAYEF PHARMACEUTICALS LTD | SKF | 0 | made up |
| CUS-000399 | SQUARE PHARMACEUTICALS LTD | SQPL | 0 | made up |
| CUS-000400 | ZISKA PHARMACEUTICALS LTD | ZPL | 0 | initials |
| CUS-000404 | INCEPTA PHARMACEUTICALS LTD | IPL | 0 | initials |
| CUS-000408 | BARIND MEDICAL COLLEGE & HOSPITAL LTD | BMCH | 0 | paper |
| CUS-000411 | INTERSTOFF CLOTHING LTD | ITCL | 0 | made up |
| CUS-000412 | AHSAN CORPORATION | AC | 0 | initials |
| CUS-000414 | DAIKI AXIS BANGLADESH LTD | DABL | 0 | initials |
| CUS-000415 | HEALTHCARE PHARMACEUTICALS LTD. | HPL2 | 0 | looks like a second record of CUS-000012 (HPL) |
| CUS-000416 | INNOVA AND MEP ENGINEERING LTD | IMEL | 0 | initials |
| CUS-000417 | HEALTHCARE DIAGNOSTIC SOLUTION LTD | HDSL | 0 | initials |

All other prefixes are trimmed and put in capitals.

## 5. Migrations

Every database change, schema and data, is a Laravel migration. No SQL is run by hand.

### 5.1 Old pending migrations

`php artisan migrate` runs these before any new one, and ten of them fail on this database. Each gets a check, so it does only what is still missing. A database that already ran them is not affected.

| Migration | Problem here | Change |
|---|---|---|
| `2026_12_08_171553` (`is_main`) | Column exists | Add only if missing |
| `2026_12_08_181019` (`code`) | Column exists | Add only if missing |
| `2026_12_08_181021` (`bill_serial`, `old_bill_no`) | Columns exist | Add each only if missing |
| `2026_12_08_181022` (renumber) | Reads the dropped `party_name`. Elsewhere it would renumber uploaded bills in `id` order and lose the paper serials | Stop if `party_name` is missing. In `up()` and `down()` take only `BIL…` numbers. Build the number in the migration itself |
| `2026_12_09_120437` (`bill_format`) | Column exists | Add only if missing |
| `2026_12_09_155159` (booking documents) | Would copy old booking values again, over later edits | Stop if the table already has rows |
| `2026_12_14_103823` (job bill view) | Reads the dropped `job_no` | Stop if `chevron_bills.job_no` is missing |
| `2026_12_14_132336` (addresses) | Reads the dropped `party_address` | Stop if the column is missing |
| `2026_12_14_132337` (drop bill columns) | Reads the dropped `job_no` | Stop if `chevron_bills.job_no` is missing |
| `2026_12_14_144556` (drop expense `job_no`) | Reads the dropped column | Stop if the column is missing |

`181020`, `125953` and `160540` run as they are. `181020` fills the unused `code` column and needs the `CustomerCode` class, so that class stays.

The three views on the local database already have the new form.

### 5.2 New migrations

| Order | Migration | `up()` | `down()` |
|---|---|---|---|
| 1 | `save_chevron_values_before_bill_number_fix` | New table `chevron_fix_048` with the old prefix of each customer, and the old `bill_no`, `bill_serial`, `old_bill_no` and `customer_id` of each bill | Drops the table |
| 2 | `set_chevron_customer_prefixes` | Trims and capitals; the values of section 4, only where the old value is still there; initials for any other empty one; a number added to any other repeated one | Old prefixes from `chevron_fix_048` |
| 3 | `make_chevron_customer_prefix_unique` | `prefix` NOT NULL and unique | Nullable, no unique key |
| 4 | `add_series_columns_to_chevron_bills_table` | `statement_bill_no`, `serial_branch_id`, `bill_year`, `bill_suffix`; drops the unique key on `bill_serial` (two branches can both have serial 1) | Drops the columns, puts the key back |
| 5 | `renumber_chevron_bills_by_prefix_and_job_branch` | Section 5.3 | Old values from `chevron_fix_048` |
| 6 | `add_series_unique_key_to_chevron_bills_table` | Unique on `serial_branch_id`, `bill_year`, `bill_serial`, `bill_suffix` | Drops the key |

### 5.3 The renumber migration

It uses the query builder, so `updated_at` does not move, and it runs in one transaction.

1. Move the bill of customer "845" to its job's customer (D6). It has no advance and no receipt, so no balance changes.
2. Stop, changing nothing, if a bill has no job, branch code or prefix, or if two bills would get the same series key.
3. Uploaded bills (the number has one `/`):

```
2026/000501_PB  →  year 2026, digits 000501, suffix PB
serial = digits % 100000
suffix = T when digits >= 200000, else the text after the digits without "_" or "-"
bill_no = serial (at least 4 digits) [_suffix] / prefix / job branch code / year
```

4. Bills made in the ERP (the number has three `/`): a bill keeps its typed serial when it is above every uploaded serial of its series. Otherwise it gets the next free one, oldest first.
5. Write `statement_bill_no` (uploaded bills only), `old_bill_no`, `serial_branch_id`, `bill_year`, `bill_serial`, `bill_suffix` and `bill_no`.
6. Give posted vouchers of a renumbered bill the new number in `source_doc_no` and the narrations. The local database has none.

### 5.4 Running and undoing

Run with `php artisan migrate --step`, so each migration is its own batch. Undo this plan with `php artisan migrate:rollback --step=6`.

**Warning:** do not run `php artisan migrate:rollback` without `--step=6`. After a plain `migrate`, all pending migrations share one batch, and rolling it back drops columns that were there before this plan.

Bills created after the migration keep their new numbers on a rollback. If two of them have the same serial in different branches, `down()` of migration 4 cannot put the old key back.

## 6. Code

### 6.1 Review of the code today

- `app/Models/Chevron/ChevronBill.php:L174-179`: 🔴 bug: next serial is `max(bill_serial)` over all bills; uploaded bills have none, so it restarts. Take the max of the job branch and year.
- `ChevronBill.php:L184-190`: 🔴 bug: branch code comes from the bill's branch. Pass the job's branch.
- `app/Http/Controllers/Chevron/BillController.php:L143-147`: 🔴 bug: same, `$data['branch_id']` is the active branch.
- `BillController.php:L207-214`: 🔴 bug: a change to a job of another branch keeps the old branch code. Renumber (D8).
- `BillController.php:L657-664`: 🔴 bug: uses `code`. Use `prefix`.
- `app/Models/Chevron/ChevronCustomer.php:L31-38`: 🔴 bug (after NOT NULL): the hook fills `code` only, so customers made by the four job expense imports fail. Fill `prefix`.
- `app/Http/Controllers/Api/Chevron/CustomerImportController.php:L240`: 🔴 bug (after the unique key): a repeated or empty short form stops the whole import. Use it when free, else make one.
- `app/Http/Controllers/Api/Chevron/BillStatementImportController.php:L345,L477`: 🔴 bug (after renumber): matches `bill_no`, so a re-upload adds every bill twice. Match `statement_bill_no`.
- `BillStatementImportController.php:L346`: 🔴 bug: `bill_serial` not null means "made in the ERP". Use `statement_bill_no` null.
- `BillStatementImportController.php:L511`: 🔴 bug: saves with no serial, so the problem returns. Save the new number and the series columns.
- `app/Services/Chevron/BillDetails/BillDetailImporter.php:L435`: 🔴 bug (after renumber): finds bills by `bill_no`.
- `BillDetailNewBillRules.php:L88,L104,L241`: 🔴 bug: same number match, same `in_erp` test, same save.
- `BillDetailBillIndex.php:L62`: 🔴 bug: `^(\d{4})/` matches no new number, so the export finds no bill.
- `BillDetailNewBillPlanner.php:L335,L358`: 🔴 bug: same.

### 6.2 Build

- New `App\Services\Chevron\BillNumber`: formats a number, and turns a statement number into serial, year and suffix by the same rule as the renumber migration.
- `ChevronBill::nextBillSerial(int $branchId, int $year)` with the locking read it has now.
- New `App\Services\Chevron\CustomerPrefix` checks the `prefix` column. It takes the initials from `CustomerCode`, which stays for migration `181020`.
- A statement or workbook number whose serial is already used in its series is skipped with the reason `serial_taken`.

### 6.3 Screens

- Customer form: "Prefix" takes the place of "Customer Code" beside the name: required mark, placeholder `e.g. EPL`, capitals while typing, the make-from-name button with its `aria-label`. The old Prefix box on the Other tab is removed.
- A missing or used prefix shows its message under the field (`aria-describedby`), opens the tab and focuses the field.
- Customer list: the Code column becomes Prefix.
- Bill list: the number does not wrap (the table scrolls sideways on a narrow screen), and the Bill No search also finds the statement number.

## 7. Left as it is

- Healthcare Life Science's 8 bills show `HPL` on paper but are linked to that customer, so they get `HLSL`.
- Two customer pairs look like duplicates (Health Care Pharmaceuticals, Dhaka Ice Cream). They are not merged.
- 56 bills have a bill date in another year than their number. The number's year is kept.
- The next `erp-reference.xlsx` for plan 047 must give the statement number as `bill_no`.

## 8. Checks

| Check | Expected |
|---|---|
| `php artisan migrate --step` on a copy of the local database | Runs to the end |
| The same command again | Nothing to migrate |
| Customers with no prefix, or a repeated one | 0 |
| Bills | 4,345, all with `bill_serial` and a number with three `/` |
| Sum of `net_payable`, `due_amount`, `advance_amount`, `received_amount` | Same as before |
| Highest serial | CTG 2025: 3418, CTG 2026: 3121, DK 2026: 513 |
| `php artisan migrate:rollback --step=6` | Old numbers, prefixes and customer link back |
| `BillNumber` against the migration result | Same for every uploaded bill |

All checks passed on 2026-12-19, on a copy and then on the local database (the rollback on the copy only).

## Progress checklist

### Phase 1 — Pending migrations run

- [x] 1.1 Checks in the ten old migrations (5.1)
- [x] 1.2 Copy of the local database: the pending migrations run to the end

### Phase 2 — Customer prefix migrations (before any bill number)

- [x] 2.1 Migration 1: old values saved
- [x] 2.2 Migration 2: prefix values (section 4)
- [x] 2.3 Migration 3: NOT NULL and unique

### Phase 3 — Bill number migrations

- [x] 3.1 Migration 4: series columns
- [x] 3.2 Migration 5: renumber (5.3)
- [x] 3.3 Migration 6: series unique key
- [x] 3.4 Tests of `up()` and `down()` of migrations 2 and 5

### Phase 4 — New and edited bills

- [x] 4.1 `BillNumber` class and model changes
- [x] 4.2 Create and edit use job branch, prefix and the series
- [x] 4.3 Bill list search and no-wrap number

### Phase 5 — Customer prefix in the app

- [x] 5.1 `CustomerPrefix` class and model hook
- [x] 5.2 Validation, save, suggest endpoint
- [x] 5.3 Customer form and list
- [x] 5.4 Customer import keeps prefixes unique

### Phase 6 — Imports and export after the renumber

- [x] 6.1 Statement import
- [x] 6.2 Bill details import and new bills
- [x] 6.3 Bill details export (index and planner)

### Phase 7 — Verify

- [x] 7.1 Tests updated and added: number per branch and year, prefix rules, a re-upload adds nothing
- [x] 7.2 Pint, affected tests, compare with the known failures
- [x] 7.3 Copy of the local database: all checks of section 8
- [x] 7.4 Local database: `php artisan migrate --step`, checks again
- [ ] 7.5 Browser: customer form, bill list, a new bill in each branch, one print (the pages load on the local database; not yet checked in a browser, no new bill saved)

### Phase 8 — One serial series (changed 2026-12-20)

- [x] 8.1 One series for all branches, not restarted by a new year; used serials are passed over
- [x] 8.2 Uploads refuse a serial that a bill made in the ERP has, in any branch
- [x] 8.3 Tests, and a parallel save check on a throwaway copy of the bills
