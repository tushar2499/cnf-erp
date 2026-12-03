# Customer ledgers linked to the Excel chart

Status: In progress. Fixed and cross-checked (2026-12-01), then run again the same day on the copy of the live data loaded into the local database. Open: the questions in section 8, and getting the fixed data to the live server (section 10). Date: 2026-12-01. Module: Accounting (Chevron Lines).

Related: [004-accounting-customer-party-ledgers.md](004-accounting-customer-party-ledgers.md), [022-accounting-fund-ledgers-from-excel.md](022-accounting-fund-ledgers-from-excel.md) (the same work for fund ledgers).

Source of truth: `Chart of Accounts CHEV_NAS_FRIGHT.xlsx`, sheet `All_CHEV_COA`, groups `010204` (Accounts Receivable) and `020106` (Advance Receipts Against Sales).

## 1. Scope (changed 2026-12-01)

**Database only.** No application code, command, import rule or activity log entry is added or changed. The fix is a one-off script kept outside the project.

Goal: every customer ledger row of the Excel exists in the system, and each customer is linked to the right one.

Dropped from the first version of this plan: the new Artisan commands, the shared name matcher in the imports, and attaching the 11 jobs that have no customer.

## 2. Starting point (local database)

| Item | Result |
|---|---|
| Chevron customers | 406 |
| Customer ledgers | 406 receivable and 406 advance, numbered in customer order, plus two shared `…0000` ledgers |
| Duplicate customers, each with its own ledger pair | 25 |
| Jobs naming a customer id that does not exist | 37 jobs, ids 442 to 463 |
| Voucher lines and posting rules | 0 and 0 |
| Excel rows | 432 receivable, 437 advance |

## 3. Database changes

1. **Backup** the whole database.
2. **Repair the 37 jobs** (section 5.1) and add the 7 missing customers. Without this, the next new customers would take over those jobs.
3. **Merge the 25 duplicate customers** (section 5.2): move their jobs to the kept customer, delete the duplicate and its two ledgers.
4. **Ledgers:** give each ledger the Excel code and name, create every other Excel row as a ledger with no customer, link each customer, and delete the two `…0000` ledgers.
5. **Cross-check** every Excel row and every customer against the database and write the report.

All of 2 to 4 runs in one transaction, first as a dry run. It stops without changes if any check fails.

## 4. Rules used

1. A customer gets the plain Excel row with its name. With no plain row, its only `_Import` or `_Export` row. With neither, a new ledger with the next free code after the Excel codes.
2. Names match when they differ only in case, punctuation, spacing, `&`/`and`, `Limited`/`Ltd` or a leading `MS`. Spelling differences are listed by hand in section 5, never guessed.
3. A code the Excel uses twice: the first row keeps it, the later row gets the next free code (`0102040432`, `0201060434` to `0201060437`).
4. Ledger name is the Excel text after the code.
5. Pairs the Excel itself lists twice with two short names (for example `MT` and `MTS`) stay two customers.

## 5. Hand-checked lists

### 5.1 Jobs with a customer id that does not exist

| Old id | Name on the job (jobs) | Goes to |
|---|---|---|
| 443 | RADIANT PHARMA LTD (8) | #349 RADIANT PHARMACEUTICALS LTD. |
| 444 | PADMA LAMITUBE LTD. (1) | #9 |
| 445 | INCEPTA PHARMACEUTICALS LTD (1) | #439, renamed from INCEFTA |
| 446 | ORBIT TECHNOLOGIES LTD (1) | #311 |
| 447 | TRANSCOM CONSUMER PRODUCTS LTD (1) | #188 |
| 449 | PADMA PAPER MILLS LTD (1) | #316 |
| 451 | GRAMEEN DANONE FOOD'S LTD (2) | #256 |
| 453 | DAIKI AXIS BANGLADESH LTD (2) | #369 |
| 454 | GRMEEN SHAKTI (1) | #441 |
| 455 | RF ENGINEERING CO LTD (1) | #107 |
| 458, 460 | PADMA BLOWING LTD, LTDD (4) | #182 |
| 459 | DBL PHARMACUTICALS LTS (2) | #63 |
| 461 | DIRECTOR DGHS AND LINE DIRECTOR (UNFPA) (2) | #151 |
| 442, 452 | MARICO BANGLADESH LTD, MARICO BD LTD (2) | New customer; Excel `0102040430` / `0201060432` |
| 450 | CREDO GLOBAL LIMITED (3) | New customer; Excel `0102040423` / `0201060423` |
| 456 | SOCIAL MARKETING COMPANY (1) | New customer; Excel `0102040431` / `0201060433` |
| 463 | MALIK NUR MOHAMMAD (1) | New customer; Excel `0102040405` / `0201060405` |
| 448 | BARIND MEDICAL COLLEGE & HOSPITAL LTD (1) | New customer; not in Excel |
| 457 | INTERSTOFF CLOTHING LTD (1) | New customer; not in Excel |
| 462 | AHSAN CORPORATION (1) | New customer; not in Excel |

### 5.2 Duplicate customers (duplicate into kept)

Same name: #406→#2, #432→#6, #424→#9, #409 and #420→#12, #414→#13, #436→#17, #426→#21, #429→#25, #428→#124, #425→#271, #427→#331, #440→#354, #408, #413 and #417→#355, #405 and #430→#356, #411→#359.

Spelling differs: #407 and #410→#358 (NUVISTA), #423→#367 (CONFIDENCE), #437→#107 (RF ENGINEERING), #416→#368 (TASMIA), #415→#43 (SYNGENTA, Chittagong).

### 5.3 Links chosen by hand (receivable / advance)

#1 none / `0201060001`. #32 `0102040186` / `0201060187`. #283 `0102040164` / `0201060165`. #345 `0102040024` / `0201060024`. #350 `0102040354` / none. #351 `0102040355` / its `_Import` row. #421 `0102040356` / none. #431 `0102040404` / `0201060404`.

"None" means a new ledger with the next free code.

## 6. Not covered

- The server database.
- The 11 jobs that have no customer.
- The imports still match names exactly, so `LTD` and `LTD.` can create a duplicate customer again.

## 7. Progress checklist

- [x] Code changes made earlier are removed
- [x] Database backup: `storage/app/backups/cnf_erp-before-ledger-fix-2026-12-01.sql`
- [x] Dry run passes
- [x] Jobs repaired, duplicates merged, ledgers linked. Record of every change: `storage/app/backups/021-ledger-fix-record-2026-12-01.json`
- [x] Cross-check report written and verified: `storage/app/021-crosscheck/`
- [x] Existing records checked against the backup: 4406 jobs kept (only `customer_id` and `updated_at` changed, on 349), job expenses, bills and receipts identical, affected pages open. Saving a record was not tested
- [ ] Questions in section 8 answered
- [x] Scripts and the Excel used kept in `storage/app/021-ledger-fix/`
- [x] Full database run on the copy of the live data (section 10)
- [ ] Fixed data on the live server

Result: 388 customers, each with one receivable and one advance ledger; 432 of 432 receivable and 437 of 437 advance Excel rows in the system with the same code and name; no job names a missing customer.

## 8. Open questions

1. Excel parties with no customer in the system. Add any of them? `ALPHA LOGISTICS LTD.`, `HEALTHCARE DIAGNOSTIC CENTER LTD.` (both groups); `Badal & Company`, `James International`, `Sharothi Logistics Ltd.`, `RELIABLE LOGISTICS SERVICES LTD.`, `ISLAM AND SONS`, `GOLDSTAR LABEL & ACCESSORIES LTD.` (advance group only). Alpha Logistics and Badal are NAS Freights customers.
2. `0102040008` / `0201060008` `DHAKA ICE CREAM`: is it customer #1 Dhaka ICE Cream Industries (Polar)?
3. Ten pairs share a name and were both kept because the Excel lists both (see the report). Are any of them one party?
4. The fix set the "last updated" time of 349 jobs to the day of the fix, while "updated by" still names the earlier user. Restore the earlier time from the backup?
5. Are the spelling-differs merges in section 5.2 right?

## 9. Run on the full database

**Do not run `fix.php` unchanged on another database.** Its lists of jobs, duplicates and links hold database ids from this database.

Needed first: the full database dump, the latest saved Excel, and the answers in section 8.

Scripts are in `storage/app/021-ledger-fix/`. The folder is not in git, so copy it along if the work moves to another computer. Run them with `APP_ENV=local`; point them at the loaded database with the `DB_DATABASE` environment variable, without editing `.env`.

1. Load the dump into a separate local database. Refuse a dump that contains `USE` or `CREATE DATABASE`.
2. Back it up (`backup.php`).
3. Count, without changing anything: customers, duplicates, jobs naming a customer id that does not exist, jobs without a customer, customer ledgers and links, codes the Excel uses twice, voucher lines and posting rules on customer ledgers.
4. **Stop if a customer ledger has voucher entries or a posting rule.** The script was written for none. Entries must move with their customer, and a ledger with entries is never deleted; extend and re-check the script first.
5. Rebuild the hand lists (section 5) from this database. The user confirms every merge with a spelling difference, every job target and every new customer.
6. Change the script so jobs, bills and receipts keep their earlier `updated_at`.
7. Dry run. Apply only when it passes.
8. Verify: `crosscheck.php`; `verify2.py` with `export.php`; load the backup with `tempdb.php` and run `impact.php`; `smoke.php`; `smoke2.php` with `compare.py`. Drop the temporary database afterwards.
9. Report: customers before and after, every merge with its job count, Excel rows without a customer, anything not verified.

Learned from the first run:

- Check for jobs naming missing customer ids before adding any customer; a new customer would take them over.
- Uploading an old job expense file again can recreate merged duplicates, because the imports match names exactly. Changing that is application code and needs the user's yes.
- Ask the accountant to correct repeated codes in the Excel before the run.
- Change data only. No application code, commands or activity log entries.

## 10. Run on the copy of the live data (2026-12-01)

The live data matched the first run: the same 406 customers (id, code and name), the same 37 and 11 jobs, no voucher entries. Section 5 was therefore reused. It had 32 new jobs and one job the user had moved to another customer.

- Backup: `storage/app/backups/cnf_erp-live-before-fix-2026-12-01.sql`
- Script: `fix_live.php` (as `fix.php`, but jobs, bills and receipts keep their `updated_at`), then `fix_funds.php`
- Records: `023-live-customer-record-2026-12-01.json`, `023-live-fund-record-2026-12-01.json` in `storage/app/backups/`
- Result: 388 customers, 4438 jobs (none lost, 350 moved, only `customer_id` changed), 26 fund accounts, all Excel customer and fund rows present
- Report: `storage/app/023-live-fix-report/report.pdf`

**Before the fixed data replaces the live database:** entries made on the live system after the copy was taken are not in it. Stop entry there, take a fresh copy, run the same steps on it (state.php first), then upload.
