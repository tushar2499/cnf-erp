# 076 — Chevron money receipt: Select2 on every dropdown, auto settle

Status: In progress. Code, tests and headless script check done 2026-12-26; click-through in the running app is open.
Date: 2026-12-26
Module: Chevron
Related: `067`, `068` (collection split: AIT, VAT, Settle)

## 1. What is wanted

- Every dropdown on the money receipt form is a Select2.
- A bill that is fully covered (already collected + AIT + VAT + Amount = Bill Amount) is marked settled by itself, as the values change.

## 2. Behaviour

| Case | Settle box | Saved `is_settled` |
|------|-----------|--------------------|
| AIT + VAT + Amount reaches the balance, or goes above it | Ticked, locked | true |
| Below the balance, not ticked by hand | Empty, free | false |
| Below the balance, ticked by hand (write-off) | Ticked, free | true |
| Full, then a value is lowered | Back to the hand state | as shown |

`settled_amount` stays the written-off shortfall only, so it is 0 for a fully paid bill. Balances and bill states do not change.

## 3. Scope

- `resources/views/chevron/cnf/money-receipts/create.blade.php` (create and edit).
- `app/Services/MoneyReceipt/CollectionSplit.php`.
- No database change. Receipts already saved are not rewritten. The three NAS Freights receipt services also use this class, so the server rule applies to them too; their forms are plan 077.

## 4. Phases

### Phase 1: auto settle

- [x] `CollectionSplit::make()`: `is_settled` is true when nothing is left on the bill.
- [x] Form: tick and lock Settle when the row is full; keep a hand tick apart from the automatic one.
- [x] Form: a saved full row does not come back as a hand write-off on edit.

### Phase 2: Select2

- [x] Payment Method, payment Type and Acc No become Select2 (Party and Job already are).
- [x] Redraw them when the script changes their options or value.
- [x] Focus the Select2 box when validation points at one of them.

### Phase 3: verify

- [x] Test: a fully paid bill is saved as settled, a part paid bill is not.
- [x] Money receipt tests, Pint, page script syntax check.
- [x] Headless Chrome: settle cases and Select2 on a rendered form.
- [ ] Click-through in the running app (save and edit a receipt).
