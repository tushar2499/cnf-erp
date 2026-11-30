# Bill form: add all receiptable expenses, show job expenses of all branches — Plan

Status: In progress. Code and tests are done on the defaults in section 3. Open: accountant check, click-through with real data.
Date: 2026-11-30
Module: Chevron

Related: [013-accounting-bill-voucher-job-cost.md](013-accounting-bill-voucher-job-cost.md) (the bill voucher counts only the bill branch's expenses; this plan does not change that).

## 1. Goal

1. One button on the Job Expenses panel adds every receiptable expense to the bill items.
2. Selecting a job on the bill form lists that job's expenses from every branch.

## 2. Review of the code before this change

- `BillController.php:L298`: 🔴 bug (against goal 2): `jobExpenses()` filters on `active_branch_id`, so other branches' expenses are hidden. Remove the filter.
- `BillController.php:L436`: 🔴 bug (against goal 1): a merged row is `receiptable` when any one line is, while `amount` sums all lines. Bulk add would bill the non-receiptable part too. Add `receiptable_amount` and `receiptable_notes`.
- `BillController.php:L390`: 🟡 risk: `JobExpenseController::guardBranch` returns 404 for another branch's expense. Send `url: null` for those.
- `BillController.php:L286`: 🟡 risk: the docblock says the approved total equals the job cost posted with the bill. Not true with all branches. Show the other-branch part separately and update the docblock.
- `_scripts.blade.php:L460`: 🔵 nit: the add logic is inside the click handler. Extract `addExpenseToBill()` so single and bulk add share it.

`searchJobs()` already finds jobs of every branch, so it does not change.

## 3. Decisions (recommended defaults)

| # | Question | Default |
|---|---|---|
| 1 | Does bulk add take unapproved expenses? | No, approved only. The single `+` button still adds an unapproved row. |
| 2 | A head is already in the bill items | Skip it. Never overwrite a typed amount. |
| 3 | A head is partly receiptable | Bulk add takes the receiptable part only. The single `+` button still adds the full row. |
| 4 | A row has no expense head | Bulk add skips it, because duplicates cannot be detected. |
| 5 | Who sees other branches' expenses? | Everyone with `cnf.bill.list`, including users who do not work in that branch. |
| 6 | Does the bill voucher cost change? | No. |

**Confirm decision 5.** It widens what a bill user can see: expense heads, amounts and notes of other branches.

**Accounting effect of decision 6:** an other-branch expense added to the bill is charged to the customer, but its cost is not in this bill's voucher. Job Cost Transfer moves cost per branch and moves only what is already posted to Work in Process, so it covers such a cost only after that branch has posted the expense. The accountant should confirm this is acceptable.

## 4. Server changes (`BillController`)

- `jobExpenses()`: remove the branch filter and eager load `branch:id,name`.
- `jobExpenseEntry()`: add `branch` and `is_other_branch`. Set `url` to null for another branch (changed by section 8).
- `groupJobExpensesByCategory()`:
  - each row gets `receiptable_amount` and `receiptable_notes`;
  - each expense reference gets `branch`, filled only for another branch.
- Response: add `total_other_branch`, the approved amount from other branches. `total_approved` includes it.
- Update the PHPDoc array shapes and the docblock.

No route, migration or permission change. Saving a bill does not change.

## 5. UI changes

### Toolbar between the panel header and the list (`_job-panel.blade.php`)

```
Job Expenses (3)
Receiptable (approved)  1,045.36        [+ Add all receiptable (1)]
ALL Expenses
  MISC EXP (EXP024691)                          [+]  5,000.00
  EXPLOSIVE NOC [Receipt] (EXP024691)           [+]  1,045.36
General
  Im_4 Importer BIN Listed (EXP024840 · Dhaka)  [+]  1,000.00
Total expense (approved)                              7,045.36
Of which other branches                               1,000.00
```

| State | Toolbar |
|---|---|
| No job, loading, error, or no approved receiptable row | Hidden |
| Rows left to add | Enabled, `Add all receiptable (n)` |
| All added | Disabled, `All receiptable added` |

The button is a real `button` with a text label, keeps the visible focus ring, is disabled with the native attribute, and is at least 44px high below 576px. It uses `btn-outline-success`, like the row buttons.

### Behaviour (`_scripts.blade.php`)

- Click: add each eligible row in list order, reusing the blank first row rule, then recalculate once.
- Message in `#expenseAddMessage`, now directly under the toolbar: `Added 3 receiptable items. 1 skipped, already in bill items.` It is cleared when the job changes or a bill row is removed.
- Focus moves to the amount of the first added row, because the clicked button may become disabled.
- Removing a bill row enables the button again (through `refreshExpenseAddButtons()`).
- A mixed head shows `Receipt 500.00` instead of `Receipt`.
- The branch name is written as text in the reference, not shown by colour only.
- `Of which other branches` is hidden when zero, with the hint "Not in this bill's cost voucher".

## 6. Tests (`tests/Feature/Chevron/BillEntryFormTest.php`)

- Change `test_job_expenses_are_grouped_by_head_oldest_expense_first`: it creates `EXP000004` in another branch and expects it to be hidden. It must now be included.
- Add a `chevron_branches` table to the test schema.
- Another branch: included, branch name present, `url` null, counted in `total_other_branch`.
- Mixed head: `receiptable_amount` is only the receiptable lines, `amount` is all lines.
- Unapproved receiptable row: `is_approved` false, so bulk add leaves it out.
- Render: the toolbar button and `addExpenseToBill` are present.

Run: `php artisan test --compact tests/Feature/Chevron/BillEntryFormTest.php`, then `vendor/bin/pint --dirty --format agent`.

Browser check: click behaviour has no automated test. On 2026-11-30 it was checked in headless Chrome, with the real page and a made-up expense response, at 1440px and 500px. No local job has expenses in more than one branch, so real data has not shown that case yet.

## 7. Found during the work, then fixed

Choosing a head in a bill row did not fill the head's default amount: the `.head-select` change handler in `_scripts.blade.php` passed the select to `applyHeadAmount()`, which expects the row. The bug was older than this plan. Fixed on 2026-11-30 and checked in headless Chrome: a default fills an empty row and replaces an earlier default; a typed, saved or job expense amount stays.

## 8. Added on 2026-11-30: view any job expense from the bill form

Request: while billing, open any job expense and its voucher. Another branch's expense must not offer Edit or Post voucher.

- Job Expenses panel: every expense number has an eye icon and opens its view page in a new tab. An expense with a posted Work in Process voucher also has a `Voucher` button that opens the same popup as the Job Expense list.
- `ChevronJobExpense::isViewableBy()`: the expense's own branch, or a user with `cnf.bill.list`. The view page and the voucher popup use it. Both still need `cnf.job-expense.list`.
- View page of another branch's expense: no Edit, no Post voucher, and a "View only" notice that names the branch.
- Edit, update, delete, voucher preview and voucher post still return 404 for another branch.

**Access effect:** a user who has both `cnf.bill.list` and `cnf.job-expense.list` can now read any branch's expense and its voucher lines, even for a branch they cannot select. A user without `cnf.bill.list` sees only their own branch, as before.

## Progress checklist

- [x] Built on the defaults in section 3
- [x] All-branch query, branch fields, null link, other-branch total
- [x] `receiptable_amount` and `receiptable_notes`
- [x] Toolbar, bulk add, messages and styles
- [x] Tests updated and passing, Pint run
- [x] Headless browser check with a made-up response
- [x] View link and voucher popup for every branch, view only outside the own branch (section 8)
- [ ] Accountant confirms the handling of other-branch cost (decision 6)
- [ ] Click-through with real data
