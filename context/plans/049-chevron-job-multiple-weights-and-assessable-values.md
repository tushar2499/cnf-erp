# 049 Chevron job: many packing lines and many assessable values

Status: Implemented
Date: 2026-12-20
Module: chevron

## Request

On the C&F job form, Pack Quantity, Gross Weight and Net Weight can be entered many times, and Assessable Value can be entered many times. The form shows the total of each. These values are used elsewhere, so the job keeps the total where it is today and the lines go in separate tables.

Added on 2026-12-20: the values jobs already hold must be in the two line tables too, by a migration, and the job view must show them.

## Design

### Data

The four columns of `chevron_jobs` stay and hold the **total**: `pack_quantity`, `gross_weight`, `net_weight`, `assessable_value`. Bills, bill prints, job view, job print, job list, expense summary, imports and database views keep reading them and need no change.

Two new tables hold the lines typed on the job form:

| Table | Columns |
|---|---|
| `chevron_job_packings` | `job_id`, `pack_quantity` (15,3), `gross_weight` (15,3), `net_weight` (15,3) |
| `chevron_job_assessable_values` | `job_id`, `assessable_value` (15,2) |

Both have a foreign key to `chevron_jobs` with cascade delete.

A job that has a value has lines that add up to it. A job with no value has no line.

### Existing jobs

A second migration gives every job its lines from its totals: one packing line (pack quantity, gross weight, net weight) and one assessable value line, with the job's `created_at` and `updated_at`. `chevron_jobs` is only read. A job that already has lines is left alone, so running it again changes nothing.

### Writers of the columns

Everything that writes the four columns keeps the lines, by calling `ChevronJob::syncLinesWithTotals()` after saving: lines that no longer add up become one line made of the columns, or none. Without this the imports would leave new jobs without lines again.

| Writer | Lines |
|---|---|
| Job form, create and edit | The typed lines. A form without lines gets them from the totals |
| Partial job | Copy of the parent's lines, or from the totals |
| CTG, Dhaka, transport and row job imports | From the totals |

It is an explicit call, not a model event, as the project fills nothing in automatically.

### Rule: the job column wins

The form and the job view show the saved lines only while they add up to the job columns. Otherwise they show one line made of the columns. This now only happens when the database is changed by hand.

### Saving

- The server computes the totals from the lines. A total typed by the browser is not read.
- A line with every box empty is dropped. A total with no value is empty, not zero.
- A request without lines (a form opened before this change) saves as before and keeps the lines.
- A partial job gets a copy of the parent's lines.
- The activity log records a change of the lines, also when the total stays the same.

### Units

One Pack Unit, one gross weight unit and one net weight unit per job, as today. They sit beside the totals. The net weight unit box is not saved today (no column) and this plan does not change that.

### Screen

- Party & Goods card: Party Name, Party Address and Goods Name side by side (the address box grows to show a long address). Under them a table: the totals with their units and "Add Line" on top, then Pack Quantity, Gross Weight and Net Weight per line with a remove button (off while there is one line).
- Financial card: "Total Assessable Value" and "Add" on top, then one box per assessable value with a remove button.
- Every box has a placeholder and an accessible name. A new line takes the focus. Totals update while typing.
- Job view: the totals as before, now labelled "Total ...", with the lines listed under them when there are two or more. One line is the same as the total, so it is not repeated. Party Name, Party Address and Goods Name side by side, as on the form.

## Phase 1: tables and models

One migration for both tables, two line models (excluded from the audit columns, as other line tables are), and on `ChevronJob`: relations, totals, form lines, replace lines, copy to a partial job.

## Phase 2: request and save

One validation trait used by the store and update requests. Controller: totals from the lines, lines saved in the same transaction, activity log.

## Phase 3: form

Two line partials, the two blocks on the job form, add, remove and live totals.

## Phase 4: tests and checks

Feature tests, the Chevron, audit, accounting and activity log tests compared with the run before the change, Pint, review of the diff, headless browser check, local migrate.

## Phase 5: layout after first look

Asked on 2026-12-20: totals and "Add Line" above the lines, the assessable value total too; Party Name, Party Address and Goods Name side by side.

## Phase 6: existing values and the job view

Asked on 2026-12-20: fill the line tables from the values jobs already hold, keep them filled, and show the lines on the job view.

## Files

| File | Change |
|---|---|
| `database/migrations/2026_12_20_003047_create_chevron_job_packings_and_assessable_values_tables.php` | New: the two line tables |
| `app/Models/Chevron/ChevronJobPacking.php`, `ChevronJobAssessableValue.php` | New: line models |
| `app/Models/Chevron/ChevronJob.php` | `LINE_SCALES`, `packings()`, `assessableValues()`, `totalOf()`, `formLines()`, `replaceLines()`, lines copied in `createPartialJob()` |
| `app/Http/Requests/Chevron/Job/ValidatesJobLines.php` | New: rules for the lines, used by the store and update requests |
| `app/Http/Controllers/Chevron/CnfJobController.php` | `postedLines()`, totals in `prepareData()`, lines saved with the job, lines in the activity log |
| `resources/views/chevron/cnf/jobs/create.blade.php` | Both line blocks and the script |
| `resources/views/chevron/cnf/jobs/_packing-line.blade.php`, `_assessable-line.blade.php` | New: one line each |
| `database/migrations/2026_12_20_011859_fill_chevron_job_lines_from_totals.php` | New: lines for existing jobs |
| `app/Models/Chevron/ChevronJob.php` | `syncLinesWithTotals()` |
| `app/Http/Controllers/Api/Chevron/CtgJobImportController.php`, `DhkJobImportController.php`, `TransportJobImportController.php`, `JobImportController.php` | Call it after saving a job |
| `app/Http/Controllers/Chevron/CnfJobController.php`, `resources/views/chevron/cnf/jobs/show.blade.php` | Lines on the job view |
| `tests/Feature/Chevron/JobLinesTest.php` | New: 18 tests |
| `tests/Feature/Chevron/CtgJobImportTest.php`, `DhkJobImportTest.php`, `TransportJobImportTest.php` | Line tables in the schemas, imports check their lines |
| `tests/CreatesChevronTransportSchema.php`, `tests/Feature/Chevron/PartialJobTest.php`, `tests/Feature/Audit/AuditModelCoverageTest.php` | Line tables in the test schemas, line models in the audit list |

## Changing this later

- To split one more job column into lines, add it to `ChevronJob::LINE_SCALES`, to a line table by a new migration, to the model's `$fillable`, to the validation trait and to the line partial.
- A page that only needs the total reads the `chevron_jobs` column. A page that needs the lines calls `$job->formLines('packings')` or `$job->formLines('assessableValues')`.
- The job print shows totals only. Listing the lines there was not asked for.
- New code that writes one of the four job columns must call `syncLinesWithTotals()` after saving. A database fix that changes a total must change the lines too.
- The Net Weight unit box has no column, so what is typed there is not saved. This was so before this plan.

## Verification

- `JobLinesTest`: 18 passed.
- Backfill on the local database: 768 packing lines and 726 assessable value lines, sums equal to the job columns, no job with lines that do not add up, no job row changed.
- Local MySQL, in a rolled-back transaction: totals and lines save, and saving an older job unchanged logs no line change.
- Headless Chrome on the create and edit pages: add, remove, live totals, focus, no script errors.
- Headless Chrome screenshots of the job view with one line and with two lines.
- Chevron, audit, accounting and activity log tests: 67 failed and 1556 passed before the change, 67 failed and 1574 passed after it (with Phase 6). The same 67 tests fail, so none comes from this change.

## Progress checklist

### Phase 1
- [x] Migration for the two tables
- [x] Line models and audit coverage list
- [x] `ChevronJob` methods, partial job copy

### Phase 2
- [x] Validation trait on store and update
- [x] Controller totals, saving, activity log

### Phase 3
- [x] Packing lines block
- [x] Assessable value block
- [x] Add, remove, live totals script

### Phase 4
- [x] Tests: totals and saving
- [x] Tests: imported and older jobs, partial job, delete
- [x] Tests: validation and form
- [x] Module tests compared with the run before the change
- [x] Pint and diff review
- [x] Headless browser check
- [x] Local migrate

### Phase 5
- [x] Totals and Add Line above the lines
- [x] Total Assessable Value and Add above its lines
- [x] Party Name, Party Address, Goods Name side by side
- [x] Tests and headless browser check

### Phase 6
- [x] Migration filling the lines of existing jobs
- [x] Run it locally, counts and sums compared with the jobs
- [x] `syncLinesWithTotals()`, called by the form, partial job and the four job imports
- [x] Lines on the job view
- [x] Tests
- [x] Headless browser check of the job view
- [x] Module tests compared with the run before the change
