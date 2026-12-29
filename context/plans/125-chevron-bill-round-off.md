# 125 — Chevron bills: customer setting to round the bill amount

Status: built 2026-12-29, D1-D4 approved. Local migration and browser check open.

## Goal

Some customers do not pay paisa. A setting on the customer rounds the amount they pay:

| Net payable before | Payable | Round off |
| --- | --- | --- |
| 123.12 | 123.00 | -0.12 |
| 321.67 | 322.00 | +0.33 |
| 500.50 | 501.00 | +0.50 |

Customers without the setting see no change. Item amounts, sub total, commission, VAT and total payable are never rounded.

Every rounded bill stores its round off amount, plus or minus, so an audit can later ask how much was added and how much was given up.

## Decisions to confirm

| # | Question | Plan assumes |
| --- | --- | --- |
| D1 | Which figure is rounded? | **Net payable.** Due = rounded net payable - advance. If an advance receipt had paisa, the due keeps them. |
| D2 | Do the prints show a `ROUND OFF` line? | **No** (user, 2026-12-29, after seeing the Renata print). The print shows the exact total and the rounded balance only. The bill view page still shows the line. |
| D3 | Where does the difference go in the books? | Bill list voucher: inside **Sales**, no new ledger, so the audit figure comes from the bills, not from a ledger. Posting screen: its own `Round off` part, mapped once by the accountant. |
| D4 | Rounding method | **Nearest whole number, .50 goes up.** No "always up" or "always down" choice. |

## Review of the current code

- `resources/views/chevron/cnf/bills/_scripts.blade.php` L1970: 🔴 bug: `commAmt` is summed unrounded, the server rounds it first (`BillController.php` L1086). With rounding, 1 paisa of drift changes the bill by 1.00. Use `round2` on commission, sub total, total and net.
- `app/Services/Accounting/BillVoucherService.php` L388: 🔴 bug once rounding exists: `total()` has no round off. Advance 322.00 on a 321.67 bill fails "advance is more than the bill amount". Add `round_off`.
- `resources/views/chevron/cnf/bills/show.blade.php` L34: 🔴 bug once rounding exists: net payable is recalculated without round off. Add it.
- `app/Services/Accounting/Sources/Chevron/BillSource.php`: 🟡 risk: Posting screen would leave the paisa on the customer. Add a `round_off` part.
- `app/Services/Chevron/BillDetails/BillDetailImporter.php` L459: 🟡 risk: a later workbook run rebuilds the deductions and takes the round off as one. Treat a bill with round off as lines only.
- `app/Http/Controllers/Chevron/BillController.php` L258: 🟡 risk: a 123.12 bill already collected in full, rounded down to 123.00, can never be saved again. A bill with money receipts keeps its saved rounding.
- `resources/views/chevron/cnf/bills/formats/*.blade.php`: 🟡 risk: the words cell has a `rowspan` that counts the total rows. A new row without +1 breaks the table.

## Design

### Data

| Table | Column | Type | Meaning |
| --- | --- | --- | --- |
| `chevron_customers` | `round_bill_amount` | boolean, default false | The customer setting |
| `chevron_bills` | `round_off` | decimal(15,2), nullable | NULL: bill keeps paisa. A value, also 0.00: bill is rounded |

No backfill. Saved bills stay as they are until someone edits and saves them.

`net_payable = total_payable - duty - income tax + round_off`, and `due_amount = net_payable - advance`. Money receipts, bill list, dashboard, balances and amount in words read these two, so they need no change.

### Round off record for audit

`chevron_bills.round_off` is the record. Each bill keeps its own signed amount.

| Value | Meaning |
| --- | --- |
| `+0.33` | The customer pays more than the calculated figure |
| `-0.12` | The customer pays less than the calculated figure |
| `0.00` | Rounded bill, the figure was already whole |
| NULL | Bill keeps paisa |

- Stored at save time by the server. Never worked out again later, so a change of the customer setting does not alter old records.
- A change on edit is kept in the bill's activity log.
- A posted bill is locked, so its amount cannot change. A deleted bill leaves the totals.
- **Totals:** Plus = sum of the positive values, Minus = sum of the negative values, Net = Plus + Minus.

### Which rule a save uses

1. New bill: the customer's setting.
2. Edit: the customer's current setting.
3. Edit of a bill with money receipts: the bill's saved rule (`round_off` NULL or not).
4. Job without a customer: no rounding.
5. Posted bill: locked already. Statement and workbook imports: never rounded.

The server calculates. The browser only previews and posts no `round_off`.

### Screens

- **Customer popup, Bill Rules tab**, beside "Bill print format": select **Bill amount** with `Keep paisa (123.12)` (default) and `Round amount (123.00)`. Visible label, no extra hint text.
- **Bill create and edit, Summary:** read-only `Round Off` row above `Net Payable`, shown only for a rounded bill, signed (`-0.12`, `0.33`). Same classes as the other total rows. "Can apply to this bill" and the advance check then use the rounded net payable.
- **Bill view page only, not the prints (D2):** `Round off` row between the deductions and the balance, only when not zero.
- **Bill list:** a `Round Off` column before `Net Payable`, signed, blank for a paisa bill, sortable. Its total shows Plus, Minus and Net for every bill the filters match, not only the page. The list already filters by date, branch, party and voucher, so the audit figure for a period or a customer comes from there. Export includes the column.

## Phases

### Phase 1 — Data (migration)

- [x] Migration: add `round_bill_amount` and `round_off`
- [x] Models: fillable on `ChevronCustomer` and `ChevronBill`, boolean cast on the customer
- [x] Run the migration on the local database (ran, seen 2026-12-29)

### Phase 2 — Customer setting

- [x] Rule `round_bill_amount` in `StoreCustomerRequest` and `UpdateCustomerRequest`
- [x] `CustomerController`: save on store and update; an update without the field keeps the saved value
- [x] Customer popup: the select, its reset, fill on edit, and send on save
- [x] Test: store, update, default off

### Phase 3 — Bill create and edit

- [x] `BillController`: one method `roundsBillAmount($customer, $bill)` with the rules above
- [x] `prepareData()`: set `net_payable`, `round_off` and `due_amount` (`round()`, half away from zero)
- [x] `advanceInfo()`: return `round_bill_amount` from the same method
- [x] `_scripts.blade.php`: `round2` fix, round like the server, also for a negative net
- [x] `_summary.blade.php`: `Round Off` row; an edit page starts from the saved rule
- [x] Tests in `BillAdvanceTest`: 123.12, 321.67, .50, setting off, VAT + commission + deductions unchanged, advance equal to the rounded net allowed and above it refused, edit after the setting changes, edit with receipts

### Phase 4 — View and prints

- [x] `show.blade.php`: fix net payable, add the row
- [x] `print.blade.php` (General): add the row
- [x] 15 formats in `bills/formats/`: add the row and fix each words `rowspan`
- [x] Format guide (`BillSample`): add the Round Off field
- [x] Remove the row from the General print and every format (D2 changed 2026-12-29)
- [x] Test: no print shows the line, also for a rounded bill; words have no `PAISA`; run `BillFormatGuideTest`, `BillPrintFormatTest`, `BillPrintZeroAmountTest`

### Phase 5 — Audit totals on the bill list

- [x] `BillController@index`: `round_off` column with its sign
- [x] `listTotals()`: Plus, Minus and Net from the filtered bills
- [x] `bills/index.blade.php`: heading, empty filter cell, column, both total rows
- [x] Test: cells for plus, minus, 0.00 and NULL; totals follow the date and party filters; an edit that changes `round_off` is in the activity log

### Phase 6 — Accounting and import guard

- [x] `BillVoucherService::total()`: include round off (receivable = what the customer pays)
- [x] `BillVoucherController`: bill amount in the preview includes round off
- [x] `BillSource`: add the `round_off` part; check how the Posting screen handles a negative part and an unmapped one
- [x] `BillDetailImporter`: a bill with round off is lines only
- [x] Test: voucher balanced for round up and round down, with and without advance

### Phase 7 — Verify

- [x] `vendor/bin/pint --dirty`
- [x] Run the new test and the existing bill, customer and voucher tests
- [ ] Browser check: customer setting, bill create, bill edit, two print formats, bill list totals

## Not included

- Per-bill on/off switch.
- Rounding of saved bills in bulk.
- A separate round off report page. The bill list gives the totals.
- NAS Freights and NAS Trading bills.
