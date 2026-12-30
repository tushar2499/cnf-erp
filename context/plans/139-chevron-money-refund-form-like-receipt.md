# 139: Chevron money refund: form and payment lines like the money receipt

**Status:** built and checked 2026-12-30; the three local migrations wait for a yes.

## Goal

The Money Refund form looks and works like the Money Receipt form, and one refund can be paid by several lines.

This replaces the single account of [133](133-chevron-money-refund.md). The rules of [137](137-chevron-money-refund-no-advance-limit.md) (no advance limit) stay.

## Form

```
Refund Information
  Money Refund Date *    Party Name *
                         Advance balance BDT 0.00 · Statement

Payment Details                                        [+ Add Payment]
  Payment Method * [ Mixed ]
  Type | Acc No | Cheque/Card Holder | Cheque/Card No | Amount | Cheque Date | x
                                       Total Refunded   3,000.00
  Balance after refund: -3,000.00

Description
  [ Optional remarks... ]

[Save] [Cancel]
```

## Rules

- Payment methods and line types are those of the receipt, without Advance Adjustment.
- Every line needs a type, a paying account and an amount. A Cash line needs a Cash account; Cheque, Bank Transfer and Card lines need a Bank account.
- The refund amount is the total of its lines.
- Description is the old Note.
- The voucher debits the customer's advance once and credits each account.
- The print lists the payment lines.

## Database

- New table of refund payment lines.
- New payment method column on the refund.
- Each existing refund gets one line from its account, then the account column is removed from the refund.
- The local migrations are run only after a yes.

## Phases

### Phase 1: data

- [x] 1.1 Migrations: lines table and payment method; move each refund's account to a line; drop the column.
- [x] 1.2 Line model, refund model and factory.

### Phase 2: save, voucher, list and print

- [x] 2.1 Request rules for payment lines and the account type check.
- [x] 2.2 Controller: save lines, total, list account column, activity log, delete.
- [x] 2.3 Voucher: one credit per account.
- [x] 2.4 Print: payment lines table.

### Phase 3: form

- [x] 3.1 Rebuild the form like the receipt form.

### Phase 4: tests and check

- [x] 4.1 Update the refund tests; add several lines, account type and migration tests.
- [x] 4.2 Run refund, receipt, bill advance, audit and activity log tests; Pint.
- [x] 4.3 Screen check on a private copy.

## Not included

- Any change to the money receipt screens.
- Advance Adjustment on a refund.
