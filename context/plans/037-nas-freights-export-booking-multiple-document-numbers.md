# 037 — Export booking/job: many Export B/L, HAWB/HBL, EXP and S.B. numbers

Status: Implemented and verified 2026-12-09
Date: 2026-12-09
Module: NAS Freights (Export Booking/Job), controller `FreightExportBookingController`
Related: the Party Invoice list of the same form (migration `2026_11_08_162944_create_nas_freights_freight_export_booking_party_invoices_table.php`) is the model for the screen and the save. `036-nas-freights-export-bill-edit-actions-and-print-totals.md` edited the bill print at the same time; this plan touches other lines of that file.

Skills used for this plan: `caveman-review` (every finding in section 2 is written as location, problem, fix) and `ui-ux-pro-max` (repeatable rows, visible labels, an error next to the field; its search for a Laravel stack rule found no match, so the stack part follows the existing form).

## 1. Request

On the export booking/job create and edit form, Party Invoice No and Party Invoice Date already repeat: one pair per row, a green "+" on the first row adds another pair, a red "x" removes it. Give the same behaviour to four more pairs:

1. Export B/L No and Export B/L Date
2. HAWB/HBL No and HAWB/HBL Date
3. EXP No and EXP Date
4. S.B. No and S.B. Date

Follow the Party Invoice structure: separate rows saved in order, blank rows skipped, every page that shows the single value shows the list.

**Rule added by the user (2026-12-09): the data already entered (many bookings) must not vanish and must not be changed.** So this change only adds. The migration copies every existing value into the new rows, leaves the old columns untouched, checks its own copy and stops with an error if one value is missing. Every existing value, also a date that has no number, shows on every page exactly as it does today. D2, D3, D12 and section 4.1 carry this rule.

The work list is in section 9: seven phases, each task with a checkbox in front of it, checked when done.

## 2. What the code does today

| Item | Where | Today |
|---|---|---|
| Form | `resources/views/nas-freights/freight-export-bookings/create.blade.php` lines 380-446 (one view for create and edit) | Eight single inputs: `export_bl_no`, `bl_date`, `hawb_hbl_no`, `hawb_hbl_date`, `exp_no`, `exp_date`, `invoice_no` (labelled S.B. No), `invoice_date` (S.B. Date) |
| Party Invoice rows | same view: `<template id="partyInvoiceTemplate">`, `addPartyInvoiceRow()`, `reindexPartyInvoices()`, CSS `.party-invoice-*` | Template row cloned by jQuery, names `party_invoices[i][no]` and `[date]` renumbered after every add or remove, first row shows "+", others show "x", `is-invalid` set from the error keys |
| Save | `FreightExportBookingController` `prepareData()` lines 386-392, `savePartyInvoices()` lines 425-436 | Eight columns written on the booking. Party invoices: `update()` deletes all rows and recreates them; rows without a number are skipped; exact duplicates (same number and date) collapse; `sort_order` keeps the typed order |
| Validation | `StoreFreightExportBookingRequest`, `UpdateFreightExportBookingRequest` | `party_invoices` array max 50, `.no` max 255 and `required_with:.date`, `.date` is a date; the eight single rules |
| Party invoice table | `nas_freights_freight_export_booking_party_invoices`, model `NasFreightsFreightExportBookingPartyInvoice`, relation `partyInvoices()` | Its migration copied only rows with a number and dropped the old columns |
| Readers of the eight columns | list `index()`, `show.blade.php` 204-244, `expense.blade.php` 167-176, `transport.blade.php` 169, `freight-export-booking-bills/_booking-info.blade.php` 63-80, bill `print.blade.php` 390-432 and 493-506, expense snapshots, Excel imports | See findings |
| Existing data on this database (143 bookings, read 2026-12-09) | | Export B/L No 132, B/L date 67, HAWB/HBL No 10 (all 10 with a date), EXP No 71 (65 with a date), S.B. No 5 (all 5 with a date). One date with no number: booking id 4 `NASEXP26061`, B/L date 2026-08-19. Bookings 83, 94, 106, 107 hold several numbers typed in one box ("A,B"). Bookings 58 to 63 hold text like `INV NO : EXP/WPL-01/04-26` in the Export B/L No box |

Findings (caveman-review style). Every one is handled by the steps in section 4.

- `create.blade.php:380-446`: eight single inputs, one number per job. Replace with four repeatable pair lists.
- 🔴 bug if the Party Invoice migration is copied as it is: it skipped rows with no number and dropped the old columns. Booking id 4 has a B/L date and no B/L No, so that copy would delete the date, and a dropped column cannot be restored without a backup. Keep date-only rows (D3) and keep the old columns (D2).
- `FreightExportBookingController.php:386-392`: `prepareData()` writes the eight columns. Remove them; add `saveDocuments()` next to `savePartyInvoices()`.
- `FreightExportBookingController.php:209-210`: `update()` deletes the party invoices before saving again. Do the same for the new rows, inside the same transaction.
- `FreightExportBookingController.php:482-485`: the activity snapshot lists `invoices` only. Without a change the log stops showing these numbers. Add the four lists.
- `FreightExportBookingController.php:79,123`: the list column `export_bl_no` shows one value and searches one column. Show every number and search every number.
- `Store/UpdateFreightExportBookingRequest.php:34-40,61-69`: single-value rules and attribute names. Replace with the four array groups.
- `FreightExportBookingExpenseController.php:77-78`: copies `invoice_no` and `export_bl_no` into the expense row. Breaks when the code stops using the columns. Copy the joined numbers.
- `FreightExportBookingExpenseImportController.php:524,646-647,846-847`: reads `invoice_no` and `export_bl_no` for matching and for the expense row. Same fix.
- `FreightBookingExpenseController.php:111-118,286-291`: reads both columns for the booking picker and its search. Same fix.
- `FreightExportBookingImportController.php:436,659`: the Excel import writes `export_bl_no`. Save it as the first Export B/L row instead.
- `show.blade.php:204-244`, `expense.blade.php:167-176`, `transport.blade.php:169`, `_booking-info.blade.php:63-80`, `print.blade.php:390-432,493-506`: show one value each. Show the full list.
- 🟡 risk: expense rows keep `bl_no` and `invoice_no` as `varchar(100)`. Several numbers joined can pass 100 characters. Cut the joined text to 100, as `booking_no` is already cut.
- 🟡 risk: a number box that already holds "A,B" cannot be paired with one date by guessing. Copy it as one row (D4).
- 🔵 nit: `print.blade.php:411` reads `$bill->exportBooking->bl_date` while its neighbours read `$booking`. Disappears with the change.

## 3. Decisions (defaults are built unless you say otherwise)

| # | Decision | Default |
|---|---|---|
| D1 | Where the new rows are stored | **One new table** `nas_freights_freight_export_booking_documents` with a `doc_type` column (`export_bl`, `hawb_hbl`, `exp`, `shipping_bill`), `doc_no`, `doc_date`, `sort_order`. The four pairs have the same shape, so one table, one model and one save method serve all of them. Other option: four tables, each a copy of the party invoice table (four models, four migrations, four relations, same behaviour) |
| D2 | The eight old columns on the booking (`export_bl_no`, `bl_date`, `hawb_hbl_no`, `hawb_hbl_date`, `exp_no`, `exp_date`, `invoice_no`, `invoice_date`) | **Kept, not dropped, not changed.** This differs from the Party Invoice migration, which dropped its columns. The code stops reading and writing them; they stay in the table as the untouched original of every existing value. Dropping them is a separate later step, only when you say so. `down()` makes them match the rows again: it empties the eight columns, writes the first row of each group back into them, then removes the new table (a booking whose group was cleared on the form gets empty old columns) |
| D3 | A date with no number (booking id 4, B/L date 2026-08-19) | **Copied.** `doc_no` is nullable and a row is kept when it has a number or a date. This differs from Party Invoice (where a date needs a number), so no existing value can disappear and no old booking is blocked when it is saved again |
| D4 | Several numbers typed in one old box (ids 83, 94, 106, 107 and the "INV NO" texts) | Copied as one row, with its date, exactly as typed. No splitting. After the change the user can split them with the "+" button |
| D5 | Row rules | At most 50 rows per group, number up to 255 characters, blank rows (no number and no date) skipped, exact duplicate (same number and same date) collapsed, typed order kept. A date without a number is allowed (D3) |
| D6 | Layout of the form | Each pair takes half of the row (`col-lg-6`), the same width the Party Invoice list has. Rows: Export B/L and HAWB/HBL; EXP and S.B.; then Booking Note No, LC No and Remarks. Labels, placeholders and field names keep their wording |
| D7 | Bill print (Shipment Details cell) | Same rule as the Party Invoice lines today: numbers joined with ", " on one row, dates joined on one row, row labels and positions unchanged. Dates are not paired to numbers, so two numbers with one date print one date. For every existing booking (one number, one date) the print is the same as today |
| D8 | Booking list | The existing Export B/L No column shows all numbers and searches all of them. No new columns |
| D9 | Excel booking import | The "Export B/L No" cell becomes the first Export B/L row (no date). No new Excel column |
| D10 | Party Invoice code | Not changed. The new rows use their own CSS classes and one shared script function, so the working Party Invoice list cannot break |
| D11 | Local database | Migrated here to check the copy. Expected rows after the copy: Export B/L 133 (132 numbers + the one date-only row), HAWB/HBL 10, EXP 71, S.B. 5, total 219. Dates: 67, 10, 65, 5 |
| D12 | Proof that nothing was lost or changed | (a) The migration counts the old values and the new rows per group and stops with an error when they differ. (b) After it runs, a read-only SQL check compares every booking: each old column against its new row (number and date); expected result 0 differences. (c) The old columns are not touched, so the check can be repeated at any time, also later. (d) The migration is safe to run twice: it skips a row that is already copied |

## 4. Design

### 4.1 Table, model, migration

Migration `create_nas_freights_freight_export_booking_documents_table`:

```php
Schema::create('nas_freights_freight_export_booking_documents', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('export_booking_id');
    $table->string('doc_type', 20);
    $table->string('doc_no')->nullable();
    $table->date('doc_date')->nullable();
    $table->unsignedSmallInteger('sort_order')->default(0);
    $table->timestamps();

    $table->index(['export_booking_id', 'doc_type'], 'febd_booking_type_index');
    $table->foreign('export_booking_id', 'febd_export_booking_foreign')
        ->references('id')->on('nas_freights_freight_export_bookings')->cascadeOnDelete();
});
```

Order inside `up()`:

1. Create the table (only when it does not exist).
2. For each of the four groups, copy every booking that has a number **or** a date: `(export_bl_no, bl_date)` as `export_bl`, `(hawb_hbl_no, hawb_hbl_date)` as `hawb_hbl`, `(exp_no, exp_date)` as `exp`, `(invoice_no, invoice_date)` as `shipping_bill`. `sort_order` 0, the number trimmed, an empty number saved as `null`, the date as it is. A booking that already has a row of that type is skipped, so a second run adds nothing.
3. Count: for each group, the bookings that have a number or a date in the old columns must equal the rows of that type in the new table. A difference throws an exception and the migration stops.
4. Nothing else. **No column is dropped or changed on the booking table.**

`down()` (inside one transaction): for each group, empty the old columns of every booking, write the first row (lowest `sort_order`, then `id`) back into them, then drop the new table. After a rollback the old columns therefore equal the rows as they are now: a booking whose group was cleared on the form has empty old columns, not a stale value. A second or third row of a group exists only in the new table, so a rollback keeps the first one; this is the one place where `down()` cannot keep everything (the Party Invoice migration has the same limit).

Model `NasFreightsFreightExportBookingDocument` (`$fillable`: `export_booking_id`, `doc_type`, `doc_no`, `doc_date`, `sort_order`; `doc_date` cast to `date`; `exportBooking()`), with constants:

```php
public const EXPORT_BL = 'export_bl';
public const HAWB_HBL = 'hawb_hbl';
public const EXP = 'exp';
public const SHIPPING_BILL = 'shipping_bill';

/** Request field that carries the rows of each type. */
public const INPUT_KEYS = [
    self::EXPORT_BL     => 'export_bls',
    self::HAWB_HBL      => 'hawb_hbls',
    self::EXP           => 'exps',
    self::SHIPPING_BILL => 'shipping_bills',
];
```

Booking model (`NasFreightsFreightExportBooking`):

- remove the eight columns from `$fillable` and the four date casts that belong to them (`bl_date`, `hawb_hbl_date`, `exp_date`, `invoice_date`), so no code can write them any more (the columns themselves stay in the table, D2);
- `documents(): HasMany`, ordered by `sort_order` then `id` (same as `partyInvoices()`);
- `documentsOfType(string $type): Collection` returns the loaded `documents` of one type (`->where('doc_type', $type)->values()`), so a page loads the relation once and reads four lists from it;
- `documentNumbers(string $type, int $limit = 0): string` returns the numbers (empty ones left out) joined with ", ", cut to `$limit` characters when `$limit > 0`. The expense snapshots and the list column use it.

### 4.2 Request rules

Both requests: drop the eight single rules and attribute names; add, written out plainly (no loop), for each of `export_bls`, `hawb_hbls`, `exps`, `shipping_bills`:

```php
'export_bls'        => ['nullable', 'array', 'max:50'],
'export_bls.*.no'   => ['nullable', 'string', 'max:255'],
'export_bls.*.date' => ['nullable', 'date'],
```

There is no `required_with`: a date alone is allowed (D3). Attribute names: "Export B/L No", "Export B/L Date", "HAWB/HBL No", "HAWB/HBL Date", "EXP No", "EXP Date", "S.B. No", "S.B. Date".

### 4.3 Controller

- `prepareData()`: remove the eight keys.
- `saveDocuments($exportBooking, $request)`: for each entry of `INPUT_KEYS`, take `$request->input($key, [])`, trim the number (empty becomes `null`), turn a blank date to `null`, skip rows with neither number nor date, collapse exact duplicates, create each row with `doc_type` and `sort_order` = position inside its type. Same code shape as `savePartyInvoices()`.
- `store()` and `update()`: call it after `savePartyInvoices()`; `update()` calls `$exportBooking->documents()->delete()` first. Both stay inside the existing transaction, so a failed save changes nothing.
- `index()`: eager load `documents`; column `export_bl_no` = `documentNumbers('export_bl')` or "—"; `filterColumn('export_bl_no')` = `whereHas('documents', type is export_bl and doc_no like %k%)`.
- `show()` and `edit()`: add `documents` to `load()`.
- `activitySnapshot()`: add `export_bls`, `hawb_hbls`, `exps`, `shipping_bills` as readable lines (`No x, Date y; ...`) from `documentsOfType()`. The difference between two snapshots then logs a changed list in each group.

### 4.4 Form (UI)

Group 6 of `create.blade.php`, written out plainly (four blocks, no loop). Each block copies the Party Invoice block:

```blade
<div class="col-12 col-lg-6">
    <div class="ref-row-head" aria-hidden="true">
        <span class="fb-label">Export B/L No</span>
        <span class="fb-label">Export B/L Date</span>
        <span></span>
    </div>
    <div id="exportBlList" class="ref-row-list" role="group" aria-label="Export B/L"></div>
    {{-- messages of this group, see "Errors" below --}}
</div>
```

- Four `<template>` blocks, one per group, each with its own placeholder: Export B/L `e.g. EXP024W-0001`, HAWB/HBL `e.g. HBL-2024-0001`, EXP `e.g. EXP-2024-0001`, S.B. `e.g. SB-2024-0001`. The date input has no placeholder because a date input shows its own format. Input names start as `export_bls[0][no]` and the script renumbers them.
- CSS: `.ref-row-head`, `.ref-row-item`, `.ref-row-list`, `.ref-row-item .ref-row-action` with the same grid as the Party Invoice classes (`minmax(0,1fr) minmax(0,1fr) 34px`, gap `.5rem`).
- Script: one function pair for the four lists, `addReferenceRow(group, data)` and `reindexReferenceRows(group)`, where `group` is a small object written out for each list (list id, template id, input name, label for `aria-label`, error key prefix). The first row shows a green "+" (`Add another Export B/L`), later rows a red "x" (`Remove Export B/L 2`), exactly as the Party Invoice list. After "+" the new number input gets focus. The rows come from the saved rows on edit, or from `old()` after a failed save, so a validation error never loses typed rows. An empty list starts with one empty row.
- **Existing bookings on edit:** the rows are the copied values. A booking with one number and one date shows one row with both. Booking id 4 shows one row with an empty number and the date 2026-08-19. A saved booking with "A,B" shows one row "A,B". Opening and saving an old booking without a change keeps all of that as it is.
- Errors (`ui-ux-pro-max`: an invalid field needs its own error next to it): row inputs get `is-invalid` from the error keys (as Party Invoice does) and each block shows the messages of its own group under the list in a `div.invalid-feedback d-block`. The alert at the top of the page stays.
- Labels stay visible above the lists (not placeholder-only), the "+" and "x" buttons carry `aria-label` and `title`, and the touch size is the size of the Party Invoice buttons (28 px high), which is what the rest of this dense form uses.
- The rest of Group 6 is re-flowed: Booking Note No, LC No and Remarks share the last row.

### 4.5 Pages that show the values

| Page | Change |
|---|---|
| `show.blade.php` 204-244 | Four small grids like the Party Invoice grid (header "No", "Date", one row per saved pair, "—" for an empty number or date, "—" row when the group is empty) |
| `expense.blade.php` 167-176 and `transport.blade.php` 169 | B/L No and S.B. No show all numbers joined with ", " (they already hide when empty) |
| `freight-export-booking-bills/_booking-info.blade.php` 63-80 | B/L No, S.B. No and EXP No show all numbers joined; each already hides when empty |
| `freight-export-booking-bills/print.blade.php` 390-432 and 493-506 | S.B. NO / S.B. DATE, MAWB / B/L NO. / DATE, HAWB/HBL NO / DATE and EXP NO / DATE rows print joined numbers and joined dates (D7); each row still hides when it has nothing. Only these two blocks are edited; the totals work of plan 036 in the same file is not touched |
| Booking list | D8 |

### 4.6 Other readers of the old columns

- Expense save and import (3 files, 7 places): `invoice_no` = `documentNumbers('shipping_bill', 100)` and `bl_no` = `documentNumbers('export_bl', 100)`. The lookup query that listed only a few columns also loads `documents`. Expense rows already saved keep the text they have.
- Booking picker on the booking expense page: `bl_no` and `invoice_no` from the same two calls.
- Excel booking import: `persistRows()` creates one Export B/L row when the cell has a number. Re-run safety stays as it is (a booking number that exists is skipped, so no row is added twice).

## 5. Files

| File | Change |
|---|---|
| `database/migrations/<date>_create_nas_freights_freight_export_booking_documents_table.php` (new) | Table, copy, count check, `down()`. No column dropped |
| `app/Models/NasFreights/NasFreightsFreightExportBookingDocument.php` (new) | Model and constants |
| `app/Models/NasFreights/NasFreightsFreightExportBooking.php` | Fillable, casts, `documents()`, `documentsOfType()`, `documentNumbers()` |
| `app/Http/Requests/NasFreights/FreightExportBooking/StoreFreightExportBookingRequest.php`, `UpdateFreightExportBookingRequest.php` | Rules and attribute names |
| `app/Http/Controllers/NasFreights/FreightExportBookingController.php` | `prepareData()`, `saveDocuments()`, `store()`, `update()`, `index()`, `show()`, `edit()`, `activitySnapshot()` |
| `app/Http/Controllers/NasFreights/FreightExportBookingExpenseController.php`, `FreightBookingExpenseController.php`, `app/Http/Controllers/Api/NasFreights/FreightExportBookingExpenseImportController.php`, `FreightExportBookingImportController.php` | Section 4.6 |
| `resources/views/nas-freights/freight-export-bookings/create.blade.php` | Section 4.4 |
| `resources/views/nas-freights/freight-export-bookings/show.blade.php`, `expense.blade.php`, `transport.blade.php` | Section 4.5 |
| `resources/views/nas-freights/freight-export-booking-bills/_booking-info.blade.php`, `print.blade.php` | Section 4.5 |
| `tests/Feature/NasFreights/*` | Section 6 |
| `context/plans/README.md` | Index row for 037 |

No route change. No permission change. No change to the Party Invoice code.

## 6. Tests

PHPUnit, in the style of `FreightExportBookingTest` (sqlite in memory, schema built in `setUp`). The schema blocks of every test file that builds `nas_freights_freight_export_bookings` gain the documents table where the code under test reads it. They keep the eight old columns, because the real table keeps them (D2). `NasFreightsActivityLogTest` builds its tables from the model `$fillable`, so the new model gets its table there without a change.

Existing tests that use the old columns are rewritten to use the rows: the store and update tests around `FreightExportBookingTest` lines 1197-1250, 1385-1418, 1943-1979, 2191-2240; `FreightExportBookingBillPrintHawbHblTest`, `FreightExportBookingBillPrintExpDateTest`; the other bill print tests that call `setRelation('partyInvoices', collect())` also set `documents` to an empty collection; `FreightExportBookingExpenseImportTest` (lines 43 and 110) and `FreightExportBookingImportTest` (line 111).

New tests (one set per group unless said otherwise):

- Store saves several rows in typed order, with the right `doc_type`; the other three types stay empty.
- Store skips a row with no number and no date, collapses an exact duplicate, keeps two rows with the same number and different dates.
- Store keeps a row that has a date and no number (D3); no validation error.
- Store rejects a bad date; rejects more than 50 rows.
- Update replaces the old rows with the new ones, and clears a group when none is sent. A change in one group does not touch the other groups.
- Saving an old-style booking again without a change (rows as copied) leaves every number and date as it was.
- Create page renders the four lists, the four templates, the new field names, and none of the old field names (`name="export_bl_no"`, `name="bl_date"`, `name="hawb_hbl_no"`, `name="hawb_hbl_date"`, `name="exp_no"`, `name="exp_date"`, `name="invoice_no"`, `name="invoice_date"`).
- Edit page puts the saved rows into the script data, including the date-only row; a failed save repopulates the rows from `old()`.
- Show page lists every pair of each group, "—" for an empty part.
- Index: the Export B/L No column lists all numbers; searching the second number finds the booking; the global search finds it.
- Bill print: joined numbers and joined dates for each of the four groups; a group with no rows prints no row; one number with no date prints no date row; a booking with one number and one date prints exactly the lines it printed before.
- Expense save copies joined numbers for `bl_no` and `invoice_no`, cut to 100 characters; the expense import does the same.
- Excel import creates one Export B/L row from the cell and none when the cell is empty.
- Activity log: a changed list in one group appears in the update log; an unchanged group does not.
- Migration (own test class, builds the old schema, runs the migration file): a booking with number and date, number only, date only, "A,B" in one box, text such as `INV NO : EXP/...`, and all empty. Result: one row for each non-empty case with the same number and date, no row for the empty one, the old columns still hold their values, a second run adds no row, a forced count mismatch throws, and `down()` restores the first row of each group into the old columns.

Commands:

```bash
php artisan test --compact tests/Feature/NasFreights/FreightExportBookingTest.php
php artisan test --compact --filter=FreightExportBooking
vendor/bin/pint --dirty --format agent
```

Then migrate the local database (D11) and run the proof of D12: row counts per group (133, 10, 71, 5), date counts (67, 10, 65, 5), and the SQL comparison of old columns against new rows (0 differences). Last, open the create and edit page in a browser: an old booking, booking id 4, and a new booking with several rows in each group.

## 7. Not changed

- The eight old columns and every value in them (D2).
- Party Invoice list, its script and its table.
- Booking Note No, LC No, Remarks, and every other field of the form.
- The bill print totals and margins (plans 030 and 036).
- The other booking types (import bookings, `NasFreightsBooking`, which has its own `invoice_no`).
- Server database, deploy and cache steps.

## 8. Verification

Done 2026-12-09.

**Local database (143 bookings), after the migration**

| Group | Rows | Rows with a date |
|---|---|---|
| Export B/L | 133 | 67 |
| HAWB/HBL | 10 | 10 |
| EXP | 71 | 65 |
| S.B. | 5 | 5 |
| Total | 219 | |

- The read-only SQL comparison of every booking, old columns against new rows (number and date): 0 differences.
- The checksum of the eight old columns is the same before and after the migration. No old value was changed or removed.
- Booking id 4 (date only) has its row with an empty number and the date 2026-08-19.

**Tests**

- The test files of this change (booking, migration, booking import, expense import, the bill print tests): all pass except the two `FEB-` tests below.
- Whole folders `tests/Feature/NasFreights` and `tests/Feature/ActivityLog`: 596 passed, 23 failed. None of the 23 comes from this change:
  - 2 in `FreightExportBookingTest` (`store creates export booking with bl and booking note`, `export booking numbers increment`): they expect a number that starts with `FEB-`; the generator makes `NASEXP...`.
  - 19 in `BillItemDescriptionTest` and 1 in `CustomerBillPrintFormatTest`: the same 22 tests (with the two above) fail on a clean checkout of HEAD `fc50155` that has none of these changes.
  - 1 in `ActivityLogRouteCoverageTest` (`every write route is classified`): it lists Chevron and Admin routes; no route was changed here.
- Added for the activity log: a created booking logs the four lists, an update logs only the list that changed, and clearing a list is logged. Added for the expense save: joined numbers copied, cut to 100 characters, empty when the booking has none.
- `vendor/bin/pint --dirty --format agent`: passed.

**Browser check** (headless Chrome on the pages the app rendered, with a script that clicked the buttons)

- New booking: every group starts with one empty row and a "+"; "+" adds a row with an "x" and puts focus in the new number; removing a row renumbers the field names; the other lists and the Party Invoice list are not touched.
- Old-style booking: Export B/L shows three rows (number and date, date only, "A,B" with its date), HAWB/HBL and EXP show their one value, S.B. shows one empty row.
- Failed save: typed rows come back, and the row with the bad date is marked `is-invalid` with the message under its list.
- No JavaScript error, none of the eight old field names on the page, and the submitted field names are `export_bls[i][no|date]`, `hawb_hbls`, `exps`, `shipping_bills`.

**Not reachable by a route**

- `FreightBookingExpenseController` takes its export branch only when the path contains `export-expenses`. No route has that path (export expenses sit under the booking), so that branch cannot run today. Its two lines were changed with the others so it stays correct if a route is added.

**Things to know**

- The old columns stay and are no longer written. After a booking is saved once, its old columns hold the value from before and the rows hold the current one (D2). Dropping them is a later step.
- The bill print does not pair a date with a number: two numbers and one date print two numbers and one date (D7).
- `down()` keeps the first row of each group only.

## 9. Phases and tasks

How to read this list: the work is in seven phases, in this order. Each task has a checkbox in front of it. A task that is done and checked stays checked; a phase is finished when all its boxes are checked. The design for each phase is in the section named after the phase title.

### Phase 1: Database and model (section 4.1)

- [x] Count the old values on the local database before anything runs (expected: Export B/L No 132 and date 67, HAWB/HBL No 10 and date 10, EXP No 71 and date 65, S.B. No 5 and date 5, one date with no number)
- [x] Write the migration: create the documents table with nullable `doc_no`
- [x] Migration: copy every booking that has a number or a date, per group, skipping a row already copied
- [x] Migration: count old values against new rows per group and throw when they differ
- [x] Migration: `down()` writes the first row of each group back and drops the new table; no column is dropped in `up()`
- [x] Write the model `NasFreightsFreightExportBookingDocument` with the type constants and `INPUT_KEYS`
- [x] Booking model: remove the eight columns from `$fillable` and the four date casts, add `documents()`, `documentsOfType()`, `documentNumbers()`
- [x] Run the migration on the local database
- [x] Check the new rows: Export B/L 133, HAWB/HBL 10, EXP 71, S.B. 5, total 219; dates 67, 10, 65, 5
- [x] Run the read-only SQL comparison of every booking, old columns against new rows: 0 differences
- [x] Check the old columns still hold the same counts as before the migration

### Phase 2: Save and validation (sections 4.2 and 4.3)

- [x] Store request: drop the eight single rules and names, add the four array groups with attribute names (no `required_with`)
- [x] Update request: the same change
- [x] Controller `prepareData()`: remove the eight keys
- [x] Controller `saveDocuments()`: trim, skip a row with no number and no date, collapse exact duplicates, keep typed order
- [x] Controller `store()` and `update()`: call `saveDocuments()` inside the existing transaction; `update()` deletes the old rows first
- [x] Controller `show()` and `edit()`: load `documents`
- [x] Controller `activitySnapshot()`: add the four lists so the update log shows a changed group

### Phase 3: Form screen (section 4.4)

- [x] Add the CSS classes `.ref-row-head`, `.ref-row-item`, `.ref-row-list`, `.ref-row-action`
- [x] Replace the eight single inputs with four blocks, written out plainly: Export B/L, HAWB/HBL, EXP, S.B.
- [x] Add the four `<template>` rows, each with its own placeholder
- [x] Re-flow the rest of Group 6: Booking Note No, LC No and Remarks on the last row
- [x] Script: `addReferenceRow()` and `reindexReferenceRows()` for the four lists ("+" on the first row, "x" on the others, focus after "+", `aria-label` on every row and button)
- [x] Script: fill the rows from the saved rows, or from `old()` after a failed save; start with one empty row when a group has none
- [x] Errors: `is-invalid` on the row inputs and a message under the list for each group
- [x] Check that an old booking opens with its copied values: one number with one date, booking id 4 with an empty number and its date, and a booking with "A,B" as one row

### Phase 4: Pages that show the values (section 4.5)

- [x] Booking list: the Export B/L No column shows all numbers and searches all of them
- [x] Show page: four small grids, "—" for an empty part
- [x] Booking expense page and transport page: joined B/L No and S.B. No
- [x] Bill info panel (`_booking-info`): joined B/L No, S.B. No and EXP No
- [x] Bill print: joined numbers and dates in the four row pairs (lines 390-432 and 493-506 only; the totals of plan 036 stay)
- [x] Check that the print of an existing booking shows the same lines as before

### Phase 5: Other readers of the old columns (section 4.6)

- [x] `FreightExportBookingExpenseController`: copy the joined numbers into `bl_no` and `invoice_no`, cut to 100 characters
- [x] `FreightExportBookingExpenseImportController`: lookup loads `documents`; matching and the expense row use the joined numbers
- [x] `FreightBookingExpenseController`: booking picker and its search use the joined numbers
- [x] `FreightExportBookingImportController`: the "Export B/L No" cell becomes the first Export B/L row; a booking that already exists is still skipped

### Phase 6: Tests and checks (section 6)

- [x] Rewrite the existing tests that use the old columns (`FreightExportBookingTest`, the two bill print tests, the expense import and booking import tests) and update the test schemas
- [x] New tests: store, skip, duplicate, date alone, bad date, more than 50 rows, for each group
- [x] New tests: update replaces and clears, one group does not touch another, saving an old-style booking again changes nothing
- [x] New tests: create page and edit page, show page, list and search, bill print, expense save and import, Excel import, activity log
- [x] Migration test class: the five cases, second run adds nothing, forced count mismatch throws, `down()` restores the first row of each group
- [x] Run `php artisan test --compact --filter=FreightExportBooking` and fix until it passes
- [x] Run `vendor/bin/pint --dirty --format agent`
- [x] Browser check of the create and edit page: an old booking, booking id 4, and a new booking with several rows in each group

### Phase 7: Close

- [x] Fill section 8 (Verification) with the counts, the SQL comparison result and the test result
- [x] Set the plan status and the README row to "Implemented and verified" with the date
