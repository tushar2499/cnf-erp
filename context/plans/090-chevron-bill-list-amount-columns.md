# Chevron bill list: amount columns and due calculation

Status: In progress
Date: 2026-12-28
Module: Chevron
Related: [067-chevron-money-receipt-partial-collection.md](067-chevron-money-receipt-partial-collection.md)

## Goal

The bill list shows Net Payable, Advance, Received, Settled, Due. Sub Total and Balance go. Due falls when money is collected.

```
Due = Net Payable - Advance - Received - AIT - VAT - Settled + Excess
```

AIT and VAT stay as small lines in the Received cell and its total, so each row adds up.

## Findings (code review)

- `BillController.php:L121`: bug: list Due is `due_amount`, fixed at billing time, so receipts never lower it. Show `balance`.
- `BillController.php:L1113`: bug: Due total has the same fault. Subtract what receipts covered.
- `bills/show.blade.php:L38`: bug: Outstanding is `due_amount - received_amount`, ignoring AIT, VAT, settled and excess. Use `balance`.
- `BillController.php:L121`: nit: Advance and Assessable Val print without thousands separators. Format both.
- `bills/index.blade.php`: nit: exports glue a cell's sub-line to its amount. Add a space.

Stored arithmetic was checked on all 4508 local bills: sub total + commission + VAT = total payable, total payable - duty - income tax = net payable, and net payable - advance = due amount. No mismatch.

## Data problems found, not changed

These need your decision. Fixing them changes data.

1. Money receipt `MR000003` (5,000.00, Dhaka) is allocated to bill id 2, `000001/RP/CTG/2025`, a Chittagong bill of another job and customer. The bill's stored Received is 0.00. It looks like a bill that was deleted outside the screens and whose id was used again.
2. On 65 bills the charge lines do not add up to the sub total: 36 have larger lines and 29 smaller. Example: id 806, sub total 95,863.10, lines 21,932,905.55 (customs duty line included). The list is right; the view and print pages show the lines.

## Tasks

### Phase 1: list

- [x] Remove Sub Total and Balance; order Net Payable, Advance, Received, Settled, Due
- [x] Due = `balance`, the amount only; sortable
- [x] Payment Status column: Not Collected, Partial, Paid, Settled, Excess; an advance counts as collected
- [x] Totals row and header totals match the columns
- [x] Remove the Delivery Date column from the list
- [x] Format Advance and Assessable Val; equal-width digits in amount cells; readable exports

### Phase 2: view page

- [x] Outstanding = `balance`
- [x] AIT, VAT, Settled and Excess footer rows, only when not zero

### Phase 3: verify

- [x] Update list total and sort tests; add Due and Outstanding tests
- [x] Run the bill tests and Pint
- [ ] Browser check of the list and view page

Test run 2026-12-28 (list, filter and advance tests): 104 passed, 5 failed. All 5 are print tests in `BillAdvanceTest` that stop on a missing `chevron_customer_commission_rules` test table; this change does not touch printing.
