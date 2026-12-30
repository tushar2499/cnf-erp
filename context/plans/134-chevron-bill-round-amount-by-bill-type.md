# 134 — Chevron: round the bill amount by bill type

**Status:** built 2026-12-30 (approved by the user, D1 and D2 as written). Local migration and browser check open. Extends [125](125-chevron-bill-round-off.md).

## Goal

The customer setting says which bill types are rounded. Example: Renata's Transport bills are rounded, its C&F bills keep paisa.

Today the setting is one yes/no per customer, so it rounds every bill type.

## Configuration

Customer popup, Bill Rules tab. The **Bill amount** dropdown is replaced by checkboxes under the label **Round bill amount for**. The user ticks one type, two, three, or all:

`[ ] All` `[ ] C&F` `[x] Transport` `[ ] Advance` `[ ] Others`

| Ticked | Result |
|---|---|
| None (default) | Every bill keeps paisa |
| One, such as Transport | Only Transport bills are rounded |
| Two, such as C&F and Transport | Both are rounded, the others keep paisa |
| All | Every bill type is rounded |

**All** ticks or clears the four types. It turns on by itself when all four are ticked, and off when one is cleared. It is only a shortcut on the screen: the four types are what is saved.

## Rules

| Case | Result |
|---|---|
| New bill | Rounded when its bill type is ticked for the customer |
| Bill type changed on the form | Round off row and net payable follow at once |
| Edit of an unposted bill without money receipts | Follows the current setting and the bill type being saved |
| Edit of a bill with money receipts | Keeps the rounding it was saved with, also when its type changes |
| Posted bill | Locked, no change |
| No bill type, or no customer | Not rounded |
| Setting changed later | Saved bills do not change by themselves |

The rounding, `chevron_bills.round_off`, totals, vouchers, bill list and prints stay as plan 125 left them.

## Data

`chevron_customers.round_bill_types`, JSON, nullable: the ticked types, such as `["Transport"]`. NULL means none. It replaces `round_bill_amount`, so there are not two settings that can disagree. The values are those of `ChevronBill::billTypes()`.

Local data on 2026-12-30: one customer has the setting on (Renata), and one bill is rounded, a Transport bill. No C&F bill is rounded.

## Decisions to confirm

| # | Question | Default |
|---|---|---|
| D1 | What do customers with the setting already on become? | **Transport only**, as the request says. The migration cannot know more, so any other customer with it on also becomes Transport only and must be ticked again for more types. |
| D2 | Which types can be ticked? | **All four bill types.** |

## Review of the code this touches

- `app/Http/Controllers/Chevron/BillController.php:L1082`: 🔴 bug: `roundsBillAmount()` never sees the bill type. Pass the type being saved, not the saved one.
- `app/Http/Controllers/Chevron/BillController.php:L462`: 🔴 bug: `advanceInfo()` returns one yes/no, but the user can change the type after it loads. Return the ticked types, and the fixed answer for a bill with money receipts.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L1973`: 🔴 bug: one `roundsBillAmount` flag for the whole form. Work it out from `#billType` inside `recalcAll()`.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L1419`: 🟡 risk: the type change must end in `recalcAll()`, or the screen shows the old net payable until another field changes.
- `resources/views/chevron/cnf/bills/_summary.blade.php:L106`: 🟡 risk: the first paint decides the row before the script runs. Use the same type, also after a failed save (`old('bill_type')`).
- `app/Http/Controllers/Chevron/CustomerController.php:L271`: 🟡 risk: unticked checkboxes send nothing, so the last tick could never be removed. Always send the field, empty when none is ticked.

## UI

- `fieldset` with a visible `legend`, one real `label` per checkbox, **All** included, so the whole text is clickable and a screen reader names the group.
- Same column and small size as the dropdown it replaces. The checkboxes wrap on a narrow screen. The popup is not widened.
- **All** shows the half-ticked state when only some types are ticked.
- The inputs are written out plainly, not built by a loop. No hint text.

## Tasks

### Phase 1 — Data

- [x] Migration: add `round_bill_types`, turn `round_bill_amount = 1` into `["Transport"]` (D1), drop `round_bill_amount`; `down()` restores the yes/no column
- [x] `ChevronCustomer`: fillable, `array` cast

### Phase 2 — Customer setting

- [x] Store and update requests: list of distinct values from `ChevronBill::billTypes()`; an empty list is allowed
- [x] `CustomerController`: save the list, NULL when empty; leave it alone when the field is not sent
- [x] Bill Rules tab: the **All** checkbox and the four types; reset, fill on edit, send the types only
- [x] Test: save one type, two types, all four, none; a wrong type is refused; a request without the field keeps the setting

### Phase 3 — Bill create and edit

- [x] `roundedBillTypes()` replaces `roundsBillAmount()` and gives the list of types; `store`, `update`, `create`, `edit` and `advanceInfo` use it
- [x] `_scripts.blade.php` and `_summary.blade.php`: the row and net payable follow the selected type
- [x] Test: same customer, Transport 321.67 saves 322.00 and C&F 321.67 stays 321.67
- [x] Test: edit that changes the type rounds or stops rounding; a bill with money receipts keeps its rounding
- [x] Test: update the plan 125 tests that use `round_bill_amount`

### Phase 4 — Verify

- [x] Run `BillAdvanceTest`, `CustomerBillFormatTest`, `BillControllerTest`, `BillEntryFormTest`, `BillVoucherTest`, `BillFormatGuideTest`; Pint
- [ ] Run the migration on the local database (ask first)
- [ ] Browser check: tick one type, two types and All for a customer, switch the bill type on the bill form, save both types
