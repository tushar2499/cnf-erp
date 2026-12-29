# 123 — Export job expense upload: match job by last 3 digits

**Module:** NAS Freights, export job expense Excel import (API)
**Status:** Implemented and verified 2026-12-29 (D1 = a). Open: preview takes about 50 s locally; a server time limit of 30 s would stop it.

Related: `107-nas-freights-export-expense-clear-lines-and-auto-approve.md`.

## Request

1. Upload export job expenses from `2026 11 25 FOB INQUIRY_JOB LIST - EXPORT.xlsx` (sheet `Job_Exp_Statement`), with preview.
2. The workbook job number matches the system job number only on the last 3 digits, because the job number prefix differs.
3. Duplicate data must not be uploaded.
4. Rows that cannot be uploaded are given in a separate Excel file (added 2026-12-29).

## What exists

The API is already built. No new route is needed.

- `POST /api/freight-export-booking-expenses/import/preview`
- `POST /api/freight-export-booking-expenses/import`

Field `file`. HTTP Basic login of a super user. Code: `app/Http/Controllers/Api/NasFreights/FreightExportBookingExpenseImportController.php`.

## Preview of the workbook today (local DB, nothing saved)

899 rows, 368 jobs.

| Result | Jobs |
|---|---|
| New | 156 |
| Already have an expense | 51 |
| Booking not found | 160 |
| Invalid (`NF_EXDHK-2026-800011`, row 82 amount empty) | 1 |

Why the 160 are not found:

| Reason | Jobs |
|---|---|
| Prefix or year differs (`800046` → `NASEXP25046`, `800072` → `NASWEXP26072`) | 2 |
| `_PJ` job, only the main booking exists | 62 |
| Main job, only a `_PJ` booking exists | 11 |
| No booking has those last 3 digits | 85 |

So the last-3-digit rule alone adds only 2 jobs.

## Current problems (caveman-review)

- `FreightExportBookingExpenseImportController.php:L577`: 🔴 bug: matching depends on prefix and year (`NF_EXDHK` → `NASEXP`, same year). Match on last 3 digits.
- `FreightExportBookingExpenseImportController.php:L562`: 🟡 risk: system `NASEXP26280-PJ3` never equals workbook `_PJ3`. Treat `-` as `_`.
- `FreightExportBookingExpenseImportController.php:L624`: 🟡 risk: with looser matching, two different jobs could merge silently into one booking. Refuse both.
- `FreightExportBookingExpenseImportController.php:L287`: 🟡 risk: preview takes 20 s and 156 MB. Lower server limits can fail it. `setReadDataOnly(true)`.

## Decision needed

**D1. What happens to the 62 `_PJ` jobs that have only a main booking?**

| Option | Effect |
|---|---|
| **(a) Default.** Keep them "not found" until the `_PJ` booking is created | No double entry is possible |
| (b) Add their lines to the main booking's expense | If the `_PJ` booking is created later and the file is uploaded again, the same lines are saved a second time. 3 of the 62 are skipped anyway: the main booking already has an expense |

## Phase 1 — Matching

- [x] Exact booking number first, then last 3 digits, ignoring prefix and year. Two bookings with the same digits: refused.
- [x] Only booking numbers ending in 5 digits (year + serial, plus suffix) take part, so `NAS/TB/RENATA/01/2026` never matches.
- [x] `_PJ` / `_PB` suffix must match; `-` equals `_`. (Changes if D1 = b.)

## Phase 2 — Duplicates

- [x] Refuse two different workbook jobs (year, serial, suffix) that land on one booking.
- [x] Keep current rules: one expense per booking, repeated line in the file saved once, locked re-check on import, safe to re-upload.

## Phase 3 — Speed

Dropped. `setReadDataOnly(true)` was tried on the real workbook: same cells, not faster.

## Phase 4 — Excel of rows not uploaded

- [x] `excel=1` on preview or import returns an `.xlsx` instead of JSON. Preview writes nothing.
- [x] One row per workbook row not uploaded: Sheet, Row, Job No, Date, Employee, Expense Head, Receiptable, Amount, Remarks, Status, Reason.

## Phase 5 — Verify

- [x] Update `tests/Feature/NasFreights/FreightExportBookingExpenseImportTest.php`: prefix and year differ, suffix match, ambiguous digits, two jobs on one booking, re-upload, Excel file.
- [x] Run the test file and Pint.
- [x] Run preview on the real workbook again and report the counts.

## Result on the real workbook (local DB, nothing saved)

157 new, 51 already have an expense, 159 not found, 1 invalid. 398 rows would be uploaded, 501 go to the Excel file.

- Gained: `800046` → `NASEXP25046` (check the year), `800072` → `NASWEXP26072`.
- Now refused: `800254` (1,356,595). Bookings `26254` and `NASEXP26254` both exist, and `26254` already has `FBE000053` (1,129,550). Check for a double booking.
