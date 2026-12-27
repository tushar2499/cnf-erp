# 080 — Chevron: transport prefixes on the branch, and job and bill numbers from the rules

Status: In progress. Code and tests done 2026-12-27; migrations run locally; browser check open
Date: 2026-12-27
Module: Chevron
Related: `070-chevron-job-type-number-prefixes.md` (replaces D6), `078-chevron-bill-files-excel-with-customer-prefix.md` (section 8), `027-chevron-transport-jobs-and-import.md`

## 1. What is wanted

- Each **branch** has a transport job prefix and a transport bill prefix, set on the branch form.
- Every job and bill number takes its 2-digit prefix from a setting: regular from the job type rules (plan 070),
  transport from the branch.

A first build put the transport prefix on a Transport entry in Job Types. The user moved it to the branch
(2026-12-27), so it is easier to keep up.

## 2. What the data shows (local database, 2026-12-27)

- The transport `20` was a constant in the code.
- 4,350 saved bills still have 4-digit numbers (`0099/DICIL/DK/2026`, `0001_T/SMCE/CTG/2026`). Migration
  `2026_12_26_230704` is recorded as run, but it renamed nothing.
- Renaming them now changes 4,350 numbers and gives no number twice.

## 3. Decisions

| # | Decision |
|---|---|
| D1 | The job form stays: Job Category (Regular or Transport) and Job Type (Import or Export). |
| D2 | Both transport prefixes start at `20` in each branch. A blank one saves as `20`. |
| D3 | A Transport **bill type** on a regular job keeps the job's prefix, as on paper (`0398_PB`). Only bills of a transport **job** take the transport bill prefix. |
| D4 | Old job numbers do not change. Saved bills get their prefix (asked 2026-12-26, plan 078 section 8). |

## 4. Build

### 4.1 Database

| Order | Migration | `up()` | `down()` |
|---|---|---|---|
| 1 | `add_transport_prefixes_to_chevron_branches` | `transport_job_prefix` and `transport_bill_prefix`, `char(2)`, default `20` | Drops both |
| 2 | `renumber_chevron_bills_with_job_type_prefix_again` | Runs `up()` of `2026_12_26_230704` | Runs its `down()` |

### 4.2 Code

- `ChevronBranch::transportPrefix(int $branchId, 'job_prefix'|'bill_prefix')`: the branch's prefix, else `20`.
- `ChevronJob::generateJobNo`, `billSeriesPrefix` and `BillNumber::written` (both bill uploads) use it.
- `UpdateJobNumberRequest`: a transport serial starts with `20` or the branch's prefix.
- Branch form: two inputs, 2 digits or blank.

## 5. Checks

| Check | Expected |
|---|---|
| Branch with `20` / `20` | Transport job and bill start `20` |
| Branch with `30` / `31` | Job `...-300001`, bill `310001/...` |
| Job type rule changed | No effect on transport |
| Blank prefix on the branch form | Saved as `20` |
| `1` or `ab` | Refused under the input |
| Bills after migration 2 | `100001/...`, `000099/...`, `200001/...`; vouchers show the same numbers |

## Progress checklist

### Phase 1: Branch setting

- [x] 1.1 Migration 1
- [x] 1.2 Model and `transportPrefix`
- [x] 1.3 Branch form, validation, save

### Phase 2: Numbers follow the rules

- [x] 2.1 Job number and bill number
- [x] 2.2 Both bill uploads
- [x] 2.3 Change No

### Phase 3: Saved bills

- [x] 3.1 Migration 2
- [x] 3.2 Ask, then run the two migrations on the local database and compare with section 5

### Phase 4: Verify

- [x] 4.1 Tests
- [x] 4.2 Pint, affected tests
- [ ] 4.3 Browser: branch form, one transport job and its bill
