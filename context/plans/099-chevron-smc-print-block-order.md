# 099: SMC bill print keeps transport as the last block

Status: Implemented. Block order replaced 2026-12-29 by `126-chevron-smc-print-miscellaneous-last.md`: `MISCELLENEOUS` is last, `TRANSPORTATION` prints above it. The `General` trip line rule still applies.
Date: 2026-12-28
Module: Chevron
Related: `035-chevron-customer-bill-print-formats.md` (D16 decides the block of a line)

## Problem

The SMC print showed the `OTHER` and `MISCELLENEOUS` blocks below `TRANSPORTATION`. Trip lines saved under the
category `General` (imported bills) printed under `OTHER`.

## Rule

- SMC print only.
- Block order: `CUSTOMS`, `CUSTOMS EXPENSES`, `PORT & JETTY`, `JETTY EXPENSES`, `OTHER`, `MISCELLENEOUS` (with the
  agency commission), `TRANSPORTATION`. The VAT row and the totals follow.
- A `General` line goes to `TRANSPORTATION` when its head name starts with `CTG PORT TO`, `CTG WAREHOUSE TO` or
  `AIRPORT TO`, or contains `TRANSPORT` or `TRAILER`.
- Display only. Saved data, other bill formats and totals are not changed.

## Progress checklist

### Phase 1: change the SMC print

- [x] Move `TRANSPORTATION` to the last block.
- [x] Put the `General` trip and trailer lines into `TRANSPORTATION`.

### Phase 2: verify

- [x] Add a block order test in `BillPrintFormatTest`.
- [x] Run the test file and Pint (354 tests pass).

## Not covered by the rule (local database)

- `DHAKA AIRPORT TO … BY COVER VAN` (2 lines under `General`) stays under `OTHER`.
- Head `TRANSPORT` under category `DELIVERY` (3 transport bills) stays under `OTHER`.
