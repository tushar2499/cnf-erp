# 078 — Chevron bill files: one Excel with customers, prefixes and bill items

Written 2026-12-26. Builds on plans 046 (bill details workbook and import) and 048 (bill numbers).

## 1. What is asked

- Read every bill file in `Desktop\project\nas\chevron\bill\all_bill` into one Excel workbook with all bill data.
- The upload is run later, on a database that already holds almost all of it.
- The whole workbook is uploaded through the API. What the database lacks is added; what it has is left alone.
- No missing data is entered by hand.
- Keep each customer, and the prefix printed on that customer's bills, so the database uses the same prefix.
- Every database change goes by migration. New data (missing bills, items, jobs, customers) arrives through the upload.
- Use few tokens: commands and scripts read the files; only counts come back to the chat.

## 2. What exists already

| Part | State |
|---|---|
| `php artisan chevron:export-bill-details "<folder>" --out=<file>` | Reads only. Writes sheets `Bills`, `NewBills`, `Items`, `Heads`, `Problems`, `Lists` |
| `POST /api/chevron/bill-details/import/preview` and `/import` | Fills bill items, creates the bills of `NewBills`, registers missing jobs; skips a bill that has items |
| Tests | 184 pass (`--filter=BillDetail`, 2026-12-26) |

**Gap:** the export decides what is missing by looking at the local database. A bill that is filled here is written without items, so the workbook cannot fill it in another database.

## 3. What was measured (2026-12-26)

- The folder holds 6,835 files, exactly those of the three OneDrive zips beside it.
- **`PADMA`, `Pandughar Foods Ltd`, `Peertop Pharma`, `Perfetti Van` and `Q. PAIL LTD` are not found.** The last workbook used 326 `PADMA` files.
- Local database: 4,350 bills, 3,592 with items, 758 without.
- 3,480 bill files checked for the prefix in their bill number; 593 show none in a form the check knows.

### 3.1 Prefix on the paper against the prefix in the ERP

Counted by folder. The final list comes from the bills matched in phase 5 (section 7).

| Customer | On the bills | In the ERP | Saved bills |
|---|---|---|---|
| Renata PLC | RP | RPLC | 624 |
| SMC Enterprise | SMC | SMCE | 198 |
| Reckitt Benckiser | RBBL | RBBP | 138 |
| Radiant Nutraceuticals | RNCL | RNL | 29 |
| Nuvista Pharma | NP | NPP | 18 |
| General Electronics | GE | GEI | 14 |
| United Aygaz LPG | UAL | RTE | 13 |
| Bridge Pharmaceuticals | BDPL | BRPL | 13 |
| RF Engineering | RFE | RFEL | 7 |
| Naztex | NC | NTC | 7 |
| Daiki Axis | DABL | DAIKI | 5 |
| ICDDR,B | ICDDRB | ICDD | 5 |
| DBL Pharmaceuticals | DBL | YDK | 4 |
| Ethical Drugs | ETD | EDL | 4 |
| ITG-NIR Compressor | ITGNIR | NIRC | 1 |
| NAFNA Biotech | NAFNA | NBL | 1 |

Same on paper and in the ERP: BAT, APL, BPL, NFL, HPL, DICIL, OFL, SBL, NAS, CBL, RX, EAL, TDCL, DFL, XCL, SETPL, OTL, CDE, CGL, DSM, GMS, GDFL, MNM, MBL, BMCH, CSB, MPI, VBL, EPL.

### 3.2 Dry run of today's export (database not changed)

3,481 files read, 3,846 bill blocks, 305 heads. It would create 304 bills (Renata 142):

| The bill's job has | Bills |
|---|---|
| No bill | 185 |
| Only the other bill type | 107 |
| A bill of the same type with another amount | 9 |
| A bill with the same amount | 3 |

The last 12 may be doubles.

### 3.3 Why 758 saved bills have no items

| Reason | Bills |
|---|---|
| No file block read for the bill (198 are `_PB`/`_PJ`; `RPLC` 140, `APL` 126, `BAT` 103, `BPL` 90, `OFL` 31) | 548 |
| Deduction too big | 81 |
| Saved amount above the file | 61 |
| Ready to fill | 44 |
| Items differ from the file total | 10 |
| Files differ | 8 |
| Ambiguous | 5 |
| Number taken | 1 |

## 4. Design

### 4.1 Workbook: all data, whatever the database holds

- `Bills` holds one row for **every** bill, with everything needed to create it: number, customer, `prefix`, type, branch, date, job number and papers, items total, advance, amount, source file.
- `Items` holds the items of every bill.
- The export reads the database for names and earlier amounts only. It no longer leaves a bill or its items out because the local database has them.
- New sheet `Customers`: `customer_id`, `customer`, `erp_prefix`, `file_prefix`, `other_prefixes`, `files`, `bills`, `status` (`SAME`, `CHANGE`, `TAKEN`, `UNSURE` below 90 percent, `NOT_READ`, `NEW_CUSTOMER`).

### 4.2 Upload: add only what is missing

Judged at upload time, on the database that receives the file.

| The database has | The upload does |
|---|---|
| The bill with items | Nothing |
| The bill without items | Adds the items; the saved amount stays; the deduction is worked out from that database's amount |
| No such bill, but one of the same job and type with the same amount | Treats it as that bill |
| No such bill | Creates the customer and job if missing, then the bill, items and advance receipt |

A second upload of the same file adds nothing.

### 4.3 Rules instead of manual entry

| Case | Rule (default) |
|---|---|
| Deduction too big | Add the items; the whole difference is the deduction |
| Saved amount above the file | Add the Transport block of the same job; if still above, add the items and keep the saved amount |
| Items differ from the file total | Add the items as read; keep the saved amount |
| Files differ or ambiguous | Take the file nearest the saved amount, then the newest |
| Number held by another customer | Add `_PB`, `_PB1` (plan 046, 8.6) |
| Customer missing | Create it from sheet `Customers` |
| Job missing | Register it (plan 046, D18) |
| No file block read | Fix or add the reader (phase 2) |

What can still remain: a bill with no file or no item table anywhere in the folder, and a bill with a posted voucher. The upload answer lists each one with its reason.

### 4.4 Changes to data already saved (migrations only)

| # | Migration | Does | `down()` |
|---|---|---|---|
| 1 | `save_chevron_values_before_prefix_from_files` | Table `chevron_fix_078`: old prefix of each changed customer and old `bill_no` of each of their bills | Drops the table |
| 2 | `set_chevron_customer_prefixes_from_bill_files` | Sets each `CHANGE` prefix, found by `customer_id`, only while the old value is still there | Restores from table 1 |
| 3 | `rename_chevron_bills_to_file_prefixes` | Replaces only the prefix part of `bill_no`; serial, suffix, branch and year stay. Updates posted voucher numbers and narrations. `statement_bill_no` stays | Restores from table 1 |

The prefix list is written inside the migrations (as plan 048 did). Running twice changes nothing. The upload expects these migrations to have run.

## 5. Decisions

Defaults are built unless you say otherwise.

| # | Question | Default | Other choice |
|---|---|---|---|
| D1 | Old bill numbers of a customer whose prefix changes | Rewritten with the paper prefix (about 880 bills; D3 leaves out SMC's 198) | Only new bills use the new prefix |
| D2 | Renata: on 2026-12-19 you chose `RPLC`, the paper shows `RP` | `RP`, following this request | Keep `RPLC` |
| D3 | `SMC` is held by Social Marketing Company (1 bill) | SMC Enterprise stays `SMCE` | Name the new prefix of Social Marketing Company |
| D4 | `DABL` is held by a second Daiki Axis record with no bills | That record gets `DABL2`; the billed one gets `DABL` | Leave both |
| D5 | A customer marked `UNSURE` or `NOT_READ` | Prefix not changed | You name it |
| D6 | A new bill's amount is items less advance, without VAT or TDS, and a later statement upload skips it (plan 046, D13) | Create them; the 12 possible doubles are left out and listed | Upload the newest statement first |
| D7 | A saved bill whose items do not add up to its amount. **Saving it later on the edit page changes its amount to the items total** (`BillController.php:L971`) | Add the items, as you want nothing entered by hand | Leave such bills without items |
| D8 | `GE` is held by Gawsia Enterprise and `DBL` by DBL Healthcare (no bills on either) | General Electronics and DBL Pharmaceuticals keep `GEI` and `YDK` | Name the new prefixes of the two holders |

## 6. Review of the code this plan touches

- `app/Services/Chevron/BillDetails/BillDetailReader.php:L47`: 🔴 bug: `partyOf` gives `IMP` for `NLP/IMP/CTG` (Nevian). Skip `IMP` and `EXP` and take the letters before them.
- `app/Services/Chevron/BillDetails/BillDetailReader.php:L47`: 🟡 risk: `DAC` is not read as a branch word. Add it to both patterns.
- `app/Services/Chevron/BillDetails/BillDetailWorkbookWriter.php:L32`: 🔴 bug: `Bills` has no branch, date or job, so the upload cannot create a bill the export database had. Add them.
- `app/Services/Chevron/BillDetails/BillDetailWorkbookWriter.php:L190`: 🔴 bug: `Items` takes only `ready()` and `creatable()`. Write every bill's items.
- `app/Services/Chevron/BillDetails/BillDetailMatcher.php:L171`: 🟡 risk: `DETAILS_EXIST` returns before the amounts are judged. Judge first.
- `app/Services/Chevron/BillDetails/BillDetailImporter.php:L399`: 🔴 bug: `amount_changed` stops a bill whose amount differs from the export database. Judge with the receiving database's amount.

## 7. Result (2026-12-26)

Workbook `storage/app/078-bill-files/bill-details.xlsx`: 3,481 files, 3,935 bill blocks, 24,437 item lines, 205 rows in `NewBills`.

Upload check on the local database, rolled back:

| | Count |
|---|---|
| Saved bills filled | 302 |
| New bills created | 158 |
| Advance money receipts created | 42 (BDT 150,698,941.20) |
| Saved bills without items | 758 before, 456 after |
| Second upload | adds nothing |

The amount due of no saved bill changes. Sub total, advance, deduction or duty are filled on 129 bills, as plan 046 does.

Left out, with the lists beside the workbook:

- `bills-still-empty.csv`: 455 bills with no file that holds their items (Renata 139, Aristo 125, BAT `_PB` 98, Odessa 31, PADMA 28, others 34), and 1 with its number taken.
- `new-bills-not-created.csv`: 43 new bills (no job number 18, job of another customer 9, job already billed in the ERP 8, serial taken 5, possible double 2, odd date 1).

Customer prefixes changed by migration: `RP`, `RBBL`, `RNCL`, `NP`, `UAL`, `NC`, `RFE`, `ETD`, `ISCL`, `ITGNIR`, `NAFNA`, `SSC`, `SMTC`, `DABL` (and `DABL2`). Unchanged because unsure or held: Bridge, ICDDR,B, DBL, General Electronics, SMC Enterprise.

New Dhaka bills are numbered `/DHK/`, the branch code of today; saved ones say `/DK/`.

## 8. Bill number rule (asked 2026-12-26)

The serial of every bill starts with the 2-digit bill prefix of its job type and branch (plan 070), else `00`. A transport
bill starts with `20`. No bill number repeats. It holds for saved bills and for both bill uploads.

```
0235/EPL/DK/2026       becomes  100235/EPL/DK/2026     Dhaka rule 10
2405/BPL/CTG/2026      becomes  002405/BPL/CTG/2026    Chittagong rule 00
0031_T/SMCE/CTG/2026   becomes  200031/SMCE/CTG/2026   transport, no _T
```

- The running part is the number of the paper bill. `statement_bill_no` and all amounts do not change.
- This replaces D9 of plan 070, where uploads kept the file's number.
- Two migrations, after the three of 4.4: `..230702_save_chevron_bill_serials_before_job_prefix` and
  `..230704_renumber_chevron_bills_with_job_type_prefix`. Both roll back.
- Four Chittagong bills carry 101004, 101009, 101026 and 101031 on paper. Their job's rule is `00`, so they become
  001004, 001009, 001026 and 001031.
- Full bill numbers are unique. 100 serials are on two bills, one of 2025 and one of 2026; the year tells them apart.

Rehearsal on local data, rolled back (all five migrations, then the upload): 4,350 bills renamed; after the upload 4,508
bills, 3,845 start `00`, 614 `10`, 49 `20`; 302 filled, 158 created, a second upload adds nothing.

## Progress checklist

### Phase 1: Workbook
- [x] 1.1 Fix `partyOf` (`IMP`, `EXP`, `DAC`), with tests
- [x] 1.2 Every bill in `Bills` with the columns of 4.1, and its items in `Items`
- [x] 1.3 Sheet `Customers`

### Phase 2: Read the missing bills
- [x] 2.1 Check that `PADMA` and the other four folders are in `all_bill`; record here any that are not. Not there: `PADMA`, `Pandughar Foods Ltd`, `Peertop Pharma`, `Perfetti Van`, `Q. PAIL LTD`
- [x] 2.2 Reader for Beximco `ADDITIONAL BILL`
- [x] 2.3 Read the `_PB`/`_PJ` bills
- [x] 2.4 Find the files of the other unread `RPLC`, `APL`, `BAT`, `BPL` and `OFL` bills and fix their readers
- [x] 2.5 List the bills that have no file at all

### Phase 3: Upload adds what is missing
- [x] 3.1 Judge fill, create or skip at upload time (4.2)
- [x] 3.2 Create missing customers; register missing jobs
- [x] 3.3 Rules of 4.3
- [x] 3.4 The answer lists every bill not added, with its reason
- [x] 3.5 Tests: a database with part of the data gets only the rest; a second upload adds nothing

### Phase 4: Migrations
- [x] 4.1 Migrations 1 to 3 of 4.4
- [x] 4.2 Tests: run, run twice, roll back
- [ ] 4.3 Run all five migrations on the local database, after your yes

### Phase 5: Workbook and check
- [x] 5.1 Export to `storage/app/078-bill-files/bill-details.xlsx`; record the counts here
- [x] 5.2 Write the customer prefix list from sheet `Customers` into 3.1
- [x] 5.3 Leave out and list the possible doubles (3.2)
- [x] 5.4 Upload check on local MySQL inside a rolled-back transaction: no saved amount changes, a second run adds nothing
- [x] 5.5 Pint and the affected tests

### Phase 6: Job type prefix on bill numbers (section 8)
- [x] 6.1 Bill-details upload numbers new bills by the rule
- [x] 6.2 Statement upload (`/bills/import`) does the same
- [x] 6.3 Serial-in-use check compares the written serial
- [x] 6.4 Migrations that renumber saved bills and their voucher text, with rollback
- [x] 6.5 Tests, Pint, rehearsal on local data
