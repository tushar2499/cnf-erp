# 119 — NAS Freights import bill print: BDT column

Status: Implemented
Date: 2026-12-29
Module: NAS Freights
Related: `105-nas-freights-import-bill-print-by-mode.md`

## Goal

The import debit note shows the BDT amount of every charge line. On a foreign currency bill the last two columns, `Freight` and `BDT`, sit under one `Total` head.

## Review of the current print

`resources/views/nas-freights/freight-import-booking-bills/print.blade.php`

- L39: 🔴 bug: the grid has no BDT column. Add a sixth column.
- L315-320: 🔴 bug: only the bill currency amount prints. The line already stores `amount_bdt`; print that value and do not calculate it again in the view.
- L319: 🟡 risk: the `Total Freight` cell has no right border. Add `line` when the BDT column follows.
- L322-325: 🟡 risk: the filler row has four cells. Add a fifth, or the column line stops at the last charge.
- L39-45: 🟡 risk: heads and amounts do not wrap. A sixth column can push large amounts past the A4 width. Narrow the shipment and description columns and let heads wrap.
- L329-332: ❓ q: on a VAT bill the column adds up to the BDT total without VAT. See D2.

The controller needs no change. `printView()` already loads `items`.

## Layout

One more column inside the same box. Page margins (plan 030), fonts, borders and the totals block stay. The BDT cells align like the `Total Freight` cells.

```
| SHIPMENT DETAILS | CHARGE DETAILS                                               |
|                  | DESCRIPTION   | RATE       | QUANTITY |          TOTAL          |
| REF NO: ...      |               |            |          | FREIGHT    | BDT        |
|                  | OCEAN FREIGHT | $ 3,750.00 | 01       | $ 3,750.00 | 470,625.00 |
```

The `ui-ux-pro-max` search returned nothing print-specific (only a mobile table overflow rule), so the layout follows the current print.

## Phases

### Phase 1 — Column (no migration)

- [x] Six columns on a foreign currency bill: head `BDT`, `amount_bdt` per line, blank when zero
- [x] Right border on `Total Freight`, one more filler cell
- [x] New column widths, heads on one line, no amount cut off
- [x] `Total` head over `Freight` and `BDT` (asked during the build)

### Phase 2 — Verify

- [x] Tests in `FreightImportBookingBillTest`: a USD bill prints the `BDT` head and each line's BDT amount; a BDT bill keeps five columns
- [x] Run that test file and Pint
- [x] Print preview: the USD bill, and one with a very large amount and a long description, both fit A4

## Defaults to confirm

- **D1:** The column prints only on a foreign currency bill. On a BDT bill it would repeat `Total Freight`.
- **D2:** No BDT line for VAT is added. `Total Amount in BDT` still includes VAT, as today.
- **D3:** The head reads `BDT` and the values have no symbol, as in your sketch.
