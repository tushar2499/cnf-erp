# 098 Chevron PADMA bill print: read the shipment values from the job

Status: Implemented and tested; browser check open
Date: 2026-12-28
Module: chevron

Related: [053 General bill print values from job](053-chevron-general-bill-print-values-from-job.md), [035 bill print formats](035-chevron-customer-bill-print-formats.md).

## Request

The PADMA bill print leaves the shipment box blank (P/O No, Mate Code, Quantity, Weight, MAWB. B.L No, B.E No, B.E Date, Invoice No, Invoice Date). Show the values of the job there.

## Review of the code

- `app/Services/Chevron/BillHeaderFields.php:L43-L46`: 🔴 bug: `FORMAT_FROM_JOB` has no `padma`, so the print shows only the bill's saved copy and a value typed on the job after billing never prints. Add `padma`.
- `app/Services/Chevron/BillHeaderFields.php:L236-L246`: 🟡 risk: the value kind is looked up in `FROM_JOB`, which has no `quantity` or `be_date`, and adding them there would change General. Keep the kinds apart from General's column list, and move `quantity_unit` with the quantity.
- `resources/views/chevron/cnf/bills/formats/padma.blade.php:L142-L177`: 🔵 nit: the view reads `$bill` only. No change to it; change the values passed in.

## Design

PADMA print only: **the job's value when the job has one, else the bill's saved value.** Nothing is saved.

| Print label | Job column |
|---|---|
| P/O No | `po_no` |
| Mate Code | `mate_code` |
| Quantity | `pack_quantity`, `pack_unit` |
| Weight | `gross_weight`, `gross_weight_unit` |
| MAWB. B.L No | `bl_no`, else `mbl_mawb_no` |
| B.E No | `be_no` |
| B.E Date | `be_date` |
| Invoice No | `invoice_no` |
| Invoice Date | `invoice_date` |

Not changed: Description of Goods, L.C No, Assessable Value, Remarks, every amount, the layout, General and the other formats. The print header check on the bill form follows the same rule by itself.

A value that is blank on both the job and the bill stays blank. The `ui-ux-pro-max` search returned only screen guidance, so keeping the layout as it is rests on general judgment.

## What the data holds

Local database, 2026-12-28, 412 jobs of the PADMA companies. The bill in the screenshot is not in this database.

| Value | Jobs that hold it |
|---|---|
| P/O No | 0 |
| Mate Code | 0 |
| Gross Weight | 35 |
| B/L No (MBL/MAWB No: 0) | 43 |
| Pack Quantity | 50 |
| B.E Date, Invoice Date | 54 each |
| Invoice No | 57 |
| HBL/HAWB No | 61, of which 53 have no B/L No |
| B.E No | 67 |

On 23 of 350 saved PADMA bills the job's B.E No is written differently from the bill's, and the job's would print.

## Decision

| # | Question | Decided 2026-12-28 |
|---|---|---|
| D1 | When the job has no B/L No and no MBL/MAWB No, print its HBL/HAWB No in the MAWB. B.L No row? | Yes |

## Progress checklist

### Phase 1: baseline

- [x] Run the Chevron bill tests before any change and note what already fails

### Phase 2: print

- [x] `BillHeaderFields`: PADMA takes the columns above from the job
- [x] D1, if agreed: HBL/HAWB No as the last choice for MAWB. B.L No

### Phase 3: tests and checks

- [x] Tests: job value wins; bill value prints when the job is blank; quantity and weight bring their units; other formats print as before; printing saves nothing
- [x] Run Pint and the bill tests; compare with the first run
- [ ] Browser check of a PADMA print

### Test results (2026-12-28)

Chevron bill tests: the same 13 fail before and after this work. 1030 passed before, 1038 after (8 new in `BillPadmaPrintJobValuesTest`).
