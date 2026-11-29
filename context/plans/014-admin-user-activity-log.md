# User activity log — Plan

Status: In progress. Code, tests and the local rollout are done: every write action is logged. Open: choose the roles, and deploy to the server (section 11).
Date: 2026-11-29
Module: Admin (all three companies)

Reference project: `c:\laragon\www\inventory_of_manufacturing`. This plan copies its activity log design.

## 1. Goal

Record who did what, when and from where, for every action that changes data, plus login and logout. Show it in a User Activity Report and in each user's own "My Activity Log" page.

## 2. Copied from inventory_of_manufacturing

| Part | Rule | Reference file |
|---|---|---|
| Package | `spatie/laravel-activitylog` `^4.12`, table `activity_log` and its three migrations | `database/migrations/2026_08_31_19315*` |
| Service | `ActivityLogService`: `log()`, `logAuth()`, `logFailedLogin()`, `sanitizeProperties()` | `app/Services/ActivityLogService.php` |
| Enums | `ActivityLogNameEnum` (module), `AuthActivityEnum`, one `XxxActivityEnum` per resource | `app/Enums/Activity/` |
| Writing a log | An explicit service call after each write. No automatic model logging | `app/Services/CategoryService.php` |
| Values | `description` = enum value + `: ` + record name. `event` = enum case name. `properties` = `attributes`, `ip_address`, `user_agent` | same |
| Delete | Log before `delete()`, so the subject still exists | `app/Services/SaleService.php` |
| Transactions | A write inside `DB::transaction` logs inside the same transaction | same |
| Auth | Log login, failed login and logout in the auth controller | `AuthenticatedSessionController.php` |
| Report | Filters: From and To date (default today), User, Action, Module (all multi-select except dates). Cards: Total Activities, Unique Users, Top Action. Columns: #, Date & Time, User, Action, Module, Description, IP Address, Browser. Search. Download as PDF, Excel, CSV | `UserActivityReportController.php`, `UserActivityReport.tsx` |
| My Activity Log | The same report limited to the signed-in user, opened from the profile page | `ProfileController@activityLog` |

## 3. What differs here

| Inventory | This project | Reason |
|---|---|---|
| Inertia and React pages | Blade, Bootstrap 5, jQuery, Select2 | This project's front end |
| Report loads every row | Yajra DataTables, server-side | Project convention, and a wide date range would load too much |
| Download built in the browser | Server routes using PhpSpreadsheet and dompdf (both installed) | The browser holds only one page of rows |
| Log calls in services | Log calls in controllers; in an Accounting service only where the write lives there | There is no CRUD service layer here, and this plan does not add one |
| One company | New columns `company_id`, `branch_id`, a Company filter and column | Three companies share one table |
| Update logs the new input | Update logs changed values only, with `old` and `attributes` | To see what changed from what |
| No detail view | A "View" button shows old and new values | Without it, `old` cannot be read |
| Settings log raw request input | Log saved model values, never raw request input | Raw input can carry secrets |
| Redacts `password`, `password_confirmation`, `token`, `access_token`, `refresh_token`, `secret` | Also `current_password`, `new_password`, `new_password_confirmation`, `portal_password`, `remember_token`, `_token`, `api_key` | Chevron and NAS Freights customers have `portal_password` |
| Report request has no rules | Date and array rules | A bad date causes a 500 there |
| Module labels repeated in two controllers | `label()` on `ActivityLogNameEnum` | One place |
| No `created_at` index | Index `created_at` and `(company_id, created_at)` | The report filters on them |
| No cleanup | `activitylog:clean --force` daily, 365 days | The table would grow forever |
| Permission `reports.user-activity` | `admin.activity-logs.list`, checked with `hasPermission` | This project's permission system |
| No activity log tests | PHPUnit feature tests | Project rule |

## 4. Security work that comes first

These are open today and are not caused by this feature.

- Every route in `routes/api.php` runs without authentication. They are all import routes.
- `POST /api/admin/employees/import` truncates `employees`, `designations` and `employee_branch_access` and clears `users.employee_id` (`EmployeeImportController::wipeExisting`). The wipe is outside the transaction. Anyone who can reach the server can run it.
- `GET /clear-cache` in `routes/web.php` is also open.

An import without a signed-in user would also be logged with no user. Phase 0 closes these routes.

## 5. Data model

1. Publish the package migrations (create table, add `event`, add `batch_uuid`).
2. One more migration on `activity_log`: `company_id` and `branch_id` (nullable unsigned big integers, no foreign key, so history survives deletions), index `created_at`, index `(company_id, created_at)`.

`branch_id` has meaning only together with `company_id`, because each company has its own branch table.

## 6. Code design

### Service

`app/Services/ActivityLogService.php`, the same methods as the reference, with these additions:

```php
public function log(
    ActivityLogNameEnum $logName,
    string $description,
    ?Model $subject = null,
    ?Model $causer = null,
    array $additionalProperties = [],
    ?string $event = null,
    ?int $companyId = null,
    ?int $branchId = null,
): ?Activity   // null only when the package is switched off

/** @return array{attributes: array<string, mixed>, old: array<string, mixed>} */
public function changes(Model $model, array $original): array
```

- `company_id` and `branch_id` are set on the entry with the package's `tap()`.
- When the caller passes nothing, they come from the session: `active_company_id`, then `active_branch_id` (Chevron), `nas_freights_branch_id` or `nas_trading_branch_id`.
- The session value is used only on company pages (`chevron/*`, `nas-freights/*`, `nas-trading/*`). Elsewhere (admin, profile, login, API) it holds the last company visited. Accounting calls pass the voucher's own `company_id` and `branch_id`. Imports pass the company they import into.
- `changes()` returns the columns an update really changed (without `updated_at`), with their old values. It compares with the row read back from the database, so `100` against a stored `100.00` is not a change.

### Calls in a controller

```php
public function update(UpdateCustomerRequest $request, ChevronCustomer $customer)
{
    $original = $customer->getRawOriginal();

    $customer->update([/* unchanged */]);

    $this->activityLogService->log(
        logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
        description: CustomerActivityEnum::UPDATE->value.': '.$customer->name,
        subject: $customer,
        event: CustomerActivityEnum::UPDATE->name,
        additionalProperties: $this->activityLogService->changes($customer, $original),
    );

    return response()->json(['message' => 'Customer updated successfully.']);
}
```

- Create: `['attributes' => $this->activityLogService->values($model)]` (filled-in values, without id and timestamps).
- Delete: log first, `['old' => $this->activityLogService->values($model)]`, in the same transaction as the delete, so a refused delete leaves no entry.
- Header with item rows (bill, booking, LC, expense, money receipt): one entry per document, holding the header values and the rows written as one readable line. Not one entry per row.
- Pivot `sync` (role permissions, role companies, employee customers, expense head employees, branch access): `listChanges()` stores what was removed and what was added, by name.
- Vouchers are logged inside `VoucherService`, because manual entry, posting and the company voucher screens all write there. The entry holds the lines too (ledger and amount), so a changed ledger is visible even when the total is the same.
- Password change: its own `PASSWORD_CHANGE` entry, with no values.

### Module names and actions

`ActivityLogNameEnum` values carry the company, so the Module filter separates them.

- Shared: `auth`, `profile`, `user`, `role`, `company`, `designation`, `employee`, `account`, `account_mapping`, `voucher`
- Chevron: `chevron_` + `account`, `bill`, `branch`, `job`, `customer`, `expense_category`, `expense_head`, `item`, `job_expense`, `job_type`, `money_receipt`, `port`, `service`
- NAS Freights: `nas_freights_` + one per controller in phase 5
- NAS Trading: `nas_trading_` + one per controller in phase 6

Activity enums are per resource name and shared between companies (`CustomerActivityEnum` serves all three). Cases: `CREATE`, `UPDATE`, `DELETE`, and where the route exists `IMPORT`, `CONFIRM`, `REJECT`, `CANCEL`, `POST`, `CONVERT`, `STATUS_CHANGE`, `DISPATCH`, `DELIVER`, `PASSWORD_CHANGE`.

### Imports

One `IMPORT` entry per run, with file name and counts (inserted, updated, skipped). Not one entry per row. Previews are not logged. A run that finds nothing to import and stops early writes no entry. The central employee import also writes a `DELETE` entry right after its wipe, so the removal is recorded even if the import then fails.

### Not logged

Page views, lists, searches, previews, `loadItems`, company switch, branch selection, and changes the system makes by itself (observers, recalculated balances, console commands).

## 7. Report and permission

| Item | Value |
|---|---|
| Report | `GET /admin/activity-logs`, `Admin\ActivityLogController@index`, view `admin/activity-logs/index` |
| Download | `GET /admin/activity-logs/export/{format}` (`pdf`, `xlsx`, `csv`), same filters |
| My Activity Log | `GET /profile/activity`, view `shared/profile/activity`. The user filter is forced to the signed-in user on the server |
| Request classes | `IndexActivityLogRequest` (permission and rules), following `Requests/Admin/User` |
| Query | One `ActivityLogReportService` used by both pages and the downloads |
| Menu | Link in `admin/layouts/app.blade.php`; button on `shared/profile/show.blade.php` |
| Permission | `admin.activity-logs.list` in `PermissionSeeder` |

Super users see the report at once. Other roles need the permission.

## 8. Tests

- Service: properties, redaction at every depth, `changes()`, company and branch from session, none on admin routes.
- Auth: login, failed login, inactive account, logout. The password is never stored.
- Report: permission, filters, My Activity Log shows only own rows, downloads.
- Per module: one test for each create, update, delete and special action.
- Route coverage: one test reads every non-GET route and requires its controller action to be listed as logged or ignored. A new route fails the test until someone decides. During rollout a third "pending" list is allowed; it must be empty at the end. This is the guard against forgotten calls, which is the main weakness of explicit logging. It checks the decision, not the call; the module tests check the call.

## 9. Risks

- Explicit calls can be forgotten. See the route coverage test.
- A failing log inside a transaction rolls back the business write. This is the same as the reference.
- PDF and Excel are built in memory, so PDF stops at 2,000 rows and Excel at 20,000. CSV is streamed and has no limit.
- Login writes to `activity_log`. Deploy with `composer install` and `php artisan migrate` together, or login fails.
- The web login has no rate limit (it had none before either). Every wrong password now also adds a log row.
- NAS Trading write routes check company access only, not role permissions. The log shows who did what, but does not stop them. This is outside this plan.
- Fixed in phase 8: NAS Freights web imports read and deleted whatever file the `file_path` form field named. Only a file directly inside `imports/` is accepted now.
- `admin.employees.import` validates the single-employee form fields, so a rows-only upload is refused (422). No view calls it. Outside this plan.
- The cleanup needs the server's scheduler (`php artisan schedule:run` every minute).

## 10. Decisions (recommended default first)

1. Add the dependency `spatie/laravel-activitylog` `^4.12` and the new folder `app/Enums/Activity`: **yes**. Version 5 needs PHP 8.4 and this machine has 8.3.
2. How to protect the `/api` imports: **done with HTTP Basic login** on the same URLs (username and password of an active super user, 60 requests a minute). Postman, scripts and curl support it. Production must use HTTPS.
3. Save old values on update and show them in a View dialog: **yes**.
4. Keep 365 days: **yes**.
5. Log company switch and branch selection: **no**.

## 11. Deployment

Do these in order. Steps 1 and 2 belong together: login writes to `activity_log`, so new code without the table breaks login.

1. Deploy the code, then `composer install --no-dev`.
2. `php artisan migrate --force`
3. `php artisan db:seed --class=PermissionSeeder --force` (it only creates permissions that are missing)
4. `php artisan optimize:clear`
5. Admin, Roles: give `admin.activity-logs.list` to the roles that may see the report. Super users already can. Any `admin.*` permission also opens the admin panel.
6. Add the scheduler once, for example in cPanel Cron Jobs: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
7. Tell whoever runs the `/api` imports to send HTTP Basic Auth (an active super user's username and password). The site must use HTTPS.
8. Check: log out and in, then open `/admin/activity-logs`.

## Progress checklist

### Phase 0 - close open routes
- [x] Every import route in `routes/api.php` needs a super user login (decision 2); `GET /api` stays open as a health check
- [x] `/clear-cache` needs a signed-in admin
- [x] Update the import tests

### Phase 1 - foundation and auth
- [x] Install the package (4.12.3), publish migrations, add the company and branch migration (run on the local database)
- [x] `ActivityLogService`, `ActivityLogNameEnum` with `label()`, `AuthActivityEnum`
- [x] `AuthController`: login, failed login, inactive account (as failed login), logout (log before `Auth::logout()`)
- [x] Failed `/api` Basic login is logged as a failed login
- [x] `ProfileController`: `update`, `updatePassword`
- [x] Schedule `activitylog:clean --force` in `routes/console.php`
- [x] Route coverage test with the pending list (229 actions pending)

### Phase 2 - report
Built before the modules, so entries can be checked on screen as each module is added.
- [x] `ActivityLogReportService`, request class, controller, view, menu, permission in the seeder
- [x] Detail dialog for old and new values
- [x] Downloads (PDF, Excel, CSV)
- [x] My Activity Log page
- [x] Browser check of both pages (see phase 8)

### Phase 3 - admin and accounting
- [x] `UserController`, `RoleController` (permission and company sync), `DesignationController`, `CompanyController@update`
- [x] `EmployeeController`: store, update, destroy, `updateUnified`, `destroyUnified`, `saveBranchAccess`, and the NAS Freights and NAS Trading store, update, destroy
- [x] `Accounting\AccountController`: store, update, destroy
- [x] `Accounting\MappingController`: store, update, destroy, `saveFundLedger`, `savePartyHeads`
- [x] `Accounting\VoucherController`: store, update, cancel
- [x] `Accounting\PostingController`: post, `postMany` (one entry per voucher posted)

### Phase 4 - Chevron
- [x] Masters: `Account`, `Branch`, `Customer`, `ExpenseCategory`, `ExpenseHead` (and `syncEmployees`), `Item` (and `quickStore`), `JobType`, `Port`, `Service`
- [x] `CnfJobController`: store, update, destroy, `storePartial`
- [x] `BillController`, `JobExpenseController`, `MoneyReceiptController`: store, update, destroy
- [x] `BillVoucherController`, `JobExpenseVoucherController`, `MoneyReceiptVoucherController`: store (covered by `VoucherService` in phase 3)

### Phase 5 - NAS Freights
- [x] Masters: `Bank`, `BillItemDescription`, `Branch`, `ContainerType`, `Customer`, `ExpenseCategory`, `ExpenseHead`, `OverseasAgent`, `PackageType`, `ShippingCarrier`, `Supplier`, `Vehicle`
- [x] `Booking` (and confirm, reject), `FreightBooking`, `FreightBookingExpense`
- [x] `FreightExportBooking` (and the two quick stores), `FreightExportBookingBill`, `FreightExportBookingExpense@update`, `FreightExportBookingTransport@update`
- [x] `CustomerBill`, `SupplierBill` (and confirm), `MoneyReceipt@store`, `SupplierPayment@store`
- [x] `Rfq`: store, update, destroy, `convertToFreightBooking`, `updateStatus`

### Phase 6 - NAS Trading
- [x] Masters: `Bank`, `Branch`, `CnfAgent`, `Customer`, `ExpenseHead`, `Importer`, `Item`, `Port`, `PsiCompany`, `Supplier`, `TransportCompany`
- [x] `Lc`, `LcExpense`, `Shipment`, `Delivery` (store, update, deliver, dispatch)
- [x] `CustomerBill`, `LcBillStatement` (and confirm), `MoneyReceipt@store`

### Phase 7 - imports
- [x] The 11 import controllers under `Controllers/Api` (the Dhaka job expense import has no test: it needs `/usr/bin/python3`)
- [x] `Accounting\AccountController@import`, `Admin\EmployeeController@import`
- [x] `Chevron\ExpenseCategoryController@import`, `Chevron\ExpenseHeadController@import`
- [x] `NasFreights\ImportController` (all import actions), `NasTrading\ImportController@import`

### Phase 8 - rollout
- [x] Route coverage pending list is empty and removed
- [x] Close the `file_path` hole in the NAS Freights web imports
- [x] Local database: migrations and `PermissionSeeder` (it added only `admin.activity-logs.list`)
- [x] Browser check of the report, detail dialog, filters, downloads and My Activity Log (headless Chrome, throwaway database with made-up data; the PDF was downloaded but not viewed). It found and fixed sideways scrolling on phones
- [ ] Give `admin.activity-logs.list` to the chosen roles
- [ ] Deploy to the server and set up the scheduler (section 11)
