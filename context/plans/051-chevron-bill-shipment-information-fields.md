# 051 Chevron bill: OPC/IV/BC/IC and HS Code; B/L No and container count from the job

Status: In progress. Code and tests done; the local migration and the browser check are open
Date: 2026-12-20
Module: chevron

Related: [035 bill print formats](035-chevron-customer-bill-print-formats.md), [040 print header check](040-chevron-bill-form-print-header-check.md).

## Request

Add entry fields for "Bill of Lading No", "OPC/IV/BC/IC", "No of Cont." and "HS Code" to the Bill Information card of the bill create and edit page.

Decided on 2026-12-20: Bill of Lading No and No. of Cont. come from the job, so the bill has **no input** for them. Only HS Code and OPC/IV/BC/IC are added on the bill. A first build also put B/L No and No. of Cont. inputs on the bill; that was wrong and was removed the same day.

## Where each value comes from

| Field | Job form | Bill form |
|---|---|---|
| Bill of Lading No | New "B/L No" input | No input. Copied from the job when the job is chosen, as before |
| No. of Cont. | Existing "No of Container" input | No input. The prints read it from the job, as before |
| OPC/IV/BC/IC | Not added | Typed on the bill |
| HS Code | Not added | Typed on the bill |

A bill saved before its job had a B/L No keeps it empty: the bill holds its own copy, and saving the job does not update it. The container count is read from the job at print time, so a change on the job reaches old bills.

## State before the change

| Field | Stored | On the bill form | On the prints |
|---|---|---|---|
| Bill of Lading No | `chevron_bills.bl_no`, copied from `chevron_jobs.bl_no`. The job form had no input for it; only the Excel job imports filled it | Hidden input | All prints |
| OPC/IV/BC/IC | Nowhere | None | Box in Beximco and Nuvista, always empty |
| No. of Cont. | `chevron_jobs.no_of_container`, entered on the job form (Container & Freight) | None | BAT, Beximco, Nuvista, Syngenta, read from the job |
| HS Code | Nowhere | None | Box in Beximco and Nuvista, always empty |

## Review of the code before the change

Format of the `caveman-review` skill: place, problem, fix.

- `resources/views/chevron/cnf/jobs/create.blade.php:L576`: 🟡 risk: no `bl_no` input, so a job made on the form gives the bill no B/L No. Add it beside HBL/HAWB No and MBL/MAWB No.
- `app/Http/Requests/Chevron/Job/StoreJobRequest.php:L20` and `UpdateJobRequest.php`: 🟡 risk: the controller saves every posted field and there is no rule for `bl_no`. Add `nullable|string|max:255`.
- `resources/views/chevron/cnf/bills/formats/beximco.blade.php:L151`, `L165`: 🟡 risk: OPC/IV/BC/IC and HS CODE boxes are hard-coded empty. Print the new columns.
- `resources/views/chevron/cnf/bills/formats/nuvista.blade.php:L154`, `L168`: 🟡 risk: same. Same fix.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L174`: 🔵 nit: the print header block would say "Not on the job form." for OPC/IV/BC/IC and HS Code. Show "Bill Information: HS Code" and the like.

## Design

### Data

One migration adds two nullable string columns to `chevron_bills` after `bl_date`: `opc_iv_bc_ic`, `hs_code`. `bl_no` already exists on both `chevron_bills` and `chevron_jobs`. No old row is changed.

### Job form

One optional input, "B/L No" (`bl_no`, placeholder "e.g. MAEU123456789", `maxlength="255"`), beside HBL/HAWB No and MBL/MAWB No. It is filled on edit, so a value from an Excel import shows and stays. The job view page shows it. The job print does not change.

### Bill form

One new row in Bill Information, between the first row and Remarks. Each input is written out plainly, with a visible label and an example placeholder.

```
| Bill Type    | Bill Date | Billing Case | Quantity Remark |
| OPC/IV/BC/IC             | HS Code                        |
| Remarks                                                   |
```

| Label | Name / id | Placeholder |
|---|---|---|
| OPC/IV/BC/IC | `opc_iv_bc_ic` / `opcIvBcIc` | e.g. OPC, IV, BC or IC number |
| HS Code | `hs_code` / `hsCode` | e.g. 3004.90.99 |

Both are optional, `maxlength="255"`, and keep their value after a failed save.

### Prints and view page

- Beximco and Nuvista: fill the existing OPC/IV/BC/IC and HS CODE boxes, and correct the comment at the top that says the system has no data for them.
- General and the other formats: no new row and no new label.
- Bill view page: add OPC/IV/BC/IC and HS Code to Job Particulars (B/L No is already there).

Checked on 2026-12-20 against the 13 Excel sheets; no sheet has one of these boxes that its print leaves out:

| Value | Prints with the box |
|---|---|
| Bill of Lading No | All 13 customer formats and General |
| No. of Cont. | BAT, Beximco, Nuvista, Syngenta |
| OPC/IV/BC/IC, HS Code | Beximco, Nuvista |

In the local data on 2026-12-20, no job (of 4894) has a container count, so that box prints empty on every saved bill until the count is typed on the job.

### Print header check (plan 040)

`BillHeaderFields` gets `opc_iv_bc_ic` and `hs_code` (printed by Beximco and Nuvista), placed after the General fields, with a new `form_label` entry that gives the "Bill Information: …" text. `bl_no` gets the job label "B/L No". `no_of_container` stays a job field.

## Decisions

| # | Decision | Built as |
|---|---|---|
| D1 | What OPC/IV/BC/IC holds | One free text field, printed as typed (default) |
| D2 | Several HS codes | One text field, typed with commas (default) |
| D3 | General print and the other formats | No new rows (default) |
| D4 | Header check while typing | No live update; it shows the new value after saving (default) |
| D5 | B/L No and No. of Cont. | From the job only, no input on the bill (decided by the user) |
| D6 | HS Code and OPC/IV/BC/IC | On the bill only (decided by the user) |
| D7 | B/L No on the job | Optional input and view page; no B/L date input, job print unchanged (default) |
| D8 | MBL/MAWB | `bl_ref` still comes from the job and prints after the slash (default) |

Added beyond the request, so the entries are visible and safe: the job form input, the print boxes, the view page fields, the header check rows and the length rules.

## Progress checklist

### Phase 1: data

- [x] Run the job and bill tests before any change and note what already fails
- [x] Create the migration for the two bill columns
- [ ] Ask, then run the migration on the local database
- [x] `ChevronBill`: add the two columns to `$fillable`

### Phase 2: job form

- [x] `jobs/create.blade.php`: add the "B/L No" input
- [x] `StoreJobRequest` and `UpdateJobRequest`: add the `bl_no` rule
- [x] `jobs/show.blade.php`: show B/L No

### Phase 3: bill form and save

- [x] `bills/create.blade.php`: add the row with the two inputs
- [x] `BillController`: add the two columns to `prepareData`
- [x] `StoreBillRequest`: add rules and attribute names for the two fields

### Phase 4: prints, view and header check

- [x] Beximco and Nuvista: fill the two boxes and update the top comment
- [x] `bills/show.blade.php`: add the two fields
- [x] `BillHeaderFields`: two new fields, `form_label` and the B/L job label
- [x] `_scripts.blade.php`: `headerWhere` uses `form_label`

### Phase 5: tests and checks

- [x] Add the two columns to the hand-made `chevron_bills` tables of the tests that save or read a bill
- [x] Job tests: create and edit save B/L No; the view page shows it; over 255 characters is rejected
- [x] Bill form tests: the two inputs appear once; no container input; B/L No stays hidden; create and edit save the two values; over 255 characters is rejected
- [x] Print tests: Beximco and Nuvista show OPC and HS Code; General shows neither
- [x] Print test: each of the 14 prints shows B/L No, and the other values only where its sheet has the box
- [x] `BillHeaderFieldsTest`: the list has 29 fields and agrees with the views
- [x] Run Pint and the job and bill tests; compare with the first run
- [ ] Browser check: job with a B/L No, new bill from it, type HS Code and OPC, save, edit, view, print Beximco

### Test results (2026-12-20)

Chevron, accounting and audit tests: 20 failed before the change and the same 20 fail after it, none of them from this work (1540 tests before, 1550 after).
