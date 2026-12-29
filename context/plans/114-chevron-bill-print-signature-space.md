# 114 — More signature space on every Chevron bill print

Status: Implemented and verified 2026-12-29
Date: 2026-12-29
Module: Chevron (C&F Bills, print)
Related: `035-chevron-customer-bill-print-formats.md`, `089-chevron-bill-print-common-page-setup.md`

## 1. Goal

Every print of `BillController::print()` leaves enough blank space to sign and stamp, and the signature block looks the same and professional on all 16 prints.

## 2. Current state

Blank space above the signature, as it comes out on paper (approximate):

| Print | Space | Signature line |
|---|---|---|
| General | 8 mm | Yes |
| DBL, Healthcare | 9 mm | Yes |
| Nevian | 9 mm | Yes |
| SMC | 13 mm | Yes |
| Aristopharma, Dhaka Ice Cream, Radiant | 14 mm | Yes |
| Syngenta (boxed) | 14 mm | Box |
| Beximco, Nuvista | 16 mm, stacked twice | No |
| Reckitt | 16 mm | Yes |
| Renata, Padma | 19 mm | Yes |
| Everest | 19 mm | No |
| BAT | None: the names follow the labels directly | No |

## 3. Design

- **Space:** 25 mm of blank paper above the signature line, on every print. The number is kept once, in `formats/_base.blade.php`, as a CSS variable `--sign-space`, corrected for each sheet's scale. Each format uses it in its own signature block.
- **Line:** every signatory has a thin line above the label. This adds lines to Beximco, Nuvista, Everest and BAT.
- **BAT:** order becomes space, line, `CHECKED BY` / `FOR CHEVRON LINES (C&F) LTD.`, name, designation.
- **Syngenta:** keeps its box; only the blank area grows.
- **Page break:** the signature block never splits across two pages.
- **Words and positions:** unchanged, except D2 and D3.

## 4. Decisions (defaults, change before the build)

| # | Default | Other choice |
|---|---|---|
| D1 | 25 mm of signing space. | 20 mm or 30 mm |
| D2 | Beximco and Nuvista: `CHECKED BY` on the left and `FOR CHEVRON LINES` on the right, in one row, like the other prints. Stacked, they would take 50 mm. | Keep them stacked |
| D3 | General: `Prepared By` becomes `PREPARED BY`, so both labels use capitals. | Leave as it is |
| D4 | No new signatory is added to any print. | Add `PREPARED BY` to the prints that do not have it |

Money receipt, job and expense prints are not touched.

## 5. Risks

- Each print gets up to 17 mm taller. A bill that just fits one page can move the signature block to a second page.

## 6. Progress checklist

### Phase 1 — Tests first (`tests/Feature/Chevron/BillPrintFormatTest.php`)
- [x] Test: each of the 16 prints sets the signature space from `_base`, 25 mm on paper
- [x] Test: each of the 16 prints has its signature block using that space

### Phase 2 — Base
- [x] Add `--sign-space` and the no-split rule to `_base`, update its comment

### Phase 3 — Formats that already have a line
- [x] General
- [x] aristopharma, dhaka-ice-cream, radiant, reckitt, renata, smc
- [x] dbl-pharma, healthcare-group, padma, nevian

### Phase 4 — Formats that change shape
- [x] everest (add lines)
- [x] beximco, nuvista (add lines, D2)
- [x] bat (add space and lines)
- [x] syngenta (taller box)

### Phase 5 — Verify
- [x] Run `BillPrintFormatTest` and `BillFormatGuideTest`
- [x] PDF of each of the 16 prints: space and lines correct, block not split, note any new second page
- [x] Pint on the changed test file; update the status here and in `README.md`

## 7. Result (2026-12-29)

- Space above the line, measured on the PDFs: 25 to 29 mm on the line prints, 33 mm on BAT (label rows add a little to the 25 mm).
- Every print has its lines; no signature block is split.
- A typical bill (14 lines) forced into Nevian now takes 2 pages: page 2 holds only the signature block.
- A 71-line bill forced into DBL, Healthcare or Reckitt now takes 3 pages: page 3 holds only the signatures.
- All other page counts are unchanged. "Forced" means a local bill printed in a format its customer does not use.
