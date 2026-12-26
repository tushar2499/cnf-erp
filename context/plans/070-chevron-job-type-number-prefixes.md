# 070 — Chevron: 2-digit job and bill prefix per job type and branch

Status: In progress. Code and tests done 2026-12-26, migrations run locally; browser check open.
Date: 2026-12-26
Module: Chevron
Related: `048-chevron-bill-number-fix.md` (bill series changed here), `063-chevron-bill-one-per-job-and-type.md`

## 1. What is wanted

On the job type form, set for each branch a 2-digit **job prefix** and **bill prefix**. A new job number and bill number
start their serial with it. Without a rule the prefix is `00`. No new job or bill may repeat a number.

**Transport jobs and their bills always start with `20`. The job type rules have no effect on them.**

**The first two digits of a serial are always the prefix.** The rest is the running number, at least 4 digits. After
`9999` it grows by a digit and the prefix stays, so a series never fills up:

```
100001  100002  ...  109999  1010000  1010001
```

```
job    CF_IMDHK-2026-100378          serial = prefix 10 + running 0378
bill   110001/EPL/DK/2026            serial = prefix 11 + running 0001
bill   003127/BPL/CTG/2026           no rule: prefix 00
job    TR_IMCTG-2026-200074          transport: always 20
bill   200045/SMCE/CTG/2026          transport job: always 20
```

## 2. What the data shows (local database, 2026-12-26)

The job serials already start this way, but the digits are only in the data:

| Job type | Branch | Current start | Next job under this plan |
|---|---|---|---|
| Import | Chittagong | 00 | 002797 |
| Import | Head Office (Dhaka) | 10 | 100378 |
| Export | Head Office (Dhaka) | 11 | 110301 |
| Export | Chittagong | 80 | 800286 |

- Dhaka Import is `10` and Dhaka Export is `11`, the reverse of the example in the request.
- Two jobs `CF_IMDHK-2026-110378` and `110379` are Import jobs with the Export digits.
- 3,791 of 5,240 jobs have no `job_type_id`.
- Bills have one serial series, no rule by type or branch.
- Uploaded bills keep the paper number in `statement_bill_no`. Dhaka paper numbers run to `101031` and transport ones to `200044`, so a new bill with prefix `10` or `20` must go on after them (`101032`, `200045`).

## 3. Review of the code today

- `app/Models/Chevron/ChevronJob.php:L385-388`: 🔴 bug: takes the highest serial of any start. The two `11…` jobs make the next Dhaka Import job `110380`. Take the highest inside the prefix range.
- `ChevronJob.php:L390`: 🔴 bug: a new year starts every type and branch at `000001`, so `10`, `11` and `80` are lost. Read the prefix from the rule.
- `app/Models/Chevron/ChevronBill.php:L201-211`: 🟡 risk: one series for everything. Take the highest inside the prefix range; keep the check against every used serial.
- `app/Http/Controllers/Chevron/BillController.php:L177`: 🟡 risk: passes only the branch. Pass the job type too.
- `BillController.php:L246-249`: 🟡 risk: renumbers only on a branch change. Also renumber when the bill prefix differs.
- `app/Http/Controllers/Chevron/JobTypeController.php:L60-101`: no rule to save. Save it with the job type, in one transaction, and log it.

## 4. Decisions

These defaults are used unless changed before the build.

| # | Default | Other choice |
|---|---|---|
| D1 | One rule for each job type and branch. | One rule for each job type |
| D2 | Blank means `00`. | |
| D3 | A new serial is the prefix and 4 running digits, also for `00` (`003127`). Old bill numbers keep their form. | Keep 4 digits for `00` (`3127`) |
| D4 | Job series: as now, for each type, branch and year. Bill series: one for each bill prefix, not restarted by a new year. Rules with the same bill prefix share its series. | |
| D5 | **Set by the user 2026-12-26.** A series has no end: after `109999` comes `1010000`. The same for `00` (`009999`, then `0010000`) and `20`. | — |
| D6 | Transport jobs (`TR_`) and their bills start with `20`. The job type rules have no effect on them. Confirmed by the user. | |
| D7 | A job without a job type takes the type from its number (`CF_IM…`, `CF_EX…`), else `00`. | |
| D8 | An edited bill takes a new serial only when its job changes and the branch or bill prefix differs. | Never renumber on edit |
| D9 | Changed by the user 2026-12-26: bill uploads and saved bills follow the rules too (plan 078, section 8). Job uploads keep the numbers from their files. | |
| D10 | Job prefixes are filled from the current numbers (table in section 2) so no series restarts. Bill prefixes start as `00`. | Start everything empty |

## 5. No duplicates

- No new unique key or constraint on job or bill numbers, and no old number changes.
- The keys already there stay: `chevron_jobs_job_no_unique`, `chevron_bills_bill_no_unique`, `chevron_bills_series_unique`. The current data passes them.
- Job: the next serial is read with a lock. `CnfJobController` already draws again once if two saves meet.
- Bill: the serial must not be on any bill of any prefix, branch or year. The lock on the bill rows stays, and so does the retry.
- The number on a paper bill counts as used: a new serial never equals one, and goes on after the highest one in its prefix.
- Uploads keep their `seriesTaken` check, which now also refuses a paper number that a new ERP bill has (`100514`, `200045`).

## 6. Build

### 6.1 Database

| Order | Migration | `up()` | `down()` |
|---|---|---|---|
| 1 | `create_chevron_job_type_series_table` | `job_type_id` and `branch_id` (foreign keys, delete with the parent), `job_prefix` and `bill_prefix` `char(2)` default `00`, timestamps, unique on type and branch (one rule each; not a number) | Drops the table |
| 2 | `backfill_chevron_job_type_series` | For each type and branch, the most common first two digits of the job serials in the latest year that has jobs. The most common, not the highest, so the two stray jobs do not count | Deletes the rows |

### 6.2 Code

- New model `ChevronJobTypeSeries` with `prefixFor(?int $jobTypeId, int $branchId, string $column): string`, `serial(string $prefix, int $running): string` and `running(string $serial, string $prefix): ?int`. `ChevronJobType::series()`.
- `ChevronJob::billSeriesPrefix()`: `20` for a transport job, else the bill prefix of its job type and branch.
- `BillNumber::paperSerial()`: the number on the paper bill.
- `ChevronJob::generateJobNo`: regular and transport jobs take the highest running number of their prefix, plus one.
- `ChevronJob::seriesJobTypeId()`: the rule of D7.
- `ChevronBill::nextBillSerial(string $prefix)`: highest running number of the prefix, in ERP and paper numbers, among the years from `SERIAL_CONTINUES_FROM`, plus one, passing over used ones. The ERP serial is read from `bill_no`, because the integer column drops the leading zeros of `0010000`.
- `ChevronBill::numberInSeries(...)`: takes the series prefix, writes the serial with its leading zeros.
- `BillNumber::format(..., int $width = 4)`: only new ERP bills pass the width of their serial, so uploads and the renumber migration stay as they are.
- **Change No** (plan 072) accepts the longer serials: job `6 or more` digits, bill up to 9.
- `BillController::store` and `update`: pass the job's series prefix; D8.
- `StoreJobTypeRequest`, `UpdateJobTypeRequest`: `series` keyed by branch id; `job_prefix` and `bill_prefix` `nullable|digits:2`.

### 6.3 Screen (job type modal)

A flat table under Name and Code, one row for each branch. No cards or explanation text.

| Branch | Job prefix | Bill prefix |
|---|---|---|
| Head Office | `e.g. 11` | `e.g. 11` |
| Chittagong | `e.g. 11` | `e.g. 11` |

- `inputmode="numeric"`, `maxlength="2"`, other characters dropped while typing, the text above as placeholder.
- Each input has an `aria-label` such as "Job prefix for Head Office".
- Exactly 2 digits or blank. The error shows under the input (`aria-describedby`), checked on blur and on save. A failed save focuses the first wrong field.
- The table sits in `table-responsive`.
- Added beyond the request: a "Prefix (job / bill)" column in the job type list, such as `DHK 10 / 00`, so the rules can be checked without opening each type.

## 7. Checks

| Check | Expected |
|---|---|
| New job, each type and branch | The "Next job" column of section 2 |
| New job in a new year | Prefix + `0001` |
| Type with no rule | `000001`, then `000002` |
| Stray number outside the range | Does not move the series |
| Bill with prefix 11, none before | `110001/…` |
| Bill with no rule | `003127/…` |
| Two rules with one bill prefix | No serial twice |
| After `109999` | `1010000`, then `1010001` |
| After `009999` (no rule) | `0010000` |
| Transport job and its bill, any rule | Both start `20`; bill `200045` |
| Upload of a paper number a new bill has | Refused as used |
| Job without a job type | Rule found from its number |
| Blank, `1`, `ab`, `123` in a prefix | `00`, then three errors |
| Old job and bill numbers | Unchanged |

## Progress checklist

### Phase 1 — Rules table

- [x] 1.1 Migration 1: table
- [x] 1.2 Migration 2: backfill
- [x] 1.3 Model and relation
- [x] 1.4 Test of the backfill

### Phase 2 — Job type screen

- [x] 2.1 Validation
- [x] 2.2 Save and activity log
- [x] 2.3 Modal table
- [x] 2.4 List column
- [x] 2.5 Tests

### Phase 3 — Job numbers

- [x] 3.1 `generateJobNo` with the prefix range
- [x] 3.2 Tests (`JobTypeNumberPrefixTest`, `TransportJobNumberTest` still passes)

### Phase 4 — Bill numbers

- [x] 4.1 `BillNumber` width
- [x] 4.2 `nextBillSerial` with the prefix range
- [x] 4.3 Job type of a job without one
- [x] 4.4 Create and edit
- [x] 4.5 Tests; update those that expect a 4-digit new number

### Phase 5 — Verify

- [x] 5.1 Pint, affected tests, compare with the known failures
- [x] 5.2 Ask, then run the two migrations on the local database and compare the rules with section 2
- [ ] 5.3 Browser: job type form, one new job and one new bill in each branch

### Phase 6 — A series has no end (D5, 2026-12-26)

- [x] 6.1 `serial()` and `running()` in place of the range
- [x] 6.2 Job numbers, transport included
- [x] 6.3 Bill numbers
- [x] 6.4 Change No accepts longer serials
- [x] 6.5 Tests, Pint, compare with the known failures
