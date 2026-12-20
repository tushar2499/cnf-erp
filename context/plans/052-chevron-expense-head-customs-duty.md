# Expense heads: Customs Duty and Less E-Payment, and the Beximco bill rule

Status: In progress. Code and tests done. Open: run the Less E-Payment local migration (5.2), browser check
Date: 2026-12-20
Module: chevron

## Goal

Some bills have a condition that depends on Customs Duty, so the system must know which expense head is Customs Duty. Only one head can be marked.

## How it works

- The expense head form gets one checkbox: **Customs Duty**.
- While no head is marked, the checkbox shows on every add and edit.
- After one head is marked, the checkbox shows only when editing that head.
- Unticking it, or deleting that head, shows the checkbox on every head again.
- The server rejects a second marked head with "Another head is already marked as customs duty."
- The expense head list shows a small **Customs Duty** badge beside the marked head. This is added so the marked head can be found again.
- Code that needs the head calls `ChevronExpenseHead::customsDutyId()`.

## Less E-Payment and the Beximco rule (added 2026-12-20)

A second mark, **Less E-Payment**, works like Customs Duty. One head holds it, and a head cannot hold both marks.

The rule applies when all of these are true:

- the customer's bill format is Beximco;
- Less Duty & Tax is above 0;
- the bill has a Customs Duty row;
- the Less E-Payment head is marked.

A Customs Duty row is a row of the marked head, or of any head whose name starts with "CUSTOMS DUTY" or "CUSTOM DUTY". So the biller needs no particular duty head, and the imported Beximco bills (head `CUSTOMS DUTY`) open and save unchanged.

The bill then gets a Less E-Payment row under the Customs Duty row, of -(Customs Duty + Less Duty & Tax). It is a real bill row, as on the imported Beximco bills. The amount is taken off the bill once: `less_customs_duty_tax` is saved as 0 and the row carries it. The edit form turns the row back into the Less Duty & Tax figure.

Example (3102/BPL/CTG/2026): Customs Duty 5,913,692.79, Less Duty & Tax 5,250.66, other charges 405,836.01. Less E-Payment is -5,918,943.45 and the grand total is 400,585.35.

On the Beximco print, "Customs Duty BDT." in the header shows the bill's Customs Duty rows. Without one it shows the job's duty, as before.

The Less E-Payment head is offered in the bill row's head list. A row of it may be typed by hand with a minus amount; no other head may have a minus amount. While the rule applies, the worked-out row replaces a typed one and the head cannot be picked.

The head list marks the Customs Duty and Less E-Payment heads. A bill with a Less E-Payment row can be posted to accounts.

## Not in this plan

- Merging or renaming other duty heads.
- Heads created by Excel import are never marked.
- Other bill formats.

## Before marking a head

Duty is currently spread over several heads. In the local database:

| Head | Bill lines |
|---|---|
| CUSTOMS DUTY & TAX (category CUSTOMS) | 1058 |
| CUSTOMS DUTY | 241 |
| DUTY A C & CASH | 86 |
| TOTAL DUTY | 49 |

Only the marked head counts as Customs Duty. Bills that use one of the other heads will not meet the condition.

No head is marked by the migration. A head is marked from the form.

## Phase 1: Database and model

- [x] 1.1 Migration `add_is_customs_duty_to_chevron_expense_heads_table`: boolean `is_customs_duty`, default `false`, after `amount`
- [x] 1.2 Run the migration on the local database (ask first)
- [x] 1.3 `ChevronExpenseHead`: add the column to `$fillable` and `casts()`, and add `public static function customsDutyId(): ?int`

## Phase 2: Save and validate

- [x] 2.1 `StoreExpenseHeadRequest`: `is_customs_duty` is `sometimes|boolean`; when true, unique on `chevron_expense_heads.is_customs_duty`, with the message above
- [x] 2.2 `UpdateExpenseHeadRequest`: the same, ignoring `$this->route('expenseHead')`
- [x] 2.3 `ExpenseHeadController@store`: save `$request->boolean('is_customs_duty')`
- [x] 2.4 `ExpenseHeadController@update`: save `$request->boolean('is_customs_duty', $expenseHead->is_customs_duty)`, so a request without the field keeps the mark
- [x] 2.5 `ExpenseHeadController@index`: add `->with('customs_duty_head_id', ChevronExpenseHead::customsDutyId())`, show the badge in the name column, and add `data-is_customs_duty` to the edit button

## Phase 3: Form

File: `resources/views/chevron/settings/expense-heads/index.blade.php`

- [x] 3.1 Add the checkbox in the modal, above the Active switch, with no hint text
- [x] 3.2 Show it on add and edit only when `table.ajax.json().customs_duty_head_id` is empty or equals the head being edited
- [x] 3.3 Send `is_customs_duty` only when the checkbox is shown
- [x] 3.4 Show the `is_customs_duty` validation error under the checkbox

## Phase 4: Tests

- [x] 4.1 Add the column to the test table in `ExpenseHeadApplicabilityTest` and `ChevronMasterActivityLogTest`
- [x] 4.2 New `tests/Feature/Chevron/ExpenseHeadCustomsDutyTest.php`:
  - a head can be marked
  - a second mark is rejected on create and on edit
  - editing the marked head without the field keeps the mark
  - unticking or deleting the marked head frees the mark
  - the list response returns `customs_duty_head_id`
- [x] 4.3 Run the three test files and `vendor/bin/pint --dirty --format agent`

## Phase 5: Less E-Payment mark

- [x] 5.1 Migration `add_is_less_e_payment_to_chevron_expense_heads_table`: boolean, default `false`
- [ ] 5.2 Run the migration on the local database (ask first)
- [x] 5.3 Model, both requests (one head only, never both marks), controller, list badge and form checkbox

## Phase 6: Beximco rule

- [x] 6.1 `App\Services\Chevron\LessEPayment`: `fold` for the save, `unfold` for the edit form
- [x] 6.2 `BillController`: save and edit through the service; `bill_format` in the advance answer
- [x] 6.3 Bill form: show the worked-out row and totals
- [x] 6.4 `StoreBillRequest`: with rows, a sub total below zero is accepted
- [x] 6.5 Beximco print: header Customs Duty from the bill's rows

## Phase 7: Tests

- [x] 7.1 `tests/Feature/Chevron/LessEPaymentBillTest.php`
- [x] 7.2 Less E-Payment cases in `ExpenseHeadCustomsDutyTest`

## Phase 8: any customs duty head counts (2026-12-20)

- [x] 8.1 `ChevronExpenseHead::isCustomsDuty` used by the service, the bill form and the Beximco print
- [x] 8.2 Tests for unmarked duty heads and for editing a paper bill

## Phase 9: minus entry and marks in the head list (2026-12-20)

- [x] 9.1 `StoreBillRequest`: a minus amount only on a Less E-Payment row
- [x] 9.2 Bill form: head offered; marks in the head list
- [x] 9.3 `BillVoucherService`: a minus Less E-Payment row does not block posting
- [x] 9.4 Tests

## Progress checklist

The task boxes in phases 1 to 9 are the checklist.
