# Chevron Accounting Flow — Plan (not implemented)

Related: [004-accounting-customer-party-ledgers.md](004-accounting-customer-party-ledgers.md) replaces the single shared A/R (`0102040000`) and Advance (`0201060000`) ledgers used below with one ledger per customer. Section 6 items 1 and 2 are shared work.

Related: [007-accounting-branch-wip-parking-ledgers.md](007-accounting-branch-wip-parking-ledgers.md) replaces the debit side of step 1: a job expense debits the branch's "Job In Work in Process Parking" ledger, not `0102100010`.

Related: [008-accounting-job-cost-ledger-heads.md](008-accounting-job-cost-ledger-heads.md) replaces the `job_cost_transfer` design (step 3, section 6 gap 3).

Status: PLAN ONLY. No code has been written for this. Source: whiteboard sketch of the Chevron job accounting flow, checked against the existing accounting module and live Chevron data (2026-11-23).

Amounts below are illustrative (whiteboard 5 / 7 / 10 scaled to 5,000 / 7,000 / 10,000). Account codes, customer names, job numbers and expense head names are real.

## 1. Whiteboard reading

| # | Event | Dr | Cr |
|---|---|---|---|
| 1 | Job expense incurred | Job in Work in Process (WIP) | Cash/Bank, or A/P |
| 2 | Customer pays advance (10) | Cash/Bank | Advance Received against Sales |
| 3 | Cost moves to expense together with the sale (5) | COSS | WIP |
| 4 | Bill raised (7). Track bill date and bill submission date | A/R - Customer | Sales |
| 5 | Advance applied to the bill (7). Customer advance goes 10 -> 7 -> 3 | Advance Received against Sales | A/R - Customer |

Interpretation points to confirm:
- Step 5: read as the advance being applied to the bill. Any shortfall after the advance is collected later as Cash/Bank Dr, A/R Cr. The "Cr 5" mark on the board is unclear.
- Step 3: the arrow from Sales to COSS means cost is recognized together with revenue, so the trigger is the bill, not job close.

## 2. Chart of accounts used (already loaded, 415 accounts)

| Role | Code | Name |
|---|---|---|
| WIP | 0102100010 | Job In Work in Process |
| A/R | 0102040000 | Accounts Receivable (party = customer) |
| Advance | 0201060000 | Advance Receipts Against Sales (party = customer) |
| A/P | 0201010000 | Accounts Payable (party = supplier) |
| Cash | 0102010002 | Cash In Advance at Head Office DHK |
| Bank | 0102020001 | Mercantile Bank PLC, Dhaka (Chevron) |
| Sales | 0401010006 | Sales A/c_Import |
| COSS receiptable | 0501010018 | Cost of Service Receiptable (COSS)_Import |
| COSS non-receiptable | 0501010019 | Cost of Service Non_Receiptable (COSS)_Import |

The COA also has `_Export` and `_Warehouse` variants of Sales and COSS. No new accounts are needed.

## 3. Demo A — advance covers the whole bill

Customer: BRITISH AMERICAN TOBACCO BD. CO. LTD. (Dhaka branch). Job: CF_IMDHK-2026-100237. MR000005 is a real receipt of 10,000 dated 19 Nov against this job.

| Date | Voucher (source) | Dr | Cr | Amount |
|---|---|---|---|---|
| 19 Nov | Receipt, MR000005 type Advance | Bank 0102020001 | Advance 0201060000 (BAT) | 10,000 |
| 20 Nov | Journal, expense approved (1) | WIP (job 100237) | Cash In Advance DHK | 5,000 |
| 21 Nov | Journal, bill (4) | A/R (BAT) | Sales_Import | 7,000 |
| 21 Nov | Journal, cost transfer (3) | COSS Receiptable 3,000 and COSS Non-Receiptable 2,000 | WIP | 5,000 |
| 21 Nov | Journal, advance applied (5), from bill `advance_amount` | Advance (BAT) | A/R (BAT) | 7,000 |

- Expense detail: ASSESSMENT EXP FOR TO GET SRO BENEFIT, receiptable, 3,000. Bank TR, non-receiptable, 2,000. Claimed by Mr. Lutfur Rahman.
- Bill detail: items 3,000 plus commission 4,000. Bill date 21 Nov. Bill submission date 22 Nov.

Result:
- Balances: Bank 10,000 Dr. Cash In Advance 5,000 Cr. WIP 0. A/R 0. Advance 3,000 Cr. Sales 7,000 Cr. COSS 5,000 Dr.
- Trial balance: Dr 15,000 = Cr 15,000.
- Job profit: 7,000 - 5,000 = 2,000.
- Customer statement: advance 10,000 -> 3,000, A/R 7,000 -> 0 (the whiteboard's 10 -> 7 -> 3).

## 4. Demo B — advance is short, cash collected later

Customer: DHAKA ICE CREAM (IND) LTD. Job: CF_IMDHK-2026-100227. MR000004 is a real 1,000 receipt.

| Date | Voucher | Dr | Cr | Amount |
|---|---|---|---|---|
| 19 Nov | Receipt, advance | Bank | Advance | 1,000 |
| 21 Nov | Bill (4), same as Demo A | A/R | Sales | 7,000 |
| 21 Nov | Advance applied (5) | Advance | A/R | 1,000 |
| 28 Nov | Receipt, MR type Bill, allocated to the bill | Bank | A/R | 6,000 |

A/R is 6,000 after the advance is applied and 0 after the collection.

## 5. How it works in the system

The posting engine already exists: document -> source -> mapping -> voucher. A document is posted through the Posting screen (`/admin/accounting/posting`), which shows Ready, Unmapped, Posted or Changed. If a source document changes after posting, the voucher is cancelled and reposted.

Mapping rows needed (admin sets them once):

| Source | Part | Dr | Cr |
|---|---|---|---|
| job_expense | receiptable and non_receiptable (default rule) | WIP | Cash In Advance DHK |
| job_cost_transfer (new) | receiptable | COSS Receiptable_Import | WIP |
| job_cost_transfer (new) | non_receiptable | COSS Non-Receiptable_Import | WIP |
| bill | line and commission (default rule) | A/R | Sales_Import |
| bill | advance_adjust (new) | Advance | A/R |
| money_receipt | received_advance (new, per bank) | Bank | Advance |
| money_receipt | received_bill (new, per bank) | Bank | A/R |

## 6. Gaps found in the current code

1. `app/Services/Accounting/Sources/Chevron/MoneyReceiptSource.php` L32-36: a single `received` part ignores `receipt_type`, so an Advance receipt would credit A/R. Split into `received_advance` and `received_bill`.
2. `app/Services/Accounting/Sources/Chevron/BillSource.php` L63-66: `advance_amount` is never posted, so step 5 is missing. Add an `advance_adjust` part.
3. `app/Services/Accounting/Sources/SourceRegistry.php` L15-17: no source for the WIP to COSS transfer (step 3). Add `chevron.job_cost_transfer`. It should post cumulative approved job cost minus cost already transferred, so late expenses and re-runs stay safe.
4. `app/Services/Accounting/Sources/Chevron/BillSource.php` L42-47: no status filter, so draft (Active) bills would post. Post only Approved bills, like `JobExpenseSource` L43.
5. `app/Services/Accounting/Sources/Chevron/MoneyReceiptSource.php` L41-44: no status filter either.
6. `database/migrations/2026_11_16_120303_create_acc_vouchers_and_mappings_tables.php` L65-67: voucher lines have no job reference, so WIP per job and job profit are impossible. Add `job_id` and `job_no` to voucher lines.
7. `database/migrations/2026_06_15_120000_create_chevron_bills_tables.php`: no bill submission date. Add `submitted_date`. Voucher uses bill date; A/R ageing uses submission date.
8. `app/Services/Accounting/Sources/MatchOptions.php` L34: `chevron_accounts` has 1 dummy row (Dutch Bangla) while the COA has 14 bank and 4 cash ledgers. Create the real bank rows and map each.
9. `app/Services/Accounting/Sources/Chevron/BillSource.php` L30-37: no import/export split. Add job type as a match dimension so Sales and COSS go to `_Import` or `_Export`.
10. Test data to delete before go-live: 2 junk mappings (`chevron.bill` line, Office Building -> Land) and voucher `JV-2026-00001`.
11. `ReportService` has no branch filter. Vouchers store `branch_id`, so branch reports are possible later.
12. Open question: which accounts do `less_customs_duty_tax` and `income_tax_cnf_com` on the bill hit? Suggestion: Dr `0102190002` Ait Receivable for income tax. Duty to be decided with the accountant.

## 7. UI plan (Bootstrap 5 + Blade + DataTables, per ui-ux-pro-max guidance)

1. Posting screen: add "Job Cost Transfer" to the source filter. Show a Dr/Cr preview in an expandable row. Status badges carry text and an icon, not colour alone. One status announcement per bulk post via `role=status`. Bulk post asks for confirmation, then shows loading, then a success or skipped list. Wrap tables in `overflow-x-auto` for mobile.
2. Mapping screen: group rows by whiteboard step 1-5. Each row has Select2 pickers for Dr and Cr and a "preview on sample document" button.
3. Job page: voucher timeline (expense, bill, cost transfer, advance, receipt) and a job profit card (Sales - COSS).
4. Customer statement: two columns, Advance and A/R, ending on the 10 -> 7 -> 3 view.
5. Dashboard and reports: WIP unbilled cost, A/R ageing from submission date, unapplied advance. High-density tables, 4.5:1 contrast minimum.
6. Tie-out panel: WIP equals approved job expenses; A/R equals bill due minus received; Advance account equals the Advance Balance page.

## 8. Rollout order

1. Clean test data. Set up bank rows and mappings.
2. Post expenses, then advances, then bills.
3. Add the cost transfer.
4. Add job dimension and ageing.
5. Run the tie-out and compare against Demo A and Demo B.

## 9. Decisions still open

1. Credit side of step 1: recommended Cash In Advance (DHK or CTG), because Chevron has no supplier bill for job costs. A/P would wait for phase 2. Should A/P be in phase 1?
2. Step 3 trigger: recommended bill date, not job close, because jobs have no closed-date column. Agree?
3. Branch routing of cash: should Dhaka and Chattogram cash accounts be split now? That needs a branch-aware mapping.
4. Bill posting status: Approved only (recommended), or Submitted too?
5. Duty and AIT lines: which accounts should they hit?

---

## Progress checklist

Tick a box only when the work is done and tested.

Gaps (section 6):

- [x] 1. Split money receipt into `received_advance` and `received_bill` (done in plan 004 phase 4; `advance_adjust` also added)
- [x] 2. Post the bill `advance_amount` as `advance_adjust` (done in plan 004 phase 4)
- [ ] 3. Add the `chevron.job_cost_transfer` source
- [ ] 4. Post only Approved bills
- [ ] 5. Status filter on money receipts
- [ ] 6. Add `job_id` and `job_no` to voucher lines
- [ ] 7. Add bill `submitted_date`
- [ ] 8. Create the real bank rows and map each
- [ ] 9. Import and export split on bill mappings
- [ ] 10. Delete test data (2 junk mappings, voucher `JV-2026-00001`)
- [ ] 11. Branch filter in `ReportService`
- [ ] 12. Decide the accounts for `less_customs_duty_tax` and `income_tax_cnf_com`

Rollout (section 8):

- [ ] Step 1: clean test data, set up bank rows and mappings
- [ ] Step 2: post expenses, then advances, then bills
- [ ] Step 3: add the cost transfer
- [ ] Step 4: add job dimension and ageing
- [ ] Step 5: tie-out against Demo A and Demo B

Open decisions (section 9):

- [ ] 1. Credit side of step 1: Cash In Advance or A/P
- [ ] 2. Step 3 trigger: bill date or job close
- [ ] 3. Branch routing of cash
- [ ] 4. Bill posting status
- [ ] 5. Duty and AIT accounts
