# 053 Chevron General bill print: read the header values from the job

Status: Implemented and verified
Date: 2026-12-20
Module: chevron

Related: [035 bill print formats](035-chevron-customer-bill-print-formats.md), [040 print header check](040-chevron-bill-form-print-header-check.md), [051 shipment information fields](051-chevron-bill-shipment-information-fields.md).

## Request

The General bill print leaves much of its information blank. Show these values properly:

| Print label | Source asked for |
|---|---|
| P/O No | Job (`po_no`) |
| Mate Code | Job (`mate_code`) |
| Weight | Job, total gross weight (`gross_weight`, `gross_weight_unit`) |
| MAWB. B.L No | Job (`bl_no`, then `mbl_mawb_no` after the slash) |
| B.E No | Job (`be_no`) |
| ETB Date | Job (`etb_date`) |
| Delivery Date | Job (`delivery_date`) |
| Invoice No | Job (`invoice_no`) |
| Invoice Date | Job (`invoice_date`) |
| Invoice Value | Job (`invoice_value_1`) |
| Invoice Value BDT | Job (`invoice_value_2`) |
| Remarks | Bill (`remarks`) |

## Why the values are blank

1. **The bill keeps its own copy.** The values are copied into hidden inputs when the job is chosen. A value typed on the job after the bill is saved never reaches the print. ETB Date and Remarks already work as asked.
2. **Most values were never entered.** This is the larger cause, and no code change fixes it.

Local database, 2026-12-20, 4350 bills and 4894 jobs:

| Value | Bills that print it now | Bills that would print it after this plan | Jobs that hold it |
|---|---|---|---|
| P/O No | 0 | 0 | 0 |
| Mate Code | 0 | 0 | 0 |
| ETB Date | 3 | 3 | 4 |
| Weight | 363 | 369 | 596 |
| MAWB. B.L No | 3229 | 3229 | 366 |
| B.E No | 4240 | 4240 | 866 |
| Delivery Date | 301 | 303 | 488 |
| Invoice No | 587 | 591 | 692 |
| Invoice Date | 564 | 568 | 679 |
| Invoice Value | 329 | 335 | 549 |
| Invoice Value BDT | 329 | 335 | 549 |

The job form already has an input for every one of these values (Gross Weight through the packing lines). What the change buys: once a value is typed on a job, its General bills print it without being saved again.

## Review of the code

Format of the `caveman-review` skill: place, problem, fix.

- `resources/views/chevron/cnf/bills/print.blade.php:L197-L232`: 🔴 bug: P/O, Mate Code, Weight, B/L, B.E No, Delivery Date and the invoice fields read the bill's copy, so a later job entry never prints. Give the view a bill filled from the job.
- `app/Http/Controllers/Chevron/BillController.php:L318-L335`: 🔵 nit: the place to fill it, for General only. The view stays as it is.
- `resources/views/chevron/cnf/bills/_job-panel.blade.php:L8-L32`: 🟡 risk: these values are hidden inputs, so the user cannot correct a bill's copy by hand. The job is the only place to fix them, which is why it should win.
- `app/Services/Chevron/BillHeaderFields.php:L109-L144`: 🟡 risk: the print header block on the bill form would still report the bill's copy and say "Select the job again to load it". Apply the same rule there for General customers.
- `app/Services/Chevron/BillHeaderFields.php:L66-L94`: 🔵 nit: `copyFromJob()` already maps every job column to its bill column. Reuse it; write no second mapping.

## Design

### Rule

General print only: **the job's value when the job has one, else the bill's saved value.**

The fallback is required. 3034 bills hold a B/L No that their job does not (imported bills), so reading the job alone would blank them. B.E No has the same problem.

### Code

One method on `BillHeaderFields`, next to `copyFromJob()`:

```php
/** The bill columns the General print takes from the job when the job has a value. */
private const FROM_JOB = [
    'po_no', 'mate_code', 'gross_weight', 'bl_no', 'bl_ref', 'be_no',
    'delivery_date', 'invoice_no', 'invoice_date', 'invoice_value', 'invoice_value_bdt',
];

public static function withJobValues(ChevronBill $bill, ?ChevronJob $job): ChevronBill
```

- Returns a clone of the bill and saves nothing.
- A blank job value (empty text, no date, number 0) keeps the bill's value.
- Weight taken from the job brings the job's weight unit with it.
- `BillController::print` passes the clone to the view when the print on screen is General.
- `BillHeaderFields::check` uses it when the customer's format is General.

### Print layout

No new row, label or style. A value that is blank on both stays blank: no dash, no "N/A" on a paper bill. A saved weight of `0.000` printed as "0.00 KG" (9 bills), so the Weight cell in `print.blade.php` now prints only a weight above 0. The longest job value in these fields is 33 characters and fits the cell.

The `ui-ux-pro-max` search (two queries) returned only screen and mobile guidance, with no verified match for a printed bill, so the layout points above are general judgment.

## Consequences

| What changes | Count (local, 2026-12-20) |
|---|---|
| B.E No prints the job's form, for example `C-826105` in place of `826105` | 365 bills |
| B.E No prints a really different number | 18 bills |
| MAWB. B.L No differs between job and bill | 31 bills |
| Invoice No differs between job and bill | 10 bills |

- Editing a job changes the General print of its old bills, posted ones too. No money, voucher or saved bill row changes.
- Commission is worked out from the bill's saved Invoice Value BDT. If a job's value is changed later, the print shows the new value beside the old commission. No bill differs today.

## Decisions

| # | Decision | Built as |
|---|---|---|
| D1 | Which prints | General only; the 13 customer formats are not touched (default) |
| D2 | Job blank, bill filled | Print the bill's value (default) |
| D3 | B.E Date | Not in the request, stays from the bill; 13 bills have a different date on the job (default) |
| D4 | Quantity, L.C No, Description of Goods | Not in the request, stay from the bill (default) |
| D5 | Bill view page and bill form inputs | Not changed (default) |

Out of scope: filling P/O No, Mate Code or ETB Date in bulk from Excel files.

## Progress checklist

### Phase 1: baseline

- [x] Run the Chevron bill tests before any change and note what already fails

### Phase 2: print

- [x] `BillHeaderFields`: add `FROM_JOB` and `withJobValues()`
- [x] `BillController::print`: use it for the General print

### Phase 3: header check on the bill form

- [x] `BillHeaderFields::check`: same rule when the customer's format is General

### Phase 4: tests and checks

- [x] New test `BillGeneralPrintJobValuesTest`: job value wins; bill value prints when the job is blank; job weight brings its unit; B/L and MBL/MAWB both print; Remarks come from the bill; a customer format prints as before; printing saves nothing
- [x] `BillHeaderFieldsTest`: cases that expect the bill's copy get a customer with a non-General format; add the General cases
- [x] Run Pint and the bill tests; compare with the first run
- [x] Browser check: headless screenshot of the General print of local bills 3353 and 4019, saved without weight and invoice value that their jobs hold. No local job has a P/O No; the test covers it

### Test results (2026-12-20)

Chevron, accounting and activity log tests: the same 20 fail before and after this work, none from it.
