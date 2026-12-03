# Plans

Design and implementation plans for the ERP, kept in git next to the code.

## Convention

- One flat folder. File name: `NNN-<module>-<topic>.md`, for example `004-accounting-customer-party-ledgers.md`.
- `NNN` is a 3-digit serial in creation order. It is global across modules. Never renumber; a new plan takes the next number.
- `<module>` names the area the plan belongs to: `chevron`, `nas-freights`, `nas-trading`, `admin`, `accounting`, `employee`.
- Each plan starts with a title, then `Status`, `Date` and `Module` lines, and links to related plans by file name.
- Every plan ends with (or contains) a `Progress checklist` of `- [ ]` and `- [x]` items, so done and pending work is visible. Tick a box only when the work is done and tested. Update the plan's `Status` and the index below when the last box is ticked.
- Status values: `Plan only`, `In progress`, `Implemented`, `Superseded` (say by what).
- A plan that replaces part of an older one links to it from both sides. Do not delete old plans.

## Index

| # | Plan | Module | Status |
|---|---|---|---|
| 001 | [Chevron RFQ implementation](001-chevron-rfq-implementation.md) | Chevron | Superseded. Chevron RFQ tables were dropped in migration `2026_07_18_053009`; RFQ now lives in NAS Freights |
| 002 | [Employee branch access refactor](002-employee-branch-access-refactor.md) | Employee / Access | Migrations `2026_08_18_000002` and `000003` exist. The file's own header still says "Planned" |
| 003 | [Chevron accounting flow](003-chevron-accounting-flow.md) | Accounting | Plan only |
| 004 | [Customer party ledgers](004-accounting-customer-party-ledgers.md) | Accounting | In progress. Code, tests, heads and the 406-customer backfill done; a new customer always gets their ledgers (phase 10); only a browser click-through of the card, the ledger page and the customer panel is open |
| 005 | [Chart of Accounts filters](005-accounting-coa-filters.md) | Accounting | In progress. Multi-select Select2 filters, ledgers-always rule, code and tests done; only the browser check is open |
| 006 | [Fund ledgers (Cash and Bank)](006-chevron-fund-ledgers.md) | Accounting | In progress. Code and tests done: own ledger and a Contra Assets ledger per Cash and Bank account, "Per fund (auto)" rule head, ledger list page, ledger created with the account. Open: run the contra migration, save the contra head, browser check |
| 007 | [Branch-wise Job In Work in Process Parking](007-accounting-branch-wip-parking-ledgers.md) | Accounting | In progress. Code and tests done. Any head may now share a group (customer, fund, contra, branch). The parking group can be changed and the ledgers move with it; head saved on `010210`. Open: set the two rules, browser check |
| 008 | [Job cost ledgers (Work in Process and COSS)](008-accounting-job-cost-ledger-heads.md) | Accounting | In progress. Code and tests done: job cost ledger card (attach the existing ledger, create it if missing) and Job Cost Transfer source (changed by 010). Card saved. Open: set the two COSS rules, browser check |
| 009 | [Money receipt advance voucher](009-accounting-money-receipt-advance-voucher.md) | Accounting | In progress. Code and tests done: Advance receipt posted from the list with heads from the customer and fund ledger head cards (no posting rule); a posted voucher locks the receipt. Open: account `12345678`, role permission, browser check |
| 010 | [Job expense Work in Process voucher](010-accounting-job-expense-wip-voucher.md) | Accounting | In progress. Code and tests done: approved expense posted from the list (Debit Work in Process, Credit branch Parking), a posted voucher locks the expense, Job Cost Transfer now moves only posted cost to COSS. Open: cash side of Parking, old expenses vs opening balances, role permission, browser check |
| 011 | [Ledger report entries outside the period](011-accounting-ledger-report-entries.md) | Accounting | In progress. Code and tests done: notice and "Show all entries" when entries fall outside the period, empty-period row, report account picker shows the parent group and inactive ledgers, account optional (one list of entries with total debit and credit), From and To default to today. Open: browser check |
| 012 | [Sales ledger head and Bill voucher](012-accounting-sales-ledger-head-bill-voucher.md) | Accounting | In progress. Code and tests done: Sales head on the company card, bill voucher posted from the Bill list (locks the bill), job cost transfer now triggers on a posted bill, bill branch guards. Open: confirm decisions 1 and 3, save the card, role permission, browser check |
| 013 | [Job cost lines on the Bill voucher](013-accounting-bill-voucher-job-cost.md) | Accounting | In progress. Code and tests done: the bill voucher also moves the job cost from Work in Process to COSS, an unposted approved expense blocks the bill, Job Cost Transfer is now only a catch-up. Open: accountant check, role permission, browser check |
| 014 | [User activity log](014-admin-user-activity-log.md) | Admin | In progress. Code and tests done: every write action and every import is logged, import routes closed, User Activity Report with downloads, My Activity Log; local rollout and browser check done. Open: choose the roles, deploy to the server |
| 015 | [Bill form: add all receiptable, all-branch job expenses](015-chevron-bill-receiptable-add-all-branch-expenses.md) | Chevron | In progress. Code and tests done: "Add all receiptable" button, job expenses of every branch with the branch named; headless browser check done. Open: accountant check on other-branch cost, click-through with real data |
| 016 | [Job expense: approve a Draft](016-chevron-job-expense-approve-draft.md) | Chevron | In progress. Code and tests done: Approve button and dialog, `cnf.job-expense.approve`, status filter; headless check of the dialog done. Later: the form has one Amount per row, saved as expense and approved amount, with a migration for old rows. Local permission seeded. Open: check EXP023061 and run the migration, seed the server, role permission, click-through with real data |
| 017 | [Net Amount and VAT in customer bill reports](017-nas-freights-party-bill-summary-net-amount.md) | NAS Freights | In progress. Code and tests done: Net without VAT and a Dem. Amt column on the Bill Summary, VAT counted once on Bill Details and Mushak-6.3. Open: server check and deploy |
| 018 | [Mushak-6.3 print in the Excel format](018-nas-freights-mushak-excel-format.md) | NAS Freights | In progress. Code, tests and print comparison done: the Mushak print follows `Mushak-DEBIT-NOTE.xlsx`. Open: confirm decisions 1 to 3, browser print check, deploy |
| 019 | [Created by and Updated by on every record](019-admin-audit-created-by-updated-by.md) | Admin | In progress. Code, tests and local database done: `created_by` and `updated_by` on 72 tables, filled on every write and shown on screen, old rows filled from known sources. Open: deploy to the server |
| 020 | [Hide the C&F posting rule sections](020-accounting-mapping-hide-cnf-posting-rules.md) | Accounting | In progress. Code, tests and local screen check done: the four C&F sections are hidden unless one has a saved rule. Open: server check and deploy |
| 021 | [Customer ledgers linked to the Excel chart](021-accounting-customer-ledgers-from-excel.md) | Accounting | In progress. Database only: fixed and cross-checked, also on the copy of the live data (2026-12-01). Open: questions in section 8, the live server |
| 022 | [Fund ledgers linked to the Excel chart](022-accounting-fund-ledgers-from-excel.md) | Accounting | In progress. Database only: done and cross-checked, also on the copy of the live data. Open: defaults to confirm (section 7), the live server |
| 023 | [Booking list: cover van, capacity and supplier at a glance](023-nas-freights-booking-list-item-details.md) | NAS Freights | In progress. Code, tests and headless Chrome check done: Capacity and Supplier columns (comma-joined text) and a panel with every van that opens from the customer name, for every booking, in the TMS Bookings list; the list response no longer carries rates. Open: confirm decisions in section 10, server check |
