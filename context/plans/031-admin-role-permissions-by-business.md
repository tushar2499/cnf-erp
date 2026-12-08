# Admin: role permissions by business

Status: Implemented and verified
Date: 2026-12-08
Module: Admin

Related: [014-admin-user-activity-log.md](014-admin-user-activity-log.md) (role changes are logged by permission name), [028-nas-freights-import-booking-requirements.md](028-nas-freights-import-booking-requirements.md) (import booking).

## Goal

On the role create and edit page, NAS Freights permissions are chosen by business: **Transport**, **Import**, **Export**.

- A person who handles Transport only does not see Import or Export modules.
- All three businesses can be given to one role.
- Modules used by every business are always shown.
- Overseas Agents and Shipping Carriers show for Import and Export, not for Transport.
- Reports per business can be added later without changing the screen.
- Another company can get businesses later through the same config file.

## Problem

The form has two levels: company, then module. NAS Freights has 24 modules and 112 permissions in one flat list, and related modules are far apart (Import Bookings is 2nd, Import Expenses is 21st).

## Module map (NAS Freights)

Taken from the data each screen reads. Module names are the ones stored in `permissions.module`.

| Group on screen | Modules | Permissions | Why |
|---|---|---|---|
| Transport | Transport Bookings, Customer Bills, Supplier Bills, Money Receipts, Supplier Payments, Due List, Reports, Data Upload (new) | 38 | Bills, receipts, payments, dues, the three reports and the uploads read transport data only |
| Import | RFQ, Freight Import Bookings, Import Expenses | 17 | RFQ is handled by Import (corrected 2026-12-08) |
| Export | Freight Export Bookings, Export Booking Bills, Banks, Bill Item Descriptions | 21 | Banks and descriptions are used only by the export booking bill |
| Import + Export | Overseas Agents, Shipping Carriers, Container Types, Package Types, Expense Categories, Expense Heads | 24 | Used by both booking or expense screens |
| Transport + Export | Vehicles, Suppliers | 9 | The export booking transport screen picks both |
| All businesses | Customers, Freight Branches | 9 | |

Total: 118 (112 today and 6 new).

## Screen

```
[SYS System] [CNF Chevron Lines] [FREIGHT NAS Freights] [TRADING NAS Trading]
[Transport 7]  [Import]  [Export]  [All 12]

[ ] Select all  12 / 56                                  [Search permissions...]
[ ] TRANSPORT                                                              7 / 38
    [x] Transport Bookings   [x] List  [x] Create  [x] Edit ...
    [ ] Customer Bills       [ ] List  [ ] View    [ ] Create ...
[ ] TRANSPORT + EXPORT                                                      0 / 9
[ ] ALL BUSINESSES                                                          5 / 9
```

- The business tabs use the same buttons as the company tabs.
- One row per module: module checkbox and name, then its actions. Same layout as the role page of `inventory_of_manufacturing`.
- Search box and "select all", as in that page.
- Each module appears once in the page, even when two businesses use it.
- Flat rows. No cards, hint text or explainer text.
- The `System` tab, Chevron and NAS Trading use the same rows, without business tabs.

## Rules

1. The business tabs only choose what is on screen. They grant nothing and clear nothing.
2. A business tab shows the groups that business uses, and "All businesses". The "All" tab shows every group.
3. A tick stays when another tab is opened, and is saved with the role.
4. A business tab counts the ticked permissions of its own and shared groups, not those of "All businesses". "All" counts every ticked permission of the company.
5. "Select all" ticks only what the open tab shows. During a search it ticks only what the search shows. The group and module checkboxes work the same way.
6. Search only narrows what is on screen. It never clears a tick.
7. The page opens on the tab of a ticked permission, a business's own group before a shared one, else on the first business.

## Config

One file, `config/permission_businesses.php`, keyed by company type. A company type that is not listed gets no business tabs.

```php
return [
    'freight' => [
        'businesses' => ['transport' => 'Transport', 'import' => 'Import', 'export' => 'Export'],
        'modules' => [
            'Transport Bookings' => ['transport'],
            'Overseas Agents' => ['import', 'export'],
            'Vehicles' => ['transport', 'export'],
            'Customers' => ['transport', 'import', 'export'],
            // every module of the table above
        ],
    ],
];
```

A module that is not listed shows under "All businesses", so nothing can vanish. A test fails to force the entry.

A future report: add its permission to the seeder in its own module (for example `Import Reports`) and add one config line.

## Decisions (defaults applied)

1. The module map above matches how the staff work.
2. RFQ belongs to Import only (2026-12-08).
3. A new role opens on the Transport tab.
4. The customer quick add on the export booking page needs `freight.customer.create`. Roles without it lose that button.

## Phase 1: permission data

File: `database/seeders/PermissionSeeder.php`

- [x] Add the six upload permissions that code checks but nobody can be given, company 2, module `Data Upload`, sorting order 260 to 265: `freight.import.bookings`, `freight.import.booking-updates`, `freight.import.vehicles`, `freight.import.customer-bills`, `freight.import.customer-bill-summary`, `freight.import.supplier-payments`.
- [x] Add the 85 NAS Trading permissions that are in the local database but not in the seeder. Copy `name`, `module` and `sorting_order` from the database.
- [x] Add `cnf.customer.view`, also in the database only. Chevron customer create, edit and delete move to 52, 53 and 54, as in the database.
- [x] Use `updateOrCreate` instead of `firstOrCreate`, so a changed `module` or `sorting_order` reaches existing rows.

Compared with the local database (2026-12-08), the seeder adds the six upload permissions and changes no module. It changes the sorting order of 9 existing rows: 4 System, 5 Chevron bill. The seeder is run in phase 5.

Tests: `tests/Feature/Admin/PermissionSeederTest.php` (new).

- [x] The seeder gives 318 permissions.
- [x] The six upload permissions are in `Data Upload` of NAS Freights.
- [x] Running it twice adds none.
- [x] A changed module on an existing row is put back.
- [x] Every literal `hasPermission('...')` name in `app/` and `resources/` is seeded.

Run:

```bash
php artisan test --compact tests/Feature/Admin/PermissionSeederTest.php
vendor/bin/pint --dirty --format agent
```

## Phase 2: customer quick add

`quickStoreCustomer` has no permission check.

- [x] New `app/Http/Requests/NasFreights/FreightExportBooking/QuickStoreCustomerRequest.php`: `authorize()` needs `freight.customer.create`, rules moved from the controller. Follow `QuickStoreOverseasAgentRequest`.
- [x] `FreightExportBookingController::quickStoreCustomer` takes that request.
- [x] `freight-export-bookings/create.blade.php`: show `#btnQuickCustomer` only with the permission, as the overseas agent button is.
- [x] Same file: show `#quickCustomerModal` only with the permission.

On the local database (2026-12-08) two roles can create export bookings but have no `freight.customer.create`, so they lose the button: `NAS F&L_DHK_EXPORT` and `NAS F&L_DHK_EXPORT DATA ENTRY` (2 active users each).

Tests: `tests/Feature/NasFreights/ExportBookingQuickCustomerTest.php` (new).

- [x] Without the permission the request returns 403 and creates nothing.
- [x] With the permission the customer is created.
- [x] A blank name is still rejected.
- [x] The page shows the button and modal only with the permission.
- [x] `NasFreightsActivityLogTest` and `ActivityLogRouteCoverageTest` give the same result as before (one route coverage failure, for three routes outside this plan).

Also run: `FreightExportBookingTest`. Two tests fail there before and after this phase: they expect booking numbers that start with `FEB-`, the model makes `NASEXP`.

Run:

```bash
php artisan test --compact tests/Feature/NasFreights/ExportBookingQuickCustomerTest.php tests/Feature/ActivityLog/NasFreightsActivityLogTest.php tests/Feature/ActivityLog/ActivityLogRouteCoverageTest.php
vendor/bin/pint --dirty --format agent
```

## Phase 3: business map and grouping

- [x] New `config/permission_businesses.php` with all 25 NAS Freights modules, listed in group order.
- [x] New `app/Services/PermissionGroupService.php`: takes a company type and its permissions and returns the ordered groups (label, businesses, modules, permissions). Groups follow their first appearance in the config.
- [x] A module that is not listed goes to "All businesses", which is always last.
- [x] A company type that is not in the config gets one group without business checkboxes.
- [x] The service works out which businesses start ticked from the ticked permissions (rule 7).
- [x] `Admin\RoleController::create` and `edit` pass the groups to the view.

The view gets them as `companyGroups`, keyed by company id: `businesses`, `ticked` and `groups` (`key`, `label`, `businesses`, `always_shown`, `modules`). The page does not use them until phase 4. The `System` permissions are not grouped yet; phase 4 passes them through the same service with a null company type.

Tests: `tests/Feature/Admin/RolePermissionBusinessTest.php` (new).

- [x] Group sizes are 38, 17, 21, 24, 9 and 9 (RFQ moved to Import on 2026-12-08).
- [x] Every NAS Freights module of the seeder is in the config, and every config module exists.
- [x] Overseas Agents and Shipping Carriers belong to Import and Export only.
- [x] Modules keep their actions in sorting order.
- [x] An unlisted module lands in "All businesses".
- [x] Chevron and NAS Trading get no business checkboxes.
- [x] The ticked businesses follow rule 7, with ids as numbers or as text.
- [x] The create and edit pages receive the groups; edit ticks the saved role's businesses.

Run:

```bash
php artisan test --compact tests/Feature/Admin/RolePermissionBusinessTest.php
vendor/bin/pint --dirty --format agent
```

## Phase 4: role create and edit page

Files: `resources/views/admin/roles/form.blade.php` and a new `_module-rows.blade.php`.

- [x] One partial draws the module rows for the `System` tab and every company tab, replacing the two copies of the markup.
- [x] Business checkboxes on the NAS Freights tab (rules 1, 3 and 8).
- [x] Group headings with their own checkbox and count.
- [x] Search box. Pressing Enter in it does not save the role.
- [x] "Select all" ticks only what is shown (rule 5).
- [x] Unticking a business confirms with SweetAlert2, then clears (rule 4).
- [x] Real, visible checkboxes that work by keyboard, each tied to a label.
- [x] Action labels with `Str::headline` ("Post Voucher").
- [x] Ticks come from the old input when the form returns with an error, even when it is empty, else from the saved role.
- [x] The summary panel counts and the posted field `permission_ids[]` stay as they are.

Tests: add to `RolePermissionBusinessTest`.

- [x] The create page shows the three business checkboxes and each module once.
- [x] The edit page marks the saved permissions and ticks their businesses.
- [x] After a validation error the ticks are still there.
- [x] Saving a Transport role stores only the ticked permissions and links only NAS Freights.
- [x] `AdminActivityLogTest` and `AdminAuditTest` still pass.
- [x] A form returned with nothing ticked does not bring back the saved ticks.

The page script has no PHPUnit test. It was checked in headless Edge on a page rendered from test data (26 checks: businesses, confirm, select all, search, Enter, counters). The checks on the real app are in phase 5.

Run:

```bash
php artisan test --compact tests/Feature/Admin/RolePermissionBusinessTest.php tests/Feature/ActivityLog/AdminActivityLogTest.php tests/Feature/Audit/AdminAuditTest.php
vendor/bin/pint --dirty --format agent
```

## Phase 5: finish

- [x] All tests of phases 1 to 4 pass together.
- [x] Pint is clean.
- [x] Run `php artisan db:seed --class=PermissionSeeder` on the local database.
- [x] Browser check: Transport only shows no Overseas Agents or Shipping Carriers.
- [x] Browser check: ticking Import shows both.
- [x] Browser check: tick some Import permissions, untick Import, the confirm appears and the ticks are cleared.
- [x] Browser check: save a role, open it again, the right businesses are ticked.
- [x] Browser check: a user with a Transport only role sees no Freight Import or Freight Export menu.
- [x] Update this status and the plans index.

Results (2026-12-08):

- Tests: 68 pass and 1 fails. The failure is `ActivityLogRouteCoverageTest`, for three routes outside this plan, as before this plan.
- Seeder on the local database: 312 to 318 permissions, 9 sorting orders changed, none removed, role permissions unchanged.
- Browser checks: headless Edge with real clicks and a real login, against the app on a temporary copy of the local database (companies, permissions and freight branches only). The temporary database was dropped afterwards.

## Phase 6: business tabs

The business checkboxes of phase 4 become tabs like the company tabs (requested 2026-12-08). Phases 3 to 5 above describe the checkboxes; their rule numbers refer to the rules of that time.

- [x] Tabs `Transport`, `Import`, `Export` and `All` on the NAS Freights tab, with the company tab button style.
- [x] `All` replaces ticking all three businesses.
- [x] A ticked count on each tab.
- [x] Switching tabs clears nothing, so the confirm dialog is removed.
- [x] `PermissionGroupService` returns `active`, the tab that opens first, in place of `ticked`.
- [x] The company tab script is limited to the company tab bar.
- [x] Tests updated in `RolePermissionBusinessTest`.
- [x] Browser check in headless Edge on a page rendered from test data: tabs, counts, "select all", search, company switch.

## Review findings (code before this change)

Fixed by this plan:

- `PermissionSeeder.php:L329`: 🔴 bug: seeds 7 NAS Trading permissions, the local database has 92. A fresh install loses 85.
- `PermissionSeeder.php:L343`: 🔴 bug: `firstOrCreate` never updates an existing row.
- `ImportBookingsRequest.php:L13` and the five other upload requests: 🔴 bug: the permission is checked but does not exist.
- `FreightExportBookingController.php:L246`: 🔴 bug: any user with NAS Freights access can create a customer.
- `form.blade.php:L179`: 🟡 risk: `display:none` checkboxes cannot be reached by keyboard.
- `form.blade.php:L381`, `L460`: 🟡 risk: ticks are lost when the form returns with an error.
- `form.blade.php:L382`, `L461`: 🔵 nit: labels read "Post-voucher".

## Not in this plan

- **NAS Trading has no permission checks.** Ticking or unticking its permissions changes nothing, so anyone with access to that company can use all of it. This needs its own plan.
- The RFQ form still offers an export type, although the RFQ permissions are under Import.
- The NAS Freights dashboard shows transport figures only.
- `User::hasPermission` matches the name only, not the company. NAS Trading names have no prefix.
- The dropdown search routes have no permission check. This is why a booking form can pick an overseas agent without the Overseas Agents permission.
- The role view, user view and profile pages keep their grouping by module.

## Progress checklist

- [x] Phase 1: permission data
- [x] Phase 2: customer quick add
- [x] Phase 3: business map and grouping
- [x] Phase 4: role create and edit page
- [x] Phase 5: finish
- [x] Phase 6: business tabs
