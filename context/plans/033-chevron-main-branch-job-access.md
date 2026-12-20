# 033 — Main branch: job expense and bill for any branch's job

Status: Implemented and verified 2026-12-08, local database migrated
Date: 2026-12-08
Module: Chevron
Related: `015-chevron-bill-receiptable-add-all-branch-expenses.md`, `010-accounting-job-expense-wip-voucher.md`, `012-accounting-sales-ledger-head-bill-voucher.md`, `055-chevron-job-list-branch-filter-and-export.md` (widens the job, job expense, bill and money receipt lists for the main branch, changing D4)

## 1. Rule

A Chevron branch can be marked as the **main branch**.

| Active branch | Job Expense and Bill can be made for |
|---|---|
| Main branch | A job of any branch |
| Any other branch | Only its own jobs |

If no branch is marked, every branch is limited to its own jobs.

## 2. Today

- There is no main branch field on `chevron_branches`.
- Both job searches list every branch's jobs, so any branch can make an expense or a bill for any job.
- Local data: all 28,573 job expenses are on their own branch's jobs. Head Office has 5 bills on Chittagong jobs (and 3 on its own).

After this change, Head Office cannot make a bill for a Chittagong job until it is marked as the main branch on the Branches page. The migration does not mark any branch.

## 3. Decisions

D1 was confirmed on 2026-12-08. D2 to D4 were built with these defaults.

| # | Decision | Other choice |
|---|---|---|
| D1 | Only one main branch. Marking a branch removes the mark from the other one. | Allow several |
| D2 | The expense or bill is saved under the branch that makes it, as today. | Save it under the job's branch. This also changes the lists, the employee choice and the parking ledger |
| D3 | An existing expense or bill that keeps its job can still be edited, even if its branch is no longer main. Changing the job follows the rule. | Block the edit |
| D4 | The rule covers making an expense or bill and changing its job. Job list, expense and bill lists, reports and money receipts stay as they are. | Widen them for the main branch |

Two things the main branch will notice. Both are today's behaviour and are not changed here:

- A bill uses the advance balance of the active branch. An advance received by the job's branch is not offered on a main branch bill (`BillController::availableAdvance()`).
- A job expense offers only the employees of the active branch.

## 4. Review of the code before this change

- `JobExpenseController.php:L316`: 🔴 bug: job search ignores the branch. Filter by the rule.
- `JobExpenseController.php:L92-95`: 🔴 bug: `store()` checks the job status, not its branch. Check both.
- `JobExpenseController.php:L183-214`: 🔴 bug: `update()` accepts any `job_id`. Check a changed job.
- `JobExpenseController.php:L108-109,L204-205`: 🟡 risk: `job_no` is saved as the browser sends it and can name another job. Take it from the job.
- `BillController.php:L408-409`: 🔴 bug: job search ignores the branch, and its `orWhere` is not grouped. A branch filter added after it would not apply to job number matches. Group the two `like` conditions first.
- `BillController.php:L613`: 🔴 bug: `store()` and `update()` take any `job_id`. Check it here, where the job is already loaded.
- `BillController.php:L737-738`: 🟡 risk: `job_id` may be empty while `job_no` names a real job. The job bill report filters on `job_no`. Check the job named by `job_no` too.
- `BillController.php:L267,L300,L333,L376`: ❓ q: the form's read endpoints answer for any `job_id` typed into the URL. The report job search also lists every branch, so they are left as they are.

## 5. Build

### 5.1 Database and models

Migration `add_is_main_to_chevron_branches_table`:

```php
$table->boolean('is_main')->default(false)->after('is_active');
```

`ChevronBranch`: add `is_main` to `$fillable` and `casts()`, and:

```php
public static function isMain(int $branchId): bool
{
    return static::whereKey($branchId)->where('is_main', true)->exists();
}
```

`ChevronJob`, the one place that holds the rule:

```php
/**
 * Jobs a branch may put a job expense or a bill on: its own, or every job for the main branch.
 */
public function scopeOpenToBranch(Builder $query, int $branchId): void
{
    if (! ChevronBranch::isMain($branchId)) {
        $query->where('branch_id', $branchId);
    }
}

public function isOpenToBranch(int $branchId): bool
{
    return (int) $this->branch_id === $branchId || ChevronBranch::isMain($branchId);
}
```

### 5.2 Branches page

`StoreBranchRequest` and `UpdateBranchRequest`: `'is_main' => ['sometimes', 'boolean']`.

`BranchController`:

- `store()` and `update()` save `'is_main' => $request->boolean('is_main')`, inside a transaction.
- A new private method keeps D1. It locks the other main branch row, removes the mark and logs the change. `updated_by` is set by hand: this project does not fill it automatically.

```php
private function keepOneMainBranch(ChevronBranch $branch): void
{
    if (! $branch->is_main) {
        return;
    }

    ChevronBranch::where('is_main', true)->whereKeyNot($branch->id)->lockForUpdate()->get()
        ->each(function (ChevronBranch $other) {
            $original = $other->getRawOriginal();
            $other->update(['is_main' => false, 'updated_by' => auth()->id()]);
            $this->logUpdate($other, $original);
        });
}
```

- `index()`: add a `main_badge` column (`<span class="badge bg-primary">Main</span>`, else `—`), put it in `rawColumns`, and add `data-is_main` to the edit button.

`chevron/settings/branches/index.blade.php`:

- A **Main Branch** switch beside the Active switch, same markup, `id="branchMain"`.
- A **Main Branch** column before Status, in both header rows. No search box and no sorting (`searchable: false`, `orderable: false`): in this narrow column the sort arrow does not show.
- Add resets the switch to off, Edit fills it from `data-is_main`, and the save sends `is_main`.

### 5.3 Job Expense (`JobExpenseController`)

- `searchJobs()`: add `->openToBranch((int) session('active_branch_id'))`.
- `store()`: after the active status check, return the error on `job_id` when `! $job->isOpenToBranch(...)`. Save `$job->job_no`.
- `update()`: find the job and return an error when it does not exist. When its id differs from the saved `job_id`, apply the same branch check. Save `$job->job_no`.
- Message: `This job belongs to another branch. Only the main branch can use it.`

### 5.4 Bill (`BillController`)

- `searchJobs()`: group the two `like` conditions in one `where()` closure, then add `->openToBranch(...)`.
- `reserveAdvance()` runs for both `store()` and `update()`. After it loads the job, call `$this->ensureJobIsOpen($job, $request, $bill)`, and set `$data['job_no'] = $job->job_no` when there is a job.

```php
private function ensureJobIsOpen(?ChevronJob $job, Request $request, ?ChevronBill $bill): void
{
    $jobNo = trim((string) $request->input('job_no'));
    $keepsJob = $bill && ($job
        ? (int) $bill->job_id === (int) $job->id
        : ! $bill->job_id && (string) $bill->job_no === $jobNo);

    if ($keepsJob) {
        return;
    }

    $branchId = (int) session('active_branch_id');
    $named = $job ? collect([$job]) : ChevronJob::where('job_no', $jobNo)->get();

    if ($named->contains(fn (ChevronJob $candidate) => ! $candidate->isOpenToBranch($branchId))) {
        throw ValidationException::withMessages(['job_id' => 'This job belongs to another branch. Only the main branch can bill it.']);
    }
}
```

`job_id` stays optional: existing behaviour and tests rely on bills without a job link.

### 5.5 Screen text

One addition beyond the rule. Without it, a user of a normal branch who searches another branch's job sees only an empty list and cannot tell why.

- The two controllers pass `noJobText`: `No job found in this branch.` for a normal branch, `No job found.` for the main branch.
- Job select on `job-expenses/create.blade.php` and `bills/_scripts.blade.php`: `language: { noResults: () => @json($noJobText) }`.

No branch label is added to the search results. Job numbers already carry the branch code (`CF_IMDHK`, `CF_IMCTG`). No hint text is added under the switch.

## 6. Tests

Test schemas updated: `is_main` on `chevron_branches`, `branch_id` on `chevron_jobs`, and job rows set to the active branch, in `AccountingTestCase`, `JobExpenseVoucherTest`, `BillVoucherTest`, `BillControllerTest`, `BillEntryFormTest`, `ExpenseHeadApplicabilityTest` and `ChevronMasterActivityLogTest`. No existing assertion changed.

New cases:

| File | Case |
|---|---|
| `JobExpenseVoucherTest` | Normal branch searches and saves only its own jobs, and sees the no-result text |
| `JobExpenseVoucherTest` | Main branch makes an expense for another branch's job. It stays under the main branch and takes the job's own number |
| `JobExpenseVoucherTest` | An expense keeps another branch's job on edit, and cannot move to one |
| `BillVoucherTest` | A normal branch is refused, by `job_id` and by `job_no` alone |
| `BillVoucherTest` | The main branch bills another branch's job under its own name |
| `BillVoucherTest` | A bill keeps another branch's job on edit, and cannot move to one |
| `BillControllerTest` | The job search, also by party name, shows other branches only to the main branch |
| `ChevronMasterActivityLogTest` | Only one branch stays main, both changes are logged, the list shows the badge |

```bash
php artisan test --compact tests/Feature/Chevron tests/Feature/ActivityLog tests/Feature/Audit tests/Feature/Accounting
vendor/bin/pint --dirty --format agent
```

Result on 2026-12-08: 1164 passed, 13 failed. The same 13 failed before this change (`DhkJobExpenseImportTest`, `MoneyReceiptTest`, `SettingsRolePermissionTest`, `ActivityLogRouteCoverageTest`).

Browser check: headless Chrome on pages rendered from the local data, with no main branch saved. All writes ran in one transaction that was rolled back.

## Progress checklist

- [x] Migration, `ChevronBranch::isMain()`, `ChevronJob` scope and check; local database migrated
- [x] Branches page: switch, column, one main branch, activity log
- [x] Job Expense: search, store, update
- [x] Bill: search, store, update
- [x] No-result text on both job selects
- [x] Test schemas updated and new cases passing
- [x] Pint run
- [x] Browser check: mark Head Office, then search and save as Head Office and as Chittagong; edit one of the 5 Head Office bills on a Chittagong job
