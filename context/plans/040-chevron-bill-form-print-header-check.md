# 040 — Bill form: show the print header information in Job Information

Status: Implemented and verified 2026-12-10 (revision 4)
Date: 2026-12-10
Module: Chevron (C&F Bills)
Related: `035-chevron-customer-bill-print-formats.md` (the 13 formats and `BillFormats`), `038-chevron-bill-print-format-switcher.md` (General and the 13 prints), `024-chevron-customer-bill-rules.md` (the collapsible Bill Rules card this plan copies), `034-chevron-customer-code-and-bill-number.md` (job values on the bill form)

Revision 4 (built, after the user saw it on screen): the action row is removed. There is no **Reload from job** button, no **Edit job** link, no status line for a reload, and the route no longer gives `fill` or `edit_url`. A saved bill whose copy lacks a value the job has says "Filled in the job. Select the job again to load it." (choosing the job in the Job No select loads it, as it always did). `fillJobFields()` is back inside the `select2:select` handler. D9, D10 and the review lines about Reload are marked as dropped.

Revision 3 (built, after the user saw it on screen): the six-item short list of the Job Information card is removed (it repeated what the block shows); the block title is the current job number instead of "Print Header Details"; the header shows no "N missing" count; the body shows no "Checked for ...: N fields missing" line. Rows keep their own "Missing" word, which the user liked. D1, D2, D6, section 8 and the checklist below are updated; section 12 says what was built.

Revision 2: revision 1 grouped the fields under topic headings of its own, had a "Check for" format dropdown and three row states. The user asked for the header information **as the print page shows it**: the same labels, the same order, blanks visible. This revision does that and drops the dropdown and the extra states.

## 1. Goal

Before this plan the bill form's Job Information card showed six items (Job No, Party Name, Address, Goods Description, Invoice Value, Assessable Value). The print header shows about 21 labelled values on General and more on the other formats. The user finds a blank "ETB Date" or "P/O No" only after pressing Print.

The goal: the Job Information card gets a collapsible block that shows **all the information the bill print headers show**, labelled as the print labels it, with the value, or a clear "Missing" when it is blank. The user sees on the form what the print will show, and what is missing, and can fix the job before printing.

Example from the user's screenshots: job `CF_IMCTG-2026-002533` (Aristopharma). The form showed Invoice Value "—" and Assessable Value "—". The print shows empty P/O No, Mate Code, Quantity, Weight, B/L No, B/E No, B/E Date, Assessable Value, Origin. Doc. Rec Date, ETB Date, Delivery Date, Invoice No, Invoice Date, Invoice Value, Invoice Value BDT. The block must show all of them on the form.

1. The fields come from the headers of the real prints: General and the 13 formats.
2. Labels and order follow the General print header table (the one in the user's screenshot). Fields that only other formats print follow after them.
3. The block works like the Bill Rules card: closed at first, the header is the button. Its title is the job number. It shows no count.
4. Nothing is blocked. The bill can still be saved and printed with gaps.

## 2. The best way, in short

- A new service `App\Services\Chevron\BillHeaderFields` is the one list of header fields: label (as printed), where the print reads it (the bill's saved copy or live from the job), and which of the 14 prints show it. It builds the values.
- A guard test reads the 14 print views and fails when a view prints a field the list does not know, or the list says a format prints a field its view does not read. The list cannot drift from the prints.
- One new JSON route, `chevron.cnf.bills.job-header`, returns the values. The form asks for it when a job is chosen and when the page opens on a job. The pattern is the one `customer-rules` and `job-expenses` use.
- The block reads what the print will really show. The print reads most fields from the **bill's saved copy** and eight from the **live job**. The block reads the same place.
- The block is made for the customer's print format (General when the customer has none). A blank field the customer's format prints is **Missing**. A blank field it does not print stays "—", grey. No dropdown, no count, no total line.
- No migration, no change to any of the 14 print views, no change to the print page.

### 2.1 Options considered

| Option | Verdict |
|---|---|
| A. Server list of fields with a guard test, a JSON route, a collapsible block that mirrors the print header | **Chosen.** One list, kept honest by a test. PHP formats the values as the print does. |
| B. Field list in JavaScript, job-only fields added to the job search result | The list can drift from the prints with nothing to catch it. The eight job-only fields are not in the form on edit, so a second path is needed anyway. Not chosen. |
| C. Warn on the print page ("3 fields missing") | Too late, and adds text to a print page, which the user keeps clean. Not chosen. |
| D. A "Check for" dropdown to count another format | Not asked. Revision 1 had it. Left out; if wanted later it is a small addition (Q2). |
| E. Compare against the job only, ignore the bill's saved copy | On edit the print reads the saved copy, so the block would say "filled" for a bill whose print is blank. Not chosen (see review). |

## 3. How it works today

Read on 2026-12-10.

- The Job Information card (`_job-panel.blade.php`) holds the job select, 24 hidden inputs with the job values (`$jobFields`, lines 6-31) and a short read-only list of six items (lines 34-41, 66-74), style `.job-info` (label above value, teal left border on the critical ones). The hidden values are saved with the bill as its own copy (`prepareData()`, `BillController.php:792-862`).
- Choosing a job fills those inputs from `searchJobs()` (`BillController.php:442-499`) through the `select2:select` handler (`_scripts.blade.php:930-957`). That handler also zeroes the advance (line 958) and reloads rules, cases, expenses and advance.
- The Bill Rules card (`_rules-card.blade.php`, `.rules-*` in `_styles.blade.php`, `setRulesOpen()` and `loadBillRules()` in `_scripts.blade.php:127-184`) is the model for the open/close behaviour.
- The print views read the bill two ways. **Bill copy**: `$bill->be_no`. **Live job**: `$bill->job?->etb_date`. Eight columns are only read live from the job and are not in the form: `copy_doc_received_date`, `etb_date`, `arrived_date`, `berthing_date`, `no_of_container`, `net_weight`, `lca_no`, `duty_amount`. General also reads currency type and rate live (`print.blade.php:234-235`); the 13 formats read the bill copy.

## 4. The fields, in print order

Counted on 2026-12-10 from the 14 views (General plus 13 formats). Labels are the General print labels where General prints the field; the six fields General does not print use the label of the format that does. "Printed by" is the 14 minus the list given, or the list given when short.

Order: the General header table read row by row (left, then right), the party block above it first, then the six extra fields.

| # | Label | Read from | Printed by |
|---|---|---|---|
| 1 | Party Name | bill copy | all 14 |
| 2 | Address | bill copy | all 14 |
| 3 | L.C No (with L.C ref) | bill copy | all 14 |
| 4 | Description of Goods | bill copy | all 14 |
| 5 | P/O No | bill copy | General, BAT, Syngenta |
| 6 | Origin. Doc. Rec Date (job `copy_doc_received_date`) | job | General, Aristopharma, BAT, DBL Pharma, Healthcare Group, Nevian, Syngenta |
| 7 | Mate Code | bill copy | General, Syngenta |
| 8 | ETB Date | job | General, Aristopharma, DBL Pharma, Healthcare Group, Nevian, Syngenta |
| 9 | Quantity (with unit) | bill copy | all 14 |
| 10 | Delivery Date | bill copy | all but Dhaka Ice Cream, Everest, Radiant, Reckitt, SMC |
| 11 | Weight (gross, with unit) | bill copy | all but SMC |
| 12 | Invoice No | bill copy | all 14 |
| 13 | MAWB. B.L No (with B/L ref) | bill copy | all 14 |
| 14 | Invoice Date | bill copy | all but Beximco, Nuvista |
| 15 | B.E No | bill copy | all 14 |
| 16 | Invoice Value | bill copy | all but Aristopharma, Dhaka Ice Cream, Radiant, Reckitt |
| 17 | B.E Date | bill copy | all 14 |
| 18 | Currency | bill copy (General: live job) | General, BAT, Beximco, DBL Pharma, Everest, Healthcare Group, Nevian, Nuvista, SMC, Syngenta |
| 19 | Currency Rate | bill copy (General: live job) | General, DBL Pharma, Everest, Healthcare Group, Nevian, SMC, Syngenta |
| 20 | Assessable Value | bill copy | all but BAT |
| 21 | Invoice Value BDT | bill copy | all but BAT, Beximco, Everest, Nuvista |
| 22 | Net Weight | job | Beximco, Nuvista, SMC |
| 23 | No. of Containers | job | BAT, Beximco, Nuvista, Syngenta |
| 24 | L.C.A.F No (job `lca_no`) | job | Beximco, Nuvista |
| 25 | Customs Duty BDT (job `duty_amount`) | job | Beximco, Nuvista |
| 26 | Arrived Date | job | BAT, DBL Pharma, Healthcare Group, Nevian |
| 27 | Berthing Date (else ETB Date) | job | Nevian, Syngenta |

Rows 1 to 21 are printed by General. Rows 22 to 27 are not, so each of them shows a small grey line under its label naming the formats that print it ("Beximco, Nuvista, SMC").

Not in the block, because they are typed on the bill form itself or are the job select: Bill No, Bill Date, Bill Type, Job No, Remarks, Quantity Remark.

## 5. Decisions

Defaults, used in the build. Change any of them before the build starts.

| # | Default | Other choice |
|---|---|---|
| D1 | Where: a collapsible block in the Job Information card, under the Job No select. Its title is the current job number. The six short items that were there are removed. | Its own card under Job Information |
| D2 | The block lists all 27 fields, with the print labels, in the order of section 4. Rows 1 to 21 are the same fields as the General header. Nothing is repeated elsewhere in the card (revision 3 removed the short list). | Keep the short list above the block |
| D3 | A field is **blank** the way the print shows it blank: empty text, empty date, a number that is empty or 0 (the prints test `$bill->quantity ?` and `(float) duty > 0`). Berthing Date is blank only when ETB Date is also blank (Nevian and Syngenta print `berthing_date ?? etb_date`). | |
| D4 | The block is made for the customer's print format (`BillFormats::printedCode($customer->bill_format)`, General when the customer has none). A blank field that format prints is **Missing**; a blank field it does not print shows "—" in grey. A filled field always shows its value. The format is not named on screen (revision 3). | Count every field for every format |
| D5 | A Missing row says where to fill it: "Job form: ETB Date". If the job has the value but the bill's saved copy does not (copy fields only), it says "Filled in the job. Select the job again to load it." | |
| D6 | No count in the header and no total line in the body (revision 3). The body has a status line only for loading and for a load error. | Count in the header (revision 2) |
| D7 | Closed at first, also on edit, also when something is missing. | Open by itself when something is missing |
| D8 | The block shows once a job is chosen (create) and always on edit. With no job it is not shown, and the card is only the Job No select. | Always shown with a "select a job" note |
| D9 | Dropped in revision 4. Revision 2 had two buttons in the open block, **Edit job** and **Reload from job**. | Buttons |
| D10 | Dropped in revision 4 with the buttons. | |
| D11 | The block never blocks Save, never changes a value by itself, and adds nothing to any print page. | |
| D12 | Permission: the one of the sibling routes (`cnf.bill.list`, `IndexBillRequest`). A job is read only when it is open to the active branch (as `searchJobs()`), or is the job of the bill in `bill_id` when that bill is in the active branch. | |
| D13 | Chevron only. NAS Freights is not touched. | |

## 6. Review of the code this plan touches

Written with `caveman-review`.

- `_scripts.blade.php:930-959`: dropped with the Reload button (revision 4). The `select2:select` handler stays as it was, plus one call to `loadHeaderCheck()`.
- `BillController.php:442-499` and `_scripts.blade.php:933-957`: 🟡 risk: the job-to-bill-copy mapping exists twice (PHP in `searchJobs()`, JS in the handler). A third copy would drift. Move the PHP map to `BillHeaderFields::copyFromJob()`; `searchJobs()` calls it. `BillControllerTest.php:62` and the other search tests guard the move.
- `_job-panel.blade.php:6-31`, `BillController.php:132-151` (`edit()`): 🔴 bug if missed: on edit the hidden inputs hold the saved copy, not the job. A block that read only the job would show "filled" for a bill saved before the job was fixed, and the print would still be blank. Copy fields come from the bill's copy when `bill_id` is given and its job is the chosen job; job-only fields come from the live job.
- `print.blade.php:234-235`: ❓ q: General reads currency type and rate live from the job, the 13 formats read the bill copy. They differ only when the job's currency changed after the bill was saved. The block reads the copy for all prints; Choosing the job again in the Job No select makes copy and job agree. General is not changed.
- `nevian.blade.php:229`, `syngenta.blade.php:301`: 🟡 risk: `berthing_date ?? etb_date`. Berthing Date is blank only when both are blank (D3). The registry needs a `fallback` entry for it or the block says "Missing" on a print that shows a date.
- `print.blade.php:200`: ❓ q: General labels the field "Origin. Doc. Rec Date" but reads `copy_doc_received_date`. The job form has "Copy Doc. Received Date" and "Original Doc. Received Date". The block follows the code: it shows the print label and says "Job form: Copy Doc. Received Date". See Q1.
- `beximco`, `nuvista:133`, `smc`: 🔵 nit: net weight prints with `$bill->job->gross_weight_unit`; the job form has `net_weight_unit`. Not part of this plan.
- `BillController.php:335-337` (`customerRules`): 🟡 risk: `ChevronJob::find()` with no branch scope. Do not copy it: use `openToBranch()` like `searchJobs()` (D12), or a user can read another branch's job by the id in the address.
- `BillController.php:622` (`resolveCustomer()`): 🔵 nit: private, finds the customer of a job. The route needs the same customer for the format. On edit use `$bill->customer`, the one `print()` reads (line 267).
- `BillController.php` is 939 lines: 🔵 nit: the logic lives in the service; the controller gets one thin method, as `customerRules()` is.
- `_styles.blade.php:127-260`: 🔵 nit: `.rules-*` has amber advisory colours on purpose, "apart from the green job cards". The block sits inside the green Job Information card, so it gets small `.hdr-*` classes in the job card colours with the same behaviour. `.rules-*` is not edited. The values reuse the look of `.job-info` (label above value) so the block matches the six items above it.
- `BillEntryFormTest.php:277-320`: 🟡 risk: tests check the Job Information card text and that shipment details stay hidden. The block must not make hidden inputs visible.
- `BillPrintFormatTest.php`: 🔵 nit: no change. No print view is edited. The guard test must strip Blade comments (`{{-- --}}`) before it matches `$bill->`.

## 7. Build

Phases 2 to 4 build the feature, Phase 5 tests, Phase 6 checks. Each task has a box in section 11; tick it only when done and tested.

### 7.1 Phase 2: `App\Services\Chevron\BillHeaderFields`

A `final` class of static methods, like `BillFormats`.

```php
/**
 * The 27 rows of section 4, in print order. Each row:
 *  key        the bill column or job column
 *  label      the label the print uses
 *  source     'bill' (the saved copy) or 'job' (read live from the job)
 *  kind       text | date | number
 *  jobLabel   the label of the field in the job form, shown on a Missing row
 *  printedBy  list of format codes ('general' and the 13)
 *  fallback   optional second column printed when this one is empty (berthing_date => etb_date)
 *  extra      optional column printed beside it (lc_ref beside lc_no, quantity_unit beside quantity)
 */
public static function fields(): array

/** The bill copy a job gives: the same keys and values `searchJobs()` returns today. */
public static function copyFromJob(ChevronJob $job): array

/**
 * One entry per field: key, label, value as printed, filled, job_value, job_filled, printed_by, job_label.
 * Copy fields read $bill when it belongs to the job, else the job. Job fields read the job.
 *
 * @return list<array<string, mixed>>
 */
public static function check(ChevronJob $job, ?ChevronBill $bill): array
```

- Values are shown as the prints show them: dates `d M Y`, money and quantities with two decimals, `lc_no / lc_ref`, quantity and weight with their unit.
- The service does not count. It gives `printed_by`; the browser counts for the customer's format (D4), so the count is one small function in the script.
- `copyFromJob()` is the map moved out of `searchJobs()` (review). `searchJobs()` keeps its output and calls it.

### 7.2 Phase 3: the route

`GET chevron/cnf/bills/job-header`, name `chevron.cnf.bills.job-header`, next to `customer-rules` in `routes/chevron.php`. Query: `job_id` (required), `bill_id` (optional). `BillController::jobHeader(IndexBillRequest $request)`:

- The job: `ChevronJob::openToBranch($branchId)->find(job_id)`; else, when `bill_id` is given, that bill is in the active branch and its `job_id` is `job_id`, the bill's job. Otherwise 404 JSON.
- The bill copy is used only when `bill_id` is given and the bill's job is the chosen job. Otherwise the job gives the copy (a new bill, or the user changed the job).
- The format is the customer's: `$bill->customer` when the copy comes from the bill, else `resolveCustomer($job)`.
- Response:

```json
{
  "job":    { "id": 12, "job_no": "CF_IMCTG-2026-002533" },
  "format": { "code": "aristopharma", "name": "Aristopharma" },
  "fields": [ { "key": "etb_date", "label": "ETB Date", "source": "job", "printed_by": ["general", "aristopharma"],
                "value": null, "filled": false, "job_value": null, "job_filled": false, "job_label": "ETB Date" } ]
}
```

- Nothing else is returned: no `edit_url`, no `fill` (revision 4).

### 7.3 Phase 4: the block

- New partial `chevron/cnf/bills/_header-check.blade.php`, included at the end of the Job Information `section-body`, under the Job No select (revision 3 removed the short list). It is `d-none` until a job is chosen (D8).
- Markup follows `_rules-card.blade.php`: a `button` header with `aria-expanded="false"` and `aria-controls`, title = the job number (with a visually hidden "Print header details of job " before it), "Show", a chevron, no count; a `hidden` body with a status line (`role="status"`), a retry button, the two action buttons, then the list.
- The list is one `dl`, two columns where there is room (the look of the removed short list): label above value, in the order of section 4. Missing rows show the amber word "Missing" and the job form label; blank rows the format does not print show a grey "—".
- Script in `_scripts.blade.php` next to the rules functions: `loadHeaderCheck(jobId, billId)` with a sequence number like `rulesSeq`, `renderHeaderCheck()`, `setHeaderOpen(open)`.
- Calls: after the job values are filled in the handler (job only, no bill), and once at page load (near line 1138) with the bill id on edit. "Try again" calls it again and keeps the block open.
- Styles: `.hdr-*` in `_styles.blade.php`, job card colours (`#0a4f3c`, `#14b8a6`). Nothing under `@media print`: the form is not printed.

## 8. Screen design (ui-ux-pro-max)

Searches run on 2026-12-10 against the local database:

- `status not color alone missing required field` matched **Color Only** (Accessibility, high) and **Required Indicators** (Forms, medium): an icon and a word beside colour. Built: Missing has a warning icon and the word "Missing"; the count has an icon and text; a filled value needs no marker.
- `empty state helpful action link` matched **Empty States** (Feedback): a message and an action. Built: a Missing row says where to fill it ("Job form: ETB Date"), or what to do when only the bill's copy lacks the value ("Select the job again to load it.").
- `badge count screen reader live` matched **Contextual Live Badge Updates** (Accessibility, high): one atomic status message, not a bare number. Built: the status line in the body is the only live region and carries whole sentences ("Reloaded from the job. Save the bill to keep it.", "Could not load the print header details."). The header has no count (revision 3), so no bare number exists.
- `keep focus visible after content change` matched **Focus States** (Interaction, high): a visible ring on every control. Built: the toggle uses the ring of the Bill Rules toggle.
- No guideline matched the open/close pattern (the search returned a heading line-balance rule and an ARIA labels rule). It is taken from the Bill Rules card, which the user already uses.

Layout and behaviour:

- The closed block is one line: the job number, "Show", chevron. Open: the list. A status line appears only while loading or on an error.
- The list reads like the print: label above value, same order as the General header table, so the user finds a field where they find it on paper.
- The list scrolls inside the block (`max-height` about 21rem, as the rules list), so the expenses card stays in reach.
- Contrast: Missing `#b42318` on white 6.5:1; grey "—" and format line `#6b7280` on white 4.8:1; the job number title `#0a4f3c` on `#e6f6f3` above 8:1.
- The chevron turn has the `prefers-reduced-motion` rule the rules toggle has.
- No new icon font or library. Nothing is added to any printed page.

## 9. Tests and checks

### Phase 5: tests

New `tests/Feature/Chevron/BillHeaderFieldsTest.php` (PHPUnit, the `BillControllerTest` helpers for jobs, bills and branches):

- **Guard against the prints.** For General and each of the 13 views (loop over `BillFormats::options()`): the file source, Blade comments removed, is scanned for `$bill->X` and `$bill->job?->X` / `$bill->job->X`. Every `X` must be in the registry or in a short list of known non-header names kept in the test (bill no, bill date, bill type, job no, remarks, quantity remark, the unit and `*_ref` columns, commission, totals, items). Every registry field a view reads must list that format in `printedBy`, and every format in `printedBy` must read the field. A new field in a print view fails the test until it is classified.
- Registry: 27 rows in the order of section 4, unique keys, `source` is `bill` or `job`, `printedBy` holds only `BillFormats::options()` codes, `fallback` only on `berthing_date`; rows 1 to 21 list General, rows 22 to 27 do not.
- Job form labels: every `jobLabel` appears in `resources/views/chevron/cnf/jobs/create.blade.php`.
- `check()`: blank rules for text, date and number (0 is blank); `lc_no` with `lc_ref`; quantity and weight with unit; Berthing Date filled by ETB Date; job-only fields read the job even when a bill is given; copy fields read the bill when its job matches, else the job.
- Stale case: a saved bill with an empty `be_no` for a job that now has one gives `filled = false`, `job_filled = true`.
- `copyFromJob()` has the keys `searchJobs()` returns (without `id` and `text`) and equal values for one job.
- Route `job-header`: 403 without `cnf.bill.list`; 422 without `job_id`; 404 for another branch's job (200 for the main branch, as `searchJobs`); a `bill_id` of another branch is not used; a `bill_id` whose job differs gives the job's copy; the format is the customer's, General for no customer or an unknown code.
- Form pages (create and edit): the block is inside the Job Information card; the toggle is a `button` with `aria-expanded="false"` and `aria-controls`; the body has `hidden`; the six short items are still there once; the hidden job inputs stay hidden.
- `BillControllerTest`, `BillEntryFormTest` and `BillPrintFormatTest` pass with no edit.

Commands:

```bash
php artisan test --compact tests/Feature/Chevron/BillHeaderFieldsTest.php
php artisan test --compact tests/Feature/Chevron/BillControllerTest.php
php artisan test --compact tests/Feature/Chevron/BillEntryFormTest.php
php artisan test --compact tests/Feature/Chevron/BillPrintFormatTest.php
vendor/bin/pint --dirty --format agent
```

### Phase 6: checks

In headless Chrome with a real job, as plans 023, 035 and 038 did:

- New bill: choose job `CF_IMCTG-2026-002533`. The block appears closed with the job number as its title. Open it: the 27 labels in print order, Missing on the blank ones the Aristopharma format prints, grey "—" on the rest.
- Edit an old bill whose saved copy lacks a value the job now has: the row says "Filled in the job. Select the job again to load it."
- Keyboard: Tab to the toggle, Enter and Space open and close it, the focus ring shows on the toggle, the list scrolls with the keyboard.
- A job with no customer (General), a transport job, a window about 400px wide.
- Pint run.

## 10. Questions to confirm

| # | Question | Default used |
|---|---|---|
| Q1 | General's "Origin. Doc. Rec Date" reads the job's **Copy** Doc. Received Date, not "Original Doc. Received Date". Is that right? | Yes. The block follows the print and names "Copy Doc. Received Date" as the field to fill. |
| Q2 | Should the block count another format, with a dropdown, instead of the customer's format only? | No (D4). Can be added later. |
| Q3 | Should the block open by itself when something is missing? | No (D7). |
| Q4 | Should the print page also warn about missing fields? | No (D11). |

## 11. Progress checklist

Tick a box only when that task is done and tested. All boxes are ticked: `Status` at the top and the row in `README.md` say `Implemented and verified`.

Phase 1: plan and decisions
- [x] The 14 print headers read and the field list counted (section 4)
- [x] Revision 2: block mirrors the print header (labels and order of the General table)
- [x] Code review written (section 6, `caveman-review`)
- [x] Screen design checked (section 8, `ui-ux-pro-max`)
- [x] Q1 to Q4: defaults accepted (the user asked for the build on 2026-12-10)
- [x] Revision 3: short list removed, job number as the title, no count, no total line (the user's corrections on screen)

Phase 2: field list service
- [x] `BillHeaderFields::fields()` with the 27 rows in print order (labels, source, `printedBy`, `jobLabel`, `fallback`)
- [x] Value formatting and the blank rules (D3)
- [x] `BillHeaderFields::copyFromJob()` moved out of `searchJobs()`; `searchJobs()` calls it
- [x] `BillHeaderFields::check()` (bill copy, live job, stale case)

Phase 3: the route
- [x] Route `chevron.cnf.bills.job-header`
- [x] `BillController::jobHeader()` with the job scope, the bill copy rule and the customer's format

Phase 4: the block
- [x] Partial `_header-check.blade.php`, included in `_job-panel.blade.php`
- [x] Action row, Reload from job and Edit job removed with their script, styles, route data and tests (revision 4)
- [x] Toggle, title (job number), status line, retry and list markup (closed at first)
- [x] List in print order, Missing word and job form label, grey line naming the formats on rows 22 to 27
- [x] `.hdr-*` styles
- [x] `fillJobFields()` split out for Reload, then put back into the handler when the buttons were dropped (revision 4); the handler is as it was before the block
- [x] `loadHeaderCheck()`, rendering, missing for the customer's format, open and close script
- [x] Calls: on job choice, on page load (create and edit), and "Try again"
- [x] Short list (`#jobInfo`), `renderJobInfo()` and its CSS removed (revision 3)

Phase 5: tests
- [x] Guard test against the 14 print views (also proved to fail when the list is changed)
- [x] Registry and job-form label tests
- [x] `check()` tests (blank rules, fallback, job-only, copy, stale)
- [x] `copyFromJob()` equals the `searchJobs()` keys
- [x] Route tests (permission, 422, branch scope, `bill_id`, format, nothing but job, format and fields in the answer)
- [x] Create and edit page tests (block inside the card, closed, no count, no total line, no short list, job number title)
- [x] `BillHeaderFieldsTest` passes
- [x] `BillControllerTest` passes
- [x] `BillEntryFormTest` passes
- [x] `BillPrintFormatTest` passes

Phase 6: checks
- [x] Headless Chrome on the real pages: block hidden before a job, shown after choosing `CF_IMCTG-2026-002533`, closed, job number title, 27 rows in print order, Missing rows with the job form label
- [x] The block has no buttons and no actions row; the list follows the title (revision 4)
- [x] Failed load: message and Try again, the retry recovers and keeps the block open
- [x] Old bill with a stale copy: "Filled in the job. Select the job again to load it."
- [x] Keyboard (Enter, Space) and focus ring
- [x] No customer (tests), a transport job (real job `TR_IMCTG-2026-200001`, 27 rows), a 400px window (no sideways scroll)
- [x] Pint run

## 12. As built

Built 2026-12-10 as planned, with these details:

- Files: `app/Services/Chevron/BillHeaderFields.php` (new), `BillController::jobHeader()` and `searchJobs()` (now calls `copyFromJob()`), the route in `routes/chevron.php`, `_header-check.blade.php` (new), `_job-panel.blade.php`, `_scripts.blade.php`, `_styles.blade.php`, `tests/Feature/Chevron/BillHeaderFieldsTest.php` (new). No print view, migration or print page was changed.
- Revision 3 removed the six-item short list, `renderJobInfo()` and the `.job-info` styles from the bill form. Two tests of that list in `BillEntryFormTest` (`test_the_bill_form_shows_job_number_and_critical_job_information`, `test_the_bill_form_shows_the_invoice_and_assessable_values_of_the_job`) were replaced by tests of the new behaviour: the list is gone, the block title is the job number, and the job values stay hidden inputs with `assessable_value_bdt` never read.
- "Try again" keeps the block open (found in the browser check): a failed load opens it, and closing it again on success would hide the list.
- `bl_no` (MAWB. B.L No) has no job form label: the job form cannot edit the job's `bl_no` (only the job imports set it; the job form has HBL/HAWB No and MBL/MAWB No). A Missing B/L No says "Not on the job form." Not changed.
- Revision 4 removed the action row (Reload from job, Edit job), the reload script, the `.hdr-actions` styles, and `fill` and `edit_url` from the route answer. The `select2:select` handler is the original code plus one `loadHeaderCheck()` call. The reload and edit-link tests were removed with the feature; a test now checks the handler, the stale-row text and that none of the removed names are on the page.
- Tests: `BillHeaderFieldsTest` 20 tests; with `BillControllerTest`, `BillEntryFormTest`, `BillPrintFormatTest` and `BillAdvanceTest` 237 pass (2,110 assertions). Browser check: 30 checks pass on the real create and edit pages. The Chevron and ActivityLog groups give 13 failures, the same 13 as before (`DhkJobExpenseImportTest` 10, `MoneyReceiptTest`, `SettingsRolePermissionTest`, `ActivityLogRouteCoverageTest`).
