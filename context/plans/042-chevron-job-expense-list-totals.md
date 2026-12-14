# Chevron list totals: Job Expenses and Bills

Status: Implemented and verified (2026-12-14)
Date: 2026-12-14
Module: Chevron
Related: [016-chevron-job-expense-approve-draft.md](016-chevron-job-expense-approve-draft.md), [032-chevron-job-expense-customer-name.md](032-chevron-job-expense-customer-name.md)

## 1. What is asked

Sections 1 to 6 are the Job Expense list. Section 7 is the Bills list, asked after it.

The Job Expense list (`/chevron/cnf/job-expenses`) shows the total of **Total Expense** and of **Total Approved**, the way the Job Expense report shows its Amount total: under the column heading and in a Total row at the bottom. The two sort bugs found in the review (section 6) are fixed with it.

The request names `BillController`. The table with that design is the Job Expense report (`ReportController::jobExpense`, `resources/views/chevron/reports/job-expense.blade.php`), so this plan follows the report.

## 2. Decisions

| # | Decision |
|---|---|
| D1 | Totals appear under the two column headings and in a Total row at the bottom. No summary box below the table (the report has one, it was not asked for). |
| D2 | Totals count every expense of the active branch that matches the search box and the column filters, on all pages, not only the rows on screen. Draft expenses are included. |
| D3 | CSV, Excel, PDF and Print stay as they are today: no total in a column title and no Total row. |
| D4 | The Employee column sorts by employee name (it is not made unsortable). |
| D5 | The list is newest first. A clicked column is sorted first, and newest first (then the highest id) decides between equal values. |

## 3. Server: `JobExpenseController::index()`

- `->withQuery('totals', ...)` with `listTotals()`: one `SUM` over the query Yajra has already filtered, with its order and page offset removed. The report repeats each filter in `applyDataTableSearch`. That is not copied here: this list filters by customer, employee and voucher state, and a second copy of those rules would drift.
- `->orderColumn('employee_name', ...)`: orders by the employee's name with a subquery.
- `latest()` moved off the base query. It is added with `orderByDesc('id')` after Yajra has added the clicked column (`getFilteredQuery()`). The `id` is needed: 28,573 local expenses share 2,286 `created_at` values, so equal rows could move between pages.

## 4. Screen: `job-expenses/index.blade.php`

1. The two headings are right aligned and carry the report's `.head-total` line. `.je-total` leaves room for the sort arrows, which covered the end of the heading text.
2. A `tfoot` Total row, and the four places are filled on `xhr.dt` from `json.totals`.
3. Only the table scrolls now (the `exp-table-wrapper` class sits on the table cell of `dom`). Before, the whole DataTable scrolled and the sticky pager would have covered the sticky Total row.
4. Exports (D3): `footer: false`, and `.head-total` is removed from the column titles.

## 5. Tests and checks

`tests/Feature/Accounting/JobExpenseVoucherTest.php`: totals over all pages; totals following the job number, status, voucher and global search, the branch and no match; the order with no click, by amount and by employee both ways; the four total places on the page.

`JobExpenseListColumnOrderTest`, `JobExpenseVoucherTest` and `JobExpenseApprovalTest`: 54 passed.

On the local data (branch with the most expenses, 27,148 rows): totals equal the SQL `SUM` on page 1, on page 1001 and for Draft. A list request took 160 to 460 ms.

Headless Chrome, with the real page and captured list answers: the four places show the totals and change with the status filter, the Total row is not covered when the table scrolls down and right, the pager sits below the scroll area, and the export titles carry no amounts.

## 6. Review of the list

Fixed:

- `latest()` ran before the user's sort, so a header click sorted only rows with the same `created_at`.
- A click on Employee ordered by `chevron_job_expenses.employee_name`, which does not exist (SQLSTATE 42S22).

Open, not asked:

- `resources/views/chevron/reports/job-expense.blade.php:L125-133`: 🟡 risk: the sticky pager covers the sticky Total row. Same fix as section 4, step 3.
- `resources/views/chevron/cnf/job-expenses/index.blade.php`: 🔵 nit: in the search row only the Customer box has an `aria-label`. Add one to each.

## 7. Bills list (`/chevron/cnf/bills`)

Asked on 2026-12-14: the same totals on the list of `BillController::index()`.

### Decisions

| # | Decision |
|---|---|
| B1 | Totals for the six bill money columns: Sub Total, Net Payable, Advance, Due Amount, Received, Balance. Assessable Val has no total: it is a customs value of the goods, not bill money. |
| B2 | Placement, scope and exports as D1 to D3. Every listed bill counts, Advance type bills too. |
| B3 | The list has the same sort bug: `orderByDesc('id')` runs before the clicked column, so a header click changes nothing. Fixed the same way: the clicked column first, then the highest id. |

### Changes

- `BillController::index()`: `withQuery('totals', ...)` with `listTotals()`, one `SUM` of five columns over the filtered query. Balance is the sum of Due Amount less the sum of Received. `orderByDesc('id')` moves after the clicked column.
- `bills/index.blade.php`: the six headings and the Total row, filled on `xhr.dt`; only the table scrolls; exports keep plain titles and no Total row.
- Tests: totals, filters and sort order in `BillVoucherTest`. `BillControllerTest` mocks DataTables, so its mock learns the two new calls and still checks newest first.

### Checks

`BillControllerTest`, `BillVoucherTest`, `BillAdvanceTest`, `VoucherViewModalTest` and `BillEntryFormTest`: 143 passed (140 before).

On the local data (branch with the most bills, 3,611 rows): totals equal the SQL `SUM` on the first and the last page, and a header click now sorts. A list request took 60 to 120 ms. Advance and Received are 0 on every local bill, so Balance equals Due Amount there; the tests cover the other case.

Headless Chrome, with the real page and captured list answers: headings and Total row show the totals and change with the voucher filter, the Total row is not covered, and the export titles carry no amounts.

## Progress checklist

### Phase 1: review and design

- [x] Read the list, the report and the existing tests (51 passed)
- [x] Review the current list
- [x] Decide the screen design and defaults

### Phase 2: server

- [x] `listTotals()` and `withQuery` in `JobExpenseController::index()`
- [x] Sort fix: newest first only after the clicked column, with an `id` tie-breaker
- [x] Sort fix: Employee sorts by name
- [x] Tests: all pages, filters, branch, no match, sort order
- [x] `vendor/bin/pint --dirty --format agent`

### Phase 3: screen

- [x] Heading totals, Total row and styles
- [x] Fill the totals on `xhr.dt`
- [x] Only the table scrolls
- [x] Exports unchanged
- [x] Test: the page has the four total places

### Phase 4: verify

- [x] Run the job expense test files
- [x] Check on local data and in headless Chrome
- [x] Set the status here and in `README.md`

### Phase 5: Bills list, server

- [x] `listTotals()` and `withQuery` in `BillController::index()`
- [x] Sort fix: the clicked column sorts, newest first otherwise
- [x] Tests: all pages, filters, branch, no match, sort order
- [x] `vendor/bin/pint --dirty --format agent`

### Phase 6: Bills list, screen

- [x] Six heading totals, Total row and styles
- [x] Fill the totals on `xhr.dt`
- [x] Only the table scrolls
- [x] Exports unchanged
- [x] Test: the page has the total places

### Phase 7: Bills list, verify

- [x] Run the bill test files
- [x] Check on local data and in headless Chrome
- [x] Set the status here and in `README.md`
