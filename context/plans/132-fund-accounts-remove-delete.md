# 132 — Fund accounts: remove Delete from every company

**Status:** built 2026-12-30. Open: local migration (2.3) and browser check (4.4).

## Goal

No company or branch can delete a row of `acc_funds`. A fund that is no longer used is switched to **Inactive** in the Edit popup (already works).

All three fund screens share one controller, one view and one request set, so one change covers Chevron Accounts, NAS Freights Banks and NAS Trading Banks. Funds belong to a company, not to a branch.

## Review of the current delete

- `app/Http/Controllers/Shared/FundController.php:L79-92`: 🔴 bug: `destroy()` hard-deletes a fund that is not in use. Remove the method.
- `app/Models/Accounting/AccFund.php:L53`: 🔴 bug: NAS Trading has `permission => null`, so any signed-in user of that screen can delete. Removing the route closes it.
- `app/Http/Controllers/Shared/FundController.php:L139-143`: 🟡 risk: red trash button sits beside Edit. Remove it; keep Edit only.
- `resources/views/shared/funds/index.blade.php:L244-258`: 🔵 nit: `.btn-delete` handler becomes dead. Remove it.
- `app/Models/Accounting/AccFund.php:L59-71, L125-150`: 🔵 nit: `REFERENCES` and `isUsed()` serve only `destroy()`. Remove both.
- `database/seeders/PermissionSeeder.php:L158, L351, L459`: 🟡 risk: the role screen would still offer a delete tick that does nothing. Remove the three permissions.

## UI

- Action column shows the Edit button only. Column order and size stay.
- No new button, note or confirm popup. The Active switch is the way to retire a fund.

## Phase 1 — Remove delete from the code

- [x] 1.1 Remove the `Route::delete('/{fund}', ...)` line in `routes/chevron.php`, `routes/nas-freights.php` and `routes/nas-trading.php`.
- [x] 1.2 `FundController`: remove `destroy()`, the delete button, `$canDelete`, the `$panel` argument of `actions()`, and the unused imports.
- [x] 1.3 Delete `app/Http/Requests/Shared/Fund/DestroyFundRequest.php`.
- [x] 1.4 `shared/funds/index.blade.php`: remove the `.btn-delete` click handler.
- [x] 1.5 `AccFund`: remove `REFERENCES`, `isUsed()` and the imports only they used.

## Phase 2 — Remove the delete permissions

- [x] 2.1 `PermissionSeeder`: remove `cnf.account.delete`, `freight.bank.delete` and `banks.delete`.
- [x] 2.2 New migration that deletes those three rows from `permissions`. Role links go with them (cascade). `down()` puts the permissions back, but not the role links.
- [ ] 2.3 Run the migration on the local database, only after a separate yes.

## Phase 3 — Tests

- [x] 3.1 `tests/Feature/Accounting/FundScreenTest.php`: new test for all three companies: `DELETE {screen}/{fund}` returns 405, the row stays, and the list has no delete button. Remove `test_a_fund_a_document_points_at_cannot_be_deleted` and the other destroy calls.
- [x] 3.2 `tests/Feature/NasFreights/BankTest.php`: remove `test_destroy_deletes_bank` and the destroy line in the permission test.
- [x] 3.3 `tests/Feature/NasFreights/FreightExportBookingBillBankTest.php`: remove `test_a_bank_saved_on_a_bill_cannot_be_deleted`.
- [x] 3.4 `tests/Feature/Chevron/SettingsRolePermissionTest.php`: remove the `DestroyFundRequest` entry and import.
- [x] 3.5 `tests/Feature/ActivityLog/ActivityLogRouteCoverageTest.php`: remove the three fund `destroy` entries.

Approving this plan approves removing the three tests named above.

## Phase 4 — Verify

- [x] 4.1 `vendor/bin/pint --dirty --format agent`
- [x] 4.2 Run the five test files above, plus `ChevronAccountObserverTest`, `FundContraLedgerTest` and `FundLedgerListTest`.
- [x] 4.3 `php artisan route:list --path=settings` and `--path=banks`: no fund DELETE route.
- [ ] 4.4 Browser: the three fund screens show Edit only.

## Not changed

- `AccFundObserver::deleted()` and the `DELETE` cases of the activity enums: old log rows and existing tests use them.
- No model or database block on `$fund->delete()`. After this change no screen or route calls it.

## Result

- 143 tests pass, 2 fail for reasons outside this plan: `ActivityLogRouteCoverageTest` (9 unlisted write routes from other work) and `SettingsRolePermissionTest` (`QuickStoreItemRequest` lets any signed-in user through).
- Migration `2026_12_30_121705_remove_fund_delete_permissions` checked up and down on an in-memory database only.
