# 138 — Chevron bill: status stays Active, payment status from money receipts only

**Status:** Implemented 2026-12-30. Migration run on the local database; 170 affected tests pass
**Date:** 2026-12-30
**Module:** Chevron
**Related:** [135](135-chevron-bill-advance-without-balance-limit.md)

## Goal

- A bill's Status is Active. An advance no longer turns it into Submitted or Approved.
- Payment Status follows money receipt collections only. The bill's advance is not counted.

## Payment Status rules

Collected = received + AIT + VAT + settled − excess. Balance = due − collected.

| Case | Shown |
|---|---|
| Balance above 0, nothing collected | Not Collected |
| Balance above 0, something collected | Partial |
| Balance 0 or below, something collected (settled included) | Paid |
| Over-collected, and balance 0 or below | Excess amount (as today) |
| Balance 0 or below, nothing collected (advance covered it, or empty bill) | — |

An "Advance Adjustment" row on a money receipt is a receipt collection, so it counts.

## Phase 1: Status

- [x] Save every bill as Active (`BillController::prepareData`, `BillDetailAdvanceReceipts::billStatus`)
- [x] Migration: set Submitted and Approved bills to Active (1,013 bills in the local database)

## Phase 2: Payment Status

- [x] `BillController::paymentStatusBadge` follows the table above. "Settled" becomes "Paid", and the balance is checked before the excess

## Phase 3: Found in review (each needs a yes)

- [x] Refuse a job change on a bill that has money receipts
- [x] Dashboard "Recent Bills": Due shows the balance after receipts

## Phase 4: Verify

- [x] Update `BillAdvanceTest`, `BillDetailImportTest`, `BillVoucherTest` and run them
