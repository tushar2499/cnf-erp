# Created by and Updated by on every record — Plan

Status: In progress. Code, tests and the local database are done (phases 0 to 7). Open: deploy to the server (section 12).
Date: 2026-11-30
Module: Admin (all three companies and Accounting)

Related: `014-admin-user-activity-log.md`. The activity log keeps the history of every action. This plan puts "who created" and "who last updated" on the record itself.

Reference project: `c:\laragon\www\inventory_of_manufacturing`.

## 1. Goal

Every business record stores the user who created it and the user who last changed it, and the screen shows both.

## 2. Current state (local database, 117 tables)

- No table has `updated_by`.
- 9 tables have `created_by`: `acc_accounts`, `acc_party_control_heads`, `acc_transaction_mappings`, `acc_vouchers`, `nas_trading_customer_bills`, `nas_trading_lc_bill_statements`, `nas_trading_lcs`, `nas_trading_money_receipts`, `nas_trading_shipments`.
- No Chevron table has either column. This includes jobs, bills, job expenses and money receipts.
- Some NAS tables have `entry_by` instead, as a user id in a few and as a name in others. `bill_by` is chosen on the form and is business data, not audit data.

| Group | Tables | Need `created_by` | Need `updated_by` |
|---|---|---|---|
| Transactions and accounting | 26 | 17 | 26 |
| Masters, users and roles | 46 | 46 | 46 |
| Total with audit columns | 72 | 63 | 72 |
| Excluded: line rows | 29 | | |
| Excluded: pivots | 5 | | |
| Excluded: framework and counters | 11 | | |

## 3. Table list

### Transactions and accounting (26)

| Area | Tables |
|---|---|
| Chevron (4) | `chevron_` + `jobs`, `bills`, `job_expenses`, `money_receipts` |
| NAS Freights (10) | `nas_freights_` + `bookings`, `freight_bookings`, `freight_booking_expenses` (import and export), `freight_export_bookings`, `freight_export_booking_bills`, `customer_bills`, `supplier_bills`, `money_receipts`, `supplier_payments`, `rfqs` |
| NAS Trading (7) | `nas_trading_` + `lcs`, `lc_expenses`, `shipments`, `deliveries`, `customer_bills`, `lc_bill_statements`, `money_receipts` |
| Accounting (5) | `acc_` + `vouchers`, `accounts`, `transaction_mappings`, `party_control_heads`, `party_ledgers` |

### Masters, users and roles (46)

| Area | Tables |
|---|---|
| Chevron (12) | `chevron_` + `accounts`, `branches`, `customers`, `departments`, `designations`, `employees`, `expense_categories`, `expense_heads`, `items`, `job_types`, `ports`, `services` |
| NAS Freights (15) | `nas_freights_` + `banks`, `bill_item_descriptions`, `branches`, `container_types`, `customers`, `departments`, `designations`, `employees`, `expense_categories`, `expense_heads`, `overseas_agents`, `package_types`, `shipping_carriers`, `suppliers`, `vehicles` |
| NAS Trading (14) | `nas_trading_` + `banks`, `branches`, `cnf_agents`, `customers`, `departments`, `designations`, `employees`, `expense_heads`, `importers`, `items`, `ports`, `psi_companies`, `suppliers`, `transport_companies` |
| Shared (5) | `users`, `roles`, `companies`, `designations`, `employees` |

### Excluded

- **Line rows (29):** all `*_items` tables, `chevron_money_receipt_allocations`, `acc_voucher_lines`, `nas_freights_booking_products`, the export booking party invoices and transport items, NAS Trading shipment costs and the LC child tables (payments, RT values, other charges, invoice values, bill paids, bills of entry, duty advances). They are written only through their document, and most edits delete and recreate them, so a row's `created_by` would name the last editor. The document is stamped instead.
- **Pivots (5):** `chevron_employee_customers`, `chevron_expense_head_employees`, `employee_branch_access`, `role_company`, `role_has_permissions`. The owning employee, head or role is stamped.
- **Framework (11):** `activity_log`, `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, `sessions`, `permissions`, `acc_voucher_sequences`.

## 4. Code review findings

Found by reading the code. None has been reproduced by a test yet.

### Security: a user can choose who created an NAS Trading record

`NasTradingLc` and `NasTradingShipment` list `created_by` as fillable, and their controllers pass every request input to `create` and `update`. In `store`, `array_merge` puts the request after the server value, so a `created_by` field in the request replaces the signed-in user. In `update`, the request can overwrite the creator. These routes check company access only, not role permissions (plan 014, section 9), so any NAS Trading user can do it. Fix before anything else: remove `created_by` and `updated_by` from the request input and set them after it.

- `app/Http/Controllers/NasTrading/LcController.php:L64-67, L176`: 🔴 bug: request input overrides `created_by`.
- `app/Http/Controllers/NasTrading/ShipmentController.php:L64-67, L117`: 🔴 bug: same, with no validation of the other fields.
- `app/Http/Controllers/Chevron/CnfJobController.php:L409`: 🟡 risk: `prepareData` passes all input. Adding the columns to `ChevronJob` opens the same hole. Exclude both keys.

### Wrong or lost audit data

- `app/Services/Accounting/PartyLedgerService.php:L124-127`: 🔴 bug: `updateOrCreate` rewrites `created_by` on every save of the heads. Set it only on create.
- `app/Services/Accounting/JobCostLedgerService.php:L253`: 🔴 bug: changing the group rewrites `created_by`. Set it only when `! $head->exists`.
- `app/Models/Chevron/ChevronJob.php:L180`: 🟡 risk: `replicate` would copy the parent's creator to a partial job. Exclude both columns and stamp the current user.
- `app/Http/Controllers/Admin/UserController.php:L296`, `app/Http/Controllers/Shared/UserManagementController.php:L126`: 🟡 risk: users are hard deleted, and the existing `created_by` keys are `SET NULL`, so the name is lost. See decision 3.

### Places that will not stamp themselves

- `app/Http/Controllers/Api/Chevron/CtgJobExpenseImportController.php:L435, L590`, `CtgJobExpenseStatementImportController.php:L687`, `DhkJobExpenseImportController.php:L581`, `JobExpenseImportController.php:L480`: 🟡 risk: `DB::table` inserts. Add both columns to the arrays.
- `app/Http/Controllers/NasFreights/ImportController.php:L652`: 🟡 risk: query builder update. Add `updated_by`.
- `app/Http/Controllers/NasTrading/ImportController.php:L119, L131, L153`: 🟡 risk: `updateOrCreate`. Do not put `created_by` in the values; set it when `wasRecentlyCreated`.

### Side effects of adding the columns

- `app/Services/ActivityLogService.php:L134, L151`: 🟡 risk: `updated_by` would appear in every update entry. Exclude `created_by` and `updated_by` in `changes()` and `values()`.
- `app/Models/Chevron/ChevronCustomer.php:L45`: 🟡 risk: the balance recalculation moves `updated_at`, so the screen would pair a user with the wrong date. Use `toBase()->update()`.

## 5. Design

### Columns

```php
$table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
$table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
```

- One migration with the table list. It skips a table that does not exist and a column that already exists. `down()` removes only what it added.
- On `users` itself the keys use `nullOnDelete`, because a user who changed their own password would otherwise reference themselves and could never be deleted.
- The 5 existing `SET NULL` keys on `acc_*` change to match decision 3.
- The keys are added on MySQL only. Tests run on SQLite.

### Filling the columns

Same as the inventory project: set `Auth::id()` where the write happens.

| Action | `created_by` | `updated_by` |
|---|---|---|
| Create, quick create, convert, partial job | user | user |
| Edit, approve, confirm, reject, cancel, status change, dispatch, deliver, password change | unchanged | user |
| Change to child rows or pivots only (transport rows, branch access, role permissions) | unchanged | user, on the owner |
| Import: new row | importing user | importing user |
| Import: existing row that really changes | unchanged | importing user |
| Import: existing row with no change | unchanged | unchanged |
| System change (balances, collected amount, backfill), console command, seeder | `NULL` or unchanged | unchanged, and `updated_at` unchanged |

Both columns must be added to each model's `$fillable`. Otherwise `create()` drops them without an error.

`/api` imports already sign the user in (`AuthenticateImportRequest`), so `Auth::id()` works there.

Models get `createdBy()` and `updatedBy()` from one small trait with only those two relations. Existing `creator()` relations stay.

### Old records

A second migration fills what is already known, with `DB::table` so `updated_at` does not move. Order:

1. Existing `created_by` stays.
2. Numeric `entry_by` becomes `created_by` (freight booking expenses, LC expenses, deliveries).
3. Name `entry_by` becomes `created_by` only when exactly one user has that name (NAS Freights bookings, customer bills, supplier bills, money receipts, supplier payments).
4. `activity_log`: the `CREATE` entry gives `created_by`, the latest later entry gives `updated_by`. Only records changed since the log went live.
5. A cancelled voucher: `updated_by` = `cancelled_by`.

Everything else stays `NULL`. **Old Chevron jobs (about 4,300) and job expenses (about 26,600) cannot be recovered** except for rows covered by step 4. `employee_id` on an expense is the person who spent, not the person who typed, so it is not used.

Local name matches for step 3: bookings 953 of 1,267; customer bills 211 of 410; supplier bills 186 of 186.

## 6. Screen

One partial, `resources/views/shared/audit/_info.blade.php`, used as `@include('shared.audit._info', ['record' => $job])`.

- Content: "Created by" and "Last updated by", each with the user's name and `d M Y, h:i A`.
- Place: the bottom of each record's view page. Where there is no view page (settings modals, NAS Freights booking edit), the bottom of the edit form or modal.
- Markup: a `<dl>`, two columns on wide screens and one on phones, no sideways scroll, labels as text and not icons only.
- Readability: `text-body-secondary` for labels (contrast at least 4.5:1), values at least `.875rem`.
- Unknown user: "Not recorded". The inventory project shows "System Admin", which would name someone who may not have done it.
- Load `createdBy` and `updatedBy` (id and name) on view pages only.
- No new list columns and no change to printed documents. "Everything user X did" is already in the User Activity Report.

The `ui-ux-pro-max` search had no guidance specific to audit information. The rules above use its general contrast, text size and overflow guidance, plus the existing view pages.

## 7. Differences from inventory_of_manufacturing

| Inventory | This project | Reason |
|---|---|---|
| Set in services | Set in controllers and Accounting services | There is no CRUD service layer here |
| Relations written in each model | One small trait | 72 tables |
| One migration per table | One migration with a list | Same |
| Mostly `nullOnDelete` (some tables restrict) | `restrictOnDelete` | The name must survive for audit |
| "System Admin" for unknown | "Not recorded" | Audit must not guess |
| No backfill | Backfill from known sources | Existing data |

## 8. Tests

- First record the current full-suite result. Failures outside this work already exist.
- Test tables are built by hand (56 files, 322 `Schema::create` calls). Add one helper in `tests/TestCase.php` that runs the audit migration on the tables a test has built, the way `createActivityLogTable()` does, and call it from those tests.
- Each write action: assert both columns. Use two users, so a test fails if an edit rewrites `created_by`.
- Each import: new row, changed row, unchanged re-run.
- Spoofing: a posted `created_by` or `updated_by` is ignored (LC, shipment, job).
- Coverage: one test requires every class in `app/Models` to be listed as audited or excluded, and every audited one to have both columns fillable. A new model fails the test until someone decides. It does not prove that a controller sets the values; the module tests do.
- Backfill: unique name, unknown name, `updated_at` unchanged.

## 9. Risks

- Explicit assignment can be forgotten on a new write. The module tests are the guard.
- Deploy code and migration together. New code without the columns fails on every save.
- Adding foreign keys rebuilds each table. Back up first and run it outside working hours.
- With decision 3, deleting a user who has records is refused. Both delete actions need a clear message: "This user has records. Deactivate the user instead."

## 10. Decisions (recommended default first)

1. How to fill the columns: **set `Auth::id()` in each write, as in the inventory project**. Alternative: a model trait that fills them automatically. It is less code, but it misses the `DB::table` and query builder writes in section 4 and needs guards for system changes.
2. Line rows: **no columns, stamp the document**. Alternative: add them to the 29 line tables too.
3. Deleting a user who has records: **refuse, and deactivate instead**. Alternative: delete, and lose the name on their records.
4. Fill NAS Freights `created_by` from a matching `entry_by` name: **yes**. Some of these rows came from an Excel import, so the name is the one recorded in the source file.
5. Show on view and edit screens only: **yes**.
6. Also add `approved_by` and `confirmed_by`: **no**. The activity log records who approved. Say yes if the job expense screen must show the approver.
7. Add the folder `app/Models/Concerns` for the trait: **yes**.

## 11. As built

Where the code differs from sections 5, 6 and 8:

| Plan | Built | Reason |
|---|---|---|
| Trait holds only the two relations | `HasAuditUsers` also makes both columns fillable and cast, and has `updateOrCreateWithAudit()`, `saveWithAudit()` and `auditInfo()` | One line per model, and one place for the import rule and the screen text |
| Test helper called from 56 files | `tests/ChecksAuditStamps.php`, used by `tests/TestCase.php`, adds the columns after `setUp` and checks every audited row after every write request | No test file had to change except `AccountingTestCase` and `ActivityLogTestCase` |
| Partial at the bottom of edit dialogs | `AddAuditInfoToTables` middleware adds the names to server-side table rows; `shared/audit/_modal-script` shows them in the dialog. The posting rule button carries its own | No change in about 40 list screens |
| View pages | Also the export expense page, and "Added by" under each LC expense on the LC page | These records have no page of their own |
| - | `touch()` after edits that rewrite rows or access lists | The same user changing only rows left the shown date unchanged |
| Backfill order in section 5 | Activity log, then cancelled vouchers, then numeric `entry_by`, then name `entry_by` | The log holds a user id, a name is a match |
| Numeric `entry_by` is the creator | For export expenses it is the last updater (every save rewrites it), and the creator only if never saved again | Found in the code |

Behaviour changes to know:

- Saving an edit form of a document now moves `updated_at` even when nothing was edited. The accounting Posting screen compares that date, so it can mark an already posted document as changed. Documents that lock after posting (Chevron bills, job expenses, money receipts) are not affected.
- The NAS Freights booking update import now writes only bookings that really change.
- An import that links employees to expense heads does not stamp the heads.
- Existing NAS Trading `created_by` values were writable by request before this work (section 4).

Results:

- Full suite before: 1,216 passed, 67 failed. After: 1,291 passed, the same 67 fail, no new failure.
- The Dhaka job expense import is checked by reading only: its test needs `/usr/bin/python3`.
- On a copy of the database in MySQL: a user named on a record is refused (`SQLSTATE 23000`, which the app catches); a user with no records, or named only on their own account, is deleted.
- Same copy: 601 NAS Freights rows saved again with the same numbers and dates changed nothing.
- Local backup taken before the migration: `storage/app/backups/cnf_erp-before-audit-columns.sql` (not in git). Delete it when no longer needed.
- Local database: 72 tables have both columns, all nullable, 144 keys. Of 40,540 rows, `created_by` went from 122 to 1,484 and `updated_by` from 0 to 13. No `updated_at` changed.
- `ActivityLogRouteCoverageTest` already failed before this work (`MappingController@syncPartyLedgers` is not listed). Not changed here.

## 12. Deployment

1. Back up the database.
2. `php artisan migrate:status`. Two older data migrations may be pending (`2026_11_30_131230`, `2026_11_30_141637`); a plain `migrate` runs them too. Check them first, or use `--path` for the two audit migrations.
3. Deploy the code and run the migrations together, outside working hours. New code without the columns fails on every save.
4. `php artisan migrate --force --path=database/migrations/2026_11_30_180757_add_audit_user_columns.php`
5. `php artisan migrate --force --path=database/migrations/2026_11_30_185042_backfill_audit_user_columns.php`
6. `php artisan optimize:clear`
7. Check one record per company: save it, then see both names.

## Progress checklist

### Phase 0 - fix what is wrong today
- [x] Record the current full-suite result
- [x] Stop request input setting `created_by` (LC, shipment), with tests
- [x] Stop `created_by` being rewritten (`PartyLedgerService`, `JobCostLedgerService`), with tests

### Phase 1 - foundation
- [x] Audit columns migration (72 tables)
- [x] Trait, `$fillable` and casts on the models
- [x] `ActivityLogService`: exclude both columns
- [x] User delete: refuse with a message
- [x] Test helper and model coverage test

### Phase 2 - Chevron transactions
- [x] Jobs (store, partial, update), bills, job expenses (store, update, approve), money receipts
- [x] Job and job expense imports, including the `DB::table` inserts

### Phase 3 - NAS Freights transactions
- [x] Bookings (confirm, reject), freight bookings, booking and export expenses
- [x] Export bookings, export bills, transport, customer bills, supplier bills
- [x] Money receipts, supplier payments, RFQs (convert, status)
- [x] Web and API imports

### Phase 4 - NAS Trading and Accounting
- [x] LCs, LC expenses, shipments, deliveries, bills, bill statements, money receipts, imports
- [x] Vouchers (create, update, cancel, post), accounts, mappings, party heads and ledgers

### Phase 5 - masters, users and roles
- [x] Chevron, NAS Freights and NAS Trading masters
- [x] Users, profile, roles, companies, designations, employees, branch access, their imports
- [x] Balance recalculation keeps `updated_at`

### Phase 6 - screen
- [x] Shared partial on view and edit screens
- [x] Browser check on desktop and phone width

### Phase 7 - old records and rollout
- [x] Backfill migration
- [x] Local run, then count the `NULL` rows per table
- [ ] Server: back up, deploy, migrate and check one record per company (section 12)
