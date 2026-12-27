# 084 — Chevron: money receipt fills the payment amount by itself

Status: Implemented 2026-12-27
Date: 2026-12-27
Module: Chevron
Related: `067-chevron-money-receipt-partial-collection.md`

## 1. What is wanted

On the money receipt form (create and edit):

- The payment row amount fills itself with the total to be received:
  - **Bill**: the total of the Amount column of the ticked bills (by default, what is collectable).
  - **Advance, Job-wise**: the total of the job advance amounts.
- If a smaller amount is typed for one account, the rest goes to the next payment row, for the next account. The form never adds that row: the user adds it with Add Payment, and it gets the rest.

## 2. Decisions (defaults)

| # | Decision |
|---|---|
| D1 | "Less" means the amount typed in a row is less than the total. The account's own balance is not read, because a receipt brings money in. |
| D2 | A new row has no Type and no account. The form never guesses where money went. |
| D3 | A typed amount is never overwritten. Saved rows (edit) and rows redrawn after a validation error count as typed. Clearing an amount makes the row automatic again. |
| D4 | Advance Adjustment rows fill first, up to the advance balance. The rest goes to the other rows. |
| D5 | Advance, General (no job) has no total, so nothing fills. |
| D6 | Chevron only. |
| D7 | No payment row is added by itself when less than the total is entered (user, 2026-12-27). The footer warning shows the difference. |

## 3. Review of the current code

`resources/views/chevron/cnf/money-receipts/create.blade.php`

- L404: 🟡 risk: `addRow` never takes the bill or job total. It is typed twice, and a mismatch shows only at L533-538. Fill from the total.
- L415: 🟡 risk: `.row-amount` has no typed mark, so a fill would overwrite typed or saved money. Reuse `data('typed')` (L465-469, L953).
- L983: 🟡 risk: `recalcAll` runs on every payment keystroke. Filling there refills a cleared field mid-typing. Totals on `input`, fill on `change`.
- L967: 🟡 risk: Add Payment does not call `recalcAll`, so the new row gets nothing.
- L408, L415: 🔵 nit: Type and Amount have no `id`, so L1030-1031 focus the whole table. Add ids.

`app/Http/Controllers/Chevron/MoneyReceiptController.php`

- No change. L483-487 and L514-518 already reject totals that do not fit. L512-521 keeps a job-wise surplus as general advance.

## 4. Design

All changes are in `create.blade.php`.

**Total** (`paymentTarget()`): Bill → `allocatedTotal()`. Advance with Job-wise → `jobAssignedTotal()`. Anything else → none.

**Split** (`splitPayment(target, rows, available)`, no DOM): each row is `{amount, typed, adjustment}`.

1. `left` = target minus all typed amounts, not below 0.
2. Automatic Advance Adjustment rows take `min(left, advance balance not yet used)`.
3. The first other automatic row takes what is left. Later ones stay blank.
4. Return the amounts.

**Apply** (`spreadPayment()`): write the amounts into the automatic rows. No row is added or removed.

**Events**

| Event | Action |
|---|---|
| Bill tick, AIT, VAT, Amount, job amount, row type, receipt type, party | `recalcAll()`, which fills (`spreadPayment`) and then shows totals (`showTotals`) |
| Payment amount `input` | mark typed (`value !== ''`), `showTotals()` |
| Payment amount `change` | `recalcAll()` |
| Add Payment | `addRow()`, `recalcAll()` |
| Remove payment row | `recalcAll()`: refill the rows that stay |

**UX** (from `ui-ux-pro-max`)

- A validation error focuses the exact Type or Amount field (Error Placement).
- No new column, badge or hint on screen.
- The skill had no match for "filled value the user can override". D3 is general practice.

## 5. Cases (total 10,000.00)

| # | Action | Result |
|---|---|---|
| 1 | Tick bills, one untouched row | Row 1 = 10,000 |
| 2 | Type 6,000 in row 1 | No row added. The footer shows the 4,000 difference |
| 3 | Add Payment | Row 2 = 4,000 |
| 4 | Type 3,000 in row 2, then Add Payment | No row until Add Payment. Row 3 = 1,000 |
| 5 | Type 12,000 in row 1 | Other automatic rows are blank. Bill: current mismatch warning. Job-wise: 2,000 general advance |
| 6 | Row 1 = Advance Adjustment, balance 3,000 | Row 1 = 3,000. Add Payment gives 7,000 |
| 7 | Cash row filled, then row 2 = Advance Adjustment, balance 3,000 | Row 2 = 3,000, row 1 = 7,000 |
| 8 | Advance, General | Nothing filled |
| 9 | Edit: saved row 6,000, tick another bill of 4,000 | Saved row stays. Add Payment gives 4,000 |
| 10 | Remove a row | No row comes back. The automatic rows that stay refill |

## 6. Progress checklist

### Phase 1 — Split rule

- [x] 1.1 Add `paymentTarget()` and `splitPayment()`.
- [x] 1.2 Check `splitPayment()` against cases 1-7 with a throwaway Node script (not committed).

### Phase 2 — Form

- [x] 2.1 `addRow`: ids on Type and Amount; a row with an amount is typed.
- [x] 2.2 Add `spreadPayment()`: it fills rows and never adds or removes one (D7).
- [x] 2.3 Split `recalcAll` into the fill and `showTotals()`; wire the events in section 4.
- [x] 2.4 Add Payment gives the new row what is left.

### Phase 3 — Verify

- [x] 3.1 `tests/Feature/Chevron/MoneyReceiptTest.php`: the create page has the split and fill functions.
- [x] 3.2 Test: a bill receipt paid into two accounts saves both rows and collects the bills.
- [x] 3.3 Test: a job-wise advance paid into two accounts saves both rows and the job split.
- [x] 3.4 `php artisan test --compact tests/Feature/Chevron/MoneyReceiptTest.php`, then `vendor/bin/pint --dirty --format agent`.
- [x] 3.5 Browser check of cases 1-10.

  Done in headless Edge on the rendered create form, with scripted events. Case 9 used a row holding an amount,
  not a saved receipt.
- [x] 3.6 Update the Status here and in `README.md`.
