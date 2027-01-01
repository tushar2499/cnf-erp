# 151: NAS Freights: `DK` to `DHK` by migration, serial follows the branch

**Status:** built and tested 2026-12-31. The migration ran on the local database. 961 NAS Freights tests pass; 5 fail the same way without this change.

## Goal

| Number | Now | After |
|---|---|---|
| Transport booking | `TMS-DK-2026-0001543` | `TMS-DHK-2026-0001543` |
| Customer bill | `NAS-L-DK-IM-2026-0000503` | `NAS-L-DHK-IM-2026-0000503` |
| Next booking | | `TMS-DHK-2026-0001544` |
| Next bill (any type) | | `NAS-L-DHK-..-2026-0000504` |

## Phase 1: the serial follows the branch

- [x] `TransportNumber::nextSerial()`: highest serial of the branch and year, whatever code the number holds, plus 1.
- [x] `generateJobNo()` and `generateBillNo()` use it.

## Phase 2: one migration for the existing data

- [x] NAS Freights branch code `DK` to `DHK`.
- [x] Booking `TMS-DK-…` to `TMS-DHK-…`, serial kept.
- [x] Customer bill `NAS-L-DK-…` to `NAS-L-DHK-…`, serial kept. Its copies change too: `delivery_no` and voucher text.
- [x] A `DHK` number whose serial restarted (at or below the highest `DK` serial of that branch and year) takes the next serial of the branch.
- [x] `down()` puts `DK` back. Renumbered serials stay.

## Phase 3: check

- [x] `tests/Feature/NasFreights/BranchNumberFixTest.php`: serial continues after a code change; the migration renames and keeps the serial; a restarted serial is renumbered; other numbers stay.
- [x] Pint, then this test and the NAS Freights booking and bill tests.
- [x] Run the migration on the local database, after a separate yes.

## Local data (2026-12-31)

| Numbers | Count |
|---|---|
| Bookings renamed | 1227 |
| Customer bills renamed | 291 |
| Restarted `DHK` serials | 0 |
| Left as they are: `CRS-DK-…` bookings, paper numbers with `/DK/` | 120 and others |

## Not included

No button, route, screen or upload change. So an old workbook with `DK` numbers, uploaded again after the migration, creates duplicate records.
