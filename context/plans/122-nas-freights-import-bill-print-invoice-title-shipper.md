# 122 — NAS Freights import bill print: Invoice title and Shipper

Status: built and verified 2026-12-29. Q1: option A, confirmed by the user: `Shipper` shows only when the job has an Overseas Agent.

## Goal

1. The print is headed `INVOICE`, not `DEBIT NOTE`.
2. The print shows the shipper, which is the job's Overseas Agent.

## Review of the current print

`resources/views/nas-freights/freight-import-booking-bills/print.blade.php`

- L281: 🔴 bug: heading `DEBIT NOTE`. Use `INVOICE`.
- L7: 🔴 bug: tab title and suggested PDF file name `Debit Note — …`. Use `Invoice — …`.
- L176, L215: ❓ q: the `Shipper` row exists and reads `overseasAgent`, but is dropped when the job has none. See Q1.

The 14 print tests pass, including the Shipper row for Sea, Air and Road. In the local database, job `FIB-0002` (HBL `JSZH26002066`) has Overseas Agent `JANCO INTERNATIONAL FREIGHT (CHINA) LIMITED` and no saved bill. The screenshot therefore comes from other data, where that job most likely has no Overseas Agent. That database was not checked.

## Phases

### Phase 1 — Title (no migration)

- [x] `INVOICE` heading, `Invoice — {bill ref}` tab title, matching code comment
- [x] Update `assertSee('DEBIT NOTE')` in `tests/Feature/NasFreights/FreightImportBookingBillTest.php`
- [x] Run the print tests and Pint

### Phase 2 — Shipper (depends on Q1)

- [x] Option A: no code change; one test that a job without an Overseas Agent prints no `Shipper` row

## Question

**Q1:** What should happen when a job has no Overseas Agent?

- **A (recommended):** No code change. Select the Overseas Agent on the job and the row prints.
- **B:** Always print `SHIPPER:`, left blank when the job has none.
- **C:** Make Overseas Agent required on the import job form. An old job without one must select it at its next save.
