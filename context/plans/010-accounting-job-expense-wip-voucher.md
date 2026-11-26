# Voucher posting from the Job Expense list (Work in Process)

Status: In progress. Code and tests are done on the default decisions in section 10. Open: confirm decisions 1 and 3, role permission, browser check.
Date: 2026-11-25
Module: Accounting / Chevron

Related: [009-accounting-money-receipt-advance-voucher.md](009-accounting-money-receipt-advance-voucher.md) (same posting pattern), [007-accounting-branch-wip-parking-ledgers.md](007-accounting-branch-wip-parking-ledgers.md) (parking ledgers), [008-accounting-job-cost-ledger-heads.md](008-accounting-job-cost-ledger-heads.md) (this plan replaces its `to_wip` step and its decision 1).

## 1. Goal

Post one voucher for a job expense from the Job Expense list. After posting, the expense cannot be edited or deleted.

## 2. The voucher

| Side | Ledger | Comes from |
|---|---|---|
| Debit | Job In Work in Process | Job cost ledger heads card (role `wip`) |
| Credit | Job In Work in Process Parking of the expense's branch | Branch parking ledger head card (role `parking`) |

- Ledgers are read from `acc_party_ledgers`. Posting rules (`acc_transaction_mappings`) are not read, as for money receipts.
- Voucher type `journal`, date = expense date, branch = expense branch.
- Amount = sum of the item rows' `approved_amount`, calculated on the server.
- Only an `Approved` expense with an amount above zero.
- One debit line and one credit line. No party on the lines.
- Narration: `Job expense EXP000123 — job CF_IMCTG-2026-001979 — <employee>`.
- No ledger is created while posting. A missing or inactive ledger blocks the voucher and names the card to fix.

## 3. Current data (local database, 2026-11-25)

| Item | Value |
|---|---|
| Work in Process ledger | `0102100010`, saved on the card |
| Parking, Head Office (branch 5) | `0102100014`, saved |
| Parking, Chittagong (branch 6) | `0102100015`, saved |
| Job expense or job cost transfer vouchers | 0 |
| Posting rules for job expense or transfer | 0 |
| Approved expenses, Head Office | 1,425, total 17,426,232.59 |
| Approved expenses, Chittagong | 24,680, total 1,799,566,585.37 |
| Draft expenses, Chittagong | 655 |
| Header total differs from item sum | 0 |

No ledger setup is needed, and there is no double-posted data to clean up.

## 4. Whole flow

| Step | When | Debit | Credit | Done by |
|---|---|---|---|---|
| A | Cash is given for job costs | Parking of the branch | Cash or Bank | Accounts, separately. **Not built by this plan** |
| B | Expense posted from the list | Job In Work in Process | Parking of the branch | This plan |
| C | Bill approved | COSS (receiptable and non-receiptable) | Job In Work in Process | Job Cost Transfer (section 6) |

After all three, Parking and Work in Process are zero for the job and COSS holds the cost.

Without step A, Parking only receives credits. Its balance then means "expense recorded, cash not yet recorded" and keeps growing. Step A can be a manual payment voucher, or a Posting screen rule on "Job Expense" (Debit "Per branch (auto)", Credit the cash ledger).

## 5. Lock after posting

- Any posted voucher of the expense blocks edit, update and delete. This includes one posted from the Posting screen.
- Cancelling the voucher in Accounting unlocks the expense, and it can be posted again.
- Posting, update and delete lock the same expense row first, so they cannot run at the same time.
- The importers only insert new expenses, so they need no change.

**Source key:** `chevron.job_expense_wip`, with `source_ref = chevron.job_expense_wip:{id}`. The Posting screen's "Job Expense" source keeps `chevron.job_expense`, so it can still record step A. One expense can never have two Work in Process vouchers.

## 6. Change to Job Cost Transfer (plan 008)

Its `to_wip` part posts Debit Work in Process, Credit Parking when the bill is approved. That is the same voucher as step B, so the cost would be counted twice.

- Remove the `to_wip` part.
- The two COSS parts count only expenses that have a posted Work in Process voucher. Work in Process then cannot go below zero.
- An expense posted or cancelled after the transfer was posted must show the transfer as **Changed**. Include the voucher's `updated_at` in the entry's `updatedAt`.

Existing limit that stays: if all counted amounts drop to zero, the posted transfer must be cancelled by hand.

## 7. Code changes

No migration is needed. The indexes on `(source_type, source_id)` and `(company_id, source_ref)` already exist.

| File | Change |
|---|---|
| `Models/Chevron/ChevronJobExpense.php` | Source key constant, `postedVouchers()` (both source keys), `wipVoucher()`, `lockReason()`, `isEditable()` |
| `Services/Accounting/LedgerHeadVoucherService.php` (new, abstract) | Move the shared parts out of `MoneyReceiptVoucherService`: company, party ledger lookup, usable-ledger check, refusal result |
| `Services/Accounting/JobExpenseVoucherService.php` (new) | `preview()` and `post()` |
| `Http/Controllers/Chevron/JobExpenseVoucherController.php` (new) | `preview`, `store`, branch guard |
| `Http/Requests/Chevron/JobExpense/` | New `PreviewJobExpenseVoucherRequest`, `PostJobExpenseVoucherRequest`, `ShowJobExpenseRequest` |
| `Http/Controllers/Chevron/JobExpenseController.php` | `show()`, branch and lock guards, voucher column and buttons |
| `StoreJobExpenseRequest`, `UpdateJobExpenseRequest` | Amounts `numeric`, `min:0` |
| `routes/chevron.php` | `GET /{jobExpense}`, `GET` and `POST /{jobExpense}/voucher` |
| `database/seeders/PermissionSeeder.php` | `cnf.job-expense.post-voucher`, sorting order 24 |
| `views/chevron/cnf/job-expenses/show.blade.php` (new) | Read-only view |
| `views/shared/accounting/post-voucher-script.blade.php` | Moved from the money receipt folder and used for both documents |
| `MoneyReceiptVoucherController` | Return the shared preview keys (`doc_no`, `details`, `notes`, `lock_message`) |
| `Sources/Chevron/JobCostTransferSource.php` | Section 6 |
| `Admin/Accounting/VoucherController.php` | Readable label for `chevron.job_expense_wip`, which is not a registered source |
| `Services/Accounting/JobCostLedgerService.php` | Also lock a saved ledger once a document is posted to it. A manual voucher, such as an opening balance, does not lock it |
| Mapping page cards (job cost, branch parking) | Say that the Job Expense list posts to these ledgers and needs no posting rule |

## 8. UI

Same Bootstrap 5, Select2 and SweetAlert2 patterns as the Money Receipt list.

**List**

- New "Voucher" column: voucher number (a link when the user may view vouchers), "Not posted", or a dash for a draft.
- A small filter in that column: All, Not posted, Posted. With about 26,000 rows, unposted ones are otherwise hard to find.
- Actions: View, Post voucher (only approved and not posted, with permission), Edit and Delete.
- A locked row shows a lock icon with the reason for screen readers, instead of Edit and Delete.
- Every icon button gets an `aria-label`. The current Edit and Delete buttons have none.
- Widen the action column and add the new column to both header rows.

**Confirm dialog**

- Expense number, date, job, employee, branch.
- Debit and credit table with totals, right-aligned tabular numbers.
- Claimed total next to approved total. If some rows have approved amount 0, say how many, because they cannot be approved after posting.
- Warning that the expense cannot be edited or deleted afterwards.
- Focus starts on Cancel. The confirm button shows a loader and cannot be pressed twice.
- A blocked expense shows the list of problems and no Post button.
- A success message, then the list reloads on the same page.

**View page**

A locked expense has no other way to be opened, because Edit is blocked. The page shows the header, the expense rows in a `table-responsive` table, the totals, the voucher card (number, date, posted by, lines) and the lock reason with an icon and text.

## 9. Review of the code before this work (caveman-review)

All items below are fixed. Line numbers refer to the old files. `update` also touches the expense now, so a change of the rows alone (the receiptable flag) is still seen by accounting.

**Security.** `JobExpenseController` `edit` (L127), `update` (L150) and `destroy` (L190) do not check the expense's branch. A user with the edit or delete permission in one branch can change or delete another branch's expense by entering its URL. Fix: a branch guard that returns 404, as money receipts have.

- `JobExpenseController.php:L106-108, L169-171`: 🔴 bug: total approved and status come from hidden browser fields. Calculate both from the rows.
- `StoreJobExpenseRequest.php:L23-25`: 🟡 risk: amounts are not validated, and `UpdateJobExpenseRequest` is the same. Add `numeric`, `min:0`.
- `JobCostTransferSource.php:L78`: 🔴 bug once this ships: `to_wip` repeats the new voucher. Remove it.
- `JobCostLedgerService.php:L63, L175`: 🟡 risk: only a mapping rule locks the WIP ledger. After list posting the ledger could be swapped and the balance split. Lock on voucher entries too.
- `JobExpenseController.php:L187`: 🟡 risk: `back()` on a locked expense lands on a blocked edit page. Redirect to the view page with the reason.
- `job-expenses/index.blade.php:L328`: 🟡 risk: a refused delete shows only "Delete failed." Show the server message.

## 10. Decisions (recommended default first)

Built on the first option of each. Decisions 1 and 3 still need an answer from the accountant.

1. **Cash side of Parking (step A):** recorded separately by accounts; this plan does not create it. Confirm with the accountant how it is recorded.
2. **Job Cost Transfer:** remove `to_wip`, and COSS counts only posted expenses. The alternative, counting all approved expenses, can make Work in Process negative.
3. **Old expenses:** 26,105 approved expenses (1,816,992,817.96) are unposted. Before posting any of them, confirm that they are not already in opening balances. The alternative is a cut-off date that blocks older ones.
4. **Bulk posting:** not in this version, same as money receipts. A "Post selected" action can follow.
5. **Voucher date:** the expense date. The alternative is the posting date.

## 11. Tests

New `tests/Feature/Accounting/JobExpenseVoucherTest.php`:

- Preview creates nothing. Posting creates the journal voucher with the right ledgers, amount, date and branch.
- Head Office and Chittagong expenses credit their own parking ledger.
- Posting needs no rule, and an existing rule is ignored.
- The amount comes from the item rows, not the header.
- Draft, zero amount, negative row, missing or inactive ledger are refused, and no ledger is created.
- No double posting. Cancelling unlocks, and the expense can be posted again.
- A posted expense cannot be edited, updated or deleted, whichever screen posted it.
- Another branch's expense returns 404 on view, edit, update, delete and posting.
- Permission, list buttons and column, view page.

Existing tests changed (no test removed):

- `JobCostTransferSourceTest`: `to_wip` expectations rewritten. "Each branch credits its own parking ledger" became "each branch gets its own transfer", and the parking case is in the new test file. Posted-only and Changed cases added.
- `MoneyReceiptVoucherTest`: new preview keys.
- `JobCostLedgerHeadTest`: lock on posted documents added.

Results on 2026-11-25:

- `tests/Feature/Accounting` and `tests/Feature/Chevron`: 641 tests, 11 failures. The same 11 failed before this work (`DhkJobExpenseImportTest`, `SettingsRolePermissionTest`).
- Local data, read only: expense previews resolve to `0102100010` and the branch's parking ledger. Counting the 24,680 unposted Chittagong expenses takes under 50 ms.

## 12. Rollout

1. Run `PermissionSeeder`. Done on the local database; one permission added.
2. Give `cnf.job-expense.post-voucher` to the accounts role.
3. Do not add a posting rule that debits Work in Process for Job Expense. The code does not block it, and it would record the cost twice.
4. Browser check: post one Head Office and one Chittagong expense.

---

## Progress checklist

Tick a box only when the work is done and tested.

- [ ] 1. Confirm decisions 1 and 3
- [x] 2. Branch guards and amount validation on job expenses
- [x] 3. Model lock, shared voucher service, job expense voucher service
- [x] 4. Permission, routes, controller, form requests
- [x] 5. List, view page, shared confirm dialog
- [x] 6. Job Cost Transfer change
- [x] 7. Voucher label, ledger lock, card text
- [x] 8. Tests, then `vendor/bin/pint --dirty --format agent`
- [x] 9. `PermissionSeeder` on the local database
- [ ] 10. Role permission and browser check
