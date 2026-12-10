# 039 — Export booking/job: Party Document groups (Party Invoice, Export B/L, HAWB/HBL, EXP and S.B. kept together)

Status: Implemented and verified on 2026-12-10. All seven phases are done and every box below is ticked. Section 12 holds the results of the proofs and the tests. The plan was revised the same day after review (sections 3, 4, 7 and 10 are new).
Date: 2026-12-10
Module: NAS Freights (Export Booking/Job), controller `FreightExportBookingController`
Related: `037-nas-freights-export-booking-multiple-document-numbers.md` made Export B/L, HAWB/HBL, EXP and S.B. repeat, next to the older Party Invoice list. This plan replaces those five separate lists with one repeating group. 037 stays as the record of how the rows were first stored; this plan changes only how they are tied together and shown.

Skills used for this plan: `caveman-review` (the findings in section 2 are written as location, problem, fix) and `ui-ux-pro-max` (searches on repeatable form groups, grouping and visible labels, and confirming a destructive action; results in section 6.4).

## 1. Request

On the export booking/job form, Party Invoice, Export B/L, HAWB/HBL, EXP and S.B. belong to one document. Today they are five separate lists. When a second invoice is added, nothing says which S.B., EXP or B/L goes with it.

Wanted: one group called **Party Document** that holds the five pairs (No and Date). A booking has one Party Document by default. If another is needed, a button adds another Party Document with its own five pairs. The pairs of one Party Document always stay together, on the form, on the view page and in the saved data.

Rules from the user, both open since 037 and again on 2026-12-10:

1. **No existing data may be lost or changed.** Section 3 says what happens to every existing row, section 10 says how that is proved.
2. **The bill copy print must not change for existing bookings.** Section 4.
3. The update must be complete: every page and every import that reads these values is checked (section 7), not only the form.

## 2. What the code does today

| Item | Where | Today |
|---|---|---|
| Form | `resources/views/nas-freights/freight-export-bookings/create.blade.php` (Group 3 and Group 6 before this change) | Party Invoice list beside Party Bill Ref; four more lists (Export B/L, HAWB/HBL, EXP, S.B.) in Group 6. Five lists, five "+" buttons, no link between a row of one list and a row of another |
| Storage | table `nas_freights_freight_export_booking_party_invoices` (model `NasFreightsFreightExportBookingPartyInvoice`) and table `nas_freights_freight_export_booking_documents` with `doc_type` (model `NasFreightsFreightExportBookingDocument`) | Each row has `sort_order` = its position inside its own list. Nothing ties an invoice row to a document row |
| Save | `FreightExportBookingController` `savePartyInvoices()` and `saveDocuments()` (before this change) | Both delete-and-recreate on update. Blank rows skipped. Exact duplicates collapse inside one list |
| Validation | `StoreFreightExportBookingRequest`, `UpdateFreightExportBookingRequest` | Five flat array groups: `party_invoices`, `export_bls`, `hawb_hbls`, `exps`, `shipping_bills` |
| View page | `show.blade.php` | Five small grids |
| Activity log | controller `activitySnapshot()` | Five separate keys |
| Readers that join numbers | booking list, bill copy print, bill info panel, expense and transport pages, expense save and import, booking picker | Join all numbers of one type with ", " through `documentNumbers()` and `documentDates()` or `partyInvoices` |

Findings (caveman-review style). Every one is handled by a step in this plan.

- 🔴 bug (design) `create.blade.php`: five independent lists. Row 2 of S.B. cannot be tied to row 2 of Party Invoice; removing a row from one list silently shifts the "same position" meaning. Replace with one repeating Party Document group.
- 🔴 bug if the 037 save logic is kept: it collapses an exact duplicate inside one type. One B/L often covers two party invoices. Two Party Documents with the same B/L would lose the B/L of the second one. Move the duplicate rule to the whole Party Document.
- 🔴 data loss path `FreightExportBookingController::update()`: it deletes both row sets, then saves what the request carries. A form that was opened **before** this update and saved **after** it posts the five old field names. The new code would see no `party_documents` and every Party Invoice, B/L, HAWB/HBL, EXP and S.B. row of that booking would be deleted. Guard: when the request has no `party_documents` key, leave the rows alone (D13).
- `savePartyInvoices()` and `saveDocuments()`: two save methods, two shapes. Replace with one `savePartyDocuments()` that writes both tables with the same Party Document number.
- `activitySnapshot()`: five unrelated snapshot keys. A changed S.B. cannot be read as "belongs to invoice X". Use one key per Party Document.
- `NasFreightsFreightExportBooking::documentNumbers()` and `documentDates()`: they join every row. With the same B/L in two Party Documents the bill copy would show "X, X". Join each value once.
- `FreightExportBookingImportController` (Excel import): creates an Export B/L row. It must also say which Party Document it is in (number 1).
- 🟡 risk: booking id 91 holds two EXP rows. They are spread by their saved position: Party Document 1 gets the invoice, the B/L and EXP 1; Party Document 2 gets EXP 2 only. Nothing is invented and nothing is lost; the user can move values on the form.
- 🟡 risk: a row without a Party Document number, or two rows of the same kind with one number (old test data, a future import, a database edited by hand), must not be hidden on the form, because saving a hidden row would delete it. The reader puts such a row in the next Party Document that has no row of that kind (D6).
- 🔵 nit: `.party-invoice-*` and `.ref-row-*` CSS and the matching script functions become unused. Removed in the same change.

## 3. Effect on existing data

### 3.1 What the local database holds (read 2026-12-10)

| Fact | Count |
|---|---|
| Bookings | 143 |
| Bookings with at least one party row (invoice or document) | 140 |
| Party invoice rows (at most one per booking) | 84 |
| Document rows: Export B/L 133, HAWB/HBL 10, EXP 71, S.B. 5 | 219 (220 after one edit made on 2026-12-10) |
| Bookings that become two or more Party Documents | 1 (booking id 91: two EXP rows) |
| Same type and same number twice in one booking | 0 |
| Bookings with a bill | 71, with 95 bills in total |

The live database is not read here and may differ. The migration and the reader are written so that they stay correct for any shape of rows (section 10, proofs 1 and 5).

### 3.2 What happens, step by step

| Step | What it does to existing rows |
|---|---|
| Migration | Adds one column `party_document_no` to the two tables and fills it with `sort_order + 1`. **No row is added, changed (apart from the new column), moved or deleted.** No column is dropped. The eight old booking columns of 037 are not touched. Safe to run twice. A row left with a number below 1 stops the migration with an error |
| First time an old booking is opened | The form shows its rows as Party Documents. A booking with one number per type shows one card with every value in place. Booking id 91 shows two cards. No value is hidden (D6) |
| First time an old booking is saved | As today: its rows are deleted and created again from the form, so row ids and `created_at` of those rows change (nothing else points to those ids). Every number and date stays, because the form carries every row. Proof 4 runs this for all 140 bookings without keeping the result |
| A booking nobody opens | Its rows are never touched again |
| Bills, expenses, expense rows already saved | Not touched. A bill reads the booking's live rows when it is printed, as it does today |
| Activity log rows already written | Not touched. They keep their old keys (`invoices`, `export_bls` and so on) and show as before, because the report turns any key into a heading (`Str::headline`). New entries use `party_document_1`, `party_document_2` |
| Rollback (`down()`) | Drops the new column. Every row stays, flat as before |

### 3.3 Where data could be lost, and the guard for each

| Risk | Guard |
|---|---|
| Migration changes or drops a row | It only adds a column and fills it. Proof 1 compares every old column of every row before and after |
| The form cannot show a row, then saving deletes it | The reader never hides a row (D6). Proof 4 saves every booking in a rolled-back transaction and compares |
| A form opened before the update posts the old field names | The save leaves the rows alone when `party_documents` is missing (D13) |
| Identical-looking Party Documents are merged and a value goes | Only a Party Document identical in all five pairs is dropped; the same B/L in two Party Documents is kept (D5) |
| Two Party Documents collapse during renumbering | Saved numbers are renumbered 1, 2, 3 in typed order; a test saves cards 1 and 3 with a blank card 2 between |
| An error halfway through the save | The save stays inside the existing database transaction, so a failure changes nothing |

## 4. Effect on the bill copy print

The bill copy is one view, `resources/views/nas-freights/freight-export-booking-bills/print.blade.php` (route `freight-export-booking-bills.print`, one copy, no variants). Its Shipment Details cell prints these rows when they have a value: S.B. NO, S.B. DATE, MAWB / B/L NO., DATE, HAWB/HBL NO, HAWB/HBL DATE, EXP NO, EXP DATE, INVOICE NO, INVOICE DATE. Each row joins the numbers (or dates) of its type with ", ". The view gets one small edit from this plan: the Party Invoice number list and date list are each joined once per distinct value (two `->unique()` calls). No row, label, order or layout changes.

| Case | What the print shows after this change |
|---|---|
| Booking with one Party Document (every existing booking except id 91) | **Exactly the same lines as today**, same order, same text. Proof 2 renders all 95 bills with the code of HEAD before the change and again after, and compares the text |
| Booking id 91 (two EXP rows) | Same as today: "EXP NO: 2661-013281-2026, 2661-013282-2026", the two dates in the same order |
| New booking with two or more Party Documents | Numbers and dates are joined in Party Document order, each distinct value once. Example below |
| Same B/L in two Party Documents | Printed once (today it would print twice) |
| Same Party Invoice in two Party Documents | Printed once, number and date (the old form already dropped a Party Invoice identical in number and date, so no old booking changes) |
| Row with a date and no number | Date line prints, number line is left out, as today |

Example of a new booking with two Party Documents: Party Document 1 = INV-1 (01.09.2026), BL-A (02.09.2026), SB-1 (03.09.2026); Party Document 2 = INV-2 (05.09.2026), BL-A (02.09.2026), SB-2 (06.09.2026).

```
INVOICE NO   : INV-1, INV-2
INVOICE DATE : 01.09.2026, 05.09.2026
MAWB / B/L NO.: BL-A
DATE         : 02.09.2026
S.B. NO      : SB-1, SB-2
S.B. DATE    : 03.09.2026, 06.09.2026
```

Limit, same as 037 D7: the print joins numbers and dates separately, so when one Party Document has no date the dates list is shorter and a date no longer lines up under its number on paper. The form and the view page keep every pair together; only the paper joins them. Decision D10 keeps the print layout (default). Option P2, not built unless the user says so: for a booking with two or more Party Documents, print "number (date)" pairs on the number row and leave the date row out. P2 changes rows on the print for those bookings only; P1 changes nothing.

## 5. Decisions (defaults are built unless you say otherwise)

| # | Decision | Default |
|---|---|---|
| D1 | How rows are tied together | **A `party_document_no` column on both existing tables** (small number, default 1, 1-based). All rows of a booking with the same number are one Party Document. No new table and no copy of data. Options not chosen: (A) one wide new table with ten columns, which leaves the two old tables stale and means rewriting every reader and about 130 test lines; (B) a parent table plus a foreign key, which adds a table with no field of its own today; (C) reuse `sort_order` as the key, which hides the meaning in a column named for ordering |
| D2 | Migration | Adds the column to both tables and fills it from the saved position: `party_document_no = sort_order + 1`. No row is added, copied, changed or deleted; no column is dropped. It checks that no row is left without a number. Safe to run twice. `down()` drops the two columns; the rows stay, flat as before |
| D3 | What a Party Document holds | One pair (No and Date) of each: Party Invoice, Export B/L, HAWB/HBL, EXP, S.B. A second B/L, EXP or S.B. means another Party Document. Existing bookings with more than one row of a type are spread over Party Documents by saved position (booking 91 becomes two) |
| D4 | Default and limits | A new booking shows one empty Party Document. The first cannot be removed. At most 50 per booking |
| D5 | Empty and repeated values | A Party Document with no value is skipped on save. A Party Document identical in all five pairs to an earlier one is dropped (double click on Add). The same B/L in two different Party Documents is kept in both |
| D6 | Field rules inside a Party Document | As today: a Party Invoice date needs a Party Invoice No; each of the other four may hold a number, a date, or both; a date alone is kept. Number up to 255 characters, date must be a date. Reading never hides data: a row without a number, or a second row of the same kind in one number, goes to the next Party Document that has no row of that kind |
| D7 | Request shape | `party_documents[i][party_invoice|export_bl|hawb_hbl|exp|shipping_bill][no|date]`. The five old flat field groups are removed. Error text names the Party Document, for example "Party Document 2 Export B/L Date is not a valid date" |
| D8 | Screen | One card per Party Document, titled "Party Document N", with a small grid of five labelled rows (label, No, Date). Two cards per row on wide screens, one on narrow. An "Add Party Document" button in the group header. A card after the first has a Remove button; it asks first only when the card holds a typed value. The group sits where Group 6 was; Group 3 keeps Party Bill Ref No and Party Bill Ref Date. Section 6.4 has the picture |
| D9 | View page | The same cards, read only, "—" for an empty part |
| D10 | Bill copy print and the other readers | Layout and rows unchanged (P1 in section 4). Each value is joined once. The print view gets only the two `->unique()` calls on the Party Invoice lists. Option P2 only if the user asks |
| D11 | Activity log | One key per Party Document (`party_document_1`, `party_document_2`, ...) with a readable line. An edit to one Party Document appears as a change of that key only. Old log rows stay as they are |
| D12 | Local database | Migrated here to check the backfill (done: 84 and 220 rows, 0 differences from `sort_order + 1`) |
| D13 | Save guard against a stale form | `update()` deletes and recreates the party rows only when the request has the `party_documents` key. A real form always posts it (every card posts its ten inputs, even when empty), so clearing everything by hand still works. A request without the key, such as a form opened before this update, leaves the booking's rows exactly as they are |
| D14 | Joined text | `documentNumbers()` and `documentDates()` join each distinct value once, in Party Document order |

## 6. Design

### 6.1 Migration and models

Migration `add_party_document_no_to_nas_freights_export_booking_party_invoices_and_documents` (one file, both tables), written:

```php
Schema::table($table, function (Blueprint $blueprint) {
    $blueprint->unsignedSmallInteger('party_document_no')->default(1)->after('export_booking_id');
});
DB::table($table)->update(['party_document_no' => DB::raw('sort_order + 1')]);
```

Each step is guarded with `Schema::hasColumn`. After the update the migration counts rows with `party_document_no < 1` in each table and throws if any exist. `down()` drops the column from both tables.

Models: `party_document_no` joins `$fillable` of `NasFreightsFreightExportBookingPartyInvoice` and `NasFreightsFreightExportBookingDocument`. In the document model, `INPUT_KEYS` is removed (the request field is now one array); the `LEGACY_BOOKING_COLUMNS` list stays.

Booking model `NasFreightsFreightExportBooking`:

- constant `PARTY_DOCUMENT_PARTS`: part key => label, in screen order: `party_invoice`, `export_bl`, `hawb_hbl`, `exp`, `shipping_bill`.
- `partyDocuments(): Collection` returns the Party Documents in order. Each item has the five part keys, each `['no' => ?string, 'date' => ?CarbonInterface]` (both null when the part is empty). It reads the loaded `partyInvoices` and `documents` relations and groups by `party_document_no`. When a row's slot is taken (same number, same part), it moves to the next number with that part free, so no row is ever hidden (D6). The result is renumbered 1, 2, 3 without gaps.
- `documentNumbers()` and `documentDates()` join distinct values only (D14).

### 6.2 Request rules

Both requests: remove the five old flat groups and their attribute names; add, written out plainly (no loop):

```php
'party_documents'                      => ['nullable', 'array', 'max:50'],
'party_documents.*.party_invoice.no'   => ['nullable', 'string', 'max:255', 'required_with:party_documents.*.party_invoice.date'],
'party_documents.*.party_invoice.date' => ['nullable', 'date'],
'party_documents.*.export_bl.no'       => ['nullable', 'string', 'max:255'],
'party_documents.*.export_bl.date'     => ['nullable', 'date'],
// hawb_hbl, exp, shipping_bill: the same two lines each
```

Attribute names carry the Party Document number through the `:position` placeholder, for example `'party_documents.*.export_bl.date' => 'Party Document :position Export B/L Date'`. If the placeholder does not expand inside an attribute name, the same text goes into `messages()` instead (a task in phase 2 checks this).

### 6.3 Controller

- `savePartyDocuments($exportBooking, array $partyDocuments)` replaces `savePartyInvoices()` and `saveDocuments()`. For each Party Document: trim numbers, blank dates become null; keep the Party Invoice part only when it has a number; keep each other part when it has a number or a date; skip a Party Document with no part left; drop one identical to an earlier one (D5). Each one that remains gets position 1, 2, 3 in typed order. Rows are created in the right table with `party_document_no` = position and `sort_order` = position - 1.
- `store()` calls it inside the existing transaction. `update()` deletes both row sets and calls it only when `$request->has('party_documents')` (D13), inside the same transaction.
- `activitySnapshot()`: remove `invoices`, `export_bls`, `hawb_hbls`, `exps`, `shipping_bills`; add one key per Party Document, line like `Party Invoice PI-1 (01-09-2026), Export B/L BL-1, S.B. SB-1 (03-09-2026)`.
- `index()`, `show()`, `edit()` already load both relations.
- Excel import: the Export B/L row it creates gets `party_document_no` 1.

### 6.4 Form screen (ui-ux-pro-max)

Search results applied: every input keeps a visible label (not placeholder only); icon-only buttons carry `aria-label`; confirm before a destructive action. The searches for a repeatable-group rule found no direct match, so the layout follows the existing dense form (28 px inputs, 0.75 rem text, Bootstrap grid).

```
PARTY DOCUMENTS                                        [+ Add Party Document]
+-- Party Document 1 ------------------+  +-- Party Document 2 ---- [x Remove] --+
|                  No           Date    |  |                  No           Date    |
| Party Invoice  [__________] [dd/mm]   |  | Party Invoice  [__________] [dd/mm]   |
| Export B/L     [__________] [dd/mm]   |  | Export B/L     [__________] [dd/mm]   |
| HAWB/HBL       [__________] [dd/mm]   |  | HAWB/HBL       [__________] [dd/mm]   |
| EXP            [__________] [dd/mm]   |  | EXP            [__________] [dd/mm]   |
| S.B.           [__________] [dd/mm]   |  | S.B.           [__________] [dd/mm]   |
+---------------------------------------+  +---------------------------------------+
```

- One Blade partial, `freight-export-bookings/_party-document.blade.php`, holds one card with its five rows written out plainly (one input pair per part, no loop over parts). The page includes it once for each saved or old-input card and once inside `<template id="partyDocumentTemplate">` with the index `__INDEX__`.
- Placeholders (every input has one; date inputs show their own format): Party Invoice `e.g. PI-2024-0001`, Export B/L `e.g. EXP024W-0001`, HAWB/HBL `e.g. HBL-2024-0001`, EXP `e.g. EXP-2024-0001`, S.B. `e.g. SB-2024-0001`.
- The row label is a real `<label for>` for its number input; each date input has an `aria-label` such as "Export B/L Date, Party Document 2".
- Script: add clones the template, appends it and focuses its first number input; remove deletes a card (after a SweetAlert2 confirmation only when the card has a typed value); reindex renames every `name`, `id`, label `for`, the title number and the button labels so the posted indexes are 0, 1, 2 with no gaps. The first card has no Remove button.
- Errors: inputs get `is-invalid` from the error keys of their card; the messages of a card show under that card in a `div.invalid-feedback d-block`; the alert at the top of the page stays. Because the cards are rendered by the server, the marks travel with their card when another card is removed.
- Old input after a failed save rebuilds every card. A new booking shows one empty card.
- Group 3 keeps Party Bill Ref No and Party Bill Ref Date. Group 6 is replaced by the Party Documents group, then the row of Booking Note No, LC No and Remarks as today.

### 6.5 View page

`show.blade.php`: the same cards, read only: label, No, Date, "—" for empty. The Party Bill Ref grid keeps its two fields.

## 7. Every reader of these rows (nothing left out)

Found by searching the code for the two table names, both model classes, `partyInvoices`, `documents`, `documentNumbers` and `documentDates` (app, resources, routes, config, seeders).

| Reader | File | Change | How it is checked |
|---|---|---|---|
| Booking form (create and edit) | `create.blade.php`, `_party-document.blade.php` | Rewritten | Tests, browser check, proof 4 |
| Booking view page | `show.blade.php` | Rewritten | Tests, browser check |
| Booking save | `FreightExportBookingController` | Rewritten (store, update, snapshot) | Tests, proof 4 |
| Booking list: Export B/L No column and its search; Party Invoice No and Date columns | `FreightExportBookingController::index()` | None | Proof 3: the list text of all 143 bookings before and after |
| **Bill copy print** | `freight-export-booking-bills/print.blade.php` | Two `->unique()` calls on the Party Invoice number and date lists; no layout change | Proof 2: all 95 bills before and after; print tests |
| Bill create/edit info panel | `freight-export-booking-bills/_booking-info.blade.php` | None | Proof 3 |
| Bill controller (loads `documents`, `partyInvoices`) | `FreightExportBookingBillController` | None | Existing bill tests |
| Booking expense page, transport page | `expense.blade.php`, `transport.blade.php` | None | Proof 3 |
| Expense save: copies joined numbers into the expense row (`bl_no`, `invoice_no`, 100 characters) | `FreightExportBookingExpenseController` | None | Proof 3, existing test |
| Expense import (lookup and expense row, 3 places) | `FreightExportBookingExpenseImportController` | None | Existing test |
| Booking picker on the booking expense page | `FreightBookingExpenseController` | None | Existing test |
| Excel booking import | `FreightExportBookingImportController` | Sets the Party Document number | Test |
| Activity log write | controller snapshot | New keys | Test. Old rows stay readable (`Str::headline`) |
| Booking delete | database foreign key, `ON DELETE CASCADE` on both tables | None | Existing behaviour |
| Reports, seeders, config | none found | None | Search result |

## 8. Files

| File | Change |
|---|---|
| `database/migrations/2026_12_10_125953_add_party_document_no_to_nas_freights_export_booking_party_invoices_and_documents.php` | Section 6.1 (written, run on the local database) |
| `app/Models/NasFreights/NasFreightsFreightExportBookingPartyInvoice.php`, `NasFreightsFreightExportBookingDocument.php` | Fillable; remove `INPUT_KEYS` |
| `app/Models/NasFreights/NasFreightsFreightExportBooking.php` | `PARTY_DOCUMENT_PARTS`, `partyDocuments()`, distinct joins |
| `app/Http/Requests/NasFreights/FreightExportBooking/StoreFreightExportBookingRequest.php`, `UpdateFreightExportBookingRequest.php` | Section 6.2 |
| `app/Http/Controllers/NasFreights/FreightExportBookingController.php` | Section 6.3, including the D13 guard |
| `app/Http/Controllers/Api/NasFreights/FreightExportBookingImportController.php` | Party Document number on the Excel row |
| `resources/views/nas-freights/freight-export-bookings/create.blade.php` | Section 6.4 |
| `resources/views/nas-freights/freight-export-bookings/_party-document.blade.php` (new) | One card |
| `resources/views/nas-freights/freight-export-bookings/show.blade.php` | Section 6.5 |
| `resources/views/nas-freights/freight-export-booking-bills/print.blade.php` | Two `->unique()` calls (section 4) |
| `tests/Feature/NasFreights/*`, `tests/Feature/ActivityLog/NasFreightsActivityLogTest.php` | Section 9 |
| `context/plans/README.md` | Index row for 039 |

Not edited: every other reader marked "None" in section 7. No route change. No permission change.

## 9. Tests

PHPUnit, in the style of `FreightExportBookingTest` (sqlite in memory, schema built in `setUp`). Every test schema that creates the two tables gains the `party_document_no` column with default 1.

Existing tests that post `party_invoices`, `export_bls`, `hawb_hbls`, `exps` or `shipping_bills` are rewritten to post `party_documents`. The rule tests that collapsed a duplicate inside one type are rewritten to the new rule (D5).

New tests:

- Store saves one Party Document with all five parts: rows in both tables with `party_document_no` 1.
- Store keeps two Party Documents apart: invoice A with S.B. X, invoice B with S.B. Y; `partyDocuments()` returns the pairs, not a mix.
- A Party Document without an S.B. keeps its place; the next one's S.B. stays with its own invoice.
- A blank Party Document is skipped and the saved numbers close the gap (cards 1 and 3 saved as 1 and 2).
- An identical second Party Document collapses; the same B/L in two different Party Documents is kept in both.
- A date alone is kept for the four document parts; a Party Invoice date without a number is refused; a bad date is refused with a message naming the Party Document; more than 50 are refused.
- Update replaces the rows; a form that posts blank cards clears them; **a request without `party_documents` leaves every row as it was (D13)**.
- Saving a booking again with exactly what its edit page shows leaves every number and date as it was, including a booking with two rows of one kind.
- Reader: a second row of the same kind with the same `party_document_no` goes to the next Party Document and no row disappears; a row with no number is shown; `documentNumbers()` and `documentDates()` join each value once.
- Create page: one empty card by default, the five labels, the nested field names, the template and the Add button, none of the old flat names. Edit page: saved cards in order, including a booking with two. Failed save: cards rebuilt, error under its own card.
- Show page: two Party Documents each show their own five pairs.
- Booking list and search: the Export B/L No column and its search keep working.
- **Bill copy print: a booking with one Party Document prints the same lines as before; a B/L shared by two Party Documents prints once; two Party Documents print numbers and dates in order.**
- Activity log: changing one Party Document logs only that key; removing one is logged; an old-style log entry still renders.
- Excel import: the Export B/L row has `party_document_no` 1.
- Migration test class (builds the pre-change schema, runs the file): rows get `sort_order + 1`; a booking with two EXP rows reads as two Party Documents; rows with `sort_order` 0 twice are kept; a second run changes nothing; every old column of every row is the same before and after; `down()` drops the columns and keeps the rows; empty tables migrate.

Commands:

```bash
php artisan test --compact tests/Feature/NasFreights/FreightExportBookingTest.php
php artisan test --compact --filter=FreightExportBooking
php artisan test --compact tests/Feature/ActivityLog/NasFreightsActivityLogTest.php
vendor/bin/pint --dirty --format agent
```

## 10. Proof that nothing is lost and the print is unchanged

Run on the local database with read-only scripts kept outside the repository (they change no row that stays; proof 4 rolls back). Each proof has a number to reach.

| # | Proof | Method | Must show |
|---|---|---|---|
| 1 | The migration changed no existing value | Fingerprint of every row of both tables over all columns except `party_document_no` (id, booking, type, number, date, `sort_order`, timestamps), taken from a copy of the data before and after; plus count and `party_document_no = sort_order + 1` per row | 0 differences; 84 and 220 rows; 0 rows below 1 (counts and the `+ 1` check are already done on 2026-12-10) |
| 2 | The bill copy print is unchanged | Render all 95 saved bills with the code of HEAD (`62af572`) in a separate git worktree, before the change reaches them, then with this change; compare the page text | 0 differences. If any bill differs, the plan stops there and the cause is fixed first |
| 3 | The other readers show the same text | Same before/after method for: the booking list text of all 143 bookings (Export B/L No, Party Invoice No and Date), the bill info panel, the booking expense and transport pages, the `bl_no` and `invoice_no` text the expense save would write | 0 differences |
| 4 | Opening and saving an old booking changes nothing | For each of the 140 bookings with party rows: build the form values from `partyDocuments()` exactly as the edit page does, run the save, compare the set of (kind, number, date) before and after, then roll the transaction back | 0 differences in all 140; booking 91 saves as two Party Documents with all four of its values |
| 5 | Odd data is not hidden | Tests with a row of number 0, two rows of the same kind and number, and a row with no number | All rows appear on the edit page and survive a save |
| 6 | A stale form cannot delete rows | Test: update request without `party_documents` | Rows unchanged |

## 11. Not changed

- Every saved number and date, and the eight old booking columns of 037.
- The bill copy print layout, rows, totals and margins (plans 030, 036). Only the Party Invoice lists are joined once per distinct value.
- Booking Note No, LC No, Remarks, Party Bill Ref No and Date, and every other field of the form.
- The other booking types (import bookings and `NasFreightsBooking`).

## 12. Verification

Done on 2026-12-10 on the local database and the local test database.

**Existing data (local database: 143 bookings, 84 party invoice rows, 220 document rows, 95 saved bills)**

| Proof | Result |
|---|---|
| 1. Migration changed no value | The migration was rolled back and run again on the local database. A SHA-1 over every old column of every row (id, booking, type, number, date, `sort_order`, timestamps) was the same before, with the column dropped, and after: party invoices `222350242c1800335229aa35743cd4fcebba0191` (84 rows), documents `b5e0856d96eaed7a531b2dc730f0d017b89054d3` (220 rows). Every row has `party_document_no = sort_order + 1`; 0 rows below 1 |
| 2. Bill copy print unchanged | HEAD (`62af572`) rendered in a separate git worktree and the working tree rendered by the same script, 95 bills: all 95 page files are byte-for-byte identical (`diff -rq`: no difference) |
| 3. Other readers unchanged | Same two runs: for all 143 bookings the booking list columns, the joined number and date of every type, and the 100-character text the expense save copies are identical. The bill info panel, expense page and transport page were not rendered one by one; they print the same `documentNumbers()` and `documentDates()` text that this proof compares |
| 4. Open and save an old booking | 140 bookings with party rows were built the way the edit page builds them, checked with the form request rules (0 errors), saved with the new save method and compared: 304 rows before and 304 after, 0 differences in kind, number, date or Party Document number, 0 differences in the Party Documents read back. Booking 91 reads and saves as two Party Documents. The transaction was rolled back; the tables still hold 84 and 220 rows |
| 5. Odd data not hidden | Test `test_party_documents_pair_rows_by_number_and_never_hide_a_row` (two rows of one kind in one number, a date-only row, a row with number 0) and the migration test for rows with the same `sort_order`; the saving-again test keeps a date-only row and two EXP rows |
| 6. Stale form cannot delete rows | Test `test_update_without_the_party_documents_field_leaves_every_row_alone` |

**Tests**

- `FreightExportBookingTest`, `PartyDocumentNumberMigrationTest` (new, 7 tests), `FreightExportBookingImportTest`, `FreightExportBookingBillBankTest`, `FreightExportBookingExpenseImportTest`, `NasFreightsActivityLogTest`, `ActivityLogReportTest`: 257 passed, 2 failed. The two failures are the `FEB-` number tests (`test_store_creates_export_booking_with_bl_and_booking_note`, `test_export_booking_numbers_increment`) that fail the same way on clean HEAD.
- Whole `tests/Feature/NasFreights` folder: 500 passed, 22 failed. All 22 fail on clean HEAD too: the 2 `FEB-` tests, 19 in `BillItemDescriptionTest` and 1 in `CustomerBillPrintFormatTest` (the same test names fail in the HEAD worktree). None is caused by this plan.
- `tests/Feature/ActivityLog`: 1 failure, `ActivityLogRouteCoverageTest` (it lists three Chevron and Accounting write routes that are not classified). It fails the same way on clean HEAD.
- The full test suite was not run; it holds failures from before this plan (see the project memory note).
- `vendor/bin/pint --dirty --format agent` was run; its fixes are in the files.

**Browser check (headless Chrome on the pages the application renders, test database)**

- Edit page with two saved Party Documents: two cards in order with the right values in the right rows, Remove hidden on the first card, shown on the second; one column at 600 px wide, two cards per row at 1400 px.
- Script check on that page: Add gives a third card with names `party_documents[2][...]`, title "Party Document 3", labels tied to their inputs, unique ids, focus on its first input and the placeholders; removing an empty card needs no dialog; removing a card with a typed value opens "Remove Party Document 3?", Cancel keeps it, Remove deletes it; removing the first card renumbers the rest to 0, 1 with titles 1, 2 and keeps each card's values.
- View page: the same two cards read only, "—" for empty parts.
- Bill copy print of a booking with three Party Documents (the same Party Invoice in two of them): the usual rows, each value once, layout as before.
- A failed save and booking id 91 in the browser were not opened; both are covered by tests (error under its own card, cards rebuilt) and by proof 4.

**One change beyond what the plan first said**

The print view got two `->unique()` calls (section 4, D10), so a Party Invoice used in two Party Documents prints once. Without it the print would show "PI-1, PI-1" for such a booking. Proof 2 was run after this change and shows no difference for the 95 saved bills.

## 13. Phases and tasks

How to read this list: the work is in seven phases, in this order. Each task has a checkbox in front of it. A box is checked only when the task is done **and tested or checked**. Code that is written but not tested yet stays unchecked. A phase is finished when all its boxes are checked. The design for each phase is in the section named in its title.

### Phase 1: Database and model (sections 3 and 6.1)

- [x] Count the rows before anything runs (84 party invoices, 220 documents, 143 bookings) and read booking id 91
- [x] Write the migration: add `party_document_no` to both tables, guarded by `Schema::hasColumn`
- [x] Migration: fill `party_document_no = sort_order + 1`; throw when a row is left below 1
- [x] Migration: `down()` drops the two columns
- [x] Add the column to `$fillable` of the party invoice and document models; remove `INPUT_KEYS`
- [x] Booking model: `PARTY_DOCUMENT_PARTS` and `partyDocuments()` with the no-row-hidden rule
- [x] Booking model: `documentNumbers()` and `documentDates()` join distinct values
- [x] Run the migration on the local database
- [x] Check the local result: counts unchanged (84 and 220), `party_document_no = sort_order + 1` on every row, 0 rows below 1
- [x] Capture the baseline of the code at HEAD before it can be lost: render all 95 bill prints, the booking list text of 143 bookings, the bill info panel, expense and transport pages and the expense row text, with HEAD in a separate git worktree, into files outside the repository
- [x] Proof 1: fingerprint of every old column of both tables before and after the migration (rolled back and run again on the local database), 0 differences
- [x] Check that booking id 91 reads as two Party Documents through `partyDocuments()` (script run, proof 4)

### Phase 2: Save and validation (sections 6.2 and 6.3)

- [x] Store request: replace the five flat groups with `party_documents` rules and attribute names
- [x] Update request: the same change
- [x] Check that the `:position` placeholder names the Party Document in the error text; fall back to `messages()` if it does not
- [x] Controller `savePartyDocuments()`: trim, skip blank Party Documents, drop identical ones, keep typed order, write both tables with the number
- [x] Controller `store()` and `update()`: call it inside the transaction; remove the two old save methods
- [x] Controller `update()`: D13 guard, rows untouched when `party_documents` is missing
- [x] Controller `activitySnapshot()`: one key per Party Document
- [x] Excel booking import: Party Document number 1 on its Export B/L row

### Phase 3: Form screen (section 6.4)

- [x] Partial `_party-document.blade.php`: title, Remove button, five labelled rows written out plainly, per-card error messages
- [x] `create.blade.php`: replace the Party Invoice list (Group 3) and the four lists (Group 6) with the Party Documents group, header and Add button
- [x] `create.blade.php`: cards from old input, saved Party Documents, or one empty card
- [x] `create.blade.php`: the template with `__INDEX__`
- [x] Script: add, remove (confirm only when a value is typed) and reindex
- [x] Remove the unused CSS and the old script functions
- [x] Check that an old booking opens with its values in the right cards

### Phase 4: View page (section 6.5)

- [x] `show.blade.php`: Party Document cards, read only
- [x] Check the page for a booking with one, two and no Party Documents

### Phase 5: Tests (section 9)

- [x] Update the schema of every test file that creates the two tables
- [x] Rewrite the existing tests that post or read the old flat fields
- [x] New tests: store, pairing, gap, blank, duplicate, shared B/L, date alone, bad date, limit
- [x] New tests: update, clear, stale form without `party_documents`, saving again unchanged
- [x] New tests: reader fallback and distinct joins
- [x] New tests: create, edit, failed save and show pages
- [x] New tests: list and search, bill copy print, activity log, Excel import
- [x] Migration test class
- [x] Run `php artisan test --compact --filter=FreightExportBooking` and fix until it passes; sort any failure into "already failing before this plan" (22 recorded on clean HEAD: 2 `FEB-` tests, 19 in `BillItemDescriptionTest`, 1 in `CustomerBillPrintFormatTest`) or "caused by this plan"
- [x] Run the activity log test file
- [x] Run `vendor/bin/pint --dirty --format agent`

### Phase 6: Proof against the existing data (section 10)

- [x] Proof 2: bill copy print of all 95 bills, before against after, 0 differences
- [x] Proof 3: booking list columns, joined numbers and dates of every type and the expense row text, before against after, 0 differences (the bill info, expense and transport pages print the same joined text and were not rendered one by one)
- [x] Proof 4: save every one of the 140 bookings with party rows in a rolled-back transaction, 0 differences, booking 91 keeps all four values
- [x] Proof 1 repeated after all code is final: row fingerprint of both tables, 0 differences

### Phase 7: Browser check and close

- [x] Browser check of the edit and view pages (saved booking with two Party Documents), Add and Remove, three Party Documents and the narrow layout, in headless Chrome; a failed save and booking id 91 are covered by tests and proof 4
- [x] Bill copy print: the 95 saved bills compared as page files (proof 2) and one new booking with several Party Documents opened in headless Chrome
- [x] Fill section 12 (Verification) with the counts, the proof results and the test result
- [x] Set the plan status and the README row to "Implemented and verified" with the date
