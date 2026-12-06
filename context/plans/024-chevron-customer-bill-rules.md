# 024 Customer bill rules: billing notes per customer, shown on the bill page

Status: Built on 2026-12-03 and migrated on the local database. Server: run the migration. Not done: entering the real DBL and Radiant rules by hand (section 9). Update 2026-12-06: plan 025 phase 4 moved the notes that are a commission or a fixed amount for an expense head into commission rows and fixed charges (025, section 7); only the notes without an amount stay here. The rules are notes shown to the user, not a calculation engine, and they are entered inside the customer add and edit form.
Date: 2026-12-03
Module: Chevron (Customers, C&F Bills)
Related: 015-chevron-bill-receiptable-add-all-branch-expenses.md (same bill form), 025-chevron-customer-billing-rules-commission-and-charges.md (builds on this plan: calculation help, decision 8 below)

## 1. Problem

Every customer is billed in a different way. The difference is mostly conditional: "when the cargo is LCL this amount, when it is machinery that commission". The accountants keep these rules in Excel (mostly in cell comments), and the bill user has to remember or look them up. The goal:

1. In the customer add and edit form, the user can write that customer's bill rules.
2. When a bill is created or edited for that customer, the bill page shows those rules, so the user knows how this customer should be billed.
3. The rules are guidance only. Nothing is forced, filled in or blocked. The user may bill in a different way.

## 2. What the 12 Excel files show

Source: `Desktop\project\nas\Bill Format` (12 workbooks). Read: cell values, labels and cell comments.

The rules are in the cell comments and in the line labels. The cell formulas only hold the number for one case. A comment on a charge lists every case for that charge.

### 2.1 Rule text found in the comments

| Workbook | Charge (cell) | Comment text, as written |
|---|---|---|
| Everest | Agency commission | Up to 20 Lac = 0.30%, 20 to 40 Lac = 0.25%, 40 Lac to 1 Crore = 0.20%, above 1 Crore = 0.10% |
| Nuvista, Beximco | Agency commission | Up to 10 Lac = 0.75%, 10 to 30 Lac = 0.50%, 30 Lac to 1 Crore = 0.25%, above 1 Crore = 0.10% |
| Nuvista, Beximco | Labour charge | Per container 3,000 |
| Nuvista, Beximco | Stamp charge | Only FCL, not LCL |
| Nuvista, Beximco | CTG port to Tongi by covervan | Dry covervan 1.5 and 3 ton 17,000 (Nuvista's text lost this figure), 5 and 10 ton 25,000, 20 ft 36,500, 40 ft 45,500. Reefer van 1.5 ton 30,000, 3 ton 50,000, 5 and 10 ton 60,000 |
| Nuvista, Beximco | Documentation charge | LCL per consignment 1,000. 20 ft and 40 ft per container 1,000 |
| Nuvista, Beximco | On chassis delivery permission | Per container 3,000 |
| DBL Pharma, Healthcare Pharma, Shelaidah Dairy | Assessment expense | LCL 3,000 or 3,500. 20 ft and 40 ft 5,000 |
| DBL Pharma, Healthcare Pharma, Shelaidah Dairy | Examine expense | Per container 20 ft and 40 ft 2,000 |
| DBL Pharma, Healthcare Pharma, Shelaidah Dairy | Labour charge | LCL 500, FCL 1,500 |
| DBL Pharma, Healthcare Pharma | Agency commission | "Row" 0.40%, Machine 0.25%, Diagnostics fixed 5,000 |
| Radiant Group | Customs handling | Raw: LCL 3,000, FCL per container 3,500. Machine: LCL 10,000, FCL first 2 containers 30,000 each, next 3 to 5 25,000 each, 6 and above 20,000 each. Commission: LCL 5,000, FCL 10,000 |
| Radiant Group | Empty container charge | Per pallet 200 |
| BAT | Sea agency commission, first container | If LCL 10,000 |
| BAT | Per extra container after 1 | 3,800 per container |
| BAT | 100% examination, up to 3 containers | If LCL 5,000 |
| BAT | Per extra container after 3 | 6,500 per container |
| BAT | On chassis delivery permission | 2,500 per container |
| BAT | Transport | 20 ft: Dhaka, Savar, Gazipur 43,000, Manik 52,000, Kushtia 72,000. 40 ft: 44,000, 53,000, 75,000 |
| BAT, sheet "Sea" | Extra service cases | Sea shipment needing customs assessment against copy BL (per consignment). Tobacco consignment needing a sample and release order from Plant Quarantine. Random red mark needing a file process to cancel it. Auction cancellation after customs file processing |
| Reckitt | Transport | C-DK 10 M/T 24,000. C-CD 10 M/T 7,000, 3 M/T 3,700. C-CF 20 M/T 14,000, 10 M/T 7,000, 3 M/T 3,700 |

Rules that sit in the line label and not in a comment: SMC (agreement page numbers and "2000 x 01", "300 x 01"), Dhaka Ice Cream ("20 feet FCL cargo, as per agreement"), the "as per receipt" and "as per agreement" tag on DBL and Healthcare lines, Nevian's "as per Customs document" tag. Syngenta's comments are notes for Syngenta's own staff, not billing rules. The commission cells of SMC, Radiant, Dhaka Ice Cream and Reckitt carry the percentage and the minimum in the label ("0.18% on invoice value, minimum 2,500").

### 2.2 The shape of a rule

Every rule above fits three parts:

| Charge | When | Then |
|---|---|---|
| Agency commission | Machine | 0.25% |
| Agency commission | Diagnostics | Fixed 5,000 |
| Labour charge | LCL | 500 |
| Labour charge | FCL | 1,500 |
| Transport, 20 ft | Kushtia | 72,000 |
| (blank) | (blank) | Cheque payable to CHEVRON LINES (C&F) LTD. |

- Charge: what it is about (optional). Blank means a general rule for the customer.
- When: the case (optional). Blank means always.
- Then: what to bill (required). Free text, so amounts, percentages and sentences all fit.

Free text is the right level. The files use too many different ideas (tiers, per container, per pallet, per ton, per destination) for any fixed fields, and the user does not want the system to calculate anything.

### 2.3 Things to check when the rules are entered

1. BAT: 3 of the 5 commented amounts agree with the cells (the cell figure plus 15% VAT). Two do not: extra container after 3 (comment 6,500, cell 4,000 with VAT) and on chassis permission (comment 2,500, cell 6,555 with VAT). Which is current?
2. Nuvista: the comment on the commission cell gives four tiers, the cell formula gives three.
3. Nuvista's covervan comment has lost the 1.5 and 3 ton figure that Beximco has (17,000).
4. DBL and Healthcare: the commission comment says "Row". It is probably "Raw". Healthcare Chemical and Diagnostic show 0.25% in the label and 0.16% in a cell, with no comment.

The system only stores and shows the text the accountant types, so none of these block the plan.

## 3. Facts from the code and the database

Read on 2026-12-03 from the local database. Check the live server before release.

- The customer form is one modal with three tabs (Basic Info, Location, Financial). It saves with one AJAX call, `POST` or `PUT` on `chevron/stakeholders/customers` (`StoreCustomerRequest`, `UpdateCustomerRequest`, `CustomerController::store` and `update`). The edit modal is filled from `CustomerController::show`.
- 390 customers, 6 bills, 4,458 jobs.
- The bill form has no customer until a job is chosen. It finds the customer from the job (`BillController::resolveCustomer`, the job link first, then one exact name match). 11 jobs have no customer.
- Similar customers exist more than once (3 Syngenta, 3 Healthcare Pharmaceuticals, 5 Radiant), and the Excel files cover groups (Healthcare 4 bill sheets, Radiant 4 companies). One customer's rules often apply to the others.
- The bill form already loads side information when a job is chosen (`advance-info`, `job-expenses`) and shows it in panels in the left pane. The rules can use the same pattern.

## 4. Options considered

| Option | Verdict |
|---|---|
| A. One "Bill instructions" text box on the customer | Simple, but 20 rules in one box are hard to scan, cannot be grouped by charge, and cannot be filtered on the bill page. |
| B. Rows of Charge, When, Then in the customer form | Chosen. Matches how the Excel comments are written, groups on the bill page, still free text. |
| C. A rules engine that calculates the commission and fills the rows | Not wanted. The user asked for guidance, not enforcement. Can be a later plan. |
| D. A separate rules page per customer | Not wanted. The user asked for the rules inside the customer add and edit form. |

## 5. Design

### 5.1 Data

One new table, `chevron_customer_bill_rules`:

- `customer_id` (foreign key, delete cascades with the customer), `sort_order`.
- `charge` varchar(150) nullable, `applies_when` varchar(255) nullable (the column is not called `condition`, a reserved word in MySQL), `instruction` varchar(500) required.
- `created_by`, `updated_by`, timestamps (plan 019). The model uses `HasAuditUsers`.

`ChevronCustomer::billRules()` is a `hasMany` ordered by `sort_order`, then `id`. Nothing changes on the bills tables, the print, the vouchers or any calculation.

### 5.2 Customer add and edit form (the entry point)

A fourth tab, "Bill Rules", in the existing customer modal. The tab label shows the count, for example "Bill Rules (3)".

```
 Bill Rules                                        [ Copy from customer v ]
 Notes for the bill user. They are shown on the bill page. They are not enforced.

 | Charge              | When            | Then                        |  |  |  |
 | Agency commission   | Machine         | 0.25% on invoice value       | ^ | v | x |
 | Agency commission   | Diagnostics     | Fixed 5,000                  | ^ | v | x |
 | Labour charge       | LCL             | 500                          | ^ | v | x |
 [ + Add rule ]
```

- Table columns: Charge, When, Then, move up, move down, remove. "Add rule" adds a row and moves focus to its Charge field.
- Charge has a suggestion list (`datalist`) made from the active bill heads plus "Agency commission". The user can still type anything.
- Then is a small text area (2 rows, grows with text), the other two are single-line fields.
- Empty state: "No rules yet. Add a rule when this customer is billed in a special way."
- A fully blank row is ignored on save (both on the page and on the server).
- Order is changed with the move buttons, not by drag only, so the keyboard works. The order is the order on the bill page.
- "Copy from customer": a Select2 of customers that already have rules. Choosing one loads that customer's rules into the table after a confirm ("Replace the rules in this form?" when the table has text). Nothing is saved until the customer is saved. Built last, so it can be dropped without touching the rest.
- Saving: the rows are posted with the customer form as `bill_rules[i][id|charge|applies_when|instruction]`. One request, one Save button, as today.
- Switching customers: `resetForm()` and the edit loader both clear and refill the table, so rules never leak from one customer to the next.
- Errors: a rule error switches to the Bill Rules tab and shows the message under that row. Other errors (see section 7) show a message too.

### 5.3 Server

- `StoreCustomerRequest` and `UpdateCustomerRequest`: `bill_rules` nullable array, at most 100 rows. Per row: `id` nullable integer (it only says which saved rule of this customer the row is: an id that is not one of this customer's rules is treated as a new row, so another customer's rule is never changed and a form left open after a rule was deleted still saves), `charge` max 150, `applies_when` max 255, `instruction` required max 500 (after blank rows are dropped). Text is trimmed.
- `ChevronCustomer::syncBillRules(array)` does the sync and says whether anything changed. `CustomerController` calls it through a private `saveBillRules()` from `store()` and `update()`, only when the form sends `bill_rules_present` (the form always does, so removing every row clears the rules, while another caller that does not mention rules leaves them alone). `update()` is wrapped in a `DB::transaction` so the customer and its rules save together. The sync works by id: a row with an id is updated only if its text changed (`saveWithAudit`, so `updated_by` is not touched on unchanged rows), a row without an id is created, a missing id is deleted, and `sort_order` follows the position in the posted list.
- `show()` adds `bill_rules` (id, charge, applies_when, instruction) to the JSON that fills the edit modal.
- Copy from: `GET stakeholders/customers/bill-rules/search?q=` (customers that have rules) and `GET stakeholders/customers/{customer}/bill-rules` (their rows). Both use the existing `IndexCustomerRequest` (`cnf.customer.list`), so no new request class. The static `bill-rules/search` route goes before `/{customer}`, like `next-id`.
- Activity log: a changed rule list adds a `BILL_RULES` case to `CustomerActivityEnum` ("Updated bill rules") with the old and new rule text, so the User Activity Report shows who changed what.
- No new permission. Saving rules needs the customer create or edit permission the form already uses.

### 5.4 Bill create and edit page

A new card "Bill Rules" in the left pane, between Job Information and Job Expenses. The card starts closed: its header is a button (`aria-expanded`, `aria-controls`, "Show" or "Hide" with a chevron) that opens and closes the body, and the rule count stays visible in the header while it is closed. Every load starts it closed again; a failed load opens it so the message and "Try again" are seen. The open body has its own scroll region for long lists. It loads when a job is chosen, and on page load when the bill already has a job (the edit page): `GET bills/customer-rules?job_id=` in `BillController`, next to `advance-info` and `job-expenses`, using `resolveCustomer` and the same permission request as them. It returns the customer name and the rules in order. It is a separate request so a failure here cannot break the advance panel.

Changed after the first review (2026-12-03): the card is hidden until the job's customer has rules. Only states 5 and 6 show it. States 1 to 4 keep their text inside the hidden card (the script still sets it), but the user sees no card.

States:

1. No job: card hidden.
2. Loading: card hidden (it is not yet known whether there are rules).
3. The job has no linked customer: card hidden.
4. The customer has no rules: card hidden.
5. Ready (changed after the first review, 2026-12-03): header "Bill Rules" with the count, then the rules grouped by charge. No customer name line and no "guide only" line on screen: the user asked to remove them. The customer name and count stay for screen readers (a visually hidden status line and the list's `aria-label`).

```
 | BILL RULES  [7]
 | [ Filter rules ]                                 (only when more than 8 rules)
 | GENERAL
 |   [Always]       Cheque payable to CHEVRON LINES (C&F) LTD.
 | AGENCY COMMISSION
 |   [Raw]          0.40%
 |   [Machine]      0.25%
 |   [Diagnostics]  Fixed 5,000
 | LABOUR CHARGE
 |   [LCL]          500
 |   [FCL]          1,500
```

Look: an amber advisory card (amber header band, amber left edge, cream body) so it stands apart from the green Job Information and Job Expenses cards. The When text is a small label (amber, or grey for "Always"), the Then text is the dark body text, charge names are small amber capitals. Text colours keep at least 4.5:1 contrast on their backgrounds.

6. Error: the card shows "Could not load the bill rules." and "Try again". It is the one case shown without rules, so a failed load is not mistaken for a customer with no rules.

Behaviour:

- Display only. Nothing is filled in, no warning on save, nothing is blocked. The user types the bill as before.
- Shown for every bill type, since it is guidance.
- Groups follow the order of first appearance. A blank charge is the General group, shown first. A blank When shows "Always".
- The list sits in a scroll region (about 340px high) so a long list does not push Job Expenses out of view. More than 8 rules show a filter box that matches charge, when and then.
- A slow answer for an earlier job is ignored when the user has already chosen another job.
- The text is shown as text (never as HTML) and keeps its line breaks.
- The edit page shows the customer's current rules. The bill keeps no copy.

### 5.5 What does not change

Bill rows, commission, totals, advance, print, show, vouchers, permissions of the bill.

## 6. UX rules applied (ui-ux-pro-max)

Searched guidance for repeatable row forms, form labels and feedback.

- Labels: each column has a header, and each input has an `aria-label` that names the column and the row ("Charge, rule 2"). The names are renumbered when rows move. No placeholder-only fields.
- Enter in a single-line rule field moves to the next field and does not submit the whole customer form by accident.
- Feedback: Save keeps its saving state. Errors sit next to the field. The panel on the bill page uses `aria-live="polite"` and `aria-busy`.
- Tables: the rule table is inside an `overflow-x-auto` wrapper, so a narrow screen scrolls the table and not the page.
- Stable layout: all panel states use one container, so a late answer does not push the fields below it.
- Meaning without colour: the guide-only line is text. Move and remove buttons have names (`aria-label` and `title`), icons are `aria-hidden`.
- Keyboard: real buttons and inputs, visible focus ring, tab order follows the screen. The scroll region has `tabindex="0"`, a role and a label.
- Progressive disclosure: the card is closed by default and opens from its header. The filter box shows only for long lists.
- Target size: at least 24px, the same as the other dense desktop screens.
- Style: same look as the existing customer modal tabs and the bill form panels. No new styles beyond a few classes.

## 7. Review of the code this plan touches (caveman-review)

Built: the first three items (the 422 handler, `resetForm()`, the `update()` transaction). The rest are reported only, nothing in them was changed.

- `customers/index.blade.php:L858-L872`: 🔴 bug: the 422 handler shows only `errors.name`. Any other validation error (a rule, the 6-character password, a branch) shows nothing, and the Save button just resets. In scope: rule errors need this. Fix: show the rule error under its row and switch tab, and show the first message of any other error.
- `customers/index.blade.php:L665-L686`: 🔴 bug if missed: `resetForm()` clears every field but would not clear the new rules table, so a new customer would open with the last customer's rules. In scope.
- `CustomerController.php:L128-L177`: 🟡 risk: `update()` has no transaction. A rules failure after the customer update would save half. In scope: wrap it.
- `customers/index.blade.php:L696`: 🟡 risk: the edit `$.getJSON` has no failure handler. A failed load leaves the screen silent. Reported only.
- `CustomerController.php:L71`: 🔴 bug: `show()` returns the model as JSON and `ChevronCustomer` has no `$hidden`, so the `portal_password` hash goes to the browser of anyone who can edit customers. Fix: `protected $hidden = ['portal_password']`. Reported only (this plan adds `bill_rules` to the same response).
- `CustomerController.php:L38-L48`: 🔵 nit: the Edit and Delete icon buttons have no `aria-label` or `title`. Reported only.
- `BillController.php:L488-L506`: 🟡 risk: `resolveCustomer()` falls back to an exact name match. 11 jobs have no customer, so no rules show for them. State 3 covers it. Reported only.
- Found while building, `customers/index.blade.php` `initSelect2()` (run on `shown.bs.modal`): 🔴 bug: `$('#cusBranch').select2('destroy')` throws a TypeError the first time the modal opens, because the box was never initialised. The rest of that handler never runs: the Branch box stays a plain select, and `pending-branch` is never applied, so editing a customer shows an empty Branch (and saving sends no branch). Checked in headless Chrome with the same Select2 build as the page. Reported only. The copy-from box does not depend on it: it has its own `shown.bs.modal` handler. Fix when wanted: skip `destroy` when the box is not a Select2 yet.

## 8. Implementation

New:

- Migration `create_chevron_customer_bill_rules_table` (dated after `2026_12_03_155047`).
- `app/Models/Chevron/ChevronCustomerBillRule.php` (`HasAuditUsers`), `ChevronCustomer::billRules()`.
- `CustomerActivityEnum::BILL_RULES`.
- Copy from: two routes and two methods on `CustomerController` (`billRuleSources`, `billRulesOf`), using `IndexCustomerRequest`.
- `BillController::customerRules()` and the route `bills/customer-rules` (with the other fixed `bills/` routes, before `/{bill}`).
- `resources/views/chevron/cnf/bills/_rules-card.blade.php`.

Changed:

- `StoreCustomerRequest`, `UpdateCustomerRequest`: `bill_rules` rules.
- `CustomerController`: `store`, `update` (transaction), `show`, `syncBillRules`.
- `customers/index.blade.php`: the fourth tab, row editor script, reset and fill, submit data, error handling.
- `bills/_job-panel.blade.php` (include the card), `bills/_scripts.blade.php` (load on job select and on page load, the filter) and `bills/_styles.blade.php`.
- `context/plans/README.md`: row 024.

## 9. Tests and checks

PHPUnit (`php artisan make:test --phpunit`), then `vendor/bin/pint --dirty --format agent`:

- `tests/Feature/Chevron/CustomerBillRulesTest.php`: create a customer with rules (order kept); update text, add, remove and reorder rows; an unchanged row keeps its `updated_by`; blank rows ignored; `instruction` required and the length limits; the id of another customer's rule never changes that rule; more than 100 rows rejected; a failing rules save rolls the customer update back; `show` returns the rules in order; deleting the customer deletes its rules; the activity log records the change; copy search lists only customers with rules; copy rows endpoint.
- `tests/Feature/Chevron/BillCustomerRulesTest.php`: `customer-rules` for a job with a customer and rules (order); a job without a customer; a customer without rules; another customer's rules never returned. The bill create and edit pages include the card: a test in `BillEntryFormTest.php`.
- No permission tests and no permission-table entry: the plan adds no permission (the user asked for none). `SettingsRolePermissionTest` is not changed.
- Existing tests (`BillControllerTest`, `BillEntryFormTest`, `BillAdvanceTest`, `JobBillReportTest`) must still pass.
- Headless Chrome check on the real page scripts, as plan 023. Customer form: the tab and its count, add, remove, move, Enter does not submit, save and reopen shows the same rules, a new customer opens empty, a rule error shows under the row, copy from. Bill page: the six states, grouping and order, filter, long text wraps, a late answer for an old job is ignored, edit page, keyboard and focus ring, 500px width with no page-level sideways scroll.
- By hand with real data: enter the DBL and Radiant rules from section 2.1 and open a bill for each.

## 10. Risks

- A rule typed wrongly misleads the bill user. It is only guidance, and the text is shown exactly as typed so it is easy to correct. Section 2.3 lists the figures to confirm.
- No history of the rule text beyond the activity log.
- Data entry for about 20 customers. Copy from covers the Healthcare and Radiant groups.
- Server: run the migration.

## 11. Decisions, with the default used

1. The rules are display only. Nothing fills in, warns or blocks. (Asked by the user.)
2. The rules are entered in the customer add and edit form, in a new tab. (Asked by the user.)
3. A rule is Charge, When, Then in free text. Charge and When are optional, Then is required.
4. The rules show on the bill create and edit page for the job's customer, for every bill type.
5. No new permission.
6. Copy from another customer is included, as the last step.
7. No seeding from Excel. The comment text in section 2.1 can be loaded into the matching customers later, only with a clear yes.
8. Calculation help (commission from the rule, quantity times rate, VAT) is out of this plan. A later plan can build on these rules.

## 12. Progress checklist

- [x] Decisions in section 11 confirmed (the user said to implement it; the permission lines were dropped at their request)
- [x] Migration and model
- [x] Request rules, `syncBillRules`, transaction in `update()`, `show()` returns the rules
- [x] Activity log case
- [x] Customer form: Bill Rules tab, row editor, reset and fill, errors
- [x] `BillController::customerRules` and the route
- [x] Bill page card: states, grouping, filter, edit page, closed by default with a header toggle
- [x] Copy from another customer
- [x] Customer list: "Bill Rules" column (count of rules per customer, `withCount`, sortable, 0 shown muted)
- [x] Feature tests (no permission tests, as asked): 20 in `CustomerBillRulesTest`, 8 in `BillCustomerRulesTest`, 1 added to `BillEntryFormTest`
- [x] Headless browser check: 45 checks on the customer form and 33 on the bill page, at 1400px and 500px wide
- [x] Pint run, existing tests: `tests/Feature/Chevron`, `Audit` and `ActivityLog` pass except 12 failures that do not touch this plan (`DhkJobExpenseImportTest` 10, `ActivityLogRouteCoverageTest` 1, `SettingsRolePermissionTest` set #24 for `QuickStoreItemRequest` 1)
- [x] Rules from the Excel files loaded into the local database on 2026-12-03 (section 13)
- [ ] Server: migrate (local database done; running it locally also ran two older pending migrations, `link_legacy_bill_to_job_and_customer` and `fix_cash_receipts_saved_against_bank_accounts`)
- [x] Items in section 7 answered: the three in scope are fixed, the rest are reported only

## 13. Rules loaded from the Excel files (2026-12-03)

The user gave a clear yes (decision 7 of section 11), so the rules in the 12 workbooks were loaded into `chevron_customer_bill_rules` on the local database. It is a database-only load: a one-off script outside the application, `storage/app/024-bill-rules-load/load.php` (not in git). Dry run by default, `--apply` writes. It backs the table up first (`backup-<time>.json`) and lists the inserted ids (`inserted-<time>.json`) so it can be undone. It is safe to run again: a rule that already exists for the customer is skipped, new rules go after the existing ones, and only existing customers get rules. A customer is matched by id and by name, so the script skips a row instead of writing to the wrong customer on another database; the ids in it are the local database's, so check them before running it on the server. `created_by` and `updated_by` stay empty (the screens read "Not recorded").

Result: 138 rules for 13 customers. A second run added 0.

| Customer (id) | Rules | Source |
|---|---|---|
| Everest Pharmaceuticals (21) | 4 | Bill sheet comments |
| Nuvista (358) | 15 | comments |
| Beximco (7) | 16 | comments, and the stamp label "130 x 08" |
| DBL Pharmaceuticals (63) | 12 | comments, "as per receipt" and "as per agreement" tags, the cheque line, the commission formula (minimum 3,000) |
| Health Care Pharmaceuticals (12, the one with 255 jobs; 457 has none) | 12 | same bill format as DBL |
| Shelaidah Dairy (354) | 8 | its sheet in the Healthcare workbook |
| British American Tobacco (14) | 15 | comments, and the "Sea" sheet cases (no amount in the file, so "Additional service charge applies") |
| Dhaka Ice Cream (IND) (264) | 5 | label and cell amounts marked "as per agreement", commission formula |
| SMC Enterprise (154) | 6 | label amounts with agreement page references, commission label |
| Radiant Nutraceuticals (301), Radiant Pharmaceuticals (349), Pharmacil (323) | 12 each | the Radiant_Group sheet, which the DATA sheet lists for these companies |
| Reckitt Benckiser (339) | 9 | transport comment, service charge, commission label, VAT 15% |

Not loaded:

- Syngenta (three customers): its comments are notes for Syngenta's own staff, not billing rules.
- Nevian: its two comments are formula and user notes.
- Jenphar (BD) Ltd: in the Radiant list but not in the database.
- Healthcare Chemical, Diagnostic, Formulations, Life Science, Radiant Care and the other Radiant names: their sheets carry no rules, or they are not in the Radiant list.
- Nuvista's covervan "Dry covervan 1.5 and 3 ton" line: the comment lost the figure (Beximco's is 17,000), so it was left out.
- Nuvista's garbled comment on the Customs Duty cell.

To confirm with the accountant (the text was loaded as the file states it):

1. Everest: the Bill sheet comments give 0.30 / 0.25 / 0.20 / 0.10%, while its Remarks sheet has the Nuvista table (0.75 / 0.50 / 0.25 / 0.10%). The Bill sheet was used.
2. BAT: two comment amounts disagree with the cells (extra container after 3: comment 6,500; on chassis permission: comment 2,500). The comments were loaded.
3. DBL and Healthcare: the commission comment says "Row"; it was loaded as "Raw".
4. Beximco: the on chassis line has a comment ("Per Cont. tk=3,000") but no label. It was loaded as "On chassis delivery permission", as on the Nuvista sheet.
5. Radiant: the comment says "Above 6" and the label says "6-above"; it was loaded as "6 and above".
