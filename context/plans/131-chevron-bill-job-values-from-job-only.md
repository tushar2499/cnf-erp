# 131 — Chevron bills: job values come only from the job

Status: Built and verified 2026-12-30; local migrations open
Date: 2026-12-30
Module: Chevron
Related: [040](040-chevron-bill-form-print-header-check.md), [043](043-chevron-bill-remove-job-and-party-columns.md), [094](094-chevron-part-job-bill-values-from-parent.md), [098](098-chevron-padma-bill-print-values-from-job.md). Replaces the rule of 053 and 098 that the bill's saved value prints when the job has none.

## Goal

A bill keeps its own copy of the job's values. When the job is edited, the copy stays old and still prints. The copy goes away: the 23 columns are removed from `chevron_bills`, and the bill reads these values from its job through `job_id` everywhere.

## Columns to remove from `chevron_bills`

| Bill column | Read from `chevron_jobs` |
|---|---|
| `goods_description` | `goods_name` |
| `quantity`, `quantity_unit` | `pack_quantity`, `pack_unit` |
| `lc_ref` | `lca_no` |
| `invoice_ref` | `hbi_hawb_no` |
| `bl_ref` | `mbl_mawb_no` |
| `invoice_value`, `invoice_value_bdt` | `invoice_value_1`, `invoice_value_2` |
| `mate_code`, `po_no`, `gross_weight`, `gross_weight_unit`, `lc_no`, `be_no`, `be_date`, `invoice_no`, `invoice_date`, `currency_type`, `currency_rate`, `assessable_value`, `bl_no`, `bl_date`, `delivery_date` | same name |

These stay, because they belong to the bill: `job_id`, `customer_id` (who is billed), `quantity_remark`, `opc_iv_bc_ic`, `hs_code`, `remarks`, and the number, commission, VAT, total, advance and due columns.

## Local data

- 4,509 bills. Every bill has a job.
- 4,053 bills print a value that their job does not have (B/E, L/C, B/L, goods, invoice). The uploads wrote it only on the bill. If the columns are dropped as they are, these print blank.
- So blank job fields are filled from the bills first (3,074 jobs). Checked on all bills: none loses a real value. A `0` that stood for "nothing" becomes blank on 305 bills.
- 236 bills print the job's value where the bill's copy was different. About half of these differ only in spaces, dashes or the `C-` of a B/E number.

## Code review

- `BillController.php` L1129-1156: 🔴 bug: `prepareData()` saves the job's values into the bill. Remove them.
- `BillController.php` L1101-1102: 🔴 bug: the commission base comes from the browser. Read it from the job.
- `BillController.php` L534-535: 🟡 risk: the commission suggestion takes the values from the request. Read them from the job.
- `BillController.php` L121, `bills/index.blade.php` L294-303: 🟡 risk: the list shows, searches and sorts the bill's copy. Use the job.
- `bills/_job-panel.blade.php` L8-32: 🔴 bug: the edit form posts the old copy back on every save. Remove the hidden inputs.
- `BillHeaderFields.php` `withJobValues()`: 🔴 bug: most formats print the bill's copy, and General does when the job is blank. Print the job only.
- `ChevronBill.php` L269: 🟡 risk: `commissionLimit()` guesses minimum or maximum by comparing the commission with the job's value, so a later job edit would print a wrong label. Use the saved mode only.
- `BillStatementImportController.php` L554, `BillDetailNewBillRules.php` L311: 🔴 bug: the uploads write the paper values only on the bill. Put them in the job.

UI (`ui-ux-pro-max`): the search had no match for read-only values. From its rule list, `read-only-distinction` applies: the job's values stay plain text in the print header block of the bill form, not disabled inputs. No layout changes.

## Decisions

- D1. The job's value always prints. Blank on the job prints blank. A partial job's blank value still comes from its main job (094).
- D2. The fill writes only blank job fields and never changes a filled one. It takes the C&F bill first, else the oldest bill with a value. A `0` is not copied. A partial job is not filled when its main job already gives the same value. A job B/E No without a digit (`C`, `C-`) counts as blank and takes the bill's number; this is 3 jobs.
- D3. A saved commission and total do not change when the job changes. They are worked out again when the bill is opened and saved.
- D4. The removed values are kept in one table, `chevron_fix_131`, only so the migration can be rolled back. The application never reads it.
- D5. An upload fills blank job fields only.

## Known effects

- 49 BAT bills on 24 jobs hold a bank DC number as L/C No (`DC BD1184037`), while the job holds the L/C number (`285926011302`). The job's number will print.
- Bill `000373_PB/RP/CTG/2026` is linked to job `CF_IMCTG-2026-000204` but carries the numbers of job `CF_IMDHK-2026-100204`. It will print the numbers of the linked job.
- All 4,509 prints were compared before and after on a private copy: 4,127 are the same and 382 now show the job's value. Most of these are B/E numbers that gain the job's `C-`, BAT L/C numbers, and a `0` that becomes blank.
- 4 bills lose text that only the bill had: the longer goods description of `100104_PB/BAT/DK/2026`, `001625/APL/CTG/2026` and `002005/APL/CTG/2026`, and the unit `KG` of `003135/OFL/CTG/2026`.
- 18 jobs hold their own job number as B/L No: `CF_EXCTG-2026-800119`, `800155`, `800180` to `800194`, and `CF_IMCTG-2026-002479`. Their bills print it until the job is corrected.

## Progress checklist

### Phase 1: Migrations
- [x] 1.1 Keep the 23 values of every bill in `chevron_fix_131`
- [x] 1.2 Fill blank job fields from the bills (D2), without changing the job's `updated_at`
- [x] 1.3 Drop the 23 columns. Stop first and name the bills when a bill holds a value its job does not have. `down()` puts the columns and values back
- [ ] 1.4 Ask, then run on the local database

### Phase 2: Model and prints
- [x] 2.1 `ChevronBill` reads the 23 values from its job, through one list; removed from `fillable` and casts
- [x] 2.2 `BillHeaderFields`: all 16 prints and the header block read the job only. The B/L No rules of Renata, Beximco and PADMA stay
- [x] 2.3 `commissionLimit()` uses the saved mode only
- [x] 2.4 The sample bill of the format guide follows

### Phase 3: Bill form and save
- [x] 3.1 The save writes no job value and takes the commission base from the job
- [x] 3.2 The commission suggestion reads the job
- [x] 3.3 Hidden job inputs removed. The two values the live commission sum needs are not posted
- [x] 3.4 The job search returns only what the form uses. The message "Select the job again to load it" goes

### Phase 4: List and view page
- [x] 4.1 B/E No, Invoice No and Assessable Value are shown, searched and sorted through the job, without a query per row
- [x] 4.2 The view page shows the job's values

### Phase 5: Uploads
- [x] 5.1 Statement upload fills the job (D5) and writes no copy
- [x] 5.2 Bill details upload does the same

### Phase 6: Verify
- [x] 6.1 Test: edit a job, then all 16 prints, the list and the view page show the new value
- [x] 6.2 Migration tests: fill, nothing overwritten, second run, stop, rollback
- [x] 6.3 Update the existing bill tests and run them
- [x] 6.4 Compare the printed header of all bills before and after on a private copy of the data
- [x] 6.5 Browser check of the form, list, view page and print
- [x] 6.6 Pint, then `caveman-review` of the diff
