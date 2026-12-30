# 133 — Chevron: money refund (return a customer's advance)

**Status:** built and checked 2026-12-30; local migrations ran.

## Goal

Pay a customer's unused advance back to them. It is the reverse of an Advance money receipt.

| | Advance receipt | Refund |
|---|---|---|
| Money | comes into a fund | goes out of a fund |
| Customer advance balance | goes up | goes down |
| Voucher | Dr fund, Cr customer advance | Dr customer advance, Cr fund |

## What the user fills

Customer, Account (fund), Amount. Added beyond that list:

- **Date** (today by default): the voucher and the advance statement need it.
- **Note** (optional): a place for the cheque or transfer number.

No jobs, bills, payment rows, payment type or allocations.

## Rules

- The amount is above zero and not more than the customer's available advance in the active branch. The advance balance never goes below zero.
- A refund is saved in the active branch and gets a number `RF000001`.
- The main branch lists every branch's refunds. Edit, delete and post stay with the refund's own branch.
- A refund with a posted voucher is locked, the same as a receipt.
- Saving takes the same customer row lock as receipts and bills, so one advance cannot be spent twice.

## Design

A new table, `chevron_money_refunds`: `refund_no`, `branch_id`, `refund_date`, `customer_id`, `customer_name`, `fund_id`, `amount`, `note`, `created_by`, `updated_by`.

A third receipt type inside money receipts was rejected. The dashboard cash total and the posting source read every receipt, so a refund would count as money received.

## Review of the code a refund touches

- `app/Models/Chevron/ChevronMoneyReceipt.php:L219`: 🔴 bug: `advanceBalance()` has no refund term, so refunded money stays usable on bills. Subtract `advanceRefunded()`.
- `app/Models/Chevron/ChevronCustomer.php:L226-247`: 🔴 bug: second copy of the formula, writes `advance_balance`. Subtract refunds here too.
- `app/Http/Controllers/Chevron/MoneyReceiptController.php:L343-349`: 🔴 bug: `partyAdvance()` computes `received - adjusted` itself, so the receipt form would offer refunded money. Use `advanceBalance()`.
- `app/Http/Controllers/Chevron/AdvanceBalanceController.php:L26-93`: 🔴 bug: list and totals build the balance again. Add the refund sum.
- `app/Http/Controllers/Chevron/AdvanceBalanceController.php:L102-103`: 🟡 risk: `adjusted` is the sum of all debits, so refunds would show as adjusted. Sum by `kind`.
- `app/Http/Controllers/Chevron/MoneyReceiptController.php:L228, L585`: 🔵 nit: messages say the advance is "adjusted against bills". Say "adjusted or refunded".
- `app/Models/Chevron/ChevronMoneyReceipt.php:L233`: ❓ q: the job-wise advance rows on a bill still show money that was later refunded. Left as is: a refund has no job, and the total is capped by the balance.
- `app/Http/Controllers/Chevron/CustomerController.php:L423-438`: 🟡 risk: a customer with an advance balance can be deleted. Older behaviour, not changed here.

"Bug" above means it becomes wrong once refunds exist.

## Screens

Menu: **C&F Operations → Money Refunds**, under Money Receipts, and in the menu search.

**Form** (one narrow card, create and edit share it):

```
Date *        [ 30-12-2026              ]
Customer *    [ Search customer         ]
              Available advance: 25,000.00 · Statement
Account *     [ Select paying account   ]
Amount *      [ e.g. 5000.00            ]
              Balance after refund: 20,000.00
Note          [ e.g. Cheque no. 001234  ]
                               [Cancel] [Save]
```

- Visible labels, a placeholder on every input, keyboard order as drawn.
- Account lists Chevron's active accounts, as on the money receipt.
- The amount is checked when the field loses focus. The error shows under the field, and the server repeats the check.
- With no advance, the helper line says so and Save is off.
- Save is disabled while the form is sending.

**List:** Refund No, Date, Customer, Account, Amount, Voucher, Branch (main branch only), Action. Same filters (date, branch), one line per row, scroll and sticky header as money receipts.

**Actions:** Print, Post voucher, Edit, Delete (asks first). A locked row shows the lock icon with the reason. There is no separate View page: the list and the print show every field.

**Print:** refund number, date, branch, customer, paying account, amount, amount in words, note. Signature lines for Prepared by, Approved by and Received by, with 25 mm each.

## Phases

### Phase 1 — Data

- [x] 1.1 Migration for `chevron_money_refunds` (`customer_id` indexed, no foreign key; `fund_id` and `branch_id` with foreign keys).
- [x] 1.2 `ChevronMoneyRefund` model and factory.
- [x] 1.3 Migration and `PermissionSeeder`: `cnf.money-refund.list`, `create`, `edit`, `delete`, `post-voucher` (sorting order 45-49).
- [x] 1.4 Run the migrations on the local database, only after a separate yes.

### Phase 2 — Advance balance counts refunds

- [x] 2.1 `advanceRefunded()` and `advanceBalance()` on `ChevronMoneyReceipt`.
- [x] 2.2 `ChevronCustomer::refreshAdvanceBalance()`.
- [x] 2.3 `partyAdvance()` and the two messages in `MoneyReceiptController`.
- [x] 2.4 Advance Balances list, totals and statement: a **Refunded** figure and "Refunded" rows.

### Phase 3 — Refund screens

- [x] 3.1 `Chevron\MoneyRefundController` and form requests in `Requests/Chevron/MoneyRefund`.
- [x] 3.2 Routes under `chevron.cnf.money-refunds`.
- [x] 3.3 Views: `index`, `form`, `print`.
- [x] 3.4 Sidebar and menu search entries.
- [x] 3.5 Activity log for create, update and delete.

### Phase 4 — Voucher

- [x] 4.1 `MoneyRefundVoucherService`: payment voucher, Dr customer advance ledger, Cr fund ledger, from the existing ledger head cards. A missing ledger is named in the confirm popup.
- [x] 4.2 Preview, post and view actions, using the shared voucher popups.
- [x] 4.3 Source label in `AccVoucher::LIST_SOURCE_LABELS`, so the voucher list names it.

### Phase 5 — Tests and check

- [x] 5.1 `MoneyRefundTest`: save, edit, delete, amount above the balance, permissions, branch access.
- [x] 5.2 Balance: refund lowers it on the statement, receipt form and bill; an advance receipt already refunded cannot be deleted.
- [x] 5.3 Voucher: correct lines, missing ledger refused, posted refund locked.
- [x] 5.4 Run the refund, money receipt and bill advance tests, then Pint.
- [x] 5.5 Browser check of form, list and print.

## Not included

- Refunds on the Accounting Posting screen (the list's Post voucher button is enough).
- Netting refunds into the dashboard cash total.
- An approval step.
- NAS Freights and NAS Trading.

## To confirm

1. Refund is limited to the customer's available advance.
2. Date and Note are fine beside Customer, Account and Amount.
3. Voucher posting and the printed refund voucher are wanted.
