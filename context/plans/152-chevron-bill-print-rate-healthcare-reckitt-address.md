# 152 — Chevron bill print: full currency rate, Healthcare shipment reference, Reckitt job address

**Status:** built and tested on 2026-12-31 (phases 1-7), with the recommended answers to D1-D5. Both migrations ran on
the local database.

## What was asked

1. Every bill print that shows the currency rate must show the whole rate of the job, for example `124.1234`.
2. The Healthcare Group print must have the full "Shipment reference" block of the screenshot. Supplier, gross weight
   and chargeable weight are missing.
3. The Reckitt Benckiser print must show the address typed on the job, because one customer can have several addresses.

## Review of the current code

Print views are in `resources/views/chevron/cnf/bills/`.

- `print.blade.php:196`: 🔴 bug: rate cut to 2 decimals. Use the shared rate formatter.
- `formats/dbl-pharma.blade.php:154`: 🔴 bug: same.
- `formats/everest.blade.php:151`: 🔴 bug: same.
- `formats/healthcare-group.blade.php:156`: 🔴 bug: same.
- `formats/renata.blade.php:199`: 🔴 bug: same, through `$money`.
- `formats/smc.blade.php:186`: 🔴 bug: same.
- `formats/syngenta.blade.php:262`: 🔴 bug: same.
- `app/Services/Chevron/BillHeaderFields.php:283`: 🟡 risk: the header check on the bill form also cuts the rate to
  2 decimals, so it would differ from the print. Use the same formatter for the rate.
- `formats/nevian.blade.php:231`: already prints 4 decimals. No change.
- `formats/healthcare-group.blade.php:122`: 🔴 bug: no Supplier row.
- `formats/healthcare-group.blade.php:128`: 🔴 bug: BL No row has no B/L date. Gross Weight sits on the right of it,
  and there is no Chargeable Weight.
- `app/Models/Chevron/ChevronBill.php:152`: 🔴 bug for Reckitt: `partyAddress` takes the customer's address first, so
  the job's own address never prints when the customer has one.

A job stores the rate with 4 decimals. The job form lets more digits be typed, but they are not saved.

## Questions

| # | Question | Recommended |
|---|----------|-------------|
| D1 | How should the rate look? | At least 2 and at most 4 decimals: `124.1234`, `123.55`, `120.00` |
| D2 | A Chevron job has no chargeable weight field. Where does the value come from? | **A:** a new job field "Chargeable Weight" (needs a migration). **B:** print the label with a blank value. **C:** print the job's "B/L Weight Measurement" |
| D3 | Reckitt: what prints when the job has no address? | A partial job first takes its main job's address. Then the customer's address |
| D4 | Should other formats also print the job's address? | No. Reckitt only |
| D5 | The bill view page (not a print) also shows the rate with 2 decimals. Change it too? | No |

## Healthcare shipment reference, as it will print

The heading "Shipment reference." is centred above the block. The right-hand labels start in one column.

| Left label | Value | Right label | Value |
|---|---|---|---|
| Supplier: | job's supplier | Quantity: | pack quantity and unit |
| Name of Item: | goods name | | |
| BL No: | B/L No | Date: | B/L date |
| Gross Weight: | gross weight and unit | Chargeable Weight: | see D2 |
| Bill of entry No: | B/E No | Date: | B/E date |
| Invoice Number: | invoice number | Date: | invoice date |
| LC NO: | LC No | | |
| Invoice value: | `USD=` amount, then `RATE:` rate | Assessable value in BDT: | assessable value |
| Shpt arrived: | arrived date | Document received date: | original document received date |
| ETB: | ETB date | Delivery date: | delivery date |

- The screenshot spells "Chargeble" and "Delevery". The print uses the correct spelling.
- The `RATE:` box is on the current print and stays.
- A value the job does not have prints blank. Zero weight prints blank.

## Phase 1 — Full currency rate

- [x] One rate formatter, by the rule of D1.
- [x] Use it in the General, DBL Pharma, Everest, Healthcare, Renata, SMC and Syngenta prints.
- [x] Use it for the rate in the header check of the bill form.

## Phase 2 — Healthcare shipment reference

- [x] Rebuild the block with the rows of the table above. Long values wrap, nothing is cut.
- [x] Load the job's supplier for this print.
- [x] Add B/L date to the list of header fields, so the header check and the format guide show it.
- [x] Show the supplier in the header check for this format.

## Phase 3 — Chargeable weight (only if D2 is A)

- [x] Migration: `chargeable_weight` on the job. It uses the gross weight unit.
- [x] Input beside Gross Weight on the job create and edit page. Show it on the job view page.
- [x] A partial job takes the main job's value when its own is blank.
- [x] Add it to the header fields list and the Healthcare print.
- [x] Run the migration on the local database, after a yes.

The job imports do not fill this field.

## Phase 4 — Reckitt job address

- [x] Reckitt prints the job's address, by the rule of D3. The job's address is used only when the job is for the same
      party as the bill, as today. BIN and TIN stay under it.
- [x] The header check and the format guide say "Job form: Party Address" for Reckitt.
- [x] A long address wraps inside the box.

## Phase 5 — Tests and check

- [x] Tests: rate digits on each print that shows it, Healthcare rows, Reckitt address with and without a job address.
- [x] Run `BillPrintFormatTest`, `BillHeaderFieldsTest`, `BillFormatGuideTest`, `BillPrintZeroAmountTest` and
      `BillShipmentFieldsTest`.
- [x] Run Pint.
- [x] Look at the Healthcare and Reckitt prints with the longest real values.

## Phase 6 — Chargeable weight on each packing line

Asked on 2026-12-31: Phase 3 made one value for the job. It must be typed per line, like Gross Weight.

- [x] Migration: `chargeable_weight` on the job's packing lines.
- [x] Each packing line gets a "Chargeable Weight" box. "Add Line" adds it too.
- [x] The box at the top becomes "Total Chargeable Weight", the sum of the lines, not typed.
- [x] The job keeps the total, so the Healthcare print does not change.
- [x] The job view page lists it per line. A partial job copies the lines with it.
- [x] Tests: update the job line tests and the test schemas that build the packing table.
- [x] Run the migration on the local database, after a yes.

No job had a chargeable weight on 2026-12-31, so there is no saved value to move onto a line.

## Phase 7 — Bill Format Guide

Asked on 2026-12-31: every new change must be in the Bill Format Guide.

- [x] The sample bill has a rate with four decimals (`119.7534`), so the guide shows that a print keeps them all.
- [x] The guide lists Supplier, B.L Date and Chargeable Weight for Healthcare, and "Job form: Party Address" for Reckitt.
      These rows come from the header fields of phases 2 to 4.
- [x] Tests in `BillFormatGuideTest` for the rate, the Healthcare rows and the Reckitt address.

## Local data, seen on 2026-12-31

- No Healthcare or Reckitt customer has a Bill Format set in the local database. Their bills print as General unless
  the format is picked on the print page.
- No job of a Healthcare customer has a supplier. Of 255 such jobs, 42 have a gross weight.
- Of 162 Reckitt jobs, 21 have an address, and it is the same as the customer's.

## Result

- Chevron tests after phases 1-5: 1694 passed, 11 failed. The same 11 failed before the change.
- Chevron and audit tests after Phase 6: 1766 passed, 12 failed. They are the same 11 and the audit model coverage
  test, which lists models of other work.
- `BillFormatGuideTest` after Phase 7: 10 passed.
- Healthcare and Reckitt prints and the job form were rendered and looked at with the longest real values.
- Healthcare rows now sit on the first line of a value that wraps. This was not in the plan.

## Still open

- The job form has no "B/L Date" box, and no job in the local database has one. The "Date" beside "BL No" on the
  Healthcare print is blank until such a box is added.
- The Nevian print has a blank "Chargable Weight" line. It does not read the new field.
- The job print page does not show the chargeable weight.

