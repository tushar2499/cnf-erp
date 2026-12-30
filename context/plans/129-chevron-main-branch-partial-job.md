# 129 Chevron jobs: the main branch can create a partial job of another branch's job

Status: built and tested 2026-12-29; browser check open.
Date: 2026-12-29
Module: Chevron
Related: `055-chevron-job-list-branch-filter-and-export.md` (this replaces its rule that only the job's own branch makes a partial)

## Request

The `Create Partial Job` button is missing when the main branch opens another branch's job. Give the main branch that option.

## Findings

- `app/Http/Controllers/Chevron/CnfJobController.php:L225`: 🔴 bug: `storePartial` returns 404 unless the job is of the active branch. Use `isOpenToBranch()`, as `edit` and `update` do.
- `resources/views/chevron/cnf/jobs/create.blade.php:L350`: 🔴 bug: the edit page shows the button only when `$isOwnJob`. Show it for every job the branch may open.
- `resources/views/chevron/cnf/jobs/show.blade.php:L133`: 🔴 bug: same check on the view page. Same fix.
- `ChevronJob::createPartialJob()` needs no change. It copies `branch_id` and the number from the parent, so the partial stays in the job's own branch.

## Result

- The main branch sees `Create Partial Job` on the view and edit pages of any branch's job. Same button, place and confirm popup as today.
- The partial of a Chittagong job is a Chittagong job, numbered `{job no}_PJ`, also when Dhaka creates it.
- After the save, the edit page of the new partial opens, with its `Chittagong branch job` badge.

## Stays the same

- The user still needs the `cnf.job.create` permission.
- A normal branch still cannot open or make a partial of another branch's job.
- A partial job still cannot have its own partial.
- Delete stays with the job's own branch.

## Scope

No database change, no migration, no new button on the job list.

## Phase 1: allow it

- [x] 1.1 `storePartial`: use the `isOpenToBranch()` check
- [x] 1.2 Edit page: show the button to the main branch
- [x] 1.3 View page: show the button to the main branch
- [x] 1.4 Correct the `belongsToBranch()` comment in `ChevronJob`, which says only the own branch may make a partial

## Phase 2: verify

- [x] 2.1 `JobListBranchFilterTest`: the main branch sees the button on both pages and creates a partial; the partial keeps the job's branch and number
- [x] 2.2 `JobListBranchFilterTest`: a normal branch gets 404 for another branch's job, and no partial is saved
- [x] 2.3 Run `JobListBranchFilterTest` and `PartialJobTest`, then Pint
