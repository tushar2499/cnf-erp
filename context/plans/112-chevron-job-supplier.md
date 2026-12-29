# Chevron job form: supplier dropdown, quick add, Suppliers setting

- **Status:** In progress. Built and tested; local address migration and browser check open. Address optional
- **Date:** 2026-12-29
- **Module:** Chevron
- **Related:** `091-chevron-job-cargo-lines.md` (same settings list and permission pattern)

## 1. Request

- Party & Goods on the job form gets a Supplier, shown the same way as Party Name and Party Address.
- Supplier is picked from a dropdown.
- A missing supplier can be added from the job form.
- A supplier has a name and an address. The address is optional (changed 2026-12-29).
- Settings gets full add, list, edit and delete for suppliers.

## 2. Decisions (change any before build)

| # | Decision | Why |
|---|---|---|
| D1 | "Wise of party address" means: Supplier plus Supplier Address, like Party Name plus Party Address. Suppliers are **not** tied to a party. | A supplier was described with name and address only |
| D2 | Supplier is optional on the job | Saved jobs have no supplier |
| D3 | One supplier list for all Chevron branches | Same as Items and Cargo Types |
| D4 | Job stores `supplier_id` only. Name and address are read from the supplier. Changed 2026-12-29 on request | The address belongs to the supplier. A change to it shows on every job of that supplier, old ones too |
| D5 | Added beyond the request: **Active** switch | A used supplier cannot be deleted, so it needs a way to leave the dropdown |
| D6 | Added beyond the request: Supplier rows on job **View** and job **Print** | Saved data must be visible |
| D7 | Not included: job list column, Excel job imports, bill prints | Not asked. Nevian bill has an empty Supplier box (`formats/nevian.blade.php:199`); say if it should print there |

## 3. Data

**`chevron_suppliers`** (new): `id`, `name` (255, unique), `address` (text, nullable), `is_active` (default true), `created_by`, `updated_by`, timestamps.

**`chevron_jobs`** (add): `supplier_id` (nullable, foreign key, restrict on delete).

**Permissions** (by migration and `PermissionSeeder`): company 1, module `Suppliers`, `cnf.supplier.list` / `create` / `edit` / `delete`, sorting 160 to 163.

## 4. Screens

### Job form, Party & Goods

Existing fields do not move. Supplier sits under Party, so the two pairs line up.

```
| Party Name *        | Party Address        | Goods Name *   [+ New] |
| Supplier    [+ New] | Supplier Address     |                        |
| Pack / Gross / Net lines ...                                        |
```

- Supplier: Select2 AJAX, active suppliers only, clearable, placeholder `Search supplier by name...`. It needs an empty `<option value="">` first, otherwise a cleared box posts nothing and the old supplier stays.
- Picking a supplier fills Supplier Address. Clearing empties it. The address box is read-only and is not posted (placeholder `Comes from the supplier`).
- The preselected option reads `old('supplier_id', $job?->supplier_id)`, so it survives a failed save.
- `+ New` shows only with `cnf.supplier.create`.

### Quick add popup

- Standard small popup, its own `<form>` outside the job form. Enter saves.
- **Name** * (`e.g. Shanghai Textile Co. Ltd.`), **Address** (`e.g. 88 Pudong Road, Shanghai, China`).
- Focus goes to Name on open. Errors show under their field. Save button is disabled with a spinner while saving.
- Save & Select: the new supplier is selected and the address filled. Nothing else on the job form changes.

### Settings, Suppliers

- Copy of the Cargo Types page: DataTables server side (#, Action, Name, Address, Status), add and edit popup, SweetAlert delete.
- Icon buttons carry `aria-label` with the supplier name.
- Delete of a supplier used on a job returns 422: "make it inactive instead".
- Sidebar link and menu search entry under Settings.

## 5. Rules

- Name required, address optional. Name max 255, address max 500.
- Name is squished (`Str::squish`) before the unique check, so double spaces do not make a second supplier.
- Job: `supplier_id` nullable, `exists` in `chevron_suppliers`.
- Partial job copies the supplier (`replicate()` already copies the column; test proves it).
- Create, edit and delete are written to the activity log.

## 6. Phases

### Phase 1: data
- [x] Migration: create `chevron_suppliers`
- [x] Migration: add `supplier_id` to `chevron_jobs`
- [x] Migration and `PermissionSeeder`: four `cnf.supplier.*` permissions
- [x] Model `ChevronSupplier` (`HasAuditUsers`, `jobs()`); `ChevronJob` fillable and `supplier()`
- [x] Run the three migrations locally (ran 2026-12-29)
- [x] Migration: `address` nullable
- [ ] Run that migration locally (ask first)

### Phase 2: settings CRUD
- [x] `SupplierRequest` (one request for all actions, as `CargoTypeRequest`)
- [x] `SupplierController` under `Chevron`; reuse `SupplierActivityEnum`; add `ActivityLogNameEnum::CHEVRON_SUPPLIER`
- [x] Routes `chevron.settings.suppliers.*` in `routes/chevron.php`
- [x] View `chevron/settings/suppliers/index.blade.php`
- [x] Sidebar link and menu search in `chevron/layouts/app.blade.php`

### Phase 3: job form
- [x] Route `chevron.cnf.jobs.search-suppliers`; `CnfJobController::searchSuppliers`
- [x] Rules in `StoreJobRequest` and `UpdateJobRequest`
- [x] `formData()` passes the selected supplier
- [x] Supplier and Supplier Address fields, Select2 script
- [x] Quick add popup (posts to `chevron.settings.suppliers.store`)

### Phase 4: view and print
- [x] Supplier rows in `jobs/show.blade.php`
- [x] Supplier rows in `jobs/print.blade.php`; long address wraps, nothing cropped

### Phase 5: verify
- [x] `tests/Feature/Chevron/JobSupplierTest.php`: CRUD, permissions, unique after squish, used supplier not deletable, job store and update and clear, invalid id rejected, partial copy, inactive hidden from search but kept on its job
- [x] `php artisan test --compact` for the new test, `JobLinesTest`, `JobCargoLinesTest`, `PartialJobTest`, `TransportJobFormTest`
- [x] `vendor/bin/pint --dirty --format agent`
- [ ] Browser check: pick, clear, quick add, failed save keeps supplier, print

Built 2026-12-29: 107 job tests pass. Headless Chrome with a mocked server checked quick add, select, clear and field alignment. It found that the job form's required check also ran on the popup's submit (`create.blade.php`, the `$('form')` handler); fixed. The real dropdown search, the Settings page and the print layout still need the browser check after the migrations.

## 7. Review of code this work touches

- `CnfJobController.php:L418-420`: 🟡 risk: `searchItems` `orWhere` is not grouped, so an inactive item matches by code. Group the two `like` in a `where` closure. Not fixed here; `searchSuppliers` must not copy it.
- `CnfJobController.php:L589`: 🟡 risk: `$request->except()` sends every posted field to `fill()`, so an unchecked `supplier_id` fails as a 500 on the foreign key. Add the `exists` rule (section 5).
- `jobs/create.blade.php:L484,L505`: 🟡 risk: Party and Goods preselect from `$job` only, not `old()`, so after a failed save the box looks empty while the hidden value still posts. Not fixed here; the Supplier box uses `old()`.

Note: `ChevronJob.php` has uncommitted changes from other work. Edit in place; no stash.
