# 127 Chevron SMC bill print: the commission line starts at the left

Status: built and tested 2026-12-29; browser check open.
Date: 2026-12-29
Module: Chevron
Related: `126-chevron-smc-print-miscellaneous-last.md`

## Request

On the SMC bill print, the lines under `MISCELLENEOUS` must start at the left, like all other lines.

## Findings

- `resources/views/chevron/cnf/bills/formats/smc.blade.php:L106`: 🔴 bug: `.commission td.pl` has `text-align: center`, so the `AGENCY COMMISSION` label prints in the middle. Change it to `left`.
- The other lines under `MISCELLENEOUS` already start at the left. Only the commission line is different.

## Result

```
MISCELLENEOUS
AGENCY COMMISSION @ 0.18% ON INVOICE VALUE      [ 6,066,138.76 ]      10,919.05
```

The label starts at the same point as the other lines. The box with the base value and the amount stay where they are.

## Scope

SMC print view only. No database change, no migration, no change to totals.

## Open question

The `ARISTOPHARMA`, `Dhaka Ice Cream` and `Renata` prints also centre the commission label. Should they start at the
left too? This plan does not change them.

## Phase 1: print view

- [x] 1.1 Align the commission label to the left

## Phase 2: verify

- [x] 2.1 Add a test in `tests/Feature/Chevron/BillPrintFormatTest.php` for the left aligned commission label
- [x] 2.2 Run `BillPrintFormatTest` and `BillFormatGuideTest`
- [x] 2.3 Run Pint
- [ ] 2.4 Browser check of an SMC print with a commission

## Verification

`BillPrintFormatTest` and `BillFormatGuideTest`: 414 passed. Pint passed. The new test failed before the view change.
