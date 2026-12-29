# 106: Beximco bill print says the container size in "No. of Cont."

Status: Implemented
Date: 2026-12-29
Module: Chevron
Related: `035-chevron-customer-bill-print-formats.md`, `093-chevron-bat-container-wise-charges.md`

## Problem

The Beximco print shows only a number in `No. of Cont.` (`1`). It must say the containers with their size: `1X40'`.

## Rule

- Beximco print only.
- Source of the sizes, first one that answers:
  1. The job's container lines (the number the cargo type name starts with: `20GP`, `40HC`, `40'HQ`, `40RF`).
  2. The load note of the job's own Pack Unit (`PLTS-1X40,FCL.`, `PKGS-1X20/1X40,FCL.`). Imported jobs hold the size
     only there.
- The note is not used when the job states a container count that differs from the note's total.
- One size prints `1X40'`. Several sizes print smallest first: `2X20' + 1X40'`. Dry and reefer of one size are added
  together.
- No size known: unchanged. The count, else the text typed on the job, else `LCL`, else blank.
- Display only. No migration. Saved data, the `QUANTITY` row and the other bill formats are not changed.

## Progress checklist

### Phase 1: change the print

- [x] Add `ChevronJob::containersBySize()`.
- [x] Use it in the `No. of Cont.` row of `formats/beximco.blade.php`.

### Phase 2: verify

- [x] Add size cases to the Beximco container test in `BillPrintFormatTest`.
- [x] Teach `BillHeaderFieldsTest` that the new method reads `no_of_container`.
- [x] Run both test files and Pint.

## Not covered

- A job with a count but no size in a container line or Pack Unit still prints the number only. Pick the cargo type
  (for example `40GP`) on the job's container line.
- The header check of the bill form still reports `No. of Containers` as empty when only the Pack Unit note holds it.
