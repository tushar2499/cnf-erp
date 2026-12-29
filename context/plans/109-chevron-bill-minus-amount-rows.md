# 109: A Chevron bill row may have a minus amount

Status: Implemented
Date: 2026-12-29
Module: Chevron
Related: `035-chevron-customer-bill-print-formats.md`, `095-chevron-bill-head-without-amount.md`

## Problem

A bill sometimes needs a deduction row, for example `Damarage -5000`. The amount field takes it, but the bill cannot
be saved: `Only a Less E-Payment row can have a minus amount.` Voucher posting also refuses such a row.

## Rule

- Any bill row may have a minus amount, on create and on edit.
- The row lowers the sub total, the total payable and the due amount. The form already counts it this way.
- Posting: the voucher takes the net total, so the deduction lowers the sales amount. No new ledger.
- A bill whose total is 0 or less still cannot be posted.
- A minus row has no VAT, as now.
- Prints show the row with its minus sign. No print change.
- No migration.

## Progress checklist

### Phase 1: allow the row

- [x] Remove the minus amount check from `StoreBillRequest` (the edit request shares it).
- [x] Remove the negative row refusal from `BillVoucherService`.

### Phase 2: verify

- [x] Change the test that expects a minus row to be rejected (`LessEPaymentBillTest`) so that it expects it saved.
- [x] In `BillVoucherTest`, move the negative row case from the refused bills to a posted bill with its net amount.
- [x] Drop the row amount from the errors expected by `test_negative_amounts_are_rejected_when_saving`.
- [x] Run both test files and Pint (80 tests pass).

## Decided with the default

- A minus row with VAT ticked does not lower the VAT.
