# 100: Chevron main branch sees every branch in its lists and collects every branch's bills

Status: Built and tested 2026-12-28; browser check open
Date: 2026-12-28
Module: Chevron
Related: `055-chevron-job-list-branch-filter-and-export.md` (part A replaces its section 10, part B changes its section 9), `033-chevron-main-branch-job-access.md`

## 1. Request

In `CnfJobController`, `JobExpenseController`, `BillController` and `MoneyReceiptController`, every list shows all branches' information when the active branch is the main branch.

## 2. What existed before

The four index lists had a Branch dropdown and a Branch column for the main branch, opening on the main branch's own records (asked 2026-12-21). The money receipt form listed the active branch's bills and jobs only.

## 3. Review

- The four `index()` methods: ❓ q: open on the main branch only. Now open on All Branches (part A).
- `MoneyReceiptController::partyBillsQuery()`: 🔴 bug: active branch only. Head Office could not collect a Chittagong bill (part B).
- `MoneyReceiptController::partyJobsQuery()`: 🔴 bug: active branch only. No advance against another branch's job (part B).
- `JobExpenseController` employee list: 🟡 risk: active branch only. Not picked.
- `CnfJobController::expenseSummary()`: 🟡 risk: reads the job branch's expenses only. Not picked.

## 4. Decisions (2026-12-28)

| # | Decision |
|---|---|
| D1 | The four lists open on **All Branches** for the main branch. Reset returns to it. |
| D2 | The main branch collects any branch's money receipt. Every other branch collects only its own bills. |
| D3 | The receipt is saved under the branch that collects it, so under the main branch. Its edit and delete stay with that branch. |
| D4 | Employee list and Expense Summary stay as they are. |

What follows from D2 and D3:

- The bill's own branch sees the bill as collected. It sees the receipt number on the bill view, without a link.
- An amount above the balance becomes advance in the main branch.
- An advance taken on another branch's job stays in the main branch and is not offered on that branch's own bill.

## 5. Build

No database change, route or permission. A normal branch changes nowhere, except that a receipt number it cannot open is no longer a link.

- Part A: `index()` of the four controllers; `_list-filters.blade.php` preselects All Branches.
- Part B: `partyBillsQuery()` and `partyJobsQuery()` drop the branch limit for the main branch. `partyBills()` and `partyJobs()` name the branch of another branch's row, and the receipt form shows it.
- Part B: `ChevronBill::receiptCollections()` carries the receipt's branch, and the bill view links only a receipt the active branch can open.

## 6. Progress checklist

### Phase 1: lists open on All Branches

- [x] 1.1 `index()` of the four controllers
- [x] 1.2 Filter dropdown preselects All Branches
- [x] 1.3 List tests updated and passing

### Phase 2: money receipt collection

- [x] 2.1 Bill and job queries, branch name in the rows
- [x] 2.2 Receipt link on the bill view
- [x] 2.3 Tests: main branch collects another branch's bill, normal branch cannot, advance jobs by branch

### Phase 3: checks

- [x] 3.1 `tests/Feature/Chevron`, `MoneyReceiptVoucherTest`, `ChevronTransactionAuditTest`: 1545 tests; the 7 errors and 9 failures are the same as before the change
- [x] 3.2 `vendor/bin/pint --format agent` on the PHP files of this plan
- [ ] 3.3 Browser check as main and as normal branch
