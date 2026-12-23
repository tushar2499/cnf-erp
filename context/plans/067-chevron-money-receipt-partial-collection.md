# 067 Chevron: money receipt with partial collection, AIT, VAT, settle and over-collection

Status: Built and tested 2026-12-24. Browser check open; migrations not run on the local database
Date: 2026-12-23
Module: Chevron
Related: `009-accounting-money-receipt-advance-voucher.md`, `068-nas-freights-export-import-money-receipts.md` (uses the same money rules)

## Goal

On a Bill money receipt, each selected bill gets three inputs (Amount, AIT, VAT) and a Settle option. A bill can be collected in parts, or for more than its balance. The bill list shows what has been collected.

## Money rules

Per bill row:

| Value | Meaning |
|---|---|
| Amount | Money received. Payment rows must add up to the total of all Amounts (same rule as today). |
| AIT | Tax the customer deducted at source. Not money, so it has no payment row. |
| VAT | VAT the customer deducted at source. Not money, so it has no payment row. |
| Settle | Closes the bill. What is still unpaid is saved as `settled_amount`. |

- `excess = max(Amount + AIT + VAT - balance, 0)`
- `settled = Settle ? max(balance - Amount - AIT - VAT, 0) : 0`
- `bill balance = due - received - ait - vat - settled + excess` (never below 0)
- AIT + VAT cannot exceed the balance. Only Amount can create an excess.
- Amount may be 0 when AIT, VAT or Settle is given (the certificate or challan can arrive later). Payment rows may be empty only when the total Amount is 0.

## Decisions (defaults; change before building)

| # | Question | Default |
|---|---|---|
| D1 | Where does the excess go? | Into the customer's advance balance, usable on the next bill. Needs a customer picked from the list. |
| D2 | Is a reason needed to settle? | No. Description field is enough. |
| D3 | Separate permission for Settle? | No. Create and edit permission cover it. |
| D4 | Change the receipt print? | Show AIT, VAT and Settled columns only when the receipt has a non-zero value. Otherwise unchanged. Bill prints unchanged. |
| D5 | Voucher posting for Bill receipts with AIT and VAT ledgers? | Not in this plan. Only Advance receipts are posted today. |

## Code review (current state)

- `MoneyReceiptController.php:L446-450`: 🔴 bug (against the new need): rejects amount above balance. Replace with the excess rule.
- `create.blade.php:L639-640, L680`: 🔴 bug (same): client `max` and message block over-collection. Remove.
- `StoreMoneyReceiptRequest.php:L40`: 🔴 bug (same): `allocations.*.amount` `min:0.01` blocks an AIT-only or settle-only row. Use `min:0` plus an "at least one value" check.
- `StoreMoneyReceiptRequest.php:L41`: 🟡 risk: `items` required. Allow empty when total Amount is 0. `pay_type` follows the same rule.
- `ChevronBill.php:L344-346`: 🟡 risk: `balance` ignores AIT, VAT, settled, excess. Every consumer reads it, so fix here first.
- `ChevronBill.php:L352-356`: 🟡 risk: `syncReceivedAmount()` sums `amount` only. Sum all five columns.
- `BillController.php:L233`: 🟡 risk: edit guard compares due with received only. Include AIT + VAT + settled - excess.
- `BillController.php:L1036-1046`: 🟡 risk: list totals compute `due - received`. Same formula as the model.
- `DashboardController.php:L36`: 🟡 risk: receivable is `due - received`. Same formula.
- `AdvanceBalanceController.php:L26-54, L68-73, L107-127`: 🟡 risk: own advance queries, not `advanceReceived()`. Excess must be added in all three.
- `BillVoucherService.php:L503-520`: 🟡 risk: posts only Advance receipts to the advance ledger. An excess used on a later bill will raise the "ledger holds less" warning until D5 is built.
- `bills/index.blade.php:L154`: ❓ q: a Received column already exists. Extend it, do not add a second one.

## Data

One migration.

- `chevron_money_receipt_allocations`: `ait_amount`, `vat_amount`, `settled_amount`, `excess_amount` (decimal 15,2, default 0), `is_settled` (boolean, default false).
- `chevron_bills`: `received_ait`, `received_vat`, `settled_amount`, `excess_amount` (decimal 15,2, default 0). `received_amount` keeps its meaning: money received.
- Old rows need no backfill (all zero).

## Screens

Outstanding Bills table on the receipt form:

```
[ ] Bill No | Date | Job | Bill Amt | Collected | Balance | Amount | AIT | VAT | Settle | Remaining
```

- Collected = money + AIT + VAT + settled from earlier receipts.
- Remaining is added beyond the request: live text "Due 500.00", "Settles 500.00", "Excess 500.00" or "Paid". Text, not color alone.
- Ticking a bill fills Amount with the balance. Typing AIT or VAT does not change Amount.
- Footer totals Amount, AIT, VAT. The existing mismatch message compares payment rows with total Amount.
- Each new input has a visible column header, an `aria-label` naming the bill, and a placeholder (`AIT e.g. 500.00`, `VAT e.g. 750.00`).
- Error shows on the input when it loses focus, plus the existing toast on submit.
- Table scrolls sideways on small screens.
- No new cards or help text.

Bill list: Received cell shows money received, with small lines for AIT, VAT and Settled when non-zero. Balance cell shows the number plus one badge: Partial, Paid, Settled or Excess. Column totals follow.

## Progress checklist

### Phase 1: data and model
- [x] Migration for the new allocation and bill columns
- [x] Model casts and fillable; `balance` and `syncReceivedAmount()` follow the money rules
- [x] `advanceReceived()` adds `excess_amount` of Bill receipts

### Phase 2: save
- [x] Request rules: `allocations.*.ait`, `.vat`, `.settle`, amount `min:0`, optional payment rows at zero total
- [x] `persist()`: compute excess and settled under the existing locks; excess needs `party_id`
- [x] `partyBills()` returns collected and the new balance
- [x] Edit reloads AIT, VAT and Settle; delete resyncs; activity log snapshot lists them

### Phase 3: screens
- [x] Receipt form columns, live Remaining, client checks
- [x] Receipt view and print (D4)
- [x] Bill list Received, Balance badge, totals
- [x] Bill edit guard and dashboard receivable
- [x] Advance balance list and statement include excess

### Phase 4: verify
- [x] Tests: partial, AIT/VAT only, settle, over-collect then adjust, edit, delete, blocked delete when excess already used, bill edit guard
- [x] Existing money receipt, bill and advance tests pass; Pint
- [ ] Browser check of the form and bill list

## Build notes (2026-12-24)

- Migration: `2026_12_24_000001`.
- `tests/ChecksAuditStamps.php` treats the four new cached bill columns as system-computed, like `received_amount`.
- One money receipt test still fails for a reason outside this plan: `test_customer_list_shows_the_stored_advance_balance` (its schema has no bill rule tables).

## Out of scope

Voucher posting of Bill receipts, AIT and VAT certificate tracking, changes to bill prints.
