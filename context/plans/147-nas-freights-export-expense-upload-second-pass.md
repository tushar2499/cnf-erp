# 147 — Export job expense upload: second pass on the accounts workbook

**Module:** NAS Freights, export job expense Excel import (API)
**Status:** Implemented and verified 2026-12-30 with the default of D1, D2 and D3.

Related: `123-nas-freights-export-expense-import-match-last-three-digits.md`, `144-nas-freights-export-booking-job-number.md`.

## Request

1. Upload options in `routes/api.php` for `2026 11 25 FOB INQUIRY_JOB LIST - EXPORT.xlsx`, with preview and import as per convention.
2. Review with `caveman-review`.

The workbook has one sheet, `Job_Exp_Statement`: job expense lines.

## The API already exists (no new route)

| Step | Call |
|---|---|
| Preview (saves nothing) | `POST /api/nas-freights/freight-export-booking-expenses/import/preview` |
| Import | `POST /api/nas-freights/freight-export-booking-expenses/import` |

- Body: form-data, `file`. Optional `excel=1` returns the rows not uploaded as `.xlsx`.
- Routes: `routes/api.php` lines 72-73.
- Code: `app/Http/Controllers/Api/NasFreights/FreightExportBookingExpenseImportController.php`.
- Plan 123 prints this URL without `nas-freights`. Use the one above.

## Preview on the real workbook (local DB, 2026-12-30, nothing saved)

899 rows, 368 jobs.

| Result | Jobs |
|---|---|
| New | 158 (401 lines, 58,696,438.29) |
| Already have an expense | 51 |
| Booking not found | 158 |
| Invalid | 1 |

- The import would also create 9 expense heads and 1 employee.
- Since plan 144 every matched job (210) matches on the exact number.
- Invalid: `NF_EXDHK-2026-800011`, row 82 has no amount. Fix it in the workbook.
- Not found: 62 are `_PJ` jobs with only a main booking, 11 are main jobs with only a `_PJ` booking, 85 have no booking with that number. Plan 123 D1 (keep them "not found") still applies.

## Review (caveman-review)

- `FreightExportBookingExpenseImportController.php:L880-882`: 🟡 risk: a job with an expense is skipped whole and totals are never compared. 12 of 51 differ (`800144`: file 4,775,146.04, saved 27,200). Show both totals.
- `FreightExportBookingExpenseImportController.php:L58-79`: ❓ q: column `Complition` is not read. 110 of the 401 uploadable lines are `PENDING` and would be saved as `Approved`. Intended?
- `FreightExportBookingExpenseImportController.php:L396-400`: 🟡 risk: every column of 21,667 rows is loaded and calculated. Preview takes 30 s and 156 MB; a 30 s server limit stops it. Load only the mapped columns (loading A to L alone took 6 s).

**Security.** The import routes have no login: anyone who can reach the server can call them and write expenses, heads and employees in bulk, and the records carry no creator. The comment at `routes/api.php` line 25 still says a super user login is required. `import.auth` was removed on 2026-12-14 on request (plan 046, decision D8, still open).

## Decisions

| # | Question | Default | Other choice |
|---|---|---|---|
| D1 | `PENDING` lines | Upload them, as now | Hold the whole job while any line is `PENDING`. Holding single lines would lose them, because a job takes one expense only. |
| D2 | Jobs whose total differs from the saved expense | Report only; you correct them by hand | Add the missing lines to the saved expense. A line typed by hand with other wording would be saved twice. |
| D3 | Login on these two routes | Leave off, as now | Turn `import.auth` on (recommended for a server reachable from the internet). |

## Phase 1 — Report differing totals

- [x] 1.1 An existing job carries file total, saved total and difference in preview and in `skipped.existing`; summary counts them.
- [x] 1.2 The `excel=1` workbook gives these rows their own status and shows both totals.

## Phase 2 — Speed

- [x] 2.1 Calculate only the formulas in the columns read. The whole sheet is still loaded: loading takes 4 s, calculating every formula took 23 s. A column filter was dropped, because a formula pointing at a skipped column would give a wrong value.
- [x] 2.2 Preview counts and amount on the real workbook stay the same as above.

## Phase 3 — Chosen options only

Not done: D1 and D3 kept their defaults.

- [ ] 3.1 D1 other choice: read `Complition`; a job with a `PENDING` line is not saved and goes to the Excel file.
- [ ] 3.2 D3 other choice: add `import.auth` to the two routes and correct the comment in `routes/api.php`.

## Phase 4 — Verify

- [x] 4.1 Extend `tests/Feature/NasFreights/FreightExportBookingExpenseImportTest.php` for the changes above.
- [x] 4.2 Run the test file and Pint.
- [x] 4.3 Run preview on the real workbook and report the counts and time.

## Result

- Test file: 27 pass. Pint passed.
- Preview on the real workbook (local DB, nothing saved): same counts as above, 12 of the 51 existing jobs marked as differing, 4 s and 114 MB (before: 30 s and 156 MB).

## Not included

- Database changes.
- Creating the missing bookings. The workbook holds expense lines, not booking details.
