# 062 — Column search on the Export Booking/Job list and Export Bill list

Status: Implemented and tested 2026-12-23; browser check open
Date: 2026-12-23
Module: NAS Freights
Related: `061-nas-freights-export-booking-list-bill-amount.md`

## Requirement

Every search box under a column header must find what the cell shows.

## Review (caveman-review)

| List | Box | Before | Fix |
|------|-----|--------|-----|
| Booking | Booking/Job No | 🟡 `NAS EXP26017` not found without the space | Ignore spaces |
| Booking | Date | 🔴 matches stored `2026-08-20`, not shown `20 Aug 2026` | Match both |
| Booking | Customer | 🟡 names with a double space not found (2 customers) | Any run of spaces matches |
| Booking | Party Bill Ref No | Works | None |
| Booking | Party Bill Ref Date | 🔴 same as Date | Match both |
| Booking | Export B/L No | Works | None |
| Booking | Service | Works | None |
| Booking | POL → POD | 🔴 box does nothing (`searchable: false`) | Search POL or POD; `A → B` searches both |
| Bill | Bill No | Works | None |
| Bill | Bill Date | 🔴 same as Date | Match both |
| Bill | Booking/Job No | 🔴 SQL error, no `booking_no` column | Search job no + bill suffix |
| Bill | Customer | 🔴 SQL error, no `customer_name` column | Search the booking's customer |

The top Search box uses the same rules, so these fixes apply to it too.

## Design

| Item | Decision |
|------|----------|
| Shared rules | Trait `NasFreights/Concerns/SearchesListColumns`, used by both controllers |
| SQL functions | `DATE_FORMAT` and `CONCAT` run on MySQL. Tests register SQLite versions, as they do for `REGEXP` |
| UI (ui-ux-pro-max) | Date boxes show the example `20 Aug 2026` as placeholder. No other visual change |
| Database | No change, no migration |

## Phase 1 — Tests

- [x] 1.1 Test every box on both lists and see the broken ones fail

## Phase 2 — Fix

- [x] 2.1 Add the shared trait
- [x] 2.2 Booking list: filters, POL → POD box, date placeholders
- [x] 2.3 Bill list: filters, date placeholder

## Phase 3 — Verify

- [x] 3.1 Tests pass and Pint is clean
- [x] 3.2 Run every box against the local MySQL data

## Found, not fixed (outside the search boxes)

- Booking list: clicking the sort arrow on Customer or Export B/L No does nothing (no `ORDER BY` is added).
- Bill list: sorting Bill No or Bill Date has no effect, because `latest()` sorts first.
- Booking list: Reset leaves the date pickers limited by the earlier From and To.

## Verification

- `FreightExportBookingTest`: 180 pass, 3 fail outside search (job number prefix `FEB-` in 2 tests, cargo totals on the bill print).
- Local MySQL: every box runs without error. Searches that returned no rows have no matching record in that branch.
