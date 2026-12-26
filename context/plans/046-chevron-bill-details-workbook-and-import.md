# Chevron bill details: one compact workbook, imported by API

Status: Phases 1 and 2 built and verified (2026-12-15): workbook format, matcher, head list, extractor command, BAT and Aristo readers. Phase 3 started (2026-12-15): Beximco, Dhaka Ice Cream, Nuvista, Everest, DBL Pharma, Healthcare Group, Nevian Life, Radiant, Reckitt Benckiser, SMC, Syngenta, Renata, PADMA, Odessa, NAS Freights, NAS Trading and the small customers (49 folders) readers built and verified; the run on every folder (3.13) is done, the four reader gaps it found (3.14 to 3.17) are fixed, the workbook names a customer on every row and no longer calls a C&F bill and its Transport bill duplicates (3.18, 3.19; 3,142 of 4,003 bills ready), and phases 4 (import API, 2026-12-15), 5 (bills the database lacks, 2026-12-16) and 6 (tests and local check, 2026-12-16) are built and verified. Open: task 4.6 (`import.auth`, decision D8). Phase 7 (old advances, 2026-12-17) is built, and its workbook was uploaded on the local database. Phase 8 (the bills that were left out, 2026-12-17) is built and verified on copies of the database; its workbook is not uploaded yet.
Date: 2026-12-15
Module: Chevron
Related: [041-chevron-bill-subtotal-entry-and-statement-import.md](041-chevron-bill-subtotal-entry-and-statement-import.md), [035-chevron-customer-bill-print-formats.md](035-chevron-customer-bill-print-formats.md), [034-chevron-customer-code-and-bill-number.md](034-chevron-customer-code-and-bill-number.md)

## 1. What is asked

1. Read the bill files in `Desktop\project\nas\chevron\bill\all_bill` and put all the bill details into **one Excel workbook**.
2. Upload that workbook by API, like the statement import of plan 041.
3. If an upload fails in part, the next upload **skips what is already saved** and only does the rest. Nothing is saved twice.
4. Anything new (expense head, customer) is **registered first**, then the values are uploaded.

Is this a good way? Yes. It is better than reading the folder on the server, for these reasons:

- The folder is 7,064 files and 4.6 GB. Only 3,934 are spreadsheets, and 3,117 of the rest are PDF scans. The workbook is small and fits one API call.
- The hard part (13 different bill layouts) runs once, on this computer, and can be checked in Excel before anything is uploaded.
- The upload part is the same kind of API the user already ran (`bills/import`), with the same preview first, and it is safe to run again.

## 2. What the database holds today

| Table | Rows | Note |
|---|---|---|
| `chevron_bills` | 4,003 | From the statement import (plan 041). Money is the statement `NET Bill Amount` only |
| `chevron_bill_items` | 0 | No bill has a line yet |
| `chevron_expense_heads` | 1,430 | Only 79 have `is_bill = 1` |
| `chevron_customers` | 391 | Matched to bills by ledger code in plan 041 |

Every statement bill has `sub_total = total_payable = net_payable = due_amount = NET`. The files show the **gross** lines, so a line total is bigger than the saved amount by the advance and the taxes.

## 3. What was measured (2026-12-15)

Read only. Nothing was written. Full numbers are in the scratch files named in section 11.

### 3.1 The folder

| Part | Count |
|---|---|
| Spreadsheets outside `WORK BIN` | 3,709 |
| Spreadsheets in `WORK BIN` (customer wise copies, head lists) | 225 |
| PDFs (Bill of Entry scans 2,852, signed bill copies 267, other) | 3,117 |
| Customer folders | about 70 |

Facts that decide the design:

1. **One file is not one bill.** `1765-1766.xls` holds a C&F bill and a Transport bill. Renata names its files the same way (`1649-1678.xlsm`).
2. **Copies and templates are mixed in.** `-C`, `-USER`, `_D`, `Copy of`, `WORK BIN` and blank `Aristopharma CTG.xls` files exist next to the real ones.
3. **The bill number inside the file is the key, not the file name.** On the first 1,394 files, 164 matches by file name landed on another customer's bill (Dhaka and Renata use short serials that repeat across customers).
4. **File and database numbers differ by suffix.** The Dhaka file says `444/DICIL/CTG/2026/D`, the database says `2026/444_PB`.
5. **The saved amount is NET.** Aristo 1765: lines 949,434.84, less advance 920,873.45, equals the saved 28,561.39 exactly. BAT 700: lines 20,840.00, saved 16,850.87, the 3,989.13 gap is VAT 2,393.48 plus TDS 1,595.65.

### 3.2 Test of one generic reader

Run on the BAT and Aristo folders (683 workbooks, 987 bill blocks), without tuning per layout.

| | BAT | Aristo |
|---|---|---|
| Database bills | 736 | 334 |
| Bills with a file block whose lines add up to the file total and whose gap to the saved amount is 0 to 35 percent of the total | 456 | 148 |
| Of those, exact (no gap, advance only) | 37 | 118 |
| File blocks with no database bill | 224 | 31 |
| Several database bills fit the number, the amount picks one | 244 (224 resolved) | 0 |
| Saved amount is bigger than the file | 11 | 23 |

Likely reasons for the rest, not yet confirmed one by one:

- The statement added a transport row to the C&F bill (plan 041, fact 1). Aristo 173 differs by 106,400, which looks like its transport bill.
- Transport blocks the statement never billed (BAT 700 has 49,500 in the file and no transport bill in the database).
- The file was edited after the statement, or a copy was read.

The other 11 layouts were not read yet. Dhaka has two blocks side by side. Beximco, Nuvista and Everest use Receiptable and Non Receiptable blocks.

### 3.3 Expense heads in the bill lines

538 distinct particular labels on the first 1,394 files. 45 match an existing head exactly, 58 are near a head, 399 match nothing. This count is too high because labels carry variable text ("per additional container after 3 container"). The workbook therefore holds a **label to head** list that the user corrects, not 399 new heads.

Employees: a bill has no employee column, and "Checked by" names are print text. Nothing to register.

## 4. The workbook

One file, `bill-details.xlsx`. One workbook for all customers (a customer can be exported alone with an option). Four sheets.

### Sheet `Bills`

One row per bill block read from a file.

| Column | Meaning |
|---|---|
| `bill_no` | The database bill number it was matched to, for example `2026/000700` |
| `customer` | Customer name of the matched bill |
| `bill_type` | C&F or Transport, from the block title |
| `source_file` | Path inside `all_bill` |
| `source_block` | Sheet and first row |
| `lines_total` | Sum of the lines |
| `file_total` | The file's total (grand total) |
| `advance` | The file's "less advance" |
| `statement_net` | The amount saved from the statement |
| `deduction` | `file_total - advance - statement_net` (tax, VDS, TDS) |
| `status` | `READY` or a problem code, section 4.1 |
| `note` | Plain reason when not READY |
| `advance_type` | `ADVANCE`: the customer gave the money to Chevron. `DUTY`: the form says the customer paid the duty itself. Blank without an advance (D16). A workbook without this column is refused |

### Sheet `NewBills`

One row per bill of the files that the database does not have: `bill_no`, `customer`, `bill_type`, `branch`, `bill_date`, `job_in_file` (as the file writes it), `job_no` (the ERP job it means), `lines_total`, `advance`, `net_amount`, `status`, `note`, the papers (`goods`, `lc_no`, `be_no`, `be_date`, `bl_no`, `invoice_no`, `invoice_date`), `source_file`, `source_block`, `advance_type`. The yellow columns `customer`, `bill_date` and `job_no` may be corrected before the upload. The import reads only rows with the status `NEW_BILL`.

| Status | Meaning |
|---|---|
| `NEW_BILL` | The number is free and the lines add up. The import creates it when its job, customer and date pass the checks of section 6 |
| `IN_OTHER_BILL` | The statement saved the other bill of the same file above its own lines, so this amount looks already billed there (D2) |
| `NUMBER_TAKEN` | The database has this number for another bill |
| `FILE_NAME_DIFFERS`, `LINES_NE_TOTAL`, `FILES_DIFFER`, `SAME_AS_OTHER_FILE` | As in section 4.1 |

### Sheet `Items`

One row per bill line of every `READY` and `NEW_BILL` bill: `bill_no`, `line`, `particular` (as written in the file), `head_key`, `amount`. The head is not repeated on each line: the import takes it from the `Heads` sheet by `head_key`, so the user fixes a head once and not on thousands of lines.

### Sheet `Heads`

One row per distinct `head_key`, most used first: `head_key`, `example_particular` (the text most often written), `head` (the user edits this), `category` (the user edits this, dropdown; a new head starts with the category of its nearest head, else `General`, decision D12), `head_exists` (Yes or No), `nearest_existing_head` (an existing head that is 80 percent or more alike, when `head_exists` is No), `rows`.

`head_key` is the particular in capitals without brackets, a `NO:` or `DT` tail, digits and punctuation: `WHARFRENT CHARGE NO: 26/137500 DT.01.04.2026` and `WHARFRENT CHARGE` have one key. A key that matches an existing head by the same rule takes that head's name and category (a bill head wins over a job-only head). A head that does not exist is created from this sheet before any bill line is saved.

### Sheet `Problems`

Every block that is not `READY`, one row each, with the status code and the reason in plain words. Copies of one bill list **both** files here with their totals.

### 4.1 Status codes

| Status | Meaning | Written? |
|---|---|---|
| `READY` | Matched to one database bill; lines add up to the file total; deduction between 0 and 35 percent of the total | Yes |
| `NO_DB_BILL` | The file has a bill the database does not | See the sheet `NewBills` |
| `AMBIGUOUS` | Several database bills fit and the amount does not pick one | No |
| `LINES_NE_TOTAL` | Lines differ from the file total by more than 0.50 | No |
| `NET_ABOVE_FILE` | Saved amount is bigger than the file | No (see D2) |
| `DEDUCTION_TOO_BIG` | Gap is over 35 percent of the total | No |
| `SAME_AS_OTHER_FILE` | Another file for the same bill (a copy, `-USER`, `-C`, a file copied from it) has the same amounts, even if a line is spelled differently. The first file is `READY` and the others are listed here. Not a problem, and not in the Problems sheet | No |
| `OTHER_FILE_USED` | Another file for the same bill explains the saved amount to the paisa and is the one used (a cancelled draft, for example). Not a problem, and not in the Problems sheet | No |
| `FILES_DIFFER` | Files for the same bill give different amounts and none explains the saved amount to the paisa, so none is written. A person picks one. The note lists the files and their totals, and says "file name says N" when a file is named for another bill | No |
| `NO_PARTICULAR_TABLE` | The block has no line table, or no line with an amount | No |
| `HEAD_MISSING` | A line has no head and the head list has no category (set by the import, phase 4) | No, until fixed in `Heads` |
| `DETAILS_EXIST` | The database bill already has lines | No, never changed |
| `FILE_UNREADABLE` | The file could not be opened | No |

The check for a bill that shows an advance only (Aristo) is exact. For a bill with taxes (BAT, transport) the deduction is **derived**, so the check is a range, not a proof. The `deduction` column is there so the user can look at it.

## 5. Making the workbook (extractor)

An Artisan command, run on this computer:

```
php artisan chevron:export-bill-details "C:\...\all_bill" --out=storage/app/046-bill-details/bill-details.xlsx [--customer=...]
```

Rules:

- Read the cached cell value of a formula cell. Never recalculate (the files use `CONCAT` and `TEXTAFTER`, which fail).
- Each reader names the sheet it reads (`BILL` for BAT, `APL` for Aristopharma). Only that sheet is loaded, so `Statement Info`, `Report`, `Remarks`, `DATA`, `Sea`, `ACE T` are never opened. Hidden sheets are skipped. PDFs and everything that is not `.xls`, `.xlsx`, `.xlsm` are skipped, and so are Excel lock files (`~$...`).
- Folders named `WORK BIN` hold work in progress, so they are skipped and listed in the command output.
- A file that cannot be opened is listed in `Problems` as `FILE_UNREADABLE`; the run goes on.
- Find each bill block by the bill number cell (`BILL NO: ...` or `1765/APL/CTG/2026`). One sheet can have several blocks.
- Key a bill by **customer + year + serial + suffix**. Never by serial alone. The block title (C&F, Transport) picks the type; the amount picks between bills of the same number.
- One reader class per layout under `App\Services\Chevron\`, so a fix to one layout cannot change another (same reasoning as plan 035, D14).
- Read only. The command never touches the database except to look bills up.

## 6. Import API

Two routes under `chevron` in `routes/api.php`, the same shape as plan 041:

```
POST /api/chevron/bill-details/import/preview   -> BillDetailImportController@preview
POST /api/chevron/bill-details/import           -> BillDetailImportController@import
```

Multipart field `file`. Preview writes nothing.

### Order inside one import call

1. **Heads first**, only for the heads that `READY` bills use. A head is looked up by name (capitals, spaces collapsed, a bill head before a job head). Found: used. Found but job-only: `is_bill` is turned on (D4). Not found and the row has a category: created (`is_bill = 1`, `is_job = 0`, `type = External`, active), and the category is created too when the database lacks it (`is_bill = 1`, `is_job = 0`). Not found and no category: not created, and every bill that uses it is reported `head_missing`. The export fills `category` for every new head (D12), so the user only changes the ones that are wrong.
2. **Then the saved bills**, only rows with status `READY`.
3. **Then the new bills**, only `NewBills` rows with status `NEW_BILL`. Saved and new bills together are at most 500 per call.

### What is saved for a bill

| Column | Value |
|---|---|
| `chevron_bill_items` | One row per line: `expense_head_id`, `expense_category_id` (the head's own category), `amount`, `note` = the particular as written (255 characters at most) |
| `sub_total`, `total_payable` | The lines total (gross). `commission_amount` stays 0, so the two are equal |
| `advance_amount` | The file's advance row when `advance_type` is `ADVANCE` (D16). An Advance receipt of the same amount is created first |
| `less_customs_duty_tax` | The file's advance row when `advance_type` is `DUTY`, else 0 |
| `income_tax_cnf_com` | The derived `deduction` (D1) |
| `net_payable` | `total_payable - less_customs_duty_tax - income_tax_cnf_com`. With an `ADVANCE` it rises by that advance |
| `due_amount` | **Unchanged.** It stays the statement amount, and equals `net_payable - advance_amount` |
| `status` | With an `ADVANCE`, the rule of the bill form: `Submitted`, or `Approved` when nothing is due. Else unchanged |
| `bill_date`, `customer_id`, `job_id` | Unchanged |

The bill form adds a bill up as `total_payable = sub_total + commission_amount` and `net_payable = total_payable - less_customs_duty_tax - income_tax_cnf_com`. The importer saves the values so that this sum less `advance_amount` gives the statement amount, and checks it before saving. If it does not, nothing is written for that bill.

The Advance receipt (`BillDetailAdvanceReceipts`) is saved in the same transaction, before the bill: branch, customer and job of the bill, dated the bill date, pay type `Opening Advance`, description `Advance from old bill file, bill <number>`. The files do not say where the money was received, so its payment row is held against the branch's "Cash In Hand" account (`CASH-<branch code>`) until it is reconciled (changed 2026-12-26; before that the row had no account and the receipt could not be posted). Customers are locked before bills, in the order the forms use, and their stored advance balance is worked out again at the end of the chunk.

A bill is filled only when all of these hold, checked in the preview and again inside the transaction under a lock:

| Reason when not | Check |
|---|---|
| `not_found`, `type_mismatch` | The bill number exists and the type is the same |
| `details_exist` (skipped) | The bill has no lines yet |
| `posted` (skipped) | No posted voucher |
| `no_lines`, `lines_mismatch` | The Items sheet has lines and they add up to `lines_total` |
| `no_amount`, `amount_changed` | The workbook has the saved amount and the bill still has it (`net_payable` and `due_amount`) |
| `bill_changed` | The bill still has no advance, deduction, commission or `less_customs_duty_tax` |
| `deduction_mismatch`, `negative_deduction` | The workbook deduction equals lines less advance less saved amount, and is not below 0 |
| `advance_type_unknown` | A bill with an advance has `ADVANCE` or `DUTY` |
| `bill_incomplete` | A bill with an `ADVANCE` has a customer, branch, job and date |
| `receipt_exists` | No receipt of this import exists for the bill yet. It can exist when a filled bill was emptied or deleted by hand; the old receipt is deleted first |
| `head_unknown`, `head_missing` | Every line's head is in the Heads sheet and exists or has a category |
| `duplicate_in_workbook` | The bill is `READY` once in the workbook |

### What is saved for a new bill

`bill_no`, `bill_type`, `bill_date`, customer, branch and job from the row; the print header from the job, where a paper number the file shows wins. `sub_total` and `total_payable` are the lines, the advance is saved as for a saved bill (receipt first, or `less_customs_duty_tax` for `DUTY`), `income_tax_cnf_com` is 0, `due_amount` is the lines less the advance (D13). The advance checks above apply here too.

| Reason when not created | Check |
|---|---|
| `bill_exists` (skipped) | The number is free |
| `type_unknown`, `no_lines`, `lines_mismatch` | C&F or Transport, with lines that add up to `lines_total` |
| `net_negative` | The advance is not above the lines |
| `no_bill_date`, `bill_date_odd` | There is a date, in the year of the number or the first three months after it, and not after today |
| `customer_not_found`, `branch_not_found` | The customer exists (two records with one name: the job says which) and so does the branch |
| `job_not_found`, `job_other_customer`, `job_ambiguous` | The job exists, belongs to this customer, and is only one |
| `job_billed_in_erp`, `same_bill_exists` | The job has no bill made in the ERP, and no bill of the same type and amount |

A missing job or customer is added first (job import, customer form). The next upload of the same workbook then creates the bill.

### Safe to upload again

- A bill that already has item rows is skipped (`details_exist`). It is never updated.
- A new bill whose number exists is skipped (`bill_exists`).
- A bill with a posted voucher is skipped (`posted`).
- A receipt is made only together with its bill, so a skipped bill gets no second receipt.
- A head that already exists is reused, never created twice.
- Save in chunks of 200 bills, one transaction each, and check again inside it.
- One call writes at most 500 bills. The response says how many are `remaining`. The user uploads the same file again until `remaining` is 0. This keeps every call inside the PHP time limit.
- The response lists the failed bills with a reason, so they can be fixed in the workbook and uploaded again.

### Response

`message`, `summary` (workbook rows by status, `to_fill`, lines and totals, `receipts_to_create`, `receipts_total`), `heads_created`, `categories_created`, `heads_enabled`, `bills_filled`, `bills_created`, `receipts_created`, `remaining`, `skipped` (reason, count, up to 10 sample bill numbers), `failed` (bill number, workbook row, reason, message). The preview returns the same without writing, plus `heads_to_create`, `heads_to_enable` the first 100 bills it would fill and the first 100 it would create (`preview_new`). An activity log entry is written, as in plan 041. The file must be an `.xlsx` of at most 50 MB.

## 7. Register first

| What | How |
|---|---|
| Expense heads | The `Heads` sheet. The user corrects `head` and `category`, then the import creates them first |
| Customers | Not needed for the 4,003 saved bills; each already has its customer. For bills not in the database (Phase 5) the customer is found by name, without spaces, dots and case. A missing customer is reported `customer_not_found`, never created here. It is added first, then the same workbook is uploaded again |
| Jobs | Same: needed only for Phase 5. A missing job is reported `job_not_found`. The job import runs first |
| Employees | Not used by a bill |

## 8. Review of the code this plan touches

Written with `caveman-review`.

- `routes/api.php:L30-31`: 🔴 bug: no `import.auth` on the bill import routes (removed on 2026-12-14 on request). A new route that writes in bulk is open to anyone who can reach the server. Decision D8.
- `BillStatementImportController.php:L360,L483`: 🟡 risk: `bill_exists` skips an existing bill, so this importer cannot add lines. Write a separate controller; skip by "has items".
- 🟡 risk: `sub_total` is NET. Lines are gross. Saving lines without the advance and deduction makes the amount due jump. They are saved together, or not at all.
- 🟡 risk: suffixes differ between file and database (`/D` against `_PB`). Match by number, type and amount, not by serial.
- 🔵 nit: never recalculate formula cells.

## 9. Workbook usability (ui-ux-pro-max)

The workbook is the screen the user works in. Rules taken from the skill (forms and feedback, accessibility):

- Frozen header row and a filter on every column of every sheet.
- `status` is words, not only a colour. Colour is added on top for scanning.
- One problem per row, and the reason in plain words in `note`, on the same row.
- `Problems` is the first sheet the user needs, so it opens next to `Bills`.
- `Heads` has a dropdown for `category` (the existing categories) and the cells the user must fill are marked.
- Column order follows the work: what the bill is, what the file says, what the database says, then the verdict.
- The import response is readable text with counts, then the failed list. Not a wall of JSON keys.

No design system search was run; the skill's rules were read and applied by hand.

## 10. Decisions

Defaults are what the build uses unless the user says otherwise.

| # | Decision | Default | Other choice |
|---|---|---|---|
| D1 | Which field holds the derived deduction (VAT, TDS) | `income_tax_cnf_com`, no migration | New column `tax_deduction` (needs a migration) |
| D2 | Saved amount is the C&F and Transport blocks added together | Load both blocks into the one bill when their sum matches the saved amount | Fill only the C&F block and report the rest |
| D3 | Deduction limit | 35 percent of the file total | Another limit |
| D4 | A matched head exists but is job-only (`is_bill = 0`) | Turn `is_bill` on for it; nothing else changes | Create a second head with the same name |
| D5 | File has a bill the database lacks | Phase 5 creates it only if its job and customer exist; otherwise listed | Never create, list only |
| D6 | Two files for one bill | Same lines (a `- C` customer copy): the first file is used, the others are listed. Different lines: write none, list all in `Problems`. Only `READY` blocks count; a draft that does not reconcile never blocks the good file | Prefer the file whose total matches |
| D7 | PDFs | Left out | Attach as documents later |
| D8 | `import.auth` on the new routes | Open question for the user | On (recommended) or off |
| D10 | Suffix bills (`_PB`, `_PB1`): 211 database bills whose number has a suffix and whose file is the file of the base number (BAT 110, Beximco 85, Aristo 12, Coats 3, Renata 1) | The file holds no lines for them, so they stay with the statement amount only (no items) and are listed in `Problems` | Fill them by hand or from the PDFs |
| D11 | Where the file's advance row goes | `less_customs_duty_tax`. `advance_amount` is an advance taken from the customer's receipts: the bill form checks it against them, it changes the status rule, and posting adds an `advance_adjust` line. Saving it there would block editing the bill. Aristo, Dhaka and PADMA files call the row "LESS ADVANCE", but the ERP prints this field as "LESS CUSTOMS DUTY & TAX" | `advance_amount` (needs matching receipts) |
| D16 | Advance money of the old bill files. Replaces D11 for these rows (user, 2026-12-16: the customer gave the money to Chevron first, also where it equals the customs duty) | An Advance receipt is created first: same customer, branch and job, the bill's advance, dated the bill date, described as from the old bill file. The bill then uses it in `advance_amount`, so `net_payable` is lines less deduction and `due_amount` stays the statement amount. A form that says the customer paid the duty itself (Syngenta: "Advance Duty Paid by SYNGENTA") gets no receipt and stays in `less_customs_duty_tax` | D11 for every bill |
| D12 | Category of a new head | The category of the nearest existing head (80 percent alike), else `General`. The export writes it in the `category` column, so no row is blank. A head cannot be saved without a category | Leave it blank for the user to fill in all 1,297 rows (the import then reports `head_missing`) |
| D13 | Amount of a new bill | Lines less the file's advance, with no VAT or TDS deduction, because no statement has the bill yet. **A statement uploaded later skips the bill, so this amount is not corrected by it.** | Upload the December statement first and make the workbook again: those bills are then filled with the statement amount and its deduction |
| D14 | Number of a new Transport bill whose C&F bill has the same number | The same number with `_PB`, as the statement does | A number of its own |
| D15 | A new bill whose job belongs to another customer | Not created, reported `job_other_customer` | Create it without a job |
| D17 | The advance is more than the bill (26 new bills) | The receipt has the whole advance, the bill uses what it needs (due 0, `Approved`) and the rest stays in the customer's advance balance | Leave the bill out |
| D18 | The file names a job the ERP lacks (Dhaka jobs after 29 Oct 2026, and Chittagong numbers above the last saved one) | The import registers the job from the bill file with the remark `Registered from old bill file`. The Dhaka job import later fills in such a job and does not skip it | Wait for the job list |
| D9 | Nevian Life: VAT and deductions | Lines carry the "Total Amount" of each row of the sheet (VAT inside), so they add up to "Total (A+B+C)". The row "Non Chargeable C&F Commission & VAT" is a line. VAT and VDS are not split out, and the deduction limit for this layout is 70 percent | Later split the VAT into the heads `VAT ON C&F SERVICES-15%` and `VAT ON TRANSPORT-15%` (the bill print of plan 035 expects them) and fill `less_customs_duty_tax` and `income_tax_cnf_com` from the rows of the file |

## Progress checklist

### Phase 1: Rules and workbook format
- [x] 1.1 Status codes and the match rule in one class (`BillDetailMatcher`, `BillDetailStatus`)
- [x] 1.2 Workbook writer: four sheets and a hidden `Lists` sheet, frozen header, filters, status text, category dropdown
- [x] 1.3 Particular to head mapping and the `Heads` sheet (`BillDetailHeadMapper`)

### Phase 2: Extractor, BAT and Aristo
- [x] 2.1 Command `chevron:export-bill-details` (folder, `--out`, `--customer`)
- [x] 2.2 Block finder (bill number cell, several blocks per sheet, title for type), inside each reader
- [x] 2.3 BAT reader
- [x] 2.4 Aristo reader
- [x] 2.5 Duplicate source, `WORK BIN` folders, lock files, unreadable files
- [x] 2.6 Real run on both folders; numbers written in the Verification section

### Phase 3: Other layouts (one reader each)
- [x] 3.1 Beximco
- [x] 3.2 Nuvista
- [x] 3.3 Dhaka Ice Cream (detail form above the C&F bill; the transport form on the right is never used)
- [x] 3.4 Everest (Pharmaceuticals and Agrogenics)
- [x] 3.5 DBL Pharma
- [x] 3.6 Healthcare Group
- [x] 3.7 Nevian Life
- [x] 3.8 Radiant
- [x] 3.9 Reckitt Benckiser
- [x] 3.10 SMC
- [x] 3.11 Syngenta
- [x] 3.12 Renata, PADMA, Odessa (one reader each; Renata and PADMA also read the bill this system prints, through a shared trait)
- [x] 3.12b NAS F&L and NAS Trading (one reader each; NAS F&L also reads the printed bill through the shared trait)
- [x] 3.12c The other small customer folders (49 folders in one layout `small-customers`, plus Vistuba on the Nuvista reader and Millennial Pack on the Radiant reader)
- [x] 3.13 Real run on every folder; unmatched counts per customer in Verification
- [x] 3.14 BAT: the number written as `BILL NO:2171 BAT-CTG-2026-` (serial before the letters, nothing after the last hyphen) and the export form on `Sheet1` (`947 EX.xls`, number `BAT-CTG-2026-951`)
- [x] 3.15 Printed bill of a Transport bill: the number starts with `TRN_` (`TRN_IMCTG-RL-2026-000761`, title "Transport Bill"), which the shared trait does not take; the 19 Renata Transport bills of April and May wait on this
- [x] 3.16 Aristo: read the printed `C & F Bill Report` sheet (23 files from May 2026)
- [x] 3.17 Aristo 731: the printed number is `DAM_IMCTG-APL-2026-000731` (a prefix the shared trait does not take), so the file gives no block while the database has `2026/731` C&F (11,692.50)
- [x] 3.18 Customer on every row of `Bills` and `Problems`: the customer of the database bill; else of the other bills of the same folder; in a folder of several customers (PADMA, Health Care, Radiant) the customer the file names under `TO.`, `ADDRESS:` or `Party Name :`; a customer the database does not have is shown as the file writes it, with a note
- [x] 3.19 `DUPLICATE_SOURCE` split into `SAME_AS_OTHER_FILE`, `OTHER_FILE_USED` and `FILES_DIFFER`; a line spelled differently no longer makes two files different; Shelaidah Dairy added to the Health Care layout

### Phase 4: Import API
- [x] 4.1 Routes and `BillDetailImportController` preview
- [x] 4.2 Heads step (create missing heads and categories)
- [x] 4.3 Bills step (items, `less_customs_duty_tax`, deduction, net unchanged, check to 0.01)
- [x] 4.4 Skip rules (`details_exist`, `posted`), 200-bill chunks, 500-bill call limit, `remaining`
- [x] 4.5 Failed list and activity log
- [ ] 4.6 `import.auth` on the new routes (after D8)

### Phase 5: Bills the database lacks
- [x] 5.1 Sheet `NewBills` in the workbook (header fields, job, customer by name)
- [x] 5.2 Import creates them when job and customer exist; the rest are listed

### Phase 6: Tests and local check
- [x] 6.1 Extractor tests with a small generated BAT-like and Aristo-like workbook (done with phase 2; each new reader in phase 3 adds its own)
- [x] 6.2 Feature tests: preview, import, second upload adds nothing, partial failure then fix then upload, head created first, posted bill skipped, `remaining`
- [x] 6.3 Real workbook import on the local database inside a rolled-back transaction; counts match the preview
- [x] 6.4 Show, print and edit render for a bill that has lines
- [x] 6.5 Affected suites run; failures that were there before are named

### Phase 7: Old advances through the customer's advance balance (D16)
- [x] 7.1 Advance statement: on one date the receipts come before the bills that use them, so the running balance is never negative within a day
- [x] 7.2 Import: create the Advance receipt on the bill date, then use it on the bill, in one transaction; a second upload adds no receipt
- [x] 7.3 Real workbook on local MySQL in a rolled-back transaction: every due amount unchanged, every day closes

### Phase 8: The bills that were left out (`NO_DB_BILL`)
- [x] 8.1 A second look for blocks without a bill (`BillDetailSecondLook`): lines of a Transport block go into the bill that has its amount (D2); a bill saved under another type, customer name or number is found by its job
- [x] 8.2 A saved amount of 0.00 is written to the workbook, and such a bill is filled when its advance covers it
- [x] 8.3 Advance above the bill (D17)
- [x] 8.4 Missing jobs are registered (D18); a job of another customer record is taken when its B/E or B/L fits, or when saved bills already pair the two customers; Dhaka jobs of an export customer need no `(EXP)`
- [x] 8.5 Dates: the wrong year is corrected; a missing date or one after today becomes the date of the bill with the nearest number, with a note
- [x] 8.6 A number another customer has gets `_PB`, `_PB1`, ...; of several files the one named with the number only is used; a BAT `<n> - C` file is the customs bill `<no>_PB1`
- [x] 8.7 The `Bills` sheet shows `NEW_BILL` for a bill the import creates; `NO_DB_BILL` is no longer shown for it
- [x] 8.8 Tests, new workbook, check on copies of the local MySQL database

## Verification (phases 1 and 2, 2026-12-15)

- New tests: `BillDetailMatcherTest`, `BillDetailHeadMapperTest`, `BillDetailReadersTest`, `ExportBillDetailsCommandTest`. 26 passed, 99 assertions. They cover: exact and tax-deduction matches, transport against C&F of one number, ambiguous bills told apart by amount, copies and drafts, formula cells read from the saved value, templates with no bill number, a line table missing, `WORK BIN` and lock files skipped, an unreadable file listed, the database unchanged after a run. Pint run on the changed files.
- Real run on this computer, local database, read only: `php artisan chevron:export-bill-details "...\all_bill"` (BAT and Aristopharma are the only layouts yet). 649 spreadsheets read, 941 bill blocks, 3,228 lines, a workbook of 180 KB. `chevron_bill_items` is still 0 rows and `chevron_expense_heads` still 1,430 after the run.

| Status | Blocks | BAT | Aristo |
|---|---|---|---|
| `READY` | 586 | 440 | 146 |
| `NO_DB_BILL` | 249 | 218 | 31 |
| `DUPLICATE_SOURCE` | 36 | 34 | 2 |
| `NET_ABOVE_FILE` | 28 | 6 | 22 |
| `DEDUCTION_TOO_BIG` | 19 | 19 | 0 |
| `AMBIGUOUS` | 14 | 14 | 0 |
| `NO_PARTICULAR_TABLE` | 6 | 6 | 0 |
| `LINES_NE_TOTAL` | 3 | 0 | 3 |
| `FILE_UNREADABLE` | 1 | 0 | 1 |

- 586 of the 1,070 BAT and Aristo bills in the database (55 percent) are `READY`, each one once. 276 of them have no deduction at all (the advance explains the whole gap); the other 310 carry a deduction of 2,821,594.02 in total.
- Heads: 116 distinct keys for the 3,228 lines, 29 already exist (they cover 1,682 lines), 87 are new. The census of section 3.3 counted 399 unmatched labels; the key rule brings it to 87 for these two layouts.
- Not yet looked at, left for the user to read in `Problems`: the 28 `NET_ABOVE_FILE` bills (the statement may have added a transport bill, D2), the 14 `AMBIGUOUS` BAT bills, the 249 files that have a bill the database lacks, and the 3 `LINES_NE_TOTAL` Aristo bills (for example 1620: lines 2,110,399.04, file total 37,000.00).
- One Aristo file, `2026/DK/Aristopharma DK.xls` (a blank template), could not be opened: `iconv(): Detected an incomplete multibyte character`. It is listed as `FILE_UNREADABLE`, and the run went on.
- The workbook of this run is in the scratchpad: `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\bill-details.xlsx` (it may be cleared). The default place is `storage/app/046-bill-details/bill-details.xlsx`.

## Verification (phase 3, Beximco and Dhaka Ice Cream, 2026-12-15)

- Tests: the same four test files now hold 36 tests with 141 assertions, all passing; Pint is clean. New cases: the Beximco reader (negative line, cash indent, other sheets ignored, blank template); the Dhaka reader (the C&F bill kept and the detail form above it left out, a demurrage-only file kept with its `D` suffix turned into `PB`, the transport form on the right and the `ACE T` sheet never read, blank template); and a command test per layout.
- Two matcher and extractor changes made while doing Beximco, with tests:
  - When several bills fit the file, a bill that the file explains to the paisa (deduction 0.00) wins over a partial `_PB` bill that only fits the 0 to 35 percent range. Before this, 32 Beximco bills were `AMBIGUOUS`; the three-layout run has 8 left, all BAT.
  - A note is added when the saved amount equals the lines: the statement did not take the advance off.
  - Old `.xls` files raise a PHP notice (`iconv(): Detected an incomplete multibyte character`) that Laravel turns into an exception. The exporter now ignores notices and warnings while it opens one file and restores the handler after. This also opens `Aristopharma DK.xls`, which was `FILE_UNREADABLE` in phase 2.
- Real run of BAT, Aristo and Beximco together (read only, local database): 912 spreadsheets, 1,171 blocks, 166 heads.

| Status | Blocks | BAT | Aristo | Beximco |
|---|---|---|---|---|
| `READY` | 804 | 449 | 146 | 209 |
| `DUPLICATE_SOURCE` | 37 | 34 | 2 | 1 |
| `NET_ABOVE_FILE` | 34 | 6 | 22 | 6 |
| `DEDUCTION_TOO_BIG` | 20 | 19 | 0 | 1 |
| `LINES_NE_TOTAL` | 3 | 0 | 3 | 0 |
| `AMBIGUOUS` | 8 | 8 | 0 | 0 |
| `NO_DB_BILL` | 259 | | | |
| `NO_PARTICULAR_TABLE` | 6 | | | |

  (`NO_DB_BILL`, `AMBIGUOUS` and `NO_PARTICULAR_TABLE` blocks have no customer, so they are not split by customer.)
- Beximco: 209 of the 307 bills in the database (68 percent) are `READY`; 204 of them need no deduction. About 10 files are December bills newer than the statement (3020 and up) and belong to phase 5. Not yet looked at: the 6 `NET_ABOVE_FILE` bills. For 2910 and 2911 the saved amount equals the lines, so the statement did not take the advance off.
- Dhaka Ice Cream, own run: 238 spreadsheets, 216 blocks, 45 heads (4 already exist).

| Status | Blocks |
|---|---|
| `READY` | 144 |
| `NO_DB_BILL` | 35 |
| `NET_ABOVE_FILE` | 22 |
| `DEDUCTION_TOO_BIG` | 15 |

- 144 of the 184 Dhaka bills in the database (78 percent) are `READY`. 142 of them need no deduction; the deduction of the other two is 608,514.18 in total.
- The 15 `DEDUCTION_TOO_BIG` bills have a blank `LESS ADVANCE TK.` cell in the file (for example 678: lines 2,065,635.66, saved amount 33,960.66, so the gap is 2,031,675.00). The statement did take an advance off, but the file does not say how much. The tool will not guess; a person decides, or the amount is typed into the file.
- The 22 `NET_ABOVE_FILE` bills have a saved amount that is more than lines minus the advance in the file (for example 289: 3,000.00 more, 876: 218,840.00 more). The file was probably changed after the statement. Left for a person.
- The 35 `NO_DB_BILL` blocks are mostly December bills (3030 and up) and a few older ones (1100, 1172, 19).
- The workbook of this run is `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\dhaka.xlsx` (the three-layout one is `bill-details.xlsx` in the same folder; the scratchpad may be cleared).

## Verification (phase 3, Nuvista, 2026-12-15)

- Nuvista is the Beximco layout with two differences: the bill number reads `NP/CTG/2026/1141`, and the advance is the line `LESS Customs Duty TK.` under the grand total (the duty is also the first line, so the bill pays the rest). The commission block in column I is never read. Each layout keeps its own reader class, so the code is copied from Beximco and not shared.
- Tests: the four test files now hold 42 tests with 170 assertions, all passing; Pint is clean. New cases: the Nuvista reader (lines, total, advance, a line that keeps more decimals than it shows, other sheets and the right block ignored, blank template, no advance line), a command test, and two matcher tests for the new duplicate rule below.
- One matcher change made for Nuvista, with tests: when several files give one bill with different lines, a file that explains the saved amount to the paisa (deduction 0.00) now wins, and the other files are listed as `DUPLICATE_SOURCE` with the reason. Before, a cancelled draft (`441 Part_B CANCLE.xls`, lines 270,000.00 and no advance, which also fits the 0 to 35 percent range) made both files `DUPLICATE_SOURCE`. Several files with the same exact lines still count once, and two different exact files still leave all of them out. This is what decision D6 says ("prefer the file whose total matches").
- Real run, Nuvista only (read only, local database): 20 spreadsheets, 19 blocks, 39 heads (10 already exist). All 18 Nuvista bills in the database are `READY`; 11 need no deduction, and the other 7 carry 11,907.23 in total. The one other block is the cancelled Part B, `DUPLICATE_SOURCE`. The copy in `WORK BIN` is skipped. `Nuvista CTG new.xls` is a blank template and gives no block.
- The workbook of this run is `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\nuvista.xlsx` (the scratchpad may be cleared).

## Verification (phase 3, Everest and the Dhaka branch number, 2026-12-15)

- Everest Pharmaceuticals and Everest Agrogenics use one workbook form, so one reader (`EverestBillDetailReader`) and one layout with two folders (`Everest Pharmaceruticals Ltd`, `EVERST AGROGENICS LTD`). The bill number is `EPL/CTG/2026/1054` or `EAL/CTG/2026/1217`, with or without `BILL NO:` before it. The advance is `LESS ADVANCE TK.` (in the 2025 files `LESS CASH INDENT TK.`); it is often an empty cell, because the customer pays the customs duty himself. The sheets `Sta_Inf`, `Remarks`, `RF` and `Sheet3` are never read, and neither is the commission block in column I.
- Some Pharmaceuticals bills (`EPL`) are saved in the Agrogenics folder. The bill number is unique in the database, so the prefix is not used to pick the customer. A layout now has a list of folders, and the duplicate check runs over all of them, so a bill that sits in both folders counts once.
- A finding that touches every layout: bills of the Dhaka branch are saved with the number on the bill plus 100,000 (the file says `EPL/DK/2026/126`, the database has `2026/100126`; the lines of that file, 23,145.94, equal the saved amount exactly). Branch 5 holds 392 such bills (337 plus 55 partial `_PB` bills), and 111 BAT, 41 Dhaka Ice Cream and many other customers' files are in `DK` folders. The base reader class now adds 100,000 to the serial when the bill number has a `DK` or `DHK` part, and every reader calls it. Before this, a DK file could meet the Chattogram bill of the same number, or no bill at all (`NO_DB_BILL`). One test per reader covers it.
- Tests: the four test files now hold 53 tests with 203 assertions, all passing; Pint is clean. New cases: the Everest reader (both prefixes, the `BILL NO:` label, the empty advance, cash indent, ignored sheets and block, blank template), two command tests (both folders read as one layout, a bill found in both counted once, one folder missing), and the branch offset for each of the six readers.
- Real run, Everest only (read only, local database): 77 spreadsheets, 66 blocks, 99 heads (16 already exist). 54 of the 58 Everest bills in the database are `READY` (35 need no deduction; the rest carry 21,073.44 in total). Eight blocks are `NET_ABOVE_FILE`: the saved amount is more than the file shows after the advance (for example 1217 by 434.29, 889 by 18,266.32, and a draft `F_728.xls` of 200.00 beside the real 728). Four blocks are `NO_DB_BILL`: 3076 and 3106 (December, newer than the statement) and the two files for DK 483.
- The workbook of this run is `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\everest.xlsx` (the scratchpad may be cleared).

## Verification (phase 3, DBL Pharma, 2026-12-15)

- DBL Pharma is a different form: sheet `PHARMA` (the sheets `Statment Info` and `DATA` are never read). The bill number is not in column A; it is the cell right of the label `Bill No:` in column H, written `1539/DBL/CTG /2026` (older files `3099/HPL/CTG /2026`, the company's old short name), so the reader looks for the number in the first ten columns. The line table starts at the row with `Particulars` in column B; the amount column is the one headed `Billed amount in BDT` (H). Lines end at the row `Total :`, which holds the file total; the row `Less -Advance` holds the advance and is an empty cell in these bills, because the customer pays the customs duty himself. The blank template has the number `/HPL/CTG /2026` and gives no block.
- Tests: the four test files now hold 57 tests with 220 assertions, all passing; Pint is clean. New cases: the DBL reader (number in column H, lines with a note but no amount, an advance, the old HPL number, other sheets, the template), a command test, and the DK offset for the DBL number.
- Real run, DBL only (read only, local database): 5 spreadsheets, 4 blocks, 15 heads (7 already exist). 2 of the 3 DBL bills in the database are `READY` and need no deduction (1504: 43,244.59; 1539: 30,274.37). Bill 2813 is `DEDUCTION_TOO_BIG`: the file total is 79,096.29, but the saved amount is 0.00; the statement has no amount for it, so a person decides. File 3099 (December, 19,410.65) has no bill in the database yet and belongs to phase 5.
- The workbook of this run is `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\dbl.xlsx` (the scratchpad may be cleared).

## Verification (phase 3, Healthcare Group, 2026-12-15)

- Healthcare uses the same form as DBL Pharma (the DBL bills carry the old name `HPL`, Healthcare Pharmaceuticals). The group's companies share it: Healthcare Pharmaceuticals (`HPL`), Chemicals (`HCL`), Formulations (`HFL`), Diagnostic (`HCDSL`), Shelaidah Dairy (`SD`) and others. The bill is on the sheet `PHARMA` in 290 of 292 filled files; the sheets `CHEMICAL`, `DIAGONOSTIC` and `SHELAIDAH DAIRY` are blank copies of the form, and in one file each of the last two holds the bill. The reader checks all four sheets; a blank copy has no number and gives no block. The sheets `Statment Info`, `DATA` and `Sheet1` are never read. The bill number is right of `Bill No:` in column H, on row 9 (row 7 or 8 in a few files). The company letters are not used to pick the customer: the bill number is unique in the database. It is its own reader class even though the form matches DBL, as plan 035 asks.
- Tests: the four test files now hold 61 tests with 247 assertions, all passing; Pint is clean. New cases: the Healthcare reader (several company prefixes, a number on row 7, a bill on another company sheet, blank copies give no block, the DK offset) and a command test that reads a Pharmaceuticals bill and a Shelaidah Dairy bill and skips a blank template.
- Real run, Healthcare only (read only, local database): 304 spreadsheets, 292 bill blocks, 137 heads (25 already exist). 257 blocks are `READY` of the 269 Healthcare bills in the database (96 percent), spread over the five Healthcare companies.

| Status | Blocks |
|---|---|
| `READY` | 257 |
| `NO_DB_BILL` | 24 |
| `DEDUCTION_TOO_BIG` | 5 |
| `NET_ABOVE_FILE` | 4 |
| `DUPLICATE_SOURCE` | 2 |

- Only 38 of the 257 `READY` bills need no deduction. The other 219 carry 1,186,636.90 in total: these bills have real VAT and income tax deductions, so decision D1 (which database field takes the deduction) matters most for this customer.
- `DEDUCTION_TOO_BIG`: for example 968 (lines 4,330,289.26, saved 41,964.26) and 2865 (lines 1,277,253.81, saved 6,624.80) have no advance in the file; the statement took one off. `NET_ABOVE_FILE`: 957, 2532, 2863 and 2864 are saved higher than the file shows. Files 1704 and 1704_D have the same total but different lines, so both are left out. The 24 `NO_DB_BILL` blocks are mostly December bills (phase 5).
- The workbook of this run is `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\healthcare.xlsx` (the scratchpad may be cleared).

## Verification (phase 3, Nevian Life, 2026-12-15)

- Nevian uses a wide form: sheet `Dependend Vendor Bill` (one sheet), labels in column B, amounts far right (columns AL to BF), and the rows move by a few lines from file to file (the bill number is on row 9 or 11, the total on row 59 to 61), so every part is found by its label. The bill number is the cell right of `Bill No` (column AV): `1167/NLP/IMP/CTG/2026`. The branch word can also be `DAC` (an air shipment that Dhaka handles, `39/NLP/IMP/DAC/2026`), which is a Dhaka branch bill: the database has it as `2026/100039`. The base reader now takes `DAC` like `DK` and `DHK`. Each line has a Chargeable Bill, a VAT and a Total Amount column; the reader takes the Total Amount of each line, so the lines add up to `Total (A+B+C)` (decision D9).
- A change to the matcher, with tests: a block can carry its own deduction limit. For every other layout it stays 35 percent. For Nevian it is 70 percent, because the gap between the lines and the saved amount holds the non chargeable commission and its VAT, the income tax and the VDS, which the sheet itself lists. Across the 72 real bills the gap runs from 0 to 66 percent of the lines with no cluster, so 35 percent would have rejected 24 of 57 bills for no reason.
- Tests: the four test files now hold 66 tests with 277 assertions, all passing; Pint is clean. New cases: the Nevian reader (the parts found by label with the table shifted two rows, the courier line without an amount and the sub totals left out, the `DAC` branch, a blank template, the DK offset), a command test (a Chattogram bill and a Dhaka air bill, and the Chattogram bill of the same number left alone), and the matcher's own deduction limit.
- Real run, Nevian only (read only, local database): 81 spreadsheets, 72 blocks, 40 heads (11 already exist). 55 of the 57 Nevian bills in the database are `READY` (96 percent); the gap is 2,592,553.99 in total over them. Two blocks are `DUPLICATE_SOURCE`: `308.xlsm` and `310.xlsm` both carry the bill 100310 with different lines (41,513.75 and 41,525.25), so a person decides. The 15 `NO_DB_BILL` blocks are bills newer than the statement (3040, 3078 and 100326 and up), for phase 5.
- The workbook of this run is `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\nevian.xlsx` (the scratchpad may be cleared).

## Verification (phase 3, Radiant, Reckitt Benckiser, SMC and Syngenta, 2026-12-15)

- Radiant (`RadiantBillDetailReader`): one form for the group (Radiant Nutraceuticals, Radiant Pharmaceuticals, Pharmacil, Jenphar). Old files keep the bill on `Sheet1`, new ones on `Radiant_Group`; the other sheets are an address or a blank form (`00/RPL/DK/2020`, serial 0, no block). The company letters in the number (RNCL, RPL, RPCL, PL) are not used, because the bill number is unique in the database.
- Reckitt Benckiser (`ReckittBillDetailReader`): sheet `RECKITT`, number `686/RBBL/CTG/2026`. One bill holds a C&F part, a Transport part and a reimbursement part; the `ADD VAT 15%` rows are lines (the total includes them) and the `TOTAL=` rows are not.
- SMC (`SmcBillDetailReader`): the C&F form (sheet `RF` in 2025 and early 2026, `SMC` after that) has three number shapes (`324/CTG/SMC/2026`, `95/DK/SMC/2026`, `BILL NO: 10/SMC/CTG/2025`). The row `Less Income Tax On C&F Com.` is a deduction, not the advance. A `SUB TOTAL` row is not a line, and a `TOTAL PORT VAT` row is a line only when it has an amount in column H (bill 687: the file total includes it). The folder `SMC Transprot Bill` holds a second form, one line per truck, on `Sheet1`; the bill number has five shapes (`02/T/SMC/2026`, `29/CTG/T/SMC/2026`, `28/SMC/CTG/T/2026`, `14/2026`, `2026/17`) and the database saves these bills as 200000 plus the number (2026/200002), in the Chittagong branch.
- Syngenta (`SyngentaBillDetailReader`): its own template, sheet `Bill Template_Chevron Lines`, number `1884/SBL/CG/2026` (`CG` for Chattogram, `DK` for Dhaka). Lines are the amounts in column J; the advance income tax and VAT rows have an amount only in column I and are not lines. The file total is `TOTAL COST`, the advance is `Less: Advance Duty Paid by SYNGENTA`.
- Branch: a Dhaka (`DK`) bill is saved as the number plus 100,000 and sits in branch 5 (Head Office); on the local database all 29 such bills of these six customers are in branch 5. The matcher compares the number only, not the `branch_id` column; the import (phase 4) should also check that the branch fits the folder.
- Tests: the four test files hold 85 tests with 362 assertions, all passing; Pint is clean. New cases: each reader on its own form, the blank forms, the `SUB TOTAL` and port VAT rows, the five transport number shapes, the DK offset for the four readers, and one command test for each layout (a Dhaka bill never meets the Chattogram bill of the same number).
- Real run (read only, local database; `chevron_bill_items` still 0 rows):

| Layout | Files | Blocks | Ready | Not ready |
|---|---|---|---|---|
| Radiant group | 85 | 70 | 57 of 65 bills (56 need no deduction) | 8 `NET_ABOVE_FILE`, 2 `DEDUCTION_TOO_BIG`, 3 `NO_DB_BILL` |
| Reckitt Benckiser | 157 | 136 | 125 of 132 bills (48 need no deduction) | 4 `NET_ABOVE_FILE`, 1 `DEDUCTION_TOO_BIG`, 6 `NO_DB_BILL` |
| SMC | 221 | 196 | 171 of 191 bills: C&F 131 of 151, Transport 40 of 40 (44 need no deduction) | 19 `NET_ABOVE_FILE`, 6 `NO_DB_BILL` |
| Syngenta | 81 | 66 | 52 of 66 bills (46 need no deduction) | 6 `DEDUCTION_TOO_BIG`, 3 `NET_ABOVE_FILE`, 1 `DUPLICATE_SOURCE`, 4 `NO_DB_BILL` |

- Heads: Radiant 140 (19 already exist), Reckitt 74 (10), SMC 152 (31), Syngenta 50 (5).
- Left for a person: Reckitt 2082 has a typo in the commission cell (assessable value 82,725,214,224), so the file total is 289,574,994.92; with the cell fixed the lines equal the saved 65,698.96. Radiant 890 and 2850 show customs duty as a line but the advance cell is empty. Syngenta 86, 87, 297 and 3026 are saved with 0.00 in the statement, so any file amount is above it. The SMC November files (2502 and others) have a blank transport amount in the file but the saved amount includes it. Seven Radiant `NET_ABOVE_FILE` bills (25, 64, 66, 77, 787, 788 and the copies `1127-USER`, `246 DUB`) are saved higher than the file shows. The `NO_DB_BILL` blocks are December bills and Dhaka bills newer than the statement (phase 5).

## Verification (phase 3, Renata, PADMA and Odessa, 2026-12-15)

- Odessa (`OdessaBillDetailReader`): sheet `BILL`, number `1775/OFL/CTG/2026`; a letter after the serial (`109/C/OFL/...`, `109/T/OFL/...`) tells C&F from Transport, and a number without a letter takes the title above it. The body is the standard one: header `PARTICULAR`, amounts in the column `TAKA`, `TOTAL TK.` and `LESS ADVANCE` in column F.
- Renata (`RenataBillDetailReader`) and PADMA (`PadmaBillDetailReader`) come in three forms:
  - The standard sheet (`BIL`, `BILL`, `DHAKA ICE`, `PADMA`, `PLTL`). Renata holds a C&F bill and a Transport bill in one sheet, each with its own number (`164/C/RP/CTG/2026`, `165/T/RP/CTG/2026`, `BILL NO: 1646 /C/RP/...`, `01/RP/CTG/2025`). PADMA's number carries the company letters (`175/PBL/CTG/2026`, `02/PLTL/DK/2026`), which are not used to pick the customer.
  - PADMA's sheet `BILL (2)`: the number is `CNF_IMCTG_PLTL_2026_001643` in column B, amounts in column I.
  - The sheet `C & F Bill Report`, the bill this system prints, used by both customers from April 2026 (`CNF_IMCTG-RL-2026-000553`). It is read by the trait `ReadsBillReportSheet`, found by label: the `Particulars` header, the `Amount` column, the `Total` row and the `Less` row. The wider May form puts the label in column C and the commission and total one column left of the header, so the amount is taken from the header column or its neighbour. A `CNF_IMDK-...` number is a Dhaka bill (offset 100,000). This is the one shared piece between two readers; plan 035 D14 allowed it because it is this system's own print.
- A change in the Renata standard form, with a test: an amount with no label in column A takes the nearest label above it (the `CUSTOMS EXPENSES` heading). Bills 33 and 34 carry 3,000.00 in such a row, so their lines were 3,000.00 short of the file total before.
- Tests: the four test files hold 102 tests with 440 assertions, all passing; Pint is clean. New cases: each reader on its forms, the DK offset for each, blank forms, the unlabeled amount, and one command test per layout (Renata with a Transport block and a printed bill, plus the warehouse file with no known form; PADMA with all three forms and a Dhaka bill that never meets the Chattogram bill of the same number; Odessa with a Transport block the database does not have).
- Real run (read only, local database; `chevron_bill_items` still 0 rows):

| Layout | Files | Blocks | Heads | Ready | Not ready |
|---|---|---|---|---|---|
| Renata | 359 | 572 | 230 (41 exist) | 335 of 596 bills (C&F 182 of 354, Transport 153 of 242); 180 need no deduction | 129 `NO_DB_BILL`, 98 `NET_ABOVE_FILE`, 4 `DUPLICATE_SOURCE`, 3 `LINES_NE_TOTAL`, 3 `NO_PARTICULAR_TABLE` |
| PADMA | 346 | 326 | 125 (35 exist) | 294 of 322 bills; 293 match exactly | 27 `NO_DB_BILL`, 2 `LINES_NE_TOTAL`, 2 `DUPLICATE_SOURCE`, 1 `NET_ABOVE_FILE` |
| Odessa | 170 | 161 | 38 (15 exist) | 155 of 189 bills, all exact | 3 `DEDUCTION_TOO_BIG` (108, 109, 144: a duty line with the advance cell empty), 3 `NO_DB_BILL` (Transport blocks, the database has only C&F) |

- Renata `NET_ABOVE_FILE` (98): the statement saved one amount for the C&F and the Transport bill of a file together (decision D2), so the C&F block alone is below it. Adding the Transport block of the same file brings 96 of the 98 into a gap of 0 to 15 percent (median 7 percent), which is the usual size of the VAT, TDS and income tax deductions. None is exact, so this is a plausible reading, not a proof. The matcher does not merge the two blocks yet; that is part of phase 4 once you confirm D2. The other two have no Transport block in the file.
- Left for a person:
  - Renata 733, 741 and 742 (printed bill, May): the lines equal the saved amount to the paisa (55,673.74 for 733) but the file's own `Total` cell is higher (86,916.74). The cached total is probably stale. The matcher rejects them (`LINES_NE_TOTAL`) because lines must equal the file total.
  - PADMA 461 and 784 (printed bill): the lines are exactly 500.00 below the file total, and the saved amount equals the file total less the advance, so the statement used the file total. There is no row to find the 500.00 in.
  - Renata 16 (2025), 166 and 2119: the bill has a title but no line with an amount (`NO_PARTICULAR_TABLE`). The warehouse file `RENATA WAREHOUE BILL 08 Aug 3080.xls` has no known form and gives no block.
  - 12 Odessa template files, no number, no block.
- The workbooks of this run are in `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\` (`renata.xlsx`, `padma.xlsx`, `odessa.xlsx`; the scratchpad may be cleared).

## Verification (phase 3, NAS Freights & Logistics and NAS Trading, 2026-12-15)

- NAS Freights & Logistics (`NasFreightsBillDetailReader`): sheet `BILL`, standard body like Odessa, number `2687/NFL/CTG/2026` or `399/NFL/DK/2026` (a Dhaka bill, saved as the number plus 100,000). The advance cell is empty in these files, because the customer pays the customs duty himself. A few files carry the printed sheet `C & F Bill Report` (`CNF_EXCTG-RL-2026-000970`, read by the shared trait `ReadsBillReportSheet`). `Sheet1` of `2026.09.10.xlsx` is only a list of bill numbers with no amounts and is not read.
- NAS Trading (`NasTradingBillDetailReader`): sheet `BILL`, the same two-bill form as Dhaka Ice Cream: a detail form titled `OTHER'S COST` on top, the `C&F BILL` below it with number `1211/NAS/CTG/2026`. The reader keeps the C&F bill and drops the detail form; the transport form on the right (columns I to O) and the sheet `ACE T` are never read. The advance is the number between `TOTAL TK.` and `BALANCE TK.` in column H.
- Tests: the four test files hold 111 tests with 472 assertions, all passing; Pint is clean. New cases: each reader on its form, blank forms, the printed bill, the DK offset (three rows added to the provider), and a command test per layout (a Dhaka bill never meets the Chattogram bill of the same number; the NAS Trading advance).
- Real run (read only, local database; `chevron_bill_items` still 0 rows):

| Layout | Files | Blocks | Heads | Ready | Not ready |
|---|---|---|---|---|---|
| NAS Freights & Logistics | 273 | 263 | 11 (4 exist) | 164 of 183 bills; 162 need no deduction (39,984.76 in total over the other two) | 80 `NO_DB_BILL`, 18 `DEDUCTION_TOO_BIG`, 1 `LINES_NE_TOTAL` |
| NAS Trading | 45 | 38 | 12 (1 exists) | 32 of 35 bills, all exact | 3 `DEDUCTION_TOO_BIG`, 3 `NO_DB_BILL` |

- Left for a person:
  - NAS Freights 2785 to 2790 and 3007 to 3018 (18 bills): the statement saved them with 0.00, so any file amount is above it (like Syngenta 86, 87, 297 and 3026).
  - NAS Freights 2257: the saved amount equals the file total (23,551.71), but the lines are exactly 500.00 below it, like PADMA 461 and 784. There is no row with 500.00 to find.
  - NAS Trading 877, 943 and `1140-USER`: the `LESS ADVANCE TK.` cell is empty, but the statement took 1,209,809.05, 3,900,000.00 and 10,200,000.00 off. Same case as the 15 Dhaka Ice Cream bills with a blank advance.
  - The `NO_DB_BILL` blocks are bills newer than the statement (NAS Freights Dhaka 399 and up, and the CTG bills of December; NAS Trading 252, 955 and 1806), for phase 5.
- The workbooks of this run are `nas-freights.xlsx` and `nas-trading.xlsx` in `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\` (the scratchpad may be cleared).

## Verification (phase 3, the small customer folders, 2026-12-15)

- The remaining folders (about 50, 370 spreadsheets, none above 38 files) use one standard form, so one reader, `SmallCustomerBillDetailReader`, and one layout `small-customers` with 49 folders and one customer pattern each. The company letters in the number (CBL, UAL, XCL, RFE, DFL and so on) are not used; the bill number is unique in the database.
  - A bill starts at a cell in column A like `1940/CBL/CTG/2026`, `BILL NO: 12 /UAL/CTG/2026` or `12/DK/SSC/2026` (the branch before the letters). A `C` or `T` letter after the serial, or the title above the number, gives the type.
  - The sheet name changes from folder to folder (`BILL`, `RF`, `CDE`, `PPL`, `GSK`, `DHAKA ICE`, `ICEcream`, `New`, `Sheet1`), so every sheet is read except `CUSTOMER NAME`, `Statement Info`, `REPORT`, `ACE T`, `DATA`, `Old`, `Remarks`, `Addi`, `Sea`, `Sheet2` and `Sheet3`. A sheet with no bill number gives no block.
  - The printed sheet `C & F Bill Report` (Bridge Pharma, Hengchen, Union) goes through the shared trait. A transport bill with no line is an unused copy of the form (every Coats file has one) and gives no block. An amount with no label takes the heading above it, as for Renata.
  - Branch: the branch word of the number decides, and so does a folder named `DK` or `DHK` in the path, because DSM bill 255 is written `255/DSM/CTG/2026` in the DK folder and the database has `2026/100255`. The company letters are never taken for a branch: Denim Agro Chemicals writes `DAC`, which the shared `branchSerial` takes for a Dhaka air bill, so the first run matched Denim bill 51 to Xclusive Can `2026/100051`. This reader no longer uses `branchSerial`.
- Two folders use a form that is already read. `VISTUBA -BANGLADESH` is the Nuvista form with other letters (`BILL NO: VBL/CTG/2026/2077`), so the Nuvista number pattern now takes two to four letters and the folder is on the Nuvista layout. `MILLENNIAL PACK` has the sheet `Radiant_Group` and is on the Radiant layout.
- Tests: the four test files hold 117 tests with 508 assertions, all passing; Pint is clean. New cases: the reader on any company letters, the unused transport copy, a transport bill with the same number, the advance, the five branch cases (word, DK folder, `DAC` company letters, branch before letters, CTG), the sheet pattern, the blank form, the printed bill, the Nuvista pattern with Vistuba's letters, and a command test with Coats (a C&F bill and its `_PB` Transport bill), Denim and DSM.
- Real run (read only, local database; `chevron_bill_items` still 0 rows): 331 spreadsheets, 261 blocks, 306 heads (44 already exist). 213 of the 246 bills of these customers are `READY` (172 need no deduction; the other 41 carry 341,728.59 in total). The others: 37 `NO_DB_BILL`, 5 `NET_ABOVE_FILE`, 5 `DEDUCTION_TOO_BIG`, 1 `LINES_NE_TOTAL`.
  - Largest customers: Coats 59 of 66 bills (the `_PB` Transport bills included), RX Nutrivet 34 of 35, Transcom 18 of 18, Xclusive Can 12 of 14, Bridge Pharma 10 of 13, United Aygaz 9 of 10.
  - Vistuba is `READY` on the Nuvista run (19 of 20 blocks; the twentieth is the cancelled Part B) and Millennial Pack on the Radiant run (58 `READY`).
- Left for a person:
  - Dan Foods 189 (two files with different lines, 1,663,317.87 and 1,659,702.21, against 143,317.87 saved) and 2078 (gap 1,500,000.00), General Electronics 1871 (gap 1,500,000.00): the advance cell is empty but the statement took it off. Naztex 887 is saved with 0.00.
  - Coats 1712 Transport (file 20,585.00, saved 27,790.00), 2324 and 2325 (saved 4,000.00 above the file), 2479 (lines 29,753.64, file total 27,307.57). Daiki Axis 3000 (saved 280,763.18, file 138,799.26). Xclusive Can DK 34 (saved 13,996.80, file 12,816.80).
  - Denim Agro Chemicals 51: the cell says year 2026, the file sits in the folder 2025 and its lines are 320,000.00 above the saved `2025/051` (28,950.77), so the year in the cell is probably wrong. It is listed as `NO_DB_BILL`.
  - Folders with only blank forms (no serial written): Coca Cola, Connell Caldic, Summit Communications, Robi, Unihealth and Unimed. No customer of them has bills in the database. A few other files are blank templates (`... FORMATE.xlsm`).
  - The `NO_DB_BILL` blocks are bills newer than the statement (General Electronics 8, Dan Foods 6, United Aygaz 4, DSM 2, Ethical Drugs 2, Naztex 2, Q Pail 2 and one each for ten more folders), for phase 5. Bridge 971 to 973 and Grameen Danone 1078, 1152, 1224 and 1225 are in the database but have no file.
- The workbooks of this run are `small-customers.xlsx`, `nuvista.xlsx` and `radiant.xlsx` in `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\` (the scratchpad may be cleared).

## Verification (phase 3, the run on every folder, 2026-12-15)

- One run of `chevron:export-bill-details` on the whole folder (no `--customer`), read only on the local database (`chevron_bill_items` still 0 rows). It wrote one workbook: `C:\laragon\www\cnf-erp\storage\app\046-bill-details\bill-details.xlsx` (1.0 MB, git-ignored; the run itself wrote `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\046-run\all.xlsx`).
- The folder holds 3,934 spreadsheets. 3,709 were read; the other 225 sit in 40 `WORK BIN` folders, which are skipped on purpose (plus lock files: none). The run took about 8 minutes.
- Workbook sheets: `Bills` 3,931 rows (one per block found), `Items` 22,212 lines (`READY` blocks only), `Heads` 1,398, `Problems` 851.
- Blocks by status: `READY` 3,080, `NO_DB_BILL` 487, `NET_ABOVE_FILE` 206, `DEDUCTION_TOO_BIG` 78, `DUPLICATE_SOURCE` 53, `LINES_NE_TOTAL` 10, `NO_PARTICULAR_TABLE` 9, `AMBIGUOUS` 8. No bill is `READY` twice.
- The 4,003 database bills, one by one:

| Result | Bills | Share |
|---|---|---|
| `READY` (lines, advance and deduction can be written) | 3,080 | 77 percent |
| A block found but not ready (`NET_ABOVE_FILE` 191, `DEDUCTION_TOO_BIG` 74, `DUPLICATE_SOURCE` 14, `LINES_NE_TOTAL` 10) | 288 | 7 percent |
| No block | 635 | 16 percent |

- The 635 with no block: 211 are suffix bills (decision D10), 306 have no file with their number in any folder, and 118 have a file with the same number in the name. Of those 118 only some are real misses; many are the same number in another customer's folder (Aristo 426 against `NAS F&L/DK/12 DECEMBER/426.xlsm`). The real misses are three reader gaps, now tasks 3.14 to 3.16:
  - Aristo: 23 files of May 2026 and later carry only the printed `C & F Bill Report` sheet, which the Aristo reader does not read (44 Aristo bills, C&F and Transport).
  - Renata: the printed bill of a Transport bill has the number `TRN_IMCTG-RL-2026-000761`, and the shared trait takes only `CNF_` (19 Renata Transport bills).
  - BAT: 17 plain bills have a file that is not read: the number `BILL NO:2171 BAT-CTG-2026-` has no digits after the last hyphen, and the export form on `Sheet1` (`947 EX.xls`, `BAT-CTG-2026-951`) is not read at all. The other 110 BAT bills without a block are suffix bills.
- By customer (bills in the database, ready, a block that is not ready, no block); every customer not listed is fully `READY`:

| Customer | Bills | Ready | Not ready | No block |
|---|---|---|---|---|
| British American Tobacco | 736 | 571 | 38 | 127 |
| Renata | 596 | 335 | 103 | 158 |
| Aristopharma | 334 | 152 | 25 | 157 |
| Beximco | 307 | 209 | 7 | 91 |
| Health Care Pharmaceuticals | 200 | 192 | 6 | 2 |
| SMC | 191 | 171 | 19 | 1 |
| Odessa | 189 | 155 | 3 | 31 |
| Dhaka Ice Cream | 184 | 162 | 22 | 0 |
| NAS Freights & Logistics | 183 | 164 | 19 | 0 |
| PADMA Lami Tube | 157 | 139 | 2 | 16 |
| Reckitt Benckiser | 132 | 125 | 5 | 2 |
| Syngenta | 66 | 52 | 9 | 5 |
| Coats | 66 | 59 | 4 | 3 |
| Nevian Life | 57 | 55 | 1 | 1 |
| PADMA Blowing | 56 | 51 | 0 | 5 |
| PADMA Cans & Closures | 41 | 39 | 1 | 1 |
| PADMA Crown | 36 | 34 | 0 | 2 |
| RX Nutrivet | 35 | 34 | 0 | 1 |
| Radiant Pharmaceuticals | 35 | 32 | 3 | 0 |
| NAS Trading | 35 | 32 | 2 | 1 |
| Radiant Nutraceuticals | 27 | 22 | 5 | 0 |
| Everest Agrogenics | 24 | 20 | 4 | 0 |
| Grameen Danone | 6 | 2 | 0 | 4 |
| ICDDRB | 5 | 0 | 0 | 5 |
| Shelaidah Dairy | 4 | 0 | 0 | 4 |
| Interstoff | 2 | 0 | 0 | 2 |

  - The long tail (about 50 customers with 1 to 30 bills) is fully `READY` or short by one to three bills. Customers with no folder at all: Saify Traders, Tasmia Cosmetics, Social Marketing Company, "845", Centre for Woman and Child Health and UNFPA (one bill each). Shelaidah Dairy's four bills have files in the Health Care folder under another customer's number list and are not matched. Grameen Danone 1078, 1152, 1224, 1225, Bridge 971 to 973 and ICDDRB's five bills have no file.
- Heads: the `Heads` sheet holds 1,398 distinct heads: 116 exist, 1,282 are new. 310 of the new ones have a near existing head in `nearest_existing_head` (for example `Add Vat on Transport 15%` against `VAT ON TRANSPORT-15%`). The new heads carry 9,965 of the 22,212 lines. None has a category yet, so phase 4 needs a person to set the category of each new head (the sheet has a dropdown) and to join the near duplicates before the heads are created. The largest: `AGENCY COMMISSION @ 0.30% ON INVOICE VALUE` (609 lines), `B/L CHARGE` (479), `AGENCY COMMISSION @ 0.20% ON ASSESSABLE VALUE` (348), `ADD VAT 15%` (243), `Customs Duty` (231).
- Bills newer than the statement: 487 `NO_DB_BILL` blocks, for phase 5.

## Verification (phase 3, reader gaps 3.14 to 3.16, 2026-12-15)

- Changes: the shared printed-bill trait now takes the prefix `TRN_` as well as `CNF_`, and a `TRN_` number makes the block a Transport block (3.15). The Aristo reader reads the `C & F Bill Report` sheet through the trait (3.16). The BAT reader reads the sheets `BILL` and `Sheet1`, and the number `BILL NO:2171 BAT-CTG-2026-` with the serial before the letters (3.14).
- Tests: three reader tests and one command test (Aristo printed C&F and Transport bills, Renata `TRN_` bill saved as `2026/000761_PB`). The four bill-detail test files pass: 121 tests, 527 assertions.
- A second run on every folder (read only, `chevron_bill_items` still 0 rows) wrote `all2.xlsx`, copied over `storage\app\046-bill-details\bill-details.xlsx` (1.0 MB). 3,709 files read, 3,995 blocks (64 more), 1,407 heads.
- Blocks by status: `READY` 3,130 (was 3,080), `NO_DB_BILL` 488, `NET_ABOVE_FILE` 207, `DEDUCTION_TOO_BIG` 78, `DUPLICATE_SOURCE` 60, `AMBIGUOUS` 13, `LINES_NE_TOTAL` 10, `NO_PARTICULAR_TABLE` 9. No bill is `READY` twice, and no bill that was ready before is lost.
- The 4,003 database bills: `READY` 3,130 (78 percent), a block that is not ready 301, no block 572 (204 of them suffix bills, decision D10).
- Gain by customer: Aristo +22 (152 to 174 ready), BAT +12 (571 to 583), Renata +16 (335 to 351). That is 50, not the 80 I expected from the counts of the gaps:
  - Aristo: the 23 files with only the printed sheet hold one bill each. 22 give a ready bill; the 23rd is `731.xlsx` (task 3.17). The 44 I counted before assumed two bills per file. The other 2026 Aristo files without a block are 14 blank templates (`Aristopharma CTG.xls`, `Druft.xls` and similar).
  - Renata: 16 of the 19 Transport bills are ready. Files `1068.xlsx` and `1080.xlsx` print the same Transport number `TRN_IMCTG-RL-2026-001080` (job `CF_IMCTG-2026-000930`) with lines of 34,500.00 and 40,500.00 against a saved 29,400.00, so both are `DUPLICATE_SOURCE` and a person must pick one.
  - BAT: 12 of the 17 are ready. The export forms `947 EX.xls`, `947 EX -C.xls`, `947 EX-USER.xls`, `951 EX -C.xls`, `952 EX.xls`, `952 EX-USER.xls`, `953 EX.xls` and `953 EX -C.xls` come in several copies of one bill with different lines, so they are `DUPLICATE_SOURCE` (5) or `AMBIGUOUS` (5, no customer). Bill 2171 is `NET_ABOVE_FILE` (saved 63,140.68, file 56,399.21). `164.xlsm` is a Transport block for Dhaka bill `2026/100164`, which the database does not have.
- Customers whose counts changed (bills, ready, a block that is not ready, no block): BAT 736, 583, 45, 108; Renata 596, 351, 104, 141; Aristopharma 334, 174, 25, 135.

## Verification (phase 3, task 3.17, 2026-12-15)

- The shared printed-bill trait now also takes the prefix `DAM_` (`DAM_IMCTG-APL-2026-000731`): a bill of customer charges only (jetty expenses, shipping charge, container repair). It is saved as a C&F bill, like database bill `2026/731` (11,692.50). The advance row also accepts the spelling `BALANSE` as the end marker.
- Test: the Aristo reader test reads a `DAM_` number as a C&F block of year 2026, serial 731. The four bill-detail test files pass: 121 tests, 528 assertions.
- The real `731.xlsx` alone: 1 block, `READY`, 2 heads. A third run on every folder (read only) wrote `all3.xlsx`: 3,996 blocks, 1,408 heads, `READY` 3,131 (one more than before), the other statuses unchanged. It is copied to `storage\app\046-bill-details\bill-details-new.xlsx`, because `bill-details.xlsx` was open in Excel and could not be overwritten.
- The 4,003 database bills: `READY` 3,131 (78 percent), a block that is not ready 301, no block 571.

## Verification (phase 3, customer names and file copies, 2026-12-15)

- The owner opened `bill-details.xlsx` and found two things: some rows had no customer name, and some rows said `DUPLICATE_SOURCE` where the bill is only a C&F bill and its Transport bill. Both were real.
- **Customer name (3.18).** Before, 510 of 3,996 rows had an empty customer (488 `NO_DB_BILL`, 13 `AMBIGUOUS`, 9 `NO_PARTICULAR_TABLE`), because the name came only from the database bill. Now a block with no database bill gets, in this order: the customer of the database bills that fit its number; the customer named in the file; the customer of the other bills of the same folder; the only customer of the layout; the customer whose name starts like the folder name. In a folder of several customers the name written in the file (under `TO.` or `ADDRESS:`, or after `Party Name :`) decides before the company letters in the bill number, because the letters are often left from the bill the file was copied from (in PADMA the letters `PLTL` sit on bills of seven customers). A customer that the database does not have (Alpha Logistics, Sasha Corporation, Healthcare Diagnostic Center) is shown as the file writes it, and the note says so; these must be registered first (phase 4). Result on the real folders: 0 empty customers.
- **Duplicates (3.19).** A bill's C&F and Transport blocks were never compared with each other. The 60 `DUPLICATE_SOURCE` rows were the same bill in two files (`868.xls` and `868-USER.xls`), and in many the amounts were identical and only a line was spelled differently (`Wharfrent Charge ... R-` and `Wharfrent Charge ...`). The matcher now compares amounts, not wording, so 7 more bills are `READY`. The status is split in three:
  - `SAME_AS_OTHER_FILE` (30 blocks): a copy with the same amounts; the first file is used.
  - `OTHER_FILE_USED` (3): another file explains the saved amount to the paisa and is used.
  - `FILES_DIFFER` (20): the files give different amounts and none fits to the paisa. These are the only ones still listed as problems. BAT 868 and 939 (Transport 161,115 against 140,100.02), 937, 947, 952, 2517, 2627 and 2629; Nevian 308 and 310; Renata 1068 and 1080. The note names the files and says "file name says N" where a file is named for another bill (`2629.xlsx` holds the number 2627). The `Problems` sheet leaves out the first two statuses, and the `Status` column shows them in grey, not red.
- **Shelaidah Dairy.** The customer has 4 bills (2897, 73, 217, 642) with files in the Health Care folder, but the layout did not list the customer, so they never matched. It does now, and 4 more bills are `READY`.
- Tests: the four bill-detail test files pass, 125 tests, 551 assertions (new: a copy with a differently spelled line, `FILES_DIFFER` note with the file name, customer of a bill the database lacks in a folder of one customer and of several, a customer named in the file, a customer the database does not have).
- A run on every folder (read only) wrote the workbook `C:\laragon\www\cnf-erp\storage\app\046-bill-details\bill-details-new.xlsx` (1.0 MB; `bill-details.xlsx` is open in Excel and could not be overwritten): 3,996 blocks, 1,415 heads, `READY` 3,142, `NO_DB_BILL` 484, `NET_ABOVE_FILE` 207, `DEDUCTION_TOO_BIG` 78, `SAME_AS_OTHER_FILE` 30, `FILES_DIFFER` 20, `AMBIGUOUS` 13, `LINES_NE_TOTAL` 10, `NO_PARTICULAR_TABLE` 9, `OTHER_FILE_USED` 3.
- The 4,003 database bills: `READY` 3,142 (78 percent), a block that is not ready 293, no block 568.

## Verification (phase 4, the import API, 2026-12-15)

Built: `BillDetailWorkbookReader` (reads the three sheets by column name), `BillDetailImporter` (preview and import), `BillDetailImportController` (`preview`, `import`), and the two routes `POST /api/chevron/bill-details/import/preview` and `/import` in `routes/api.php`, without `import.auth` (task 4.6 and decision D8 stay open).

Tests: `BillDetailImportTest` has 11 tests (142 assertions), and the bill-detail and statement-import files together pass (143 tests, 766 assertions), Pint clean. They cover:
- preview writes nothing and says what it would do
- the import creates the heads and the category first, turns on a job-only head, fills the bills, and the saved amount does not change (`net_payable = total_payable - less_customs_duty_tax - income_tax_cnf_com`, `due_amount` and `advance_amount` untouched)
- the same file uploaded again changes nothing
- a failed bill is listed, and the next upload with the fixed workbook finishes it
- a posted voucher skips the bill, a cancelled one does not
- a head with no category that the database lacks fails its bills and creates nothing
- each check names its reason: `lines_mismatch`, `deduction_mismatch`, `negative_deduction`, `bill_changed`, `type_mismatch`, `no_lines`, `not_found`, `no_amount`
- a bill listed twice as `READY`, a bill that changed after the workbook was made, 502 bills in two calls (500 and 2), a workbook that is not the export

Real workbook, read only against the local database (the preview; nothing was written): `storage/app/046-bill-details/bill-details-new.xlsx`, 3,996 bills.

| | |
|---|---|
| `READY` in the workbook | 3,142 |
| Would be filled | 3,051 bills, 22,310 lines, lines 2,997,104,180.17, deductions 11,760,823.36 |
| Not filled, `no_amount` | 91 |
| Heads to create | 1,296, in categories that already exist (none new) |
| Job-only heads to turn on | 74 |
| Skipped, other reasons | 0 |

The preview found two things that I fixed before this run:
- **Every new head had a blank category**, so 3,037 bills would have failed with `head_missing`. The export now fills a category for each new head (D12). 1,296 heads start in `General` unless a near head has another category, and the user changes the wrong ones in the `Heads` sheet before the upload.
- **91 `READY` bills have no saved amount in the workbook**: 79 `_PB1`, 3 `_PB` and 9 others, mostly BAT. The statement saved them with 0.00, and the file's advance equals its lines. Any file that is fully paid by advance fits a 0.00 bill, so this match is weak. The import does not fill them and lists them as `no_amount`. They are for a person to check.

The real import on MySQL is in the phase 6 section below.

## Verification (phase 5, bills the database lacks, 2026-12-16)

The run on every folder found 484 blocks the database does not have: `NEW_BILL` 357, `IN_OTHER_BILL` 99, `NUMBER_TAKEN` 15, `FILES_DIFFER` 6, `SAME_AS_OTHER_FILE` 4, `LINES_NE_TOTAL` 3. Workbook: `storage/app/046-bill-details/bill-details-new.xlsx`.

Of the 357, the import would create **130 bills (724 lines, net 28,138,771.49)** today. The other 227:

| Reason | Bills | Why |
|---|---|---|
| `job_not_found` | 138 | Mostly Dhaka jobs that are newer than the database (import jobs after 276, export jobs after 98) |
| `job_other_customer` | 35 | 25 are NAS Freights Dhaka numbers 137 to 163, where the ERP has those import numbers for other customers. Others are two records of one company: Dhaka Ice Cream and "Dhaka ICE Cream Industries Limited (Polar)", Syngenta (BD) and Syngenta Bangladesh |
| `net_negative` | 26 | The advance is above the lines |
| `no_bill_date` | 15 | Nevian: the form has no date |
| `bill_date_odd` | 11 | A date after today or of another year |
| `customer_not_found` | 2 | Healthcare Diagnostic Center, Sasha Corporation |

## Verification (phase 6, tests and local check, 2026-12-16)

**6.3** The real workbook was sent through the API routes on the local MySQL database inside one transaction that was rolled back. Seven calls of 11 to 26 seconds, 214 MB of memory at most:
- Filled 3,051 of 3,051 previewed bills and created 130 of 130; 23,034 lines, 1,338 heads created, 74 job-only heads turned on, all as previewed.
- On the saved bills only `sub_total`, `total_payable`, `less_customs_duty_tax`, `income_tax_cnf_com` and the update stamp changed. `net_payable` and `due_amount` did not move on any bill.
- Every bill with lines adds up to 0.01, and no line lacks a head or a category.
- An eighth upload wrote nothing. After the rollback the counts and sums were as before (only the next ids of the tables moved on).

The first run found a bug that the sqlite tests had missed. Two bills (2026/001992 and 2026/191) have lines that add up to 0.01 less than the saved amount, because the file keeps more decimals. One was rejected and the other had its saved amount lowered by 0.01. Now the lost paisa goes to the biggest line and the saved amount is checked exactly.

**6.4** Show, edit, print and the General print were opened for 8 kinds of bill with lines (BAT format and no format, C&F and Transport, saved and new): 28 pages, all 200 and all showing the biggest line. No other customer has a print format set in the local database, so the other 12 formats were not opened with imported lines.

**6.5** The Chevron test folder: 934 passed, 12 failed. The same 12 fail with the committed route file in place: 10 in `DhkJobExpenseImportTest`, `MoneyReceiptTest` (customer list shows the stored advance balance) and `SettingsRolePermissionTest` (data set 24). Pint is clean.

## Verification (phase 7, task 7.2, 2026-12-16)

New tests in `BillDetailImportTest`: the receipt has the bill's date, customer, branch, job and amount; the bill's due amount does not change; another advance of the customer stays unused and the balance ends where it was; a second upload adds no receipt; an advance that covers the bill approves it; `DUTY` gets no receipt; an unknown type, a bill without a job and an existing receipt each stop their bill with a reason; a chunk that fails leaves no receipt; a workbook without `advance_type` is refused. The export tests check `DUTY` for Syngenta and `ADVANCE` for NAS Trading.

The bill detail, export, bill advance, money receipt and statement import tests: 272 passed, 1 failed (`MoneyReceiptTest` customer list shows the stored advance balance, which failed before this plan). One receipt was also saved on the local MySQL database in a transaction that was rolled back.

## Verification (phase 7, task 7.3, 2026-12-17)

The whole folder was exported again with the `advance_type` column and the workbook is `storage/app/046-bill-details/bill-details-new.xlsx`. It was sent through the API on the local MySQL database inside one transaction that was rolled back. Seven calls of 20 to 36 seconds, 224 MB of memory at most:
- 3,051 saved bills filled, 131 new bills created, 23,043 lines, 836 Advance receipts of 2,571,771,321.10 in all (819 for saved bills, 17 for new ones). The 42 Syngenta bills got no receipt.
- `due_amount` did not move on any saved bill, and equals `net_payable - advance_amount` on every bill.
- Every receipt has the date, customer, branch, job and amount of its bill; one receipt per bill; receipt numbers are unique.
- Every customer day closes as before the import, and the running balance is never below 0 (37 customer and branch pairs).
- The stored balance equals the live one for every customer with a new receipt. Two stale ones were corrected on the way: customer 14 from 0 to 13,000.00 and customer 264 from 4,000.00 to 5,000.00.
- No job has two bills that use an advance, so no print shows the advance of another bill.
- An eighth upload wrote nothing. 149 pages (bill show, edit and print, customer statement, receipt show and print) opened without an error. After the rollback the database was as before.

The preview had said 130 new bills. The run crossed midnight, and 2026/003100 (dated 2026-12-17, 9 lines) stopped being a date after today. The other new bills with a later date become possible on their day in the same way.

The preview was also sent over HTTP to the running local server: 200. The older `bill-details.xlsx` in the same folder lacks `advance_type` and is refused.

## Verification (phase 8, 2026-12-17)

The bill detail, export, Dhaka job import and bill advance tests: 226 passed. The whole folder was exported again, against a copy of the database as it was before the first upload, so the workbook works for a database with and without that upload. It is `storage/app/046-bill-details/bill-details-all.xlsx` (`bill-details-new.xlsx` is the older one of phase 7). It was then sent through the API on two copies:

| | Copy of today's database | Copy from before the first upload |
|---|---|---|
| Calls | 1 | 8 |
| Saved bills filled | 194 | 3,245 |
| New bills created | 211 | 338 |
| Advance receipts | 133 (134,414,103.26) | 969 (2,706,185,424.36) |
| Jobs registered | 152 | 152 |
| Left for a person | 20 | 20 |

On both: no due amount of a saved bill moved, every bill adds up, a further upload wrote nothing, 92 and 155 pages opened without an error, and no running balance is below 0. Customer days close as before, but for 24 days with an advance above the bill; 2,829,135.52 in all stays with the customers.

The 20 new bills left for a person: 14 Nevian bills without a job number (2026/003040, 003078, 100326, 100329, 100333, 100361, 100370, 100374, 100386, 100389, 100390, 100395, 100442, 100489), 3 with a customer the database lacks (HEALTHCARE DIAGNOSTIC CENTER LTD. 2026/002234, ALPHA LOGISTICS LTD. 2026/138_PB, SASHA CORPORATION 2026/100332), 2 whose date is of another year than the number (2025/100035, 2025/100158) and 1 with the job of another customer (2026/100515). Seven more never become a new bill by themselves: 3 whose lines differ from the file total (2026/100331, 100367, 100380), 3 BAT Dhaka Transport blocks whose C&F bill was saved above both blocks (2026/100252, 100254, 100308) and 2026/002975_PB, saved as 0.00.

Found on the way: the first upload created four Aristo Transport bills that the statement already has under the number before them (same job, B/E and amount): 2026/002712 = 2026/002711_PB, 2026/002714 = 2026/002713_PB, 2026/002964 = 2026/002963_PB, 2026/003002 = 2026/003001_PB, 168,500.00 in all. The new workbook no longer creates them, but the four in the local database have to be deleted.

## 11. Scratch files from the measurement

In `C:\Users\User\AppData\Local\Temp\claude\s\390087636593\scratchpad\` (may be cleared): `bat_bills.csv`, `bat_items.csv`, `aristo_bills.csv`, `aristo_items.csv`, `scan.ndjson`, `census.json`, `extract.php` (the prototype reader). The real extractor is built in Phase 2.
