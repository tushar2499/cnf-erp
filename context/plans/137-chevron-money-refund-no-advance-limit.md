# 137 — Chevron money refund: no advance balance limit

**Status:** built and checked 2026-12-30. No migration.

## Goal

A refund can be any amount above zero. The money may already be in the bank while its receipt is not yet entered, so the recorded advance must not stop the refund.

This replaces the limit of [133](133-chevron-money-refund.md). It follows [135](135-chevron-bill-advance-without-balance-limit.md), which already removed the balance limit on bills.

## New rules

- Saving a refund never checks the advance balance.
- The advance balance may go below zero. It is shown with a minus sign.
- A bill of a linked customer has no balance limit (135). Only an "Advance Adjustment" on a money receipt still needs recorded advance.
- A receipt that already has an adjustment row can still be saved with that amount.
- A receipt save or delete is refused only when it takes "received minus used on bills" further below zero. Refunds do not count.
- A missing receipt can be entered at any time, and it raises the balance again.

## Review: what a balance below zero breaks

- `MoneyRefundController`, save: the limit itself. Remove it. Since 135 it also refuses an edit of an old refund after a bill used more than is recorded.
- `MoneyReceiptController`, save and delete: 135 already allows a below-zero balance unless it drops further. 🔴 bug left: refunds still count, so the guard blocks a receipt that a refund drew from.
- `MoneyReceiptController`, adjustment check: 🔴 bug, live since 135: a receipt with an adjustment row cannot be saved again once the balance is below zero.
- `AdvanceBalanceController`, list: 🟡 risk: a customer with a refund and no receipt is missing. List them too.
- `money-refunds/form.blade.php`: blocks the amount and turns Save off. Stop both.
- `BillController`: nothing to do. 135 removed the bill limit.

## Refund form

```
Customer *    [ DHAKA ICE CREAM (IND) LTD.  ]
              Available advance: 500.00 · Statement
Amount *      [ 2000.00                     ]
              Balance after refund: -1,500.00      (red)
```

- No warning popup and no extra text. The red "Balance after refund" is the only signal.
- A customer with no advance shows "Available advance: 0.00", and Save stays on.

## What you should know

- Nothing will stop a wrong amount, such as one extra zero.
- A receipt whose money was already refunded can be lowered or deleted. The balance then goes below zero.
- The balance is per branch. A refund made in a branch other than the receipt's branch does not lower the advance shown there.
- Until the missing receipt is entered and posted, the customer's advance ledger shows a debit balance.

## Phases

### Phase 1 — Remove the limit

- [x] 1.1 `MoneyRefundController`: remove the balance check.
- [x] 1.2 Refund form: no blocking, Save always on, balance after refund may be negative and red.

### Phase 2 — Keep other screens working below zero

- [x] 2.1 Receipt save and delete: keep the rule of 135 and leave refunds out of it.
- [x] 2.2 Bill edit: done by 135, no change here.
- [x] 2.3 Receipt edit: allow the adjustment the receipt already has, for the same customer.
- [x] 2.4 Advance Balances: list customers that only have refunds, negative balance in red.

### Phase 3 — Tests and check

- [x] 3.1 `MoneyRefundTest`: rewrite the tests of 133 that expect the limit, and the one that expects a refunded receipt cannot be deleted.
- [x] 3.2 New tests: refund with no advance, missing receipt entered after it, receipt edit with an adjustment below zero, refund edit after a bill used unrecorded advance.
- [x] 3.3 Run the refund, money receipt and bill advance tests, then Pint.
- [x] 3.4 Screen check of the refund form and Advance Balances on a private copy.

## Not included

- Any change to voucher posting or print.
- A limit on fund balance.
- A database change: no migration is needed.

## To confirm

- Receipt adjustments keep their limit. Refunds and bills have none.
- Advance Balances still hides a customer whose only entry is a bill that used unrecorded advance (135, D3). List them too?
