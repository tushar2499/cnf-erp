# 026 Customer commission as one simple table

Status: Built and verified on 2026-12-06 (phases A, B and C). This plan replaces the commission part of plan 025 (the commission rule card in section 4.5, the tier table in section 4.3 and the Phase 2 commission pane). The fixed charges pane, the notes pane, the billing case and the bill page of plan 025 stay as they are.
Date: 2026-12-06
Module: Chevron (Customers)
Related: 025-chevron-customer-billing-rules-commission-and-charges.md (the plan this one reshapes), 024-chevron-customer-bill-rules.md

## 1. Problem

Phase 2 of plan 025 built the Commission pane as one card per rule, with tiers inside the card, a "Reads as" line, Lac and Crore hints, a slice choice, a minimum and a maximum. The user looked at it and said it is too complicated.

What the user wants: the commission section is a list of rows. Each row says what it is based on (a condition), up to which value, and then the rate or the fixed amount. There can be many rows. The section needs no other information.

## 2. Review of what Phase 2 built (caveman-review)

- `_billing-rules.blade.php:L196-269`: 🔴 one card per rule: title, Case, Based on, a radio, a tier table, Minimum, Maximum, a "Reads as" box and an error box. That is 15 controls for one rule with one tier. One table row should hold one line of the rule.
- `_billing-rules.blade.php:L272-291`: 🔴 a second table (tiers) inside every card. The rows of the main table replace it.
- `_billing-rules.blade.php:L220-231`: 🟡 the "Tiers apply to" radio is asked for every rule, also for a rule with one row where the answer changes nothing. Show it only when it matters (section 4.1).
- `_billing-rules.blade.php:L139-155`: 🔵 an intro paragraph and an empty-state example repeat what the column headers say. Remove.
- `_billing-rules-script.blade.php:L148-227`: 🔵 `describe`, `updateReads` and `updateHints` build the "Reads as" line and the Lac and Crore hints. The user did not ask for them. Remove from this pane.
- `_billing-rules-script.blade.php:L552-566`: 🔵 move up and move down for cards. Rows are read by their Up to value, so their order does not matter. Remove.
- `_billing-rules-script.blade.php:L1-753`: 🟡 753 lines for two panes. The target for both panes together is under 400.
- `ChevronCustomerCommissionRule::max_amount`: ❓ no commission note in the database uses a maximum (0 of 28). Remove it from the form and the table.

## 3. What the real data needs

Read from the local database on 2026-12-06: the 28 commission notes of 13 customers that plan 024 loaded. The new rule tables hold 0 rows, so reshaping them loses nothing.

Every one of the 28 notes fits the table below. Condition blank means "all bills". "Each band" is the slice checkbox of section 4.1.

| Customers | Condition | Based on | Up to | Rate % | Fixed | Minimum | Each band |
|---|---|---|---|---|---|---|---|
| 7 Beximco, 358 Nuvista (4 rows each) | blank | Invoice value | 1,000,000 / 3,000,000 / 10,000,000 / no limit | 0.75 / 0.50 / 0.25 / 0.10 | | | on |
| 21 Everest (4 rows) | blank | Invoice value | 2,000,000 / 4,000,000 / 10,000,000 / no limit | 0.30 / 0.25 / 0.20 / 0.10 | | | open, section 10 |
| 12 DBL, 63 Healthcare (4 rows each) | Raw | Invoice value | no limit | 0.40 | | | |
| | Machine | Invoice value | no limit | 0.25 | | | |
| | Diagnostics | Invoice value | no limit | | 5,000 | | |
| | blank | Invoice value | no limit | 0.25 | | 3,000 | |
| 154, 264, 339, 354 (1 row each) | blank | Invoice value | no limit | 0.18 / 0.40 / 0.35 / 0.25 | | 2,500 / 2,500 / 1,000 / 3,000 | |
| 301, 323, 349 (1 row each) | blank | Assessable value | no limit | 0.25 | | 5,000 | |
| 14 BAT (1 row) | LCL | Invoice value | no limit | | 10,000 | | |

Two facts in this table go beyond the four columns the user named. Both come from real rules, so the plan keeps them and shows them as small as possible:

- Minimum is used by 9 of the 28 notes. Without a Minimum column the user must work out a crossover value by hand (0.18% with minimum 2,500 changes at 1,388,888.89), and that is harder than the column.
- Slices. The Beximco workbook (plan 025 section 2.2, sheet Bill, cells J11 to J14) adds up the slices: for 25 Lac it is 10 Lac at 0.75% plus 15 Lac at 0.50%, which is 15,000. Read as one rate on the whole value it would be 12,500. Beximco and Nuvista are 8 of the 28 notes, so the table needs one switch.

## 4. Design

### 4.1 The Commission pane

```
 [ Commission (4) ] [ Fixed charges (3) ] [ Notes (12) ]

 | Condition  | Based on         | Up to      | Commission      | Minimum amount |
 | All bills  | Invoice value  v | 1000000    | [Rate %  v] 0.75 |  (off)         |
 | All bills  | Invoice value  v | 3000000    | [Rate %  v] 0.50 |  (off)         |
 | All bills  | Invoice value  v | 10000000   | [Rate %  v] 0.25 |  (off)         |
 | Raw        | Invoice value  v | No limit   | [Rate %  v] 0.25 |  3000          |
 | Diagnostics| Invoice value  v | No limit   | [Fixed   v] 5000 |  (off)         |
 [ + Add row ]
 [x] Each band has its own rate. Shown only when two or more rows share a condition.
```

- One table. One row is one line of the rule. No cards, no titles, no tiers, no "Reads as" line, no Lac hints, no move buttons, no Maximum, no intro text, no example text.
- Columns: Condition (text with a list of the conditions already used, placeholder "All bills"), Based on (Invoice value or Assessable value), Up to (placeholder "No limit"), Commission (a dropdown, Rate % or Fixed, and one number box next to it), Minimum amount. Every column has a visible header. The placeholders are hints only.
- Add row copies Condition and Based on from the row above and puts the cursor in Up to. A band list such as Beximco needs only Up to and Rate to be typed for each new row.
- Rate and Fixed are two ways to say one thing, so a row picks one in the Commission dropdown and has one number box. Rate % gives the rate and allows a Minimum amount. Fixed gives only the fixed amount, and the Minimum box is empty and disabled. Changing the dropdown empties the number box, so a rate is never read as an amount. A saved row opens with the dropdown on what it holds.
- Minimum amount is the lowest commission the row may give (0.25% of the value, but at least 3,000). It is not a cap. It works only with a rate.
- The checkbox "Each band has its own rate" appears only when two or more rows share a condition and all of them have a rate. It is off by default. Off: the row that holds the value gives its rate for the whole value, or its fixed amount. On: the rate of each row applies only to the part of the value inside its band, and the parts are added. When on, Minimum is not available. The wording is one line and says what it does.
- The pill shows the number of rows.
- On a narrow screen the table scrolls inside its own box. The page does not scroll sideways.
- Errors show under the row, in text with a red border, and the pane opens by itself. Colour is never the only sign.
- The Fixed charges pane and the Notes pane follow the same rules as the Commission pane (section 4.1a).

### 4.1a The Fixed charges pane and the Notes pane

The user saw the Fixed charges pane, then the Notes pane, each with an intro paragraph and an empty-state box, and asked for the unnecessary information to go. Both panes are now one table like Commission.

Fixed charges:

- Columns: Expense head, Case, Amount, Note, and the move and remove buttons. The header always shows, also with no rows, and the pane has no intro paragraph and no empty-state text.
- The Case column has no "(blank = always)" hint. The Case box shows the placeholder "All bills", the same as Condition in the Commission table.
- The "= 5 Lac" line under the amount and the "For example: per container" placeholder in Note are removed.
- The move up, move down and remove buttons stay. Only text that explained or showed an example was removed.

Notes (the table of plan 024: Charge, When, Then):

- No intro paragraph ("Notes for the person who bills this customer...") and no empty-state box ("No rules yet. Add one, for example..."). The header always shows.
- The When box shows the placeholder "All bills" instead of "Blank means always".
- "Copy rules from another customer" stays: it is a control, not explanation.

### 4.2 How the rows are read

- Rows are grouped by Condition (spaces at the ends and capital letters ignored). A bill with a case uses the rows of that case, else the rows with a blank Condition, else nothing. This is the lookup of plan 025.
- In a group the rows are ordered by Up to, a blank Up to last. A row covers the values above the Up to of the row before it, up to and including its own Up to. The From value is never typed, so a gap or an overlap cannot happen.
- A value that no row covers (the last row has a limit and the value is above it) gives "no band", the page says so and the user sets the commission by hand, as in plan 025.
- A rate result is the rate times the Based on value, raised to the row's Minimum. A fixed row gives its amount.

Worked examples (they become tests):

| Rows | Value | Result | Bill form gets |
|---|---|---|---|
| Beximco, Each band on | 2,500,000 | 7,500 + 7,500 = 15,000 | SLAB, 15,000 |
| Same rows, Each band off | 2,500,000 | 0.50% of the whole value = 12,500 | INVOICE VALUE, rate 0.50 |
| DBL General 0.25%, minimum 3,000 | 800,000 | 2,000 raised to 3,000 | MINIMUM, 3,000 |
| DBL Diagnostics fixed 5,000 | any | 5,000 | FIXED, 5,000 |
| Up to 1,000,000 fixed 3,000, then 0.30% (the shape in the user's first message) | 800,000 | 3,000 | FIXED, 3,000 |
| Same rows | 2,000,000 | 6,000 | INVOICE VALUE, rate 0.30 |
| Radiant 0.25% assessable, minimum 5,000 | 4,000,000 | 10,000 | ASSESSABLE, rate 0.25 |

### 4.3 Data

One table, one row per line. `chevron_customer_commission_tiers` goes away.

`chevron_customer_commission_rules`: `customer_id`, `sort_order`, `case_label` (the Condition), `base`, `up_to` decimal(15,2) null, `rate` decimal(8,2) null, `fixed_amount` decimal(15,2) null, `min_amount` decimal(15,2) null, `is_sliced` boolean (the same value on every row of a group), the audit columns and timestamps. `max_amount` goes away.

The four migrations of plan 025 phase 1 already ran on the local database, so they are not edited. One new migration reshapes the tables: it adds `up_to`, `rate` and `fixed_amount`, drops `max_amount`, and drops the tiers table. It stops with a clear message if the rules table already holds rows, so it can never drop data without being seen. Its `down()` puts the old shape back. Nothing else in plan 025's data changes (`chevron_customer_head_amounts` and `chevron_bills.billing_case` stay).

### 4.4 Checks on save

In the shared request trait `ValidatesBillingRules`. The rules for fixed charges do not change.

- A row needs a rate or a fixed amount, not both. Rate from 0 to 100 with at most 2 decimals. Amounts are not negative and have at most 2 decimals.
- Minimum only on a row with a rate, and not when the group uses Each band.
- In one group (same Condition): the same Based on, the same Each band value, no two rows with the same Up to, and at most one row with a blank Up to.
- Each band needs two or more rows in the group, all with a rate.
- At most 50 rows.

### 4.5 Code that changes

- New migration (made with `php artisan make:migration`). Delete `ChevronCustomerCommissionTier`.
- `ChevronCustomerCommissionRule`: new columns, no `tiers()` relation.
- `ChevronCustomer::syncCommissionRules()`: a flat sync with the existing `syncRowsById`. The nested tier closure goes.
- `ValidatesBillingRules`: the commission checks of 4.4 replace the card and tier checks.
- `CustomerController`: `show()` loads `commissionRules` without tiers. `commissionRuleLines()` writes one text line per row for the activity log.
- `CustomerBillingRules` (the calculator): it reads the flat rows, groups them and makes the bands in memory (From is the Up to of the row before). The band, slice and minimum maths stays, the maximum goes. `describe()` writes the rule line of the bill page from the rows. `SLAB`, `FIXED` and `MINIMUM` keep their meaning on the bill form, so `ChevronBill`, `BillController` and the bill views do not change.
- `_billing-rules.blade.php` and `_billing-rules-script.blade.php`: the Commission pane becomes the table, with one row template. The script keeps the same object `window.billingRulesForm` and the same methods (`reset`, `fill`, `collect`, `clearErrors`, `showErrors`, `showPane`, `setNotesCount`), so `index.blade.php` does not change. The fixed charges code stays.

## 5. UX rules applied (ui-ux-pro-max)

Searches run on the skill database: "inline editable table add row repeat values" and "placeholder is not a label helper text form". They matched the table overflow rule, the form label rule and the validation rule. They gave nothing on copying values into a new row, so "Add row copies the row above" is this plan's own decision, made to save typing on a band list.

- Tables: the table scrolls inside its own box on a narrow screen. No page-level sideways scroll.
- Labels: a visible header for every column and an `aria-label` that names the row ("Rate, commission row 2"). A placeholder is only a hint.
- Errors: next to the row, with text. The pane opens on the first error.
- Progressive disclosure: the slice checkbox exists only when it can change a result.
- Keyboard: Enter moves to the next cell and never saves the whole customer. Add row puts the cursor in Up to.
- One question per field: Condition and Based on are two plain columns, not one field with two meanings.

## 6. Implementation

Phase A, data and logic. The migration, the models, the sync, the request checks, the controller and the calculator with their tests. The pane still shows the old cards until Phase B, so run Phase A and Phase B together before the page is used.

Phase B, the pane. The table, its script, the error mapping and the pill count.

Phase C, check. Pint, the tests in section 7, and the headless Chrome check on the real partials at 1400px and 500px.

After this plan, plan 025 continues with Phase 3 (bill page) and Phase 4 (finish). Their text about "tiers" and "Reads as" should be read as "rows" and the rule line of section 4.2.

## 6a. How it was built, and where it differs from the plan

- The reshape migration is `2026_12_06_013634_reshape_chevron_customer_commission_rules_into_rows.php`. It ran on the local database, rolled back and ran again, and stopped with its message while a probe row existed.
- The calculator reads rows with `groups()` (rows of one condition, sorted by Up to) and a private `bands()`. `describe()` now takes the rows of one condition. The status `no_tier` is renamed `no_band` (`CustomerBillingRules::STATUS_NO_BAND`); plan 025 phase 3 text that says "no tier" means this status. The answer's `rule_id` is the id of the row that gave the amount, or of the first row of the condition when no row did.
- The table header always shows, also with no rows, so the columns explain themselves. There is no empty-state text.
- Add row puts the cursor in Up to, and in Condition for the very first row.
- The "Each band" checkbox is one box for the customer. When it is on it applies to every condition that has two or more rows that all have a rate. A customer cannot have one condition added up and another condition read as a whole in the same save; the data of this customer list has none.
- Rows copied by Add row count as empty until the user types in them, so an untouched copy is never sent.
- The commission request checks (4.4) are in `ValidatesBillingRules`. The error keys are `commission_rules.N.case_label`, `base`, `up_to`, `rate`, `fixed_amount`, `min_amount` and `is_sliced`. The errors show in a line under their row.
- `window.billingRulesForm` keeps its methods, so `index.blade.php` did not change.
- Revision (the user asked why there is a maximum, and for a Rate/Fixed dropdown): the extra amount column is the Minimum, not a maximum. It is now only for Rate rows, and the two number columns Rate % and Fixed amount became one Commission column with a Rate % / Fixed dropdown and one number box. The data model did not change: a row still has `rate` or `fixed_amount`, and `min_amount` only with a rate. The page sends `rate` or `fixed_amount` from the dropdown. The dropdown labels are "Rate %" and "Fixed"; the number box keeps the longer name "Fixed amount" for screen readers. No Maximum column was added (section 9, decision 9).

## 7. Tests and checks

PHPUnit, then `vendor/bin/pint --dirty --format agent`.

- `CustomerBillingRulesCalculatorTest`: rewritten for rows. Every example in 4.2. The edges: a value exactly at an Up to, one unit above it, a value above the last limit (no band), no value yet, minimum, a case row beats the General row, a case with no row falls back to General, rows of another customer are never used. The maximum tests go.
- `CustomerBillingRulesSyncTest`: the commission part for flat rows: create, update, reorder, remove, an unchanged row keeps `updated_by`, another customer's id is treated as new, removing every row clears the rules.
- `CustomerBillingRulesFormTest`: store, update, clear flags, trim, activity log, rollback, `show`, and a data provider for each check in 4.4.
- `CustomerBillRulesTest`: the tiers table leaves its schema.
- A migration test or a manual run: the reshape migration runs on the local database, and refuses when a row exists.
- `BillEntryFormTest` and the other suites that passed after plan 025 phase 1 still pass.
- Headless Chrome on the real partials: add a row, Add row copies Condition and Based on, Rate and Fixed exclusive, Minimum only with a rate, the slice checkbox appears only when it can matter, Enter does not submit, `collect` and `fill` round trip, errors reach the right row and open the pane, no sideways page scroll at 500px.

## 8. Risks

- The slice checkbox and the Minimum column are more than the four columns the user named. They are kept because real rules need them (section 3). If a wrong reading is used for Beximco, a 25 Lac bill is 12,500 instead of 15,000. The bill page still names the rule it used and the user can change the number.
- A group with different Based on values would make the bands meaningless, so the request refuses it.
- Rows saved by the Phase 2 form are not kept. None exist today.
- Nothing about a saved bill changes. A rule change never touches an old bill.

## 9. Decisions, with the default used

1. The Commission pane is one flat table. Cards, tiers, "Reads as", Lac and Crore hints, move buttons, Maximum, intro text and example text are removed.
2. Condition and Based on are two columns. Add row copies both from the row above.
3. The Minimum column stays (9 of 28 notes).
4. The "Each band" checkbox stays, off by default, shown only when it can matter (Beximco and Nuvista need it).
5. The tables are reshaped by a new migration. The earlier migrations are not edited.
6. Rows are read by their Up to value, not by their order.
7. The Fixed charges pane loses its intro, empty-state text, header hint, Lac/Crore amount hint and example placeholder. The Notes pane loses its intro and empty-state text and its "Blank means always" placeholder (section 4.1a).
8. Turning the 28 notes into rows still needs a clear yes (plan 025 decision 14). The table in section 3 is the mapping for it.
9. A row picks Rate % or Fixed in a dropdown with one number box. Minimum amount works only with Rate % and is disabled for Fixed. There is no Maximum: none of the 28 notes has one, and the earlier `max_amount` column was dropped for that reason.

## 10. To confirm

1. Keep the Minimum column and the "Each band" checkbox, or drop them? Dropping them is cheap, but Beximco and Nuvista would then be wrong and 9 minimums would need a hand-worked crossover value.
2. Everest (customer 21): are its four bands added up like Beximco, or does the band that holds the value give one rate for all of it? (open since plan 025 section 11)
3. Nuvista: the Excel comment gives four bands, the cell formula three. Which is current? (plan 024 section 2.3)
4. DBL and Healthcare: does the 3,000 minimum apply to Raw and Machine, or only to the General row? With the table the user can simply type the minimum on the rows that have it.
5. Is a Maximum amount (the most a rate may give) wanted next to Minimum? No note needs it today. Adding it is one new column and one more check in the request and the calculator.

## 11. Progress checklist

Phase A, data and logic

- [x] Reshape migration (adds `up_to`, `rate`, `fixed_amount`; drops `max_amount` and the tiers table; refuses when rows exist), local database migrated
- [x] Models and flat `syncCommissionRules()`
- [x] Request checks (4.4)
- [x] `CustomerController` show and activity log lines
- [x] Calculator reads rows, maximum removed
- [x] Tests rewritten (calculator 21, sync 8, form, `CustomerBillRulesTest` schema)

Phase B, the pane

- [x] Commission table, row template and script (same `window.billingRulesForm` methods)
- [x] Add row copies Condition and Based on
- [x] Slice checkbox shown only when it can matter
- [x] Errors under the row, pane opens, pill count

Phase C, check

- [x] Pint and the tests of section 7 (94 pass in the four rule test files; `tests/Feature/Chevron` has 423 passed and the same 12 failures as before: 10 `DhkJobExpenseImportTest`, 1 `SettingsRolePermissionTest` data set, 1 `MoneyReceiptTest` customer list test that comes from plan 024's `withCount('billRules')`)
- [x] Headless Chrome check at 1400px and 500px on the real partials (48 checks, all passed; the table scrolls inside its own box at 500px and the page does not scroll sideways). The whole customer page in the real modal is checked in plan 025 phase 4
- [x] Plan 025 text and README row read against this plan

Phase D, revision: Rate/Fixed dropdown

- [x] Commission column is a Rate % / Fixed dropdown with one number box; the number empties when the dropdown changes
- [x] Minimum amount is enabled only for Rate % and emptied when the row becomes Fixed
- [x] `collect` sends `rate` or `fixed_amount` by the dropdown, `fill` sets the dropdown from the saved row
- [x] Render test of the row template (dropdown options, one number box, "Minimum amount" header); pint and `CustomerBillingRulesFormTest` pass; the four rule test files pass (94) and `tests/Feature/Chevron` has the same 12 failures as before
- [x] Headless Chrome check of the new row at 1400px and 500px (41 checks, all passed, no console errors)
- [x] Fixed charges pane: intro, empty-state box, header hint, Lac/Crore amount hint and example placeholder removed; header always shown; render test and a headless Chrome check (16 checks: add, collect, fill, move, remove, reset, no sideways scroll at 500px) pass
- [x] Notes pane: intro, empty-state box and "Blank means always" placeholder removed; header always shown; render test passes and the inline script of the customer page passes `node --check`
