# 055 — Chevron job, job expense, bill and money receipt lists: branch filter for the main branch, and export fixes

Status: Implemented and verified 2026-12-21
Date: 2026-12-20
Module: Chevron
Related: `033-chevron-main-branch-job-access.md` (this plan changes its D4 for the job, job expense, bill and money receipt lists)

## 1. Request

The C&F job list (`CnfJobController@index`) gets the filter bar of the NAS Freights booking list: From date, To date, Branch (main branch only), Filter, Reset, Export.

| Active branch | Job list shows | Edit and Delete | Branch dropdown and Branch column |
|---|---|---|---|
| Main branch | Its own jobs first; another branch's, or all, when picked (section 10) | Its own jobs only | Shown |
| Any other branch | Its own jobs only | Its own jobs only | Not shown |

So the main branch can see every branch's job, but cannot edit or delete a job of another branch (confirmed 2026-12-20). On such a job it has View, Print and Expense Summary. Making a partial job stays with the job's own branch, as today.

The main branch is the one with the **Main Branch** switch on (Settings, Branches). If no branch is marked, the dropdown appears nowhere.

## 2. What exists today

The job list already has From date, To date, Filter, Reset and Export (CSV, Excel, PDF, Print), with the same markup as the booking list. They are not rebuilt.

Missing: the Branch dropdown, the Branch column, and the list of every branch for the main branch.

## 3. Decisions

D1 was confirmed on 2026-12-20, D2 changed on 2026-12-21. D3 to D6 were built with these defaults.

| # | Default | Other choice |
|---|---|---|
| D1 | **Confirmed.** The main branch sees every branch's jobs and cannot edit or delete another branch's job. This holds in the list, on the job view and by URL | None |
| D2 | **Changed 2026-12-21.** The dropdown starts on the main branch itself (section 10) | Start on All Branches (built first) |
| D3 | Export holds the rows on screen, as the booking list does (at most 1,000 through "Show entries") | A server export of every filtered row |
| D4 | Another branch's job typed into the URL gives 404 | Leave as today. Not advised: see the first finding below |
| D5 | The card header keeps the Chevron style, like the Bill and Job Expense lists | The dark navy header of the booking list |
| D6 | The "Assess. BDT" column stays | Remove it. Its value is converted twice for form-saved jobs (`CnfJobController.php:L531`) |

## 4. Review of the code before this change

- `CnfJobController.php:L598`: 🔴 bug: every save writes `branch_id` = active branch. Editing another branch's job by URL moves the job. Guard `edit()` and `update()` to the job's own branch.
- `CnfJobController.php:L201-216,L262-267,L300`: 🟡 risk: `show`, `print`, `edit` and `destroy` do not check the branch. Guard them.
- `CnfJobController.php:L224`: 🟡 risk: the Expense Summary gives 404 for another branch's job, so the main branch would get a dead button. Use `isOpenToBranch()`.
- `DashboardController.php:L82`: 🟡 risk: Recent Jobs lists every branch and links to Edit (`dashboard.blade.php:L290`). With the guard those links give 404. Filter by the active branch, as the job counts above it do.
- `jobs/index.blade.php:L346-354`: 🟡 risk: the export includes the Action column, which comes out blank. The PDF is portrait A4 with about 30 columns, so it is cut off.
- `jobs/index.blade.php:L408`: 🟡 risk: Filter refuses to run without a date, so a branch alone cannot be filtered.
- `jobs/index.blade.php:L420-423`: 🔵 nit: Reset empties the dates but leaves `min` and `max` on the pickers.
- `CnfJobController.php:L229`: ❓ q: the Expense Summary reads only expenses of the job's branch. An expense the main branch booked on that job (033, D2) is left out. Not changed here.

## 5. Screen

```
All Jobs        [All Branches ▾] [From date] to [To date] [Filter] [Reset] | [Export ▾]
```

- Branch comes first: it sets the scope, the dates narrow it.
- `form-select form-select-sm`, 170 px, `aria-label="Filter by branch"`. Add `aria-label` to both date inputs too; they have only `title` today.
- The bar already wraps on narrow screens and the table already scrolls sideways.
- The Branch column goes after Job Date. It has no search box and no sorting: the dropdown does that job.
- Picking a branch takes effect on **Filter**, the same as the dates.

The design search (`ui-ux-pro-max`) returned nothing specific to filter bars beyond table scrolling and loading feedback, both already in place. The points above follow the existing list pages.

## 6. Build

No database change and no new route or permission.

### 6.1 Model (`ChevronJob`)

```php
public function branch(): BelongsTo
{
    return $this->belongsTo(ChevronBranch::class, 'branch_id');
}

public function belongsToBranch(int $branchId): bool
{
    return (int) $this->branch_id === $branchId;
}
```

`scopeOpenToBranch()` already holds the rule (main branch: every job; others: own). Reuse it and widen its comment to cover the job list and view.

### 6.2 List (`CnfJobController@index`)

```php
$activeBranchId = (int) session('active_branch_id');
$isMainBranch = ChevronBranch::isMain($activeBranchId);

// Ajax
$branchId = $isMainBranch ? $request->integer('branch_id') : 0;

$query = ChevronJob::with(['service', 'jobType', 'port', 'branch'])
    ->openToBranch($activeBranchId)
    ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
    // from_date and to_date as today
    ->latest();
```

- A `branch_id` sent by any other branch is ignored.
- Add `branch_name` (`$r->branch?->name ?? '—'`).
- Action column: Edit and Delete only when `belongsToBranch($activeBranchId)`, on top of the permission checks.
- Page load: pass `'branches' => $isMainBranch ? ChevronBranch::orderBy('name')->get(['id', 'name']) : null`. Inactive branches stay in the list, their old jobs must stay reachable.

### 6.3 Guards

| Method | Allowed for |
|---|---|
| `show`, `print`, `expenseSummary` | `isOpenToBranch()`: own job, or any job for the main branch |
| `edit`, `update`, `destroy` | `belongsToBranch()`: own job only |
| `storePartial` | Unchanged, already own job only |

`show.blade.php`: hide the Partial and Edit buttons on another branch's job. `_partial-job-panel.blade.php`: same for its Edit link. `DashboardController`: add `->where('branch_id', $branchId)` to `$recentJobs`.

### 6.4 View (`chevron/cnf/jobs/index.blade.php`)

- `@if ($branches)`: the dropdown (first option **All Branches**), the header cell in both header rows, and the column `{ data: 'branch_name', name: 'branch_name', orderable: false, searchable: false }`.
- Ajax data: `d.branch_id = $('#branchFilter').val();`
- Filter: warn about an empty date range only when there is no branch dropdown.
- Reset: `$('#fromDate, #toDate').val('').removeAttr('min max');`, set the dropdown back to All Branches, reload.
- Export: all four buttons get `exportOptions: { columns: (index) => index !== 1 }` (drops Action) and `customizeData: (data) => data.headerStructure.splice(1)` (drops the row of search boxes, which exported as a blank header row). PDF also gets `orientation: 'landscape', pageSize: 'A2'`.

## 7. Progress checklist

### Phase 1 — list and filter

- [x] 1.1 `ChevronJob`: `branch()`, `belongsToBranch()`, scope comment
- [x] 1.2 `index()`: branch scope, `branch_id` filter, `branch_name`, own-branch Edit and Delete
- [x] 1.3 View: dropdown, Branch column, Filter and Reset

### Phase 2 — guards

- [x] 2.1 `show`, `print`, `expenseSummary`, `edit`, `update`, `destroy`
- [x] 2.2 Buttons on the job view and the partial job panel
- [x] 2.3 Dashboard Recent Jobs

### Phase 3 — export

- [x] 3.1 Drop the Action column, PDF landscape A2

### Phase 4 — tests and checks

New file `tests/Feature/Chevron/JobListBranchFilterTest.php`:

- [x] 4.1 A normal branch lists only its own jobs, also when it sends another `branch_id`
- [x] 4.2 The main branch lists every job, narrows by branch, and by branch with a date range
- [x] 4.3 The dropdown and the Branch column appear only for the main branch
- [x] 4.4 The main branch gets no Edit or Delete on another branch's job
- [x] 4.5 A normal branch gets 404 on view, print, edit, update and delete of another branch's job
- [x] 4.6 The main branch can view and print it; edit, update and delete give 404 and its branch does not change
- [x] 4.7 The dashboard lists only the active branch's recent jobs
- [x] 4.8 Add `is_main` to the test schemas that reach these pages (`tests/CreatesChevronTransportSchema.php` has no such column)
- [x] 4.9 `php artisan test --compact tests/Feature/Chevron tests/Feature/Audit tests/Feature/ActivityLog`, compare with the failures that existed before
- [x] 4.10 `vendor/bin/pint --format agent` on the files of this plan only (the tree also held unfinished NAS Freights work)
- [x] 4.11 Browser check as main and as normal branch: filter, reset, and all four exports. Look for a blank second header row from the search boxes in the exports, and remove it if there

Results on 2026-12-20:

- Tests: 1216 passed, 21 failed. The same 21 failed before this change. The 8 new ones pass.
- Browser check: headless Chrome on the local data (Head Office is the main branch), GET requests only, nothing written. Main branch 4,894 jobs, Chittagong 4,338. The dropdown, the date range and Reset work. On a Chittagong job Head Office gets no Edit or Delete, `/edit` gives 404, Print and Expense Summary open.
- The exports had the blank second header row. Fixed, and all four now have one header row and no Action column.
- Also changed: `loadPartialRelations()` now selects `branch_id`, so the partial panel can tell whose job a partial is.

## 8. Added 2026-12-20: the same for the Job Expense and Bill lists

Request: the same filter on the Job Expense list and the Bill list. Both had only Export.

Same rule as jobs. The main branch sees every branch's records and picks one with the dropdown. Every other branch sees its own. The date range is on the expense date and the bill date. The totals follow the filters.

| On another branch's record, the main branch | Job expense | Bill |
|---|---|---|
| Has | View, posted voucher | View, Print, posted voucher |
| Has not (hidden, and refused by URL) | Approve, Post voucher, Edit, Delete | Post voucher, Edit, Delete |

Built on these defaults:

- The Branch column is the record's own branch. A bill Head Office made on a Chittagong job shows Head Office, and Chittagong does not see it (unchanged).
- On another branch's bill view, receipt numbers had no link while money receipts stayed with their own branch. Section 9 opens them to the main branch, so the links are back.

The filter bar and its script are now shared by the three lists (`chevron/cnf/_list-filters.blade.php` and `_list-filters-script.blade.php`).

### Phase 5 — expense and bill lists

- [x] 5.1 `index()` of both: branch scope, `branch_id` and date filters, `branch_name`
- [x] 5.2 Views: filter bar, Branch column, footer span, shared script; exports drop Action and the search row, PDF landscape A2
- [x] 5.3 `ChevronBill`: `belongsToBranch()`, `isOpenToBranch()`. `ChevronJobExpense`: `belongsToBranch()`, main branch may view
- [x] 5.4 Bill view, print and voucher view open for the main branch; change and posting stay own-branch

### Phase 6 — tests and checks

- [x] 6.1 New file `tests/Feature/Chevron/BillAndExpenseListFilterTest.php`
- [x] 6.2 Existing tests: `chevron_branches` table added to `VoucherViewModalTest` and `JobExpenseListColumnOrderTest`; column count in `BillControllerTest`
- [x] 6.3 `php artisan test --compact tests/Feature/Chevron tests/Feature/Accounting tests/Feature/Audit tests/Feature/ActivityLog`, compare with before
- [x] 6.4 Browser check of the three lists as main and as normal branch

Results on 2026-12-20:

- Tests: 21 failed before. The full run after had those 21 and 2 more in `VoucherViewModalTest` (missing table in that test), fixed and passing. The new tests pass.
- Browser check on the local data, GET requests only: Head Office lists 4,351 bills (Chittagong 3,769) and 29,511 job expenses (Chittagong 28,086). Filters, Reset, totals, footer alignment and all four exports work. No script errors.

## 9. Added 2026-12-21: the same for the Money Receipt list, with a receipt type filter

Request: the same filter on the Money Receipt list, plus a filter for the receipt type: bill payment or advance.

Same rule as the other lists. The date range is on the receipt date. The type dropdown (All Types, Bill Payment, Advance) shows on every branch. An old receipt with no type shows under All Types only.

On another branch's receipt the main branch has View, Print and the posted voucher. It has no Post voucher, Edit or Delete, also by URL. The receipt view says why.

Also changed: a filtered list that matches nothing said "No money receipts yet." All four lists now say "No … found."

### Phase 7 — money receipt list

- [x] 7.1 `index()`: branch scope, `branch_id`, `receipt_type` and date filters, `branch_name`, own-branch buttons
- [x] 7.2 View: type dropdown in the shared filter bar, Branch column, shared script; exports drop Action and the search row, PDF landscape A2
- [x] 7.3 `ChevronMoneyReceipt`: `belongsToBranch()`, `isOpenToBranch()`. View, print and voucher view open for the main branch; change and posting stay own-branch
- [x] 7.4 Bill view links receipt numbers for the main branch too

### Phase 8 — tests and checks

- [x] 8.1 New file `tests/Feature/Chevron/MoneyReceiptListFilterTest.php`
- [x] 8.2 `php artisan test --compact tests/Feature/Chevron tests/Feature/Accounting tests/Feature/Audit tests/Feature/ActivityLog`, compare with before
- [x] 8.3 Browser check as main and as normal branch, and the other three lists again (shared script changed)

Results on 2026-12-21:

- Tests: the 10 new ones pass.
- Browser check on the local data, GET requests only: Head Office lists 975 receipts (972 advance, 2 bill, 1 with no type), Chittagong 929. Branch, type, date, Reset, column search and all four exports work. No script errors. Jobs, bills and job expenses filter as before.

## 10. Changed 2026-12-21: the main branch starts on its own records

Replaced 2026-12-28 by `100-chevron-main-branch-lists-all-branches.md`: the lists open on All Branches again.

Request: all four lists (jobs, job expenses, bills, money receipts) show the main branch's own data first. Other branches' data on the first screen could confuse the user.

- The Branch dropdown opens on the main branch. Another branch, or **All Branches**, shows only after picking it and pressing Filter.
- Reset goes back to the main branch, not to All Branches.
- A request with no `branch_id` gets the main branch's own records. An empty `branch_id` means All Branches.
- Nothing changes for other branches.

This replaces "starts on All Branches" (D2) and the `branch_id` rule in 6.2.

### Phase 9 — start on the main branch

- [x] 9.1 `index()` of the four lists
- [x] 9.2 Shared filter bar: preselected option. Shared script: Reset
- [x] 9.3 The three list tests
- [x] 9.4 `php artisan test --compact tests/Feature/Chevron tests/Feature/Accounting tests/Feature/Audit tests/Feature/ActivityLog`, compare with before
- [x] 9.5 Browser check of the four lists

Browser check on the local data, GET requests only. First screen for Head Office: 556 jobs, 1,425 job expenses, 582 bills, 46 money receipts, all Head Office. All Branches and Reset work. No script errors.
