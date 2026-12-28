# Container and LCL lines on the Chevron job form

Status: In progress. Built and tested 2026-12-28; the real-site click-through is open
Date: 2026-12-28
Module: Chevron
Related: `049` job lines (same "column keeps the total, lines in a table" rule), `028` NAS Freights import booking (the cargo row behaviour to copy)

## 1. What changes

In "Container & Freight" on job create and edit, the free text `Container No` and `No of Container` inputs become cargo lines. Each line has a Load Type:

| Load Type | Dropdown shown | Other inputs |
|---|---|---|
| Container | Container Type (20GP, 40HC, ...) | Qty, Container No |
| LCL | Package Type (Carton, Pallet, ...) | Qty |

`Commodity`, `POL`, `Destination` and `ETD Date` stay as they are.

```
Container & Freight
 Load Type      Container / Package Type   Qty   Container No     [+ Add Line]
 [Container v]  [40HC v]                   2     MSCU1234567, ..          [x]
 [LCL       v]  [Carton v]                 120   -                        [x]
 No of Container: 2 (read only)
 Commodity | POL | Destination | ETD Date
```

## 2. Review of the current code

- `resources/views/chevron/cnf/jobs/create.blade.php:L885`: 🟡 risk: container numbers are one textarea, with no container type. Move to lines.
- `resources/views/chevron/cnf/jobs/create.blade.php:L894`: 🟡 risk: `no_of_container` is free text and `bills/formats/bat.blade.php:L65` casts it to int, so `2x40` reads as 2. Compute it from line quantities.
- `app/Http/Controllers/Chevron/CnfJobController.php:L520`: 🔴 bug if missed: `$request->except()` passes every posted key into the job data. Add `cargo_lines` to the list.
- `app/Models/Chevron/ChevronJob.php:L342`: 🔴 bug if missed: a partial job copies only the `LINE_SCALES` relations. Copy the cargo lines too.
- NAS Freights package types (local database) include `20'RF`, which is a container. Do not copy it into the Chevron list.

Local database on 2026-12-28: none of 5,295 jobs has `container_no` or `no_of_container`. The job imports do not write either column.

## 3. Decisions (defaults, change before the build if wrong)

| # | Decision | Default |
|---|---|---|
| D1 | Container or LCL chosen per line or per job | Per line, like the import booking |
| D2 | Where the two lists are maintained | Two Chevron Settings pages, plus "+ Add new…" in the job form dropdowns (asked 2026-12-28) |
| D3 | Lists per branch or shared | Shared by all Chevron branches |
| D4 | Job print, expense summary and bill prints | Unchanged. They keep reading `container_no` and `no_of_container` |
| D5 | Required fields | None. A line with no type, quantity or container number is ignored |

## 4. Data (Chevron tables only)

Changed on 2026-12-28 at the user's request: one list for both kinds of type, not two tables.

| Table | Columns |
|---|---|
| `chevron_cargo_types` | `load_type` (`container`/`lcl`), `name` (100, unique per load type), `description`, `sort_order`, `is_active`, `created_by`, `updated_by`, timestamps |
| `chevron_job_cargo_lines` | `job_id` (cascade), `load_type`, `cargo_type_id` (null, restrict), `quantity` (null, unsigned int), `container_no` (null, text), timestamps |

Models: `ChevronCargoType` (`HasAuditUsers`), `ChevronJobCargoLine` (line row).

The first five migrations had already run locally with two type tables, so three more follow them: create `chevron_cargo_types`; copy both old tables into it and move the lines, activity log and role permissions; drop the old tables and columns.

One Settings page, "Cargo Types", with permissions `cnf.cargo-type.{list,create,edit,delete}`. The load type of a type used on a job cannot change.

## 5. Rules

- The job columns stay as the totals. `no_of_container` = sum of `quantity` on container lines. `container_no` = container numbers of container lines, joined with `, `. LCL lines add to neither.
- A saved `no_of_container` that is not a number (for example `2x40`) is kept while no container line has a quantity. The form shows it under the Qty input.
- A container line clears `package_type_id`. An LCL line clears `container_type_id` and `container_no`.
- A request without `cargo_lines` leaves the saved lines and both columns as posted before.
- Cargo lines do not change `pack_quantity` or the weights (those come from packing lines, plan 049).
- A job with column values and no saved line shows one line built from the columns.

## Phase 1: Type lists

- Migration 1 and the two type models.
- Settings pages following `PortController`: list, create, edit, delete, DataTables, activity log (new enum cases), Form Requests with the permissions above.
- Delete of a type that a job line uses returns a message, not a database error.
- Routes in `routes/chevron.php`, sidebar links and menu search entries in `chevron/layouts/app.blade.php`.
- Migration 4.

## Phase 2: Lines and saving

- Migrations 2 and 3, the line model, `cargoLines()`.
- Rules in the `ValidatesJobLines` trait: `cargo_lines` array, max 100; `load_type` in `container,lcl`; type ids exist; `quantity` integer, min 1; `container_no` string.
- `CnfJobController`: read the posted lines, apply section 5, save inside the existing transaction, add the lines (with type names) to `lineSummary()` for the activity log, add `cargo_lines` to the `except()` list.
- `createPartialJob()` copies the cargo lines.
- `ChevronJobCargoLine` goes in the `EXCLUDED` list of `AuditModelCoverageTest`.

## Phase 3: Form and view

- New partial `chevron/cnf/jobs/_cargo-line.blade.php`, each input written out. Reuse the `job-lines` table style and the `data-add-line` script of the packing lines.
- Both dropdowns are in one cell. The one that does not match the Load Type is hidden and disabled. Run the toggle on change, on page load and on a new line.
- Container No is hidden and disabled on an LCL line.
- Placeholders: "Select container type", "Select package type", "e.g. 1", "e.g. MSCU1234567". Each input has an `aria-label`.
- Errors show under the line's input; old input survives a failed save.
- The table scrolls sideways on a narrow screen.
- The dropdowns list active types, plus any inactive type the job already uses.
- `jobs/show.blade.php`: add a cargo line table under "Container & Freight" when the job has lines.

## Phase 4: Tests

- `tests/Feature/Chevron/JobCargoLinesTest.php`: container and LCL lines saved; totals; switch of Load Type clears the other fields; blank line ignored; invalid type and quantity rejected; partial job copy; text count kept; view page.
- Type list test: create, edit, delete, delete blocked when used, permission denied.
- Backfill test: fills once, a second run adds nothing.
- Add the new migrations to the job test schemas (`tests/CreatesChevronTransportSchema.php` and the job tests that build their own tables).
- Run the changed test files and `vendor/bin/pint --dirty --format agent`.

## As built

- Phases 1 to 4 below describe the first build, with two type tables. Section 4 is what exists now.
- A saved text count (`2x40`) shows in the read-only "No of Container" box, not under Qty.
- Type labels are Select2 placeholders, not rows of the list.
- Tests: `JobCargoLinesTest.php` (lines and the Cargo Types page), `CargoTypeMergeMigrationTest.php` (the merge keeps types, lines, log and permissions).

## Progress checklist

### Planning
- [x] Review of the current form, save path and readers of the two columns
- [x] Screen layout and data design

### Phase 1: Type lists
- [x] Type tables, default names, models
- [x] Container Types settings page
- [x] Package Types settings page
- [x] Routes, sidebar, menu search
- [x] Permissions migration and seeder

### Phase 2: Lines and saving
- [x] Cargo lines table, model, relation
- [x] Backfill migration
- [x] Validation rules
- [x] Controller save, totals, activity log
- [x] Partial job copy

### Phase 3: Form and view
- [x] Cargo line partial and Load Type toggle
- [x] Read-only No of Container total
- [x] Job view table

### Phase 4: Tests and checks
- [x] Cargo line tests
- [x] Type list tests
- [x] Backfill test
- [x] Existing job tests updated and passing
- [x] Pint
- [x] Local migrations (seen as run on 2026-12-28)
- [x] Quick add in the container and package dropdowns, as on the import booking
- [x] View page: cargo table, LCL package quantity, no repeated Container No
- [x] Edit and view driven in headless Chrome (quick add save mocked)
- [x] One `chevron_cargo_types` table and one Cargo Types page
- [x] Run the three merge migrations locally (the user runs them)
- [ ] Click-through of create, edit, view and Cargo Types on the real site
