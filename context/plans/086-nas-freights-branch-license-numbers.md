# 086 — NAS Freights: Sea, Air and Road license numbers on the branch

Status: Built and tested 2026-12-27; local migrations and browser check open
Date: 2026-12-27
Module: NAS Freights (Import)
Related: `066-nas-freights-import-bill-debit-note-print.md`

## 1. What is wanted

Each NAS Freights branch stores three license numbers. The import debit note prints the one that matches the job's shipment mode (`service_type`: Sea, Air, Road). "Transport" means Road. No license table.

## 2. Decisions (defaults)

| # | Decision |
|---|---|
| D1 | Three nullable columns on `nas_freights_branches`: `sea_license_no`, `air_license_no`, `road_license_no` (50 characters). |
| D2 | The migration fills all three on existing branches with `0683/2026`, so prints look the same until a number is edited. |
| D3 | The print uses the bill's branch. A blank number prints the payment term without the license bracket. |
| D4 | The number is not copied onto the bill. A reprinted old bill shows the branch's current number. |
| D5 | The label stays `F/F LICENSE NO` for all three modes. |

Out of scope: export and transport bills, other print pages, new columns on the branch list table.

## 3. Review of the current code

- `freight-import-booking-bills/print.blade.php:L253`: 🔴 bug: `0683/2026` is hardcoded. Read it from the bill's branch by `service_type`.
- `NasFreightsBranch.php:L14`: `$fillable` has no license fields. Add the three.
- `NasFreightsFreightImportBookingBill.php:L75`: no `branch()` relation. Add it next to `bank()`.
- `FreightImportBookingBillController.php:L196`: `printView` does not load the branch. Add `branch` to `load()`.
- `StoreBranchRequest.php` and `UpdateBranchRequest.php`: only `name` is validated. Add `['nullable', 'string', 'max:50']` for each license.
- `BranchController.php:L52` and `L77`: `create()` and `update()` list fields one by one. Add the three.
- `settings/branches/index.blade.php:L244`: 🟡 risk: jQuery `.data()` turns `0683` into `683`. Read the license values with `.attr('data-...')`.

## 4. Branch form (Add and Edit modal)

One row between Phone and Active, three `col-md-4` fields. They stack on a phone.

| Label | Input id | Placeholder |
|---|---|---|
| Sea License No | `branchSeaLicense` | e.g. 0683/2026 |
| Air License No | `branchAirLicense` | e.g. 0683/2026 |
| Road License No | `branchRoadLicense` | e.g. 0683/2026 |

- Each label has `for`, so it is linked to its input. All three are optional.
- `maxlength="50"` stops a too-long value in the field itself.
- Write the three inputs out plainly (no loop).
- Saving keeps the current spinner and success or error message.

## 5. Phases

### Phase 1: Data
- [x] Migrations: `add_license_numbers_to_nas_freights_branches_table` (three columns after `phone`, `down()` drops them) and `backfill_license_numbers_on_nas_freights_branches` (D2), kept apart so schema and data do not mix.
- [x] `NasFreightsBranch`: add to `$fillable`; add `licenseNoFor(?string $mode): ?string` (`Sea`, `Air`, `Road`, otherwise `null`).

### Phase 2: Branch settings
- [x] Store and Update requests: license rules.
- [x] `BranchController`: save the three fields; add the three `data-` attributes to the edit button.
- [x] `index.blade.php`: three inputs; clear on Add; fill on Edit with `.attr()`; send in the AJAX data.

### Phase 3: Import debit note
- [x] Import bill model: `branch()` relation.
- [x] `printView`: load `branch`.
- [x] Print view: `$bill->branch?->licenseNoFor($booking->service_type)`; show the bracket only when filled.

### Phase 4: Verify
- [x] `FreightImportBookingBillTest`: Sea, Air and Road jobs print their own number, a blank number prints no bracket, and the branch form saves a value with a leading zero unchanged (16 tests pass).
- [x] `php artisan test --compact tests/Feature/NasFreights/FreightImportBookingBillTest.php`
- [x] `vendor/bin/pint --dirty --format agent`
- [ ] Run the migration locally (ask first).
- [ ] Browser check: edit a branch, then print one Sea, Air and Road bill.
