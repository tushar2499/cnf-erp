# Job cost lines on the Bill voucher (Chevron) — Plan

Status: In progress. Code and tests are done on the first option of each decision in section 9. Open: accountant check, role permission, browser check.
Date: 2026-11-26
Module: Accounting / Chevron

Related: [012-accounting-sales-ledger-head-bill-voucher.md](012-accounting-sales-ledger-head-bill-voucher.md) (the bill voucher this plan extends; this plan replaces its section 5), [010-accounting-job-expense-wip-voucher.md](010-accounting-job-expense-wip-voucher.md) (the expense voucher that fills Work in Process), [008-accounting-job-cost-ledger-heads.md](008-accounting-job-cost-ledger-heads.md) (the ledger heads and Job Cost Transfer).

## 1. Goal

Posting a bill from the Bill list records, in one voucher, the sale, the job's cost and the advance used.

## 2. What existed and what was missing (before this plan)

| Item | State |
|---|---|
| Post voucher button, Voucher column and filter, lock after posting, view page | Done (plan 012) |
| Accounts Receivable and Sales lines, advance lines | Done (plan 012) |
| All six ledger heads | Saved. No change on Transaction Mapping |
| COSS Receiptable, COSS Non_Receiptable and Work in Process lines | Missing. Added by this plan |
| `cnf.bill.post-voucher` on a role | **No role has it**, so only a super user sees the button. The same is true for `cnf.job-expense.post-voucher` |

## 3. The voucher

One journal voucher, date = bill date, branch = bill branch.

| Side | Ledger | Amount | Head card |
|---|---|---|---|
| Debit | Customer's Accounts Receivable | Bill amount (rows plus commission) | Customer |
| Credit | Sales A/c | Bill amount | Company |
| Debit | Cost of Service Receiptable (COSS) | Job's receiptable expense | Company |
| Debit | Cost of Service Non_Receiptable (COSS) | Job's non-receiptable expense | Company |
| Credit | Job In Work in Process | Receiptable plus non-receiptable | Company |
| Debit | Customer's Advance Receipts Against Sales | Advance used on the bill | Customer |
| Credit | Customer's Accounts Receivable | Advance used | Customer |

A line with a zero amount is left out.

**Example, BIL000004** (bill 1,000.00, advance 1,000.00, job expense 42,523.80 receiptable and 50.00 non-receiptable):

| Ledger | Debit | Credit |
|---|---|---|
| Accounts Receivable (customer) | 1,000.00 | |
| Sales A/c | | 1,000.00 |
| COSS Receiptable | 42,523.80 | |
| COSS Non_Receiptable | 50.00 | |
| Job In Work in Process | | 42,573.80 |
| Advance (customer) | 1,000.00 | |
| Accounts Receivable (customer) | | 1,000.00 |
| **Total** | **44,573.80** | **44,573.80** |

Both expenses of this job are not posted yet, so today this bill would be refused (rule 2 below).

## 4. Which job expense counts

1. Rows of the bill's job, from expenses that are `Approved`, have a posted Work in Process voucher and belong to the bill's branch. The amount is `approved_amount`. `receiptable = Yes` goes to COSS Receiptable, everything else to Non_Receiptable.
2. If the job has an `Approved` expense in the bill's branch that is **not posted**, the bill is refused and the message lists the expense numbers. This keeps "all job expense" true and stops Work in Process from going negative.
3. A `Draft` expense is not counted. The preview says how many there are.
4. Cost already moved to COSS (by another posted bill voucher of the job, or by a posted Job Cost Transfer) is subtracted. A second bill takes only the difference.
5. If more was already moved than Work in Process now holds, the bill is refused. This happens when an expense voucher was cancelled after its cost was moved.
6. No job, or no cost left: the voucher is posted without cost lines, and the preview says so.
7. A missing or inactive COSS or Work in Process ledger refuses the bill only when there is cost to post.

Existing refusals stay: bill type "Advance", no customer, zero amount, deductions, missing customer or Sales ledger.

## 5. Job Cost Transfer

Today it moves the same cost from the Posting screen once a bill is posted, so the cost would be counted twice.

It stays only as a catch-up: its amount becomes **cost in Work in Process minus cost moved by posted bill vouchers**, per job and branch. Normally nothing is left and no entry shows. An expense posted after the bill shows there. Using the catch-up needs its two posting rules; none exist today.

No bill voucher and no transfer voucher exists yet, so no data has to be corrected.

## 6. Code changes

No migration, route or permission change. `MappingController`, `JobExpenseController` and `BillController` do not change.

| File | Change |
|---|---|
| `Services/Accounting/JobCostService.php` (new) | One place for the rules in section 4: cost in Work in Process, cost already moved (voucher lines on the two COSS ledgers), unposted expenses |
| `Services/Accounting/BillVoucherService.php` | Cost lines, refusals and notes. `post()` also locks the job row, so two bills of one job cannot take the same cost |
| `Services/Accounting/Sources/Chevron/JobCostTransferSource.php` | Subtract cost moved by bill vouchers |
| `Http/Controllers/Chevron/BillVoucherController.php` | Preview details: receiptable cost and non-receiptable cost |
| `views/admin/accounting/mappings/partials/job-cost-heads.blade.php` | Card text: a posted bill also moves the job cost to Cost of Service |

The confirm dialog and the view page already show any number of voucher lines.

## 7. Tests

`BillVoucherTest` (add the job expense tables and these cases):

- All seven lines, balanced, with the right ledgers and amounts. Zero lines left out.
- Unposted approved expense refuses the bill. Draft is ignored with a note.
- Second bill of the job takes only the difference. Cancelling the first voucher releases its cost.
- Over-moved cost refuses the bill. Another branch's expense is not counted.
- No job and no expense: revenue lines only.
- Missing COSS or Work in Process ledger.

`JobCostTransferSourceTest` (add): no entry after a bill voucher carried the cost; a late expense shows only the difference. Existing tests stay.

Then `vendor/bin/pint --dirty --format agent`.

## 8. Rollout

1. Give `cnf.bill.post-voucher` and `cnf.job-expense.post-voucher` to the accounts role.
2. Post a job's expenses first, then its bill.
3. Do not add a `chevron.bill` posting rule. A bill posted from the Posting screen carries no cost lines.
4. Browser check with BIL000004.

## 9. Decisions (recommended default first)

Built on the first option of each (2026-11-26).

1. **Unposted approved expense:** refuse the bill. Alternative: post the bill without that cost and warn (the cost stays in Work in Process until the catch-up).
2. **Job Cost Transfer:** keep as catch-up. Alternative: remove it; its test file would be deleted, which needs your approval, and late cost would need a manual journal.
3. **Expense of the job in another branch:** leave it to the catch-up. Alternative: include it under the bill's branch. No job has expenses in two branches today.
4. **Bill with no job or no cost:** post revenue only. Alternative: refuse.

**Check with the accountant:** rule 2 means old approved expenses of a billed job must be posted first. Confirm they are not already in opening balances (plan 010, decision 3, still open). The two open decisions of plan 012 (whole bill as revenue, reuse of customer advance ledgers) also still apply.

**Known limit:** cancelling an expense voucher after its cost was moved is still allowed. Work in Process shows the shortfall until the bill voucher is cancelled and posted again.

---

## Progress checklist

Tick a box only when the work is done and tested.

- [x] 1. Confirm the decisions in section 9
- [x] 2. `JobCostService` rules and bill voucher cost lines
- [x] 3. Job Cost Transfer as catch-up
- [x] 4. Preview details and card text
- [x] 5. Tests and Pint
- [ ] 6. Role permissions and browser check

Result on 2026-11-26: `tests/Feature/Accounting` and `tests/Feature/Chevron`, 678 passed and 11 failed. The same 11 failed before this work (`DhkJobExpenseImportTest`, `SettingsRolePermissionTest`). Read-only preview on local data: BIL000003 can be posted (revenue only), BIL000004 and BIL000005 ask for their expenses first.
