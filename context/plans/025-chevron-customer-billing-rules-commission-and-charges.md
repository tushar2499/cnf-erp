# 025 Customer billing rules: commission rules, fixed charge amounts and cases

Status: Built and verified on the local database (2026-12-06). Phase 1 (data and calculator), Phase 2 (customer form) and Phase 3 (bill page) are built and tested; the Phase 1 migrations ran on the local database. Phase 4 (finish) is built: one copy box for all three kinds, the customer list counts all three kinds, and the notes of the 13 customers plan 024 loaded were sorted into commission rows, fixed charges and notes (decision 14). The user decided for Phase 3 that only the commission rule is applied by itself on the bill page; the fixed charges are added only by a click (section 7, Phase 3). Phase 1 changed one screen: the Commission On list on the bill form now also offers FIXED and SLAB (section 7). Phase 2 changed the Bill Rules tab of the customer form: it now has the pills Commission, Fixed charges and Notes (section 7).
The user found the Commission card editor too complicated. Plan 026 (built and verified) replaced the commission rule card, the tier table and the commission checks with one simple table of rows (Condition, Based on, Up to, Rate %, Fixed amount, Minimum). Sections 4.2, 4.3 and 4.5 below describe the old card and tier design for commission; read 026 for what is built now. The Fixed charges pane, the Notes pane, the calculator's lookup and Phases 3 and 4 stay. The calculator status `no_tier` is now `no_band`.
Date: 2026-12-06
Module: Chevron (Customers, C&F Bills)
Related: 026-chevron-simple-commission-table.md (replaces the commission part of this plan), 024-chevron-customer-bill-rules.md (the notes this plan builds on; its decision 8 left calculation help for a later plan, this is that plan), 015-chevron-bill-receiptable-add-all-branch-expenses.md (same bill form)

## 1. Problem

Plan 024 gave each customer a list of billing notes. The bill user still types every number by hand. The user asked for three kinds of customer rule:

1. Commission. The commission is on the invoice value or the assessable value, or depends on another condition. For example: when the value is up to a limit the commission is a percentage, or the commission is a fixed amount.
2. Fixed amount per bill expense head. For example: for this customer the Customs Bill is always 5,000.
3. General information, as the notes are today. When there is an exception, the rule set for that exception must be shown.

The goal: enter these rules once on the customer. On the bill page the system finds the matching rule, fills in the commission and the charge amounts, and says which rule it used. The bill user can still change any number. Nothing is forced.

## 2. What the data and the code show

Read on 2026-12-06 from the local database and the code. Check the live data before relying on counts.

### 2.1 The bill form today

- Commission is three fields: Commission On (`ASSESSABLE`, `INVOICE VALUE`, `MINIMUM`, `MAXIMUM`), Rate %, and Amount. For the first two the amount is value times rate. For `MINIMUM` and `MAXIMUM` the user types the amount and the rate is 0. These two are not real minimum or maximum limits, only a typed amount.
- The server works the commission out again from what the form sends (`BillController::prepareData`). It trusts the typed rate. `commission_on` is a free varchar(255) and the request does not check its value.
- `chevron_bills.commission_rate` is decimal(8,2), so a rate has at most 2 decimals.
- A bill row has a head, an amount and a note. Choosing a head fills the amount from the head's one global default (`applyHeadAmount`). Only 1 of the 27 bill heads has a default amount. The default is the same for every customer.
- `chevron_bill_items` has `rate` and `qty` columns. No bill uses them.

### 2.2 The rules the accountants really use

From the 12 Excel bill formats, and the 138 notes plan 024 loaded for 13 customers (28 of them are commission lines).

| Shape | Example |
|---|---|
| Slices of value, each slice has its own rate | Beximco and Nuvista: first 10 Lac 0.75%, 10 to 30 Lac 0.50%, 30 Lac to 1 Crore 0.25%, above 1 Crore 0.10% |
| One rate with a minimum | DBL and Healthcare default 0.25% of invoice value, minimum 3,000. SMC 0.18% minimum 2,500. Reckitt 0.35% minimum 1,000. Dhaka Ice Cream 0.40% minimum 2,500. Radiant, Pharmacil 0.25% of assessable value, minimum 5,000 |
| Rate or amount by cargo case | DBL and Healthcare: Raw 0.40%, Machine 0.25%, Diagnostics fixed 5,000 |
| Fixed amount by shipment case | BAT sea agency commission, first container, LCL: 10,000 |
| Fixed charge per head, with a case | Labour charge LCL 500, FCL 1,500. Documentation 1,000. Assessment expense LCL 3,000, 20 ft and 40 ft 5,000 |

Checked in `Beximco CTG new.xlsm`, sheet Bill, cells J11 to J14: the commission there is slices, not one rate on the whole value. For 25 Lac it is 10 Lac at 0.75% plus 15 Lac at 0.50%, which is 15,000. Everest (an .xls file) was not checked, so it is open whether its four tiers are slices too (section 11).

### 2.3 What a job can and cannot tell the bill

- The job has no cargo class (Raw, Machine, LCL, FCL) and no container count. `no_of_container` is empty on all 4,458 jobs.
- The job holds an invoice value on 296 jobs and an assessable value on 360. So on many bills the value is typed on the bill itself.

So the system cannot find the case by itself, and it must read the values from the bill form fields, not from the job. The bill user picks the case.

### 2.4 Other facts

- 390 customers. `chevron_customers.commission` and `discount` are 0 for every customer. The Financial tab still shows a Commission (%) input that nothing reads.
- Plan 024 notes keep the case in `applies_when` ("Raw", "Machine", "LCL").
- Bill print and show pages print the label from `commission_on` with a default branch (`print.blade.php:275-280`, `show.blade.php:45-48`). A new value prints as "<VALUE> Commission" with no print change.
- The bill voucher reads only `commission_amount`.

## 3. Options considered

| Option | Verdict |
|---|---|
| A. Notes only, as today | The user asked for more. The bill user keeps typing and mistyping. |
| B. One commission percentage on the customer (the unused `commission` column) | Cannot hold slices, a minimum, a fixed amount or a case. |
| C. A formula text per customer, for example `if(value<=1000000, ...)` | Hard to read, hard to test, and a typing mistake becomes a wrong bill. |
| D. A general condition engine on any job or bill field | Too big. The job does not hold the fields the rules use (section 2.3). |
| E. Three typed rule sets plus one "case" label chosen on the bill | Chosen. Fits every rule in section 2.2, readable, testable. |

## 4. Design

### 4.1 The three kinds of rule

| Kind | What it says | What the bill page does with it |
|---|---|---|
| Commission rule | Case, based on invoice or assessable value, tiers of value, a rate or a fixed amount per tier, an optional minimum and maximum | Fills Commission On, Rate and Amount, and shows which rule it used |
| Fixed charge | Expense head, amount, optional case, optional note | Fills the row amount when the head is chosen, and "Add customer charges" adds the rows |
| Note | Today's Charge, When, Then text (plan 024) | Shown as now. Notes of the chosen case are marked, the others stay visible |

The case is a text label such as "Machine", "LCL" or "40 ft". It is typed inside a rule. A rule with no case is the General rule. On the bill the user picks one case, or General.

Rule lookup for one bill, for commission and for each head, is always the same: the rule of the chosen case, else the General rule, else nothing. For a head, "nothing" falls back to the head's own default amount, as today.

### 4.2 Commission rule: how it is read

A rule has a case, a base value (invoice value or assessable value), a minimum and maximum (both optional), and one or more tiers. A tier has From (above), To (up to and including, blank means no limit), and either a Rate % or a Fixed amount. Each rule says whether its tiers apply to the whole value or to each slice.

| Setting | Reads as |
|---|---|
| One tier, rate, whole value | Rate times the base value |
| One tier, fixed | That amount |
| Several tiers, whole value | The tier that holds the base value gives the rate or the fixed amount, for the whole value |
| Several rate tiers, each slice | Each slice of value gets its own rate and the parts are added (Beximco, Nuvista) |

Then the minimum raises a smaller result to the minimum, and the maximum cuts a bigger result to the maximum. A value that no tier covers gives no result and the page says so.

Worked examples (they become tests):

| Rule | Base value | Result | Goes into the bill form as |
|---|---|---|---|
| Beximco slices (table in 2.2), invoice value | 25,00,000 | 7,500 + 7,500 = 15,000 | SLAB, amount 15,000 |
| Same rule, exactly 10,00,000 | 10,00,000 | 7,500 | SLAB, amount 7,500 |
| SMC 0.18% of invoice value, minimum 2,500 | 10,00,000 | 1,800 raised to 2,500 | MINIMUM, amount 2,500 |
| Radiant 0.25% of assessable value, minimum 5,000 | 40,00,000 | 10,000 | ASSESSABLE, rate 0.25, amount 10,000 |
| DBL case Diagnostics, fixed 5,000 | any | 5,000 | FIXED, amount 5,000 |
| Whole value tiers: up to 10 Lac fixed 3,000, above 10 Lac 0.30% (shape of the user's example) | 8,00,000 | 3,000 | FIXED, amount 3,000 |
| Same rule | 20,00,000 | 6,000 | INVOICE VALUE, rate 0.30, amount 6,000 |

When the result is a plain rate, the form gets On and Rate, so the total still recalculates live when the user edits the value. A fixed amount, a slice total, or a minimum or maximum hit fills the amount and uses a manual mode, like `MINIMUM` and `MAXIMUM` today.

### 4.3 Data

New tables. All three carry `created_by` and `updated_by` (plan 019) and use `HasAuditUsers`.

- `chevron_customer_commission_rules`: `customer_id` (foreign key, cascade), `sort_order`, `case_label` varchar(100) null, `base` varchar(20) (`INVOICE VALUE` or `ASSESSABLE`), `is_sliced` boolean, `min_amount` and `max_amount` decimal(15,2) null.
- `chevron_customer_commission_tiers`: `rule_id` (foreign key, cascade), `sort_order`, `from_value` decimal(15,2), `to_value` decimal(15,2) null, `rate` decimal(8,2) null, `fixed_amount` decimal(15,2) null. A tier has a rate or a fixed amount, never both.
- `chevron_customer_head_amounts`: `customer_id` (cascade), `sort_order`, `expense_head_id` (foreign key, cascade), `case_label` null, `amount` decimal(15,2), `note` varchar(255) null.

One new column: `chevron_bills.billing_case` varchar(100) null. It records the case the user picked and brings it back on the edit page. No other bill column changes, and no print, voucher or report changes.

Checks on save (request classes, not the database):

- One commission rule per case per customer, and at most one General rule. Case is compared without regard to capital letters and spaces at the ends.
- Tiers: To is above From, no two tiers overlap, only the last tier may have no limit. A tier needs a rate or a fixed amount, not both.
- Each slice mode needs two or more tiers, all with a rate, and no gap between them (each From is the previous To).
- Rate and amounts are not negative. Rate has at most 2 decimals (the bill column limit). Maximum is not below minimum.
- One head amount per head per case per customer. Only active bill heads (`is_active` and `is_bill`, the same set as the bill form).
- Limits: 50 commission rules, 10 tiers each, 100 head amounts.

### 4.4 One calculator on the server

A service `App\Services\Chevron\CustomerBillingRules` (new file inside the existing `app/Services`) gets the customer, the case and the two values, and returns the matching commission and the head amounts. The browser never calculates a rule, it only shows the result and puts it in the fields. This keeps one formula, and tests cover it.

New route `GET bills/billing-suggestion` (`job_id`, `case`, `invoice_value`, `assessable_value`), next to `customer-rules`, with the same request class and permission. It returns:

```
{ customer_id, cases: ["Raw","Machine"], case: "Machine",
  commission: { status: ready | needs_value | no_tier | none, text, commission_on, commission_rate, commission_amount },
  heads: [ { expense_head_id, amount, note, from_case: true } ] }
```

`customer-rules` also returns the case list and the three kinds of rule as sentences, for the card.

The bill save does not use the rule. It saves what is on the form, as today, so the user can always change a number. The server only learns two things: `FIXED` and `SLAB` count as typed-amount modes next to `MINIMUM` and `MAXIMUM`, and `commission_on` must be one of the known values.

### 4.5 Customer add and edit form

The existing "Bill Rules" tab gets three pills inside it, so the modal tab bar does not grow:

```
 Bill Rules                                          [ Copy from customer v ]
 [ Commission (2) ] [ Fixed charges (3) ] [ Notes (12) ]

 Commission rule 1                                                  [^] [v] [x]
   Case [Machine        ]   Based on [Invoice value v]   Tiers apply to (o) whole value ( ) each slice
   From            To (up to)       Rate %        or  Fixed amount
   [ 0           ] [ no limit   ]   [ 0.25 ]          [        ]        [x]
   [ + Add tier ]                   Minimum [ 3,000 ]   Maximum [      ]
   Reads as: 0.25% of invoice value, minimum 3,000.
 [ + Add commission rule ]

 Fixed charges
 | Head (Customs Bill) | Case (blank = always) | Amount | Note (per container...) |  | ^ | v | x |
 [ + Add charge ]
```

- Commission is a card per rule, not a table row, so the fields have room and a narrow screen does not scroll sideways. The "Reads as" line is built live from the fields, so the accountant checks the rule in plain words before saving.
- Next to a number of 100,000 or more the form shows "= 10.00 Lac" or "1.00 Crore" as small text, because the accountants think in Lac and Crore.
- Rate and Fixed are two fields in a tier. Typing in one empties and disables the other.
- Case has a suggestion list (`datalist`) of the cases already used by this customer, so "Machine" is typed once and not "machine " later.
- Head is a Select2 of the active bill heads. Empty state text for each pill says what the rule does and shows one example.
- Notes pill is today's table, unchanged.
- Everything saves with the customer, one request, one Save button. The rows are posted as `commission_rules[i][...][tiers][j][...]` and `head_amounts[i][...]`, next to `bill_rules`. The same sync-by-id pattern as `syncBillRules` is used (an unchanged row keeps its `updated_by`, a foreign id is treated as new, removing every row clears the rules). Save and delete go through the transaction `update()` already has.
- Errors show under the field and switch to the right pill. The tab label and pills show counts. `resetForm()` and the edit loader clear and refill all three, so rules never leak between customers.
- "Copy from customer" copies all three kinds.
- Activity log: new cases `COMMISSION_RULES` and `HEAD_AMOUNTS` in `CustomerActivityEnum`, with the old and new text, like `BILL_RULES`.
- Customer list: the Bill Rules column counts all three kinds.
- No new permission. Saving rules needs the customer create or edit permission the form already uses.

### 4.6 Bill create and edit page

```
 Bill Information:  [Bill Type] [Bill Date] [Billing case v] [Quantity Remark]

 Summary:           Commission On  [ INVOICE VALUE v ]
                    Comm. Rate %   [ 0.25 ] [ 3,000.00 ]
                    (ok) Rule applied: Machine. 0.25% of invoice value, minimum 3,000.

 Bill Items:        [ Add customer charges (3) ] [ + Add Row ]
```

- Billing case is the fourth field in the Bill Information row. It always has its place, so the row does not jump. It is disabled and shows a dash until the job's customer has cases. Its first choice is "General".
- When a job is chosen, or the case, the invoice value or the assessable value changes (400 ms after typing stops), the page asks `billing-suggestion`. A slow answer for an older request is ignored, as in plan 024.
- Fill rule: the commission is filled by itself only while the user has not typed in the commission fields, and only on a new bill. On the edit page of a saved bill nothing is overwritten: the page shows the rule line and an "Apply rule" button. A hand-typed value is never replaced; the button does it when the user wants.
- Rule line states, all text with an icon, never colour alone, inside one `aria-live="polite"` line that keeps its place:
  1. No rule for this customer: hidden.
  2. Loading: "Checking the customer's rule."
  3. Applied: "Rule applied: Machine. 0.25% of invoice value, minimum 3,000."
  4. Differs from the form: "Rule: ... " with the "Apply rule" button.
  5. Needs a value: "Enter the invoice value to use this rule."
  6. No tier covers the value: "No tier of the rule covers this value. Set the commission by hand."
  7. Error: "Could not load the rule." with "Try again".
- Advance bills have no commission, so the rule line stays hidden for Bill Type Advance.
- Fixed charges: when a head is chosen on an empty row, the amount comes from the customer's charge for the case, then the General charge, then the head's own default. A typed amount stays (the existing `isDefault` flag decides). Rows that came from job expenses keep their real amounts; a rule never overwrites them.
- "Add customer charges (n)" adds one row for each fixed charge of the case (and the General ones the case does not replace). A head already in the bill is skipped and keeps its amount, like "Add all receiptable". A charge note ("per container") shows in the row note as a hint. Amounts of per-container charges are entered per bill by the user. Quantity times rate is out of this plan (decision 10).
- Changing the case asks nothing and changes only the values that are still defaults, so a typed amount is safe.
- The Bill Rules card (left pane) lists the three kinds: Commission, Fixed charges, Notes. It shows when the customer has any of them. The chosen case gets a "This case" mark on its rules and notes, the other cases stay readable, nothing is hidden. It keeps its closed-by-default look and filter from plan 024.
- The bill list, show, print, voucher, reports and permissions do not change.

## 5. UX rules applied (ui-ux-pro-max)

Searches run on this skill's database: autofill and override, conditional fields, inline validation, live status, colour not the only signal. The autofill search returned only browser autofill guidance, which does not apply, so the override pattern below comes from the project's own pattern (`applyHeadAmount` and `isDefault`) and the general rules that did match.

- Labels: every input has a visible label or a column header and an `aria-label` naming the rule number ("Rate, commission rule 2, tier 1"). No placeholder-only fields.
- Validate on blur and on save. Show the error next to the field, switch to the pill that holds it, and give the first error a focusable summary at the top of the tab.
- Progressive disclosure: the tier table of a rule starts with one tier. Min and Max sit under the tiers. "Each slice" is offered only with two or more rate tiers.
- Feedback: the rule line is one polite live region. Applied, differs, error and no-tier states have different words and icons, not only colours. The Apply rule button has a name that includes the rule.
- Stable layout: the case field and the rule line always have their place. No jump when the answer arrives.
- Never overwrite the user's work: fill only untouched fields, say what was filled, and give a one-click way to apply the rule when the field was touched.
- Keyboard: real buttons and inputs, Enter in a rule field moves on and does not submit the customer form, move up and down buttons for order, visible focus ring.
- Small screens: commission rules are cards, fixed charges sit in an `overflow-x-auto` wrapper, no page-level sideways scroll at 500px.
- Lac and Crore helper text beside large numbers (screen reader text is the same).
- Style: the existing customer modal, bill form and amber rules card. No new colour system.

## 6. Review of the code this plan touches (caveman-review)

The first four items are in scope: this plan fixes them when it is built. The rest are reported only, nothing in them is changed.

- `BillController.php:L654-L664`: 🔴 bug if missed: `prepareData` treats only `MINIMUM` and `MAXIMUM` as typed amounts. A saved `FIXED` or `SLAB` would be recalculated as value times rate and lose its amount. Fix: one list of typed-amount modes on `ChevronBill`, used by the controller, the summary view and the script.
- `StoreBillRequest.php:L22-L36` (shared by `UpdateBillRequest`): 🟡 risk: `commission_on` is not validated, so any string is saved and falls into the percent branch with the assessable value as base. Fix: `in:` the known values.
- `_summary.blade.php:L4` and `_scripts.blade.php:L723-L731`, `L1004`: 🟡 risk: the typed-amount list is written three times (PHP, two places in JS). A new mode would be missed in one. Fix: print the list from PHP into the script.
- `_scripts.blade.php:L573-L587`: 🟡 risk: `applyHeadAmount` reads only the global head default, so every customer gets the same amount. Fix: look in the customer's fixed charges first.
- `_scripts.blade.php:L1002-L1013` and `BillController.php:L659-L664`: 🔵 nit: the commission formula exists twice (live preview in JS, final in PHP). The rule calculator must not become a third copy. It stays on the server only.
- `customers/index.blade.php:L497-L498`, `L1059`, `L1108-L1109`, `L1224-L1225`: 🟡 risk: Commission (%) and Discount (%) are saved but no bill reads them (0 of 390 customers have a value). An accountant may think the percentage drives the bill. Reported only: not changed in this plan. Say if the inputs should go.
- `ChevronBill.php:L107-L110`: 🔵 nit: `MINIMUM` and `MAXIMUM` are typed amounts, not limits. The names mislead. Not renamed (old bills and print labels use them). The new rule minimum and maximum are real limits, and a hit shows as these two modes.
- `BillController.php:L510-L528`: 🟡 risk: `resolveCustomer()` falls back to an exact name match, and 11 jobs have no customer. The new endpoint uses it too, so those bills get no rule, and the rule line stays hidden. Reported only.
- Still open from plan 024 section 7 and not touched here: `CustomerController.php` `show()` returns `portal_password` in the JSON that also carries the rules; the Branch Select2 `destroy` error in `initSelect2()`. The new head picker has its own initialisation and does not depend on `initSelect2()`.

## 7. Implementation

Phases. Each phase is tested before the next.

Phase 1, data and calculator, no screen change:

- Migrations for the three tables and `chevron_bills.billing_case` (dated after `2026_12_03_170500`).
- Models `ChevronCustomerCommissionRule`, `ChevronCustomerCommissionTier`, `ChevronCustomerHeadAmount` (`HasAuditUsers`), and `ChevronCustomer::commissionRules()`, `headAmounts()`, `syncCommissionRules()`, `syncHeadAmounts()`.
- `App\Services\Chevron\CustomerBillingRules`.
- `ChevronBill`: `FIXED` and `SLAB` in `commissionOnOptions()`, one list of typed-amount modes, `billing_case` in `$fillable`. `prepareData` and `StoreBillRequest` use them.
- `CustomerActivityEnum`: two new cases.

Phase 2, customer form:

- Request validation (shared trait, like `ValidatesBillRules`), `CustomerController` store, update, show. Copy-from is in phase 4.
- Customers index view: pills, commission card editor, fixed charge table, reset, fill, errors. The new markup goes in a partial of its own.

Built in phase 2, and where it differs from the list above: the request checks are the trait `ValidatesBillingRules`, used by `StoreCustomerRequest` and `UpdateCustomerRequest` next to `ValidatesBillRules` (the trait method `prepareForValidation` is aliased in each request). The two panes are the partials `_billing-rules.blade.php` (markup, styles, templates) and `_billing-rules-script.blade.php` (the script, one object `window.billingRulesForm` that the customer form script calls: `reset`, `fill`, `collect`, `clearErrors`, `showErrors`, `showPane`, `setNotesCount`). The expense head in a fixed charge row is a native select, not Select2, so the rows stay light and the form needs no extra setup. The form sends `commission_rules_present` and `head_amounts_present`, because jQuery leaves an empty list out of the post; a request without the flag leaves that kind as it is. Number fields use `step="any"` with no `min` or `max`: the server checks the range, and a native check on a field in a hidden pane would block the save with no visible message. The customer list count and copy-from are in phase 4.

Phase 3, bill page:

- `BillController::billingSuggestion` and the route. `customerRules` returns cases and the three kinds.
- `create.blade.php` (case field in the Bill Information row), `_summary` (rule line), `_items` ("Add customer charges"), `_rules-card`, `_scripts`, `_styles`.

Built in phase 3, and where it differs from the list above:

- Decision of the user: only the commission rule is applied by itself. Choosing a head never takes the customer's charge amount (`applyHeadAmount` is unchanged). The customer's fixed charges are added only by a click: the "Add customer charges (n)" button in the Bill Items header, and a "+" on each fixed charge in the rules card. The "+" is the same button as a job expense has (class `expense-add-btn`), so the existing handler adds the row (head, category, amount, note), and the button is disabled with "Already added to bill items" once the head is in. A charge whose head is not an active bill head has no "+". The bulk button skips heads already in the bill and keeps their amounts.
- `GET bills/billing-suggestion` (`job_id`, `case`, `invoice_value` in BDT, `assessable_value`) returns `{customer_id, cases, case, commission, heads}` from the calculator; `heads` leaves out a head that is turned off. It uses `IndexBillRequest`, the same permission as `customer-rules`. `BillController` takes the calculator in its constructor.
- `customerRules` returns `rules` (the notes, unchanged), `commission` (one line in words per case: `{case, text}`) and `charges` (`{expense_head_id, head, case, amount, note}`). It does not return the case list: the case select is filled from `billing-suggestion`. The rules card lists Commission rule, Fixed charges, then the notes; a rule whose When equals the chosen case has a "This case" mark in words, and the card is drawn again when the case changes.
- The commission values on the bill page are hidden fields that come from the job, so nothing is typed that could change the answer. The page asks again when a job is chosen, when the case changes, and on page load; there is no 400 ms wait. A newer answer beats an older one (`suggestSeq`).
- The commission fill: a new bill is filled while the user has not typed in a commission field since the rule was last applied (`commissionEdited`). A saved bill, or a form sent back after a failed save (`autoFillRule` false), is never filled by itself; the rule line offers "Apply rule". A user's own typing is told from the page's own changes by the native event. When the rule no longer applies (another job, a rule with no value or no band, or an Advance bill) the values the rule filled are put back to ASSESSABLE with no rate. A typed commission is never taken back.
- The rule line has the states of section 4.6 as text with an icon. The "needs a value" text says the job has none, because the value cannot be typed on the bill page. The line is hidden for Bill Type Advance and for a customer with no commission rule.
- Case pick (added after the user's test: a rule under the case "commission" did nothing while the bill sat on General, and the page said nothing). On a new bill, when the user has not chosen a case for the job (`caseTouched`), the page asks with `auto_case=1`. The calculator then uses the customer's only commission case when there is no General commission line and exactly one case has commission lines (`suggest(..., pickOnlyCase)`). With a General line, or two or more cases, it picks nothing. A saved bill and a failed-save form never send `auto_case`. The user's own choice, General included, is kept (the native change event sets `caseTouched`; a new job clears it).
- `billing-suggestion` also returns `commission_cases`, the cases that have a commission line. When the chosen case has no rule and the customer has rules only for other cases, the rule line says "No commission rule for General. Choose a billing case: A, B." A value outside every band says which value: "No band of the rule covers 100,000.00." A rule fires only when the case matches and a band covers the value.
- The case select is the fourth field of the Bill Information row (the four fields are `col-md-3`). A new bill has it disabled with a dash until a job brings the customer's cases; a saved case stays chosen and listed even when the customer no longer has it, so an edit cannot lose it. `billing_case` is saved trimmed, empty as null, at most 100 characters, and it never changes the typed commission.
- The test schemas of the bill tests that save a bill (`BillEntryFormTest`, `BillControllerTest`, `BillAdvanceTest`, `Accounting\BillVoucherTest`) got the `billing_case` column.

Built in phase 1, beyond the list above (all of it needed by the same change): `ChevronCustomer::syncCommissionRules()` and `syncHeadAmounts()` (the sync is in phase 1 so phase 2 only adds the form and the request checks); `ChevronBill::typedAmountCommissionModes()` read by `prepareData`, the Summary view (`$typedCommissionModes`) and the bill script, so the three hard-coded lists are gone. Because `commissionOnOptions()` now includes `FIXED` and `SLAB`, the Commission On dropdown shows them, and choosing one turns the amount field into a typed field like `MINIMUM`. `billing_case` is only in `$fillable` for now: the form field and the save come in phase 3. No factories were made: no Chevron model has one, and the tests create rows directly like the other Chevron tests.

Phase 4, finish: copy from customer for all three kinds, customer list count, plan README row, link from plan 024, and (decision 14, clear yes of the user on 2026-12-06) the customer rules set in the database.

Built in phase 4:

- One "Copy rules from another customer" box above the three pills (it was inside the Notes pane). `CustomerController::billRuleSources` offers a customer that has a note, a commission row or a fixed charge, with the total of the three in brackets. `billRulesOf` returns `rules` (notes, as before), `commission_rules` (`case_label`, `base`, `up_to`, `rate`, `fixed_amount`, `min_amount`, `is_sliced`) and `head_amounts` (`expense_head_id`, `expense_head`, `case_label`, `amount`, `note`), none with an id. `billingRulesForm.copyFrom(source, replace)` adds them as new rows (with `replace` the form's own rows go first) and `hasRows()` tells whether the commission or charge panes hold something. When the form already holds any rule the page asks "Add below" or "Replace all", as it did for notes. A source with nothing says "<name> has no rules to copy." Nothing is saved until the user saves the customer.
- The customer list column "Bill Rules" shows the total of notes, commission rows and fixed charges (`withCount` of the three relations), and sorts by that total.
- The customer rules in the database. A one-off script outside the application, `storage/app/025-customer-rules/convert.php` (not in git): dry run by default, `--apply` writes in one transaction and writes `backup-<time>.json` (every note, commission row and fixed charge it deleted, and the heads it created) and `inserted-<time>.json`. A note is converted only while it exists with its exact text, and it is deleted in the same transaction, so a second run finds nothing and changes nothing. A customer is matched by id and by name. When a customer has notes to convert for a kind, the rows it already had of that kind are replaced (they are in the backup). `created_by` and `updated_by` stay empty. The 024 loader would put the converted notes back if it ran again after this script, so the order on another database is the 024 loader first, then this script.
- Result on the local database, 2026-12-06: 28 commission rows (the 28 commission notes), 84 fixed charges, 112 notes converted, 26 notes stay. Rules the script follows: an "Agency commission" note is a commission row (a General row has no case); a note with one amount that belongs to an expense head is a fixed charge; a note with no amount, with two amounts ("3,000 or 3,500"), or that is information ("As per receipt", "As per bill", cheque payable, VAT, extra service charges, the per additional container commission of BAT) stays a note. The case of a fixed charge is the note's "When" text when it is a case (LCL, FCL, "20 ft and 40 ft", a van type, "Raw, LCL"). A qualifier goes into the charge note ("per container", "per consignment", "as per agreement", the agreement page). Beximco and Nuvista commission rows are each band (slices); every other multi-band rule (Everest) is whole value, the open question 1 of section 11. DBL and Healthcare: the 3,000 minimum is on the General row only, open question 3.
- Fixed charges need an active bill head in a bill category, and the master data had 27 bill heads, none of them the usual charges (Labour, Assessment, Examine, Documentation, Transport, ...). The script reuses an active bill head with the same name and otherwise creates one: bill only (`is_job` off), internal, in the bill category CUSTOMS (TRANSPORT CHARGE in General). 16 heads were created: LABOUR CHARGE, ASSESSMENT EXPENSE, EXAMINE EXPENSE, DOCUMENTATION CHARGE, ON CHASSIS DELIVERY PERMISSION, TRANSPORT CHARGE, CUSTOMS HANDLING CHARGE, EMPTY CONTAINER CHARGE, SERVICE CHARGE, STAMP CHARGE, DOCUMENT HANDLING CHARGE, AVOID 100% EXAMINE, WITHDRAW ON-CHASSIS UNDERTAKING, COOLIE CHARGE, 100% EXAMINATION AT PORT, SPECIAL DELIVERY EXPENSE. Job expense heads of the same name keep `is_bill` off, so no job expense list changes.
- BAT (customer 14) had one commission row and one fixed charge that the user typed while testing the bill page (case "commission", up to 10,000, 0.12%; head A CHALLAN 100). They were replaced by BAT's real rules and are in the backup file. BAT's only commission case is LCL (fixed 10,000, the "first container" line), so a new BAT bill picks LCL by itself (section 7, phase 3, case pick) and fills FIXED 10,000.
- Checked: `CustomerBillRulesTest` (copy of all three kinds, the offer list, the list count and its sort), `CustomerBillingRulesFormTest` (copy box above the pills, the script functions). The rules of all 13 customers were run through the same request validation the customer form uses on save, and all passed. The calculator gave the intended numbers on the real rows: Beximco 25 Lac 15,000 and 1.5 Crore 40,000, Everest 25 Lac 6,250, DBL Raw 10 Lac 4,000 and Diagnostics fixed 5,000, SMC 10 Lac raised to the minimum 2,500, Radiant 40 Lac assessable 10,000, Reckitt 10 Lac 3,500, and the charges of a case (DBL LCL Labour 500, Radiant "Machine, FCL, 6 and above" Customs handling 20,000 and Empty container 200). Headless Chrome on the real customer page in the real modal with real rows (31 checks, 1400px and 500px, no sideways scroll): edit BAT, copy from Beximco into a new customer, add below, replace all, an empty source, the offer list, `collect()` posts new rows only.
- Not changed: the first time the customer modal opens the old branch code calls `select2('destroy')` on a select that is not a Select2 yet and logs an error (it is in git HEAD too).

## 8. Tests and checks

PHPUnit, then `vendor/bin/pint --dirty --format agent`.

- `tests/Feature/Chevron/CustomerBillingRulesCalculatorTest.php`: every row of the worked examples in 4.2. The edges: value exactly at a tier limit, one unit above it, value of 0 or empty (needs a value), value beyond a limited last tier (no tier), minimum, maximum, minimum and maximum both, slice with 4 tiers (40,000 for 1.5 Crore on the Beximco rule), case rule beats the General rule, a case without a rule falls back to General, no rules gives none, other customers' rules never used, a head with a case amount beats the General amount, no amount falls back to nothing.
- `tests/Feature/Chevron/CustomerCommissionRulesTest.php`: create, update, reorder, remove with nested tiers; an unchanged rule keeps `updated_by`; another customer's id is treated as new; every validation in 4.3; rollback with the customer when the save fails; `show` returns rules in order; deleting the customer deletes the rules; the activity log records the change; copy from.
- `tests/Feature/Chevron/CustomerHeadAmountsTest.php`: same pattern, duplicate head and case, inactive or non-bill head rejected.
- `tests/Feature/Chevron/BillBillingSuggestionTest.php`: the endpoint for a job with rules, without a customer, without rules, another customer's rules; the same permission as `customer-rules`.
- `BillEntryFormTest`: the page has the case field, the rule line and the "Add customer charges" button. A bill saved with a typed commission keeps it (the rule never overrides on save), `billing_case` is saved and shown on edit, `FIXED` and `SLAB` keep their typed amount, an unknown `commission_on` is rejected.
- Existing tests must still pass: `BillControllerTest`, `BillEntryFormTest`, `BillAdvanceTest`, `BillVoucherTest`, `JobBillReportTest`, `CustomerBillRulesTest`, `BillCustomerRulesTest`.
- Headless Chrome check on the real page scripts, as plans 023 and 024. Customer form: pills and counts, commission card (add and remove a tier, "Reads as" line, Rate and Fixed exclusive, slice offered only with two rate tiers), fixed charge row, Enter does not submit, errors switch pill, save and reopen shows the same, a new customer opens empty, Lac and Crore helper, copy from. Bill page: every rule line state, auto fill on a new bill, no overwrite of a typed value, "Apply rule" on the edit page, case change refills only default amounts, "Add customer charges" skips a head already in the bill, job expense rows keep their amounts, a late answer for an old job is ignored, keyboard, 500px width.
- Money check on one real customer from section 2.2 after the rules are entered: the bill form total equals the Excel total for the same value.

## 9. Risks

- A wrong rule gives a wrong bill. The user can change every number, the page names the rule it used, and the "Reads as" line lets the accountant check a rule before saving. The activity log keeps who changed a rule.
- Choosing the wrong case. The case shows next to the commission, and a changed case refills only default values.
- Slices or whole value for Everest and others: a wrong choice changes the amount (section 11).
- Rates with more than 2 decimals cannot be stored on the bill. The rule form refuses them.
- Bills already saved keep their numbers. A rule change never changes an old bill.

## 10. Decisions, with the default used

1. Rules fill in the bill but never force it. The user can change every number and the save takes what is on the form. This changes decision 8 of plan 024, which left calculation out.
2. A rule belongs to a case. The case is a label typed in the rule. One case is picked on the bill. Case rule, else General rule.
3. Commission tiers apply to the whole value by default. A rule can switch to slices. Beximco and Nuvista use slices (checked in the Beximco workbook).
4. Amounts are plain numbers. The form shows a Lac and Crore hint beside big numbers.
5. New `commission_on` values: `FIXED` and `SLAB`. `MINIMUM` and `MAXIMUM` keep their meaning and are used when a rule's minimum or maximum applies. The print uses its existing default label, for example "FIXED Commission". No print file changes.
6. Rates have at most 2 decimals, the limit of the bill column.
7. `chevron_bills.billing_case` is added so the edit page restores the case.
8. A head's amount: customer and case, else customer General, else the head's own default.
9. A fixed charge fills only an empty or default row. Rows from job expenses are never changed. "Add customer charges" skips heads already in the bill.
10. Per container and per unit charges are not calculated. The user types the amount, and the charge note says "per container". A later plan can use the unused `rate` and `qty` columns of `chevron_bill_items`.
11. Notes stay as they are. The case only marks the matching notes.
12. The unused Commission (%) and Discount (%) inputs on the customer form are left alone and reported (section 6).
13. No new permission.
14. The notes plan 024 loaded are turned into rules only with a clear yes. The user gave it on 2026-12-06 and asked for every note to go where it belongs: commission, fixed charge (expense head wise) or note only. Done with a database-only script outside the application, with a backup and a list of changed rows, safe to run again (section 7, phase 4). The 28 commission notes became commission rows.

## 11. To confirm with the accountant

1. Everest: are its four tiers slices like Beximco and Nuvista, or does the tier that holds the value give one rate for all of it?
2. Nuvista: the Excel comment gives four tiers, the cell formula three (also open in plan 024 section 2.3). Which is current?
3. DBL and Healthcare: does the Raw 0.40% and the Machine 0.25% carry the 3,000 minimum, or only the General 0.25%?
4. Are there customers whose rules depend on two things at once (for example Machine and LCL)? With one case label per bill, those need a label such as "Machine LCL".

## 12. Progress checklist

Phase 1, data and calculator

- [x] Migrations and models (local database migrated)
- [x] `ChevronBill`: `FIXED` and `SLAB`, typed-amount list in one place, `billing_case`, `commission_on` validation
- [x] `CustomerBillingRules` calculator and its tests (18 calculator tests, 8 sync tests, 3 added to `BillEntryFormTest`)
- [x] Activity log cases

Phase 2, customer form

- [x] Request validation and sync methods, store, update, show
- [x] Commission pill: card editor, "Reads as" line, Lac and Crore hint
- [x] Fixed charges pill
- [x] Reset, fill, errors, counts
- [x] Feature tests (`CustomerBillingRulesFormTest`, and the three new tables added to the schema of `CustomerBillRulesTest`)
- [x] The two partials checked in headless Chrome on their own (74 checks: add, remove and move cards and tiers, "Reads as", Lac and Crore hints, rate or fixed, slice choice, `collect`, `fill`, errors, counts, layout at 1400px and 500px). The whole customer page in the real modal is checked in phase 4.

Phase 3, bill page

- [x] `billing-suggestion` route and `customer-rules` additions, with tests (`BillBillingSuggestionTest` 14, `BillCustomerRulesTest`)
- [x] Billing case field, rule line and its seven states
- [x] Fixed charges added by a click only (decision of the user): "Add customer charges (n)" and a "+" on each charge in the rules card; no fill when a head is chosen
- [x] Rules card with the three kinds and the case mark
- [x] Feature tests (`BillEntryFormTest`: case field, rule line, charges button, no auto fill outside the commission, `billing_case` save, update and clear, length)
- [x] Headless Chrome check of the real create and edit pages with a fake server (58 checks on create and 12 on edit, all passed, no console errors, no sideways scroll at 1400px and 500px)

Phase 4, finish

- [x] Copy from customer for all three kinds
- [x] Customer list count
- [x] Headless browser check, 1400px and 500px (31 checks on the real customer page in the real modal)
- [x] Pint, existing tests listed in section 8 (the Chevron, Accounting, Audit and ActivityLog folders: 1079 passed, 13 failed, the same 13 that failed before: 10 `DhkJobExpenseImportTest`, 1 `MoneyReceiptTest`, 1 `SettingsRolePermissionTest`, 1 `ActivityLogRouteCoverageTest`)
- [x] Plan README row and the link from plan 024
- [x] Clear yes of the user (2026-12-06): the notes turned into commission rows, fixed charges and notes (decision 14); 28 commission rows, 84 fixed charges, 16 bill heads, 26 notes stay
