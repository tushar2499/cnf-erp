# Receiptable or Non-receiptable on each Chevron bill item

Status: Built and tested 2026-12-28; browser click-through open
Date: 2026-12-28
Module: Chevron
Related: `035` customer print formats (D16 decides the block by head), `079` bill VAT tick (same per-item pattern)

## 1. What changes

Every bill item on create and edit gets a dropdown, preselected: **Receiptable** or **Non-receiptable**. The four prints that have these two blocks follow the dropdown.

```
SL  x  Category     Head                 Amount   Receipt             VAT  Note
1   x  [CUSTOMS v]  [Customs Duty v]     50000    [Receiptable v]     [ ]  [....]
2   x  [C&F    v]   [Documentation v]     1500    [Non-receiptable v] [x]  [....]
```

## 2. Review of the current code

Paths are under `resources/views/chevron/cnf/bills/` unless they start with `app/`.

- `app/Models/Chevron/ChevronBillItem.php:L10`: 🔴 bug: no receiptable value on a bill item. Add a column.
- `formats/beximco.blade.php:L22`, `everest.blade.php:L21`, `nuvista.blade.php:L24`, `bat.blade.php:L29`: 🟡 risk: block chosen by hard-coded head names, the user cannot correct one line. Move the lists to one service, saved value wins.
- `_items.blade.php:L45`: 🔴 bug if missed: the Less E-Payment row needs an empty cell for the new column.
- `app/Http/Controllers/Chevron/BillController.php:L928`: 🟡 risk: the activity log row text would not show a dropdown-only change. Add it.
- `app/Http/Controllers/Chevron/BillController.php:L1101`: 🔴 bug if missed: `saveItems` lists its columns. Add `receiptable`.
- `_scripts.blade.php:L1503`: 🔴 bug if missed: `addRow` must set the value for saved, old-input, job expense and customer charge rows.

## 3. Decisions (defaults, change before the build if wrong)

| # | Decision | Default |
|---|---|---|
| D1 | Control | Native `<select>`, two options, always has a value. No bulk "set all" |
| D2 | Preselected value | Job expense add where the whole amount is receiptable: Receiptable. Else the customer format's rule (the same head lists the print uses now). Formats without the two blocks: Non-receiptable |
| D3 | Prints that follow the dropdown | Beximco, Everest, Nuvista, BAT (C & F layout). The other layouts do not change |
| D4 | Bill lines saved before this | Stay empty, no backfill. They print as today. The edit form preselects the rule, and saving stores it |
| D5 | Bill view, lists, reports, vouchers | Unchanged. The voucher cost split keeps reading job expense flags |
| D6 | Bill details Excel upload | Leaves the value empty, so the rule applies |

Job expense history is not used for D2: of 1,737 heads used on bills, 1,667 have none (local database, 2026-12-28).

Known limit of D4: after a General-format bill is saved, previewing it in a D3 format shows its stored values, not that format's rule.

## 4. Data and rules

- Migration: `chevron_bill_items.receiptable` `string(3)` nullable after `apply_vat`. Values `Yes`, `No`, as in `chevron_job_expense_items`.
- New `app/Services/Chevron/BillReceiptable.php`, the only copy of the head lists:

| Format | Default | Lines that get the other value |
|---|---|---|
| `beximco` | Yes | Head is `DOCUMENTATION CHARGE` or `AGENCY COMMISSION` |
| `everest` | Yes | Head contains a word of the list in `everest.blade.php` |
| `nuvista` | Yes | Head contains a word of the list in `nuvista.blade.php` |
| `bat` | No | Category or head word in `bat.blade.php`, never a `VAT ON` head |
| any other | No | none |

  - `fromRule(?string $format, ?string $head, ?string $category): string`
  - `formRules(Collection $heads): array`, giving `format => [default, headIds with the other value]` for the form, so the lists are not copied to JavaScript.
- `ChevronBillItem::isReceiptable(string $format): bool`: saved value, else `fromRule`.
- Validation in `StoreBillRequest` (update inherits it): `rows.*.receiptable` `nullable`, `in:Yes,No`, attribute name `row receiptable`.
- A row without the field (Less E-Payment) is saved empty. `LessEPayment` needs no change.
- The dropdown alone does not make a blank row a bill item.
- Local `php artisan migrate` only after a yes.

## 5. Form UI

- Column `Receipt` between Amount and VAT, with less arrow padding so the longer label fits. `form-select form-select-sm`, `.72rem` like the other cells.
- `aria-label="Receiptable or non-receiptable"`. The value is read as words, never colour only. Tab order: Amount, Receipt, VAT, Note.
- One line per item at every screen width, scrolled like the list tables (changed 2026-12-28 on the user's request, see Phase 4).
- Column widths: SL 32px, remove 34px, Category 16%, Head 25.5% (150px and 240px at the smallest width), Amount 100px, Receipt 140px, VAT 40px, Note the rest. `min-width: 940px`; at 768px and below, `min-width: 980px` and Receipt 180px, because fields use 16px text there.
- The items list scrolls sideways and up and down: `max-height: 65vh`, header stays and moves sideways with the columns, thin scrollbars. `Add Row` scrolls to the new row. A long category or head name is cut with "…" where the column is narrow.
- Choosing a head sets the value from the rule. A later manual pick stays.
- When the customer format arrives or changes, only rows the user has not picked and that were not saved are set again.

## Phase 1: Save the value

- [x] Migration for `receiptable`; add it to `$fillable` of `ChevronBillItem`.
- [x] `BillReceiptable` service and `ChevronBillItem::isReceiptable()`.
- [x] Validation rule and attribute name in `StoreBillRequest`.
- [x] `BillController`: `saveItems`, `edit` rows (saved value, else rule; load `items.expenseCategory`), `formData` rules, activity snapshot adds `(Receiptable)`.
- [x] New `tests/Feature/Chevron/BillReceiptableTest.php`: create, update, bad value rejected, row without the field stays empty, edit preselect, activity log change.

## Phase 2: Dropdown on the form

- [x] `_items.blade.php`: header, row template, empty cell in the E-Payment row, column widths.
- [x] `_styles.blade.php`: table `min-width`.
- [x] `_scripts.blade.php`: value in `addRow`; set it on head change and on `billFormat` change.
- [x] `_scripts.blade.php`: job expense add buttons and "Add all receiptable" pass `Yes` as in D2; customer charges use the rule.
- [ ] Browser check: create, edit an old bill, failed save keeps the choices, Beximco bill with Less E-Payment, narrow screen.

## Phase 3: Prints follow the dropdown

- [x] `beximco`, `everest`, `nuvista`, `bat` use `isReceiptable()`; remove their local head lists.
- [x] Tests: a changed line moves to the other block; an empty value prints as before.
- [x] `vendor/bin/pint --dirty --format agent`; run `BillReceiptableTest` and `BillPrintFormatTest`.

## Phase 4: One line per item, scroll both ways

- [x] `_styles.blade.php`: remove the two-line and stacked layouts.
- [x] `_styles.blade.php`: column widths and `min-width`.
- [x] Header stays on up and down scroll and moves with sideways scroll.
- [x] Checked in headless Edge with test data at 1536px (125% scale), 2560px, 768px, 390px and 320px.

## Result

- `BillReceiptableTest`: 21 pass. Bill-related tests: 16 failures, the same 16 as before the change.
- Layout: no page overflow and "Non-receiptable" not cut at the five sizes. At 1536px the list scrolls sideways about 200px to reach `Note`; at 2560px it needs no sideways scroll.
- Form script run in jsdom against the rendered edit page: preselect, head change, customer format change, manual pick, job expense add and row removal behave as in D2.
- Edit preselect uses the bill's own customer, as the print does (found by a test: a bill without a job has no job customer).
- The migration shows as run on the local database.
