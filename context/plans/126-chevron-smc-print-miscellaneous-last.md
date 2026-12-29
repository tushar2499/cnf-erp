# 126 Chevron SMC bill print: MISCELLENEOUS is the last block

Status: built and tested 2026-12-29; browser check open.
Date: 2026-12-29
Module: Chevron
Related: `099-chevron-smc-print-block-order.md` (this plan replaces its block order)

## Request

On the SMC bill print:

1. `MISCELLENEOUS` must be the last block.
2. `TRANSPORTATION` must show above it, when the bill has lines of that category.

## Findings

- `resources/views/chevron/cnf/bills/formats/smc.blade.php:L39`: 🔴 bug: `TRANSPORTATION` is listed after `MISCELLENEOUS`, so it prints last. Move it before `MISCELLENEOUS`.
- `tests/Feature/Chevron/BillPrintFormatTest.php:L487-L520`: 🔴 bug: the test expects the same wrong order, so it passes. Change the order it expects.
- Not a server problem: the server print matches the current code.
- It worked before because `MISCELLENEOUS` was last until commit `c3d7ffe` (2026-12-28), where plan 099 moved `TRANSPORTATION` to the bottom. A bill with no transport lines still prints `MISCELLENEOUS` last.
- Bill `003267/SMCE/CTG/2026` from the screenshot is not in the local database.

## Rule

Block order on the SMC print:

1. `CUSTOMS`
2. `CUSTOMS EXPENSES`
3. `PORT & JETTY`
4. `JETTY EXPENSES`
5. `OTHER`
6. `TRANSPORTATION`
7. `MISCELLENEOUS`, with the agency commission

The VAT row and the totals follow, as now. A block with no lines does not print. `MISCELLENEOUS` also prints when it
has only the commission.

The choice of block for a line does not change: trip and trailer lines saved under `General` still go to
`TRANSPORTATION` (plan 099).

## Scope

SMC print view only. No database change, no migration, no change to saved data or totals, no other bill format.

## Open question

The screenshot shows a `CTG PORT TO` row with no amount. This plan keeps it, so `TRANSPORTATION` still prints for
that bill, above `MISCELLENEOUS`. Should the block be hidden when none of its lines has an amount?

## Phase 1: print view

- [x] 1.1 Move `TRANSPORTATION` above `MISCELLENEOUS` in the block order
- [x] 1.2 Correct the comment at the top of the view

## Phase 2: verify

- [x] 2.1 Change the block order test in `BillPrintFormatTest` and its name
- [x] 2.2 Run `BillPrintFormatTest` and `BillFormatGuideTest`
- [x] 2.3 Run Pint
- [ ] 2.4 Browser check of an SMC print with transport lines

## Phase 3: records

- [x] 3.1 Mark the block order of plan 099 as replaced by this plan
- [x] 3.2 Update the rows for 099 and 126 in the plan index

## Verification

`BillPrintFormatTest` and `BillFormatGuideTest`: 413 passed (2605 assertions). Pint passed. The order test failed before
the view change.
