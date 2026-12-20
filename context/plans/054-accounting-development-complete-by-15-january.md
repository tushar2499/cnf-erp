# Accounting development complete by 15 January 2027

Status: Plan only
Date: 2026-12-20
Module: Accounting / Chevron, NAS Freights, NAS Trading

Related: [003-chevron-accounting-flow.md](003-chevron-accounting-flow.md), [009](009-accounting-money-receipt-advance-voucher.md), [010](010-accounting-job-expense-wip-voucher.md), [012](012-accounting-sales-ledger-head-bill-voucher.md), [013](013-accounting-bill-voucher-job-cost.md), [051](051-chevron-bill-shipment-information-fields.md), [052](052-chevron-expense-head-customs-duty.md), [Chevron steps to Trial Balance](../account-planning/chevron-accounting-presentation.md)

Source: "Chevron Group ERP implementation roadmap and workflow (A4B), December 2026" (Word file).

## 1. Target

By Thursday 14 January 2027 (15 January is a Friday) every "Must" item of the roadmap is implemented and verified. That is 20 working days, Sunday to Thursday, from 20 December.

The accounts must be able to do this without Excel: opening balances, posting from operations, job-wise ledger and job profit, party ledgers, cash and bank books, Trial Balance, Profit and Loss, Balance Sheet.

## 2. Where the code stands

| Roadmap item | Today | Missing |
|---|---|---|
| Chart of accounts | Built, one chart shared by the companies | VAT, tax receivable, opening clearing and fund in transit ledgers |
| Posting from operations | 16 document types registered. C&F posts job expense, bill and advance receipt by button | Collection, refund, transfer. No posting rules saved for Freights or Trading |
| Vouchers | Journal, payment, receipt, contra, cancel with reason | Approval, month lock |
| Job ledger and job profit | Job number shown in the all-entries ledger list for posted documents | Job tag on voucher lines, job ledger and job profit reports |
| Party ledgers | Ledger report with party filter | Aging |
| Cash book, ledger, day book, Trial Balance, P&L, Balance Sheet | Built | Excel/PDF export, tie-out |
| Opening balances | None | Import and entry |
| Roles and permissions | C&F and Freights | NAS Trading has none |
| Audit trail | Built (plans 014, 019) | - |
| Exchange rate (Freights) | Export bills store the BDT amount | Export bill collection and exchange gain/loss |
| NAS Trading stock | None | Deferred, see section 7 |

NAS Logistics in the roadmap is the Local Logistics part of NAS Freights.

## 3. Review findings

### Security

`routes/api.php:26`: the import routes run with `throttle:60,1` only. `php artisan route:list -v` shows no authentication on them, so anyone who can reach the server can create customers, bills, jobs, expenses and employees. The `import.auth` middleware exists and was on this group until commit `cdff0d9` removed it. Fix: put `import.auth` back on the group. Callers must then send a super user's HTTP Basic credentials.

### Code

`app/Services/Accounting/BillVoucherService.php:L96`: 🔴 bug: receivable is debited with the bill total, but the bill's net payable is total less duty less income tax (`BillController.php:L920`). Customer ledger is overstated. Debit net payable and post the deductions.

`app/Services/Accounting/BillVoucherService.php:L245`: 🔴 risk: job cost is read from every approved expense of the job. After the cut-over, old cost sits in opening Work in Process and would be posted a second time. Read the cost left from job-tagged ledger lines and skip pre-cut-over documents.

`database/migrations/2026_11_16_120303_create_acc_vouchers_and_mappings_tables.php:L59`: 🔴 bug: voucher lines carry no job. Job ledger cannot include manual vouchers, opening cost or unassigned cost. Add a job tag.

`app/Services/Accounting/VoucherService.php:L23`: 🔴 bug: no period lock on create, update or cancel. Add one check used by all three.

`app/Services/Accounting/VoucherService.php:L43`: 🔴 bug: every voucher is saved as posted, so there is no maker-checker (Plan B criterion 6). Add draft and approve.

`app/Services/Accounting/MoneyReceiptVoucherService.php:L33`: 🔴 bug: only Advance receipts post. A bill collection has no working route. Post bill receipts, including tax deducted by the customer.

`app/Http/Controllers/Api/Chevron/CustomerImportController.php:L85`: 🔴 bug: `opening_balance` is shown in the preview and never saved. Do opening balances through the accounting import.

`database/migrations/2026_06_22_130001_create_nas_freights_money_receipts_table.php:L27`: 🔴 bug: receipts link only to local logistics bills. Export bills cannot be collected.

`routes/nas-trading.php`: 🔴 bug: no permission check in any NAS Trading route or controller. Add permissions like the other two companies.

`app/Http/Requests/Chevron/JobExpense/StoreJobExpenseRequest.php:L20`: 🟡 risk: `job_id` is required, so cost paid before the job number exists has no place. Pay it by payment voucher to Work in Process without a job tag, then assign.

`app/Http/Controllers/Chevron/BillController.php:L966`: 🟡 risk: bill status comes from the advance amount, not from approval. No park/confirm and no final job statement check. Make posting the confirm step.

`app/Services/Accounting/BillVoucherService.php:L68`: 🟡 risk: no VAT Payable line on a C&F bill. Credit VAT from VAT-marked expense heads.

`app/Http/Controllers/NasFreights/FreightExportBookingBillController.php:L149`: 🟡 risk: export bills are saved as Draft and nothing changes it (131 of 131 locally are Draft), yet they can be posted. Add a final step and post final bills only.

`app/Http/Controllers/Admin/Accounting/ReportController.php:L19`: 🟡 risk: no export, aging, job profit or tie-out report.

### Roadmap

❓ q: Cut-over date: the roadmap says 31 December 2026, the Chevron presentation recommends the start of the financial year. The second needs six months of documents posted (from 1 July: 2,815 bills, 17,186 approved job expenses).

❓ q: Income: the roadmap books the whole bill as sales and the whole job cost as cost of sales. The presentation books service charges only as income.

❓ q: The roadmap asks for a separate chart per company. The code has one shared chart with the company on each voucher, which already gives a Trial Balance per company.

❓ q: NAS Trading is "Should, by February" in the scope table but has auto-posting in sprint 2.

❓ q: Voucher and chart export is asked for in the Plan B section but is not in the Must table.

🔵 nit: The roadmap marks ledger, Trial Balance and statements "not started". The screens exist. Update this before the walkthrough.

## 4. Decisions

The plan is built on these defaults. Change any of them before its phase starts.

| # | Question | Default |
|---|---|---|
| D1 | Cut-over date | 31 December 2026 |
| D2 | What is income | Service charges only. Recovered job cost is credited to Work in Process |
| D3 | Chart of accounts | Keep one shared chart |
| D4 | When posting happens | On approve (expense), on save (receipt), on confirm (bill). If blocked, the document is saved and listed as not posted |
| D5 | Maker-checker | Manual vouchers need a second person. Automatic vouchers are checked by the document's approve or confirm |
| D6 | Import routes | Login required again |
| D7 | NAS Trading by 15 January | Posting and permissions only. Stock after go-live |
| D8 | Dhaka to Chattogram transfer | Two steps through Fund in transit |
| D9 | Refund approval | Accounts head |

## 5. Inputs the build depends on

| Input | Needed by | If late |
|---|---|---|
| Sign-off of D1, D2 and the Dr/Cr posting rules | 24 December | Built on the defaults; bill voucher may need rework |
| Final chart, with VAT and tax ledgers | 24 December | Built with the existing ledgers |
| Written scope of NAS Trading | 24 December | D7 applies |
| VAT adviser: does a parked bill reach the customer or get a Mushak 6.3 | 31 December | Confirm stays the only posting point |
| Customer and vendor masters | 31 December | Opening import rejects unknown parties |
| Opening Trial Balance, party dues, advances, open jobs | 7 January | Tested on sample figures; real load moves into UAT |

## 6. Progress checklist

Every task ships with PHPUnit tests and Pint. Every database change has a migration, run only after a yes.

### Phase 1: Foundation (20 to 24 December)

Nothing here waits for a sign-off.

- [ ] 1.1 Run the full test suite and record the failing tests as the baseline
- [ ] 1.2 Finish plans 051 and 052 (local migration, browser check)
- [ ] 1.3 Put `import.auth` back on the import routes and test 401 and 403
- [ ] 1.4 Period lock: table per company, check in `VoucherService` create, update and cancel, screen and permission
- [ ] 1.5 Job tag on voucher lines (job type, job id, receiptable), filled from old vouchers by migration. `VoucherService::validateLines` must pass the new fields through, it drops unknown keys today
- [ ] 1.6 Bill, job expense and job cost vouchers fill the job tag; manual voucher lines get a job picker
- [ ] 1.7 Maker-checker: draft status, approve permission, approver is not the creator, editing a posted voucher returns it to draft
- [ ] 1.8 Excel/CSV export of vouchers and chart of accounts

Demo 24 December: a locked date refuses a voucher; a draft voucher is not in the Trial Balance until approved.

### Phase 2: C&F money flow (27 to 31 December)

- [ ] 2.1 Job cost left = the job's tagged Work in Process balance, used by the bill voucher and the cost transfer
- [ ] 2.2 Bill voucher: debit net receivable and tax receivable; credit VAT, recovered cost to Work in Process, the rest to income; non-receiptable cost to Cost of Service. Cost above the bill goes to Cost of Service
- [ ] 2.3 Job statement "final" mark; bill confirm needs it
- [ ] 2.4 Confirm bill posts the voucher and locks the job. A later expense needs a Finance permission and goes to Cost of Service
- [ ] 2.5 Automatic posting on expense approve and receipt save (D4)
- [ ] 2.6 Collection voucher for bill receipts, with a tax-deducted field on the receipt
- [ ] 2.7 Customer refund: limited to the unused advance, approval, payment voucher, print
- [ ] 2.8 Unassigned cost list with age, and "Assign to job" (changes the tag, logged, no new voucher)
- [ ] 2.9 Parked bills report with the Work in Process held against them
- [ ] 2.10 One posting route per document: the Posting screen no longer offers C&F documents that post from their own list

Demo 31 December: job, expense, advance, confirm, collection with tax; the customer ledger ends at zero.

### Phase 3: Opening balances, transfer and the NAS companies (3 to 7 January)

- [ ] 3.1 Opening balance import with preview: ledgers, customer dues, customer advances, vendor dues, open jobs. Posts against Opening clearing, never duplicates on re-upload, refuses party totals that do not match the control totals
- [ ] 3.2 Single customer opening entry, and collection against an opening due
- [ ] 3.3 Cut-over guard: lock to 31 December after the opening load; bill posting skips expenses and receipts dated on or before it
- [ ] 3.4 Cash and bank accounts linked to a branch
- [ ] 3.5 Fund transfer: Dhaka sends, Chattogram confirms, bank charge, pending list
- [ ] 3.6 NAS Freights: final step for export bills, and collection with exchange rate and exchange gain/loss
- [ ] 3.7 NAS Freights: confirm how import booking income is billed, then add its posting source (none exists today)
- [ ] 3.8 Posting rules for Freights and Trading, and a test that posts one document of each of their types
- [ ] 3.9 NAS Trading permission checks

Demo 7 January: an opening balance file loads balanced and Opening clearing is zero; one foreign currency bill is collected with its exchange difference.

### Phase 4: Reports, controls and rehearsal (10 to 14 January)

- [ ] 4.1 Job ledger and job profit report
- [ ] 4.2 Customer and vendor aging
- [ ] 4.3 Tie-out report: receivable, advance, Work in Process, cash and bank
- [ ] 4.4 Excel and PDF export on ledger, Trial Balance, P&L, Balance Sheet and job profit, with drill-down to the voucher
- [ ] 4.5 Roles for maker, checker, cashier and viewer; test that one company's user sees no other company's data
- [ ] 4.6 Scenario tests: partial bill, advance above the bill, cancelled job, bill correction, one client with jobs in both branches
- [ ] 4.7 Customer test as one automated test: owes 50,000 with 80,000 advance, new bill 100,000, advance 60,000 applied, 90,000 collected, 20,000 refunded, ends 0 and 0
- [ ] 4.8 Month Trial Balance and ledger load in under one minute on the full local data
- [ ] 4.9 Full test suite compared with the baseline
- [ ] 4.10 Browser click-through of every Must item, including the open checks of plans 004 to 016

Demo 14 January: every Must item shown working.

## 7. Not in the 15 January target

NAS Trading stock and cost of goods, intercompany matching, bank reconciliation, management dashboard, fixed assets and depreciation, cash flow and group consolidation, warehouse, email notification. New requests after the 24 December scope freeze go to the change log.

## 8. If a Thursday demo slips

Cut in this order, because each has a manual voucher as a workaround:

1. Transfer screen (3.5): use a contra voucher through Fund in transit.
2. Exchange gain/loss calculation (3.6): journal voucher.
3. NAS Trading posting rules (3.8): move to February.
4. Aging (4.2): use the party ledger.

Do not cut the items behind Plan B criteria 1 to 6: automatic posting, job profit, Trial Balance, statements, party ledgers and advance adjustment, controls.
