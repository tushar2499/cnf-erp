# Chevron Job Cost Ledgers (Work in Process and COSS) — Plan

Status: In progress. Code and tests are done; saving the card, setting the rules and a browser check are open. Date: 2026-11-25. Module: Accounting (Chevron Lines).

Related: [007-accounting-branch-wip-parking-ledgers.md](007-accounting-branch-wip-parking-ledgers.md) (this plan covers its open point 3, moving amounts out of Parking), [003-chevron-accounting-flow.md](003-chevron-accounting-flow.md) (this plan replaces its `job_cost_transfer` design), [006-chevron-fund-ledgers.md](006-chevron-fund-ledgers.md) (same control-head tables), [010-accounting-job-expense-wip-voucher.md](010-accounting-job-expense-wip-voucher.md) (replaces the `to_wip` step and decision 1 below).

**Changed by [012-accounting-sales-ledger-head-bill-voucher.md](012-accounting-sales-ledger-head-bill-voucher.md):** the card is now "Company ledger heads" and also holds Sales, and the Job Cost Transfer triggers on the job's first posted bill, not the first Approved bill.

**Changed by plan 010:** cost now enters Work in Process when the expense is posted from the Job Expense list. The Job Cost Transfer has no `to_wip` part, so only the two COSS rules are set, and it counts only posted expenses. Sections 3 and 5 describe the earlier design.

## 1. Goal

Add three company-level job cost ledgers to Chevron's Transaction Mapping page: Job In Work in Process, COSS Receiptable and COSS Non-Receiptable. There is one ledger of each for the whole company, not one per branch. Other companies are not affected.

## 2. Ledgers (checked 2026-11-25)

All three exist in this database, so saving the card only attaches them. A chart that lacks one gets it created (section 4).

| Role key | Ledger | Code | Group | Type |
|---|---|---|---|---|
| `wip` | Job In Work in Process | `0102100010` | `010210` | asset |
| `coss_receiptable` | Cost of Service Receiptable (COSS) | `0501010007` | `050101` | expense |
| `coss_non_receiptable` | Cost of Service Non_Receiptable (COSS) | `0501010008` | `050101` | expense |

## 3. How it works

Example: a Chittagong job with 3,000 receiptable and 2,000 non-receiptable approved expense.

| Step | When | Debit | Credit | Amount |
|---|---|---|---|---|
| 1 (plan 007) | Job expense approved | Parking_Chittagong | Cash | 5,000 |
| 2 | Bill approved | Job In Work in Process | Parking_Chittagong | 5,000 |
| 3 | Same voucher | COSS Receiptable | Job In Work in Process | 3,000 |
| 4 | Same voucher | COSS Non-Receiptable | Job In Work in Process | 2,000 |

Afterwards Parking and Work in Process are zero for this job, and COSS holds 5,000. The voucher total is 10,000, twice the job cost, because it records both movements.

The Debit and Credit heads of steps 2 to 4 are ordinary mapping rules, so the admin can change them without code. The trigger (bill approved) is fixed in code.

## 4. "Job cost ledger heads" card

Same page, same tables and same save route as the other head cards. The rule for each of the three: **attach the ledger when the chart has it, create it when the chart does not.**

| The chart has | The card shows | Save does |
|---|---|---|
| One ledger with that name | It is preselected as "Suggested, not saved yet" | Attaches it and creates nothing |
| More than one | Nothing preselected, with a warning | Requires the admin to pick one |
| Only an inactive one | A warning | Rejects until it is activated in Chart of Accounts |
| None | "Not in the chart. Saving creates `<code>`" and a group picker | Creates it under the chosen group and attaches it |

**Matching:** the exact name from section 2, ignoring case and outer spaces. Ledgers only, of the right account type, under any group. The `_Import`, `_Export` and `_Warehouse` ledgers never match. The admin can still pick a different existing ledger.

**Creating:** the group is preselected (`010210`, or `050101` for both COSS) and can be changed to another level 3 group of the right type. Groups are never created. The new ledger has the name from section 2, the next free code, no `party_type`, and is not a cash or bank ledger. Saving twice creates nothing new.

**Storage and rules:**

- `acc_party_control_heads` (`party_type = job_cost`) and `acc_party_ledgers` (`party_id` = company id). No migration.
- Rules keep storing the **ledger** id. The resolver and rule validation did not change.
- The rule picker pins the saved ledgers at the top as "Job cost – `<code>` – `<name>`".
- A saved ledger is locked while a mapping rule uses it. Changing or removing that rule unlocks it.
- Changing a saved ledger removes only the link. No account is deleted.
- One failing role saves nothing.

| File | Change |
|---|---|
| `Models/Accounting/AccPartyControlHead.php` | `TYPE_JOB_COST`, role constants, `JOB_COST_ROLES`, `rolesFor()` arm |
| `Services/Accounting/JobCostLedgerService.php` (new) | Card state, attach or create, saved ledgers for the picker |
| `Services/Accounting/PartyLedgerService.php` | Enable `job_cost`; `ensure()` sets no `party_type` for it |
| `Requests/Admin/Accounting/Mapping/SavePartyHeadsRequest.php` | Accept `job_cost` with optional ledger and group per role |
| `Requests/Admin/Accounting/Account/LedgerOptionsAccountRequest.php` | Optional account `type` filter |
| `Controllers/Admin/Accounting/MappingController.php` | Card data, save branch, usage label |
| `Controllers/Admin/Accounting/AccountController.php` | Pinned picker options, listed once; `type` filter |
| `Console/Commands/SyncPartyLedgers.php` | Refuse `job_cost`, which has no party list |
| `views/admin/accounting/mappings/partials/job-cost-heads.blade.php` (new) | The card |
| `views/admin/accounting/mappings/partials/party-heads-script.blade.php` | Pickers, status text, code preview, save |

## 5. Source "C&F Operation — Job Cost Transfer"

`Services/Accounting/Sources/Chevron/JobCostTransferSource.php` (key `chevron.job_cost_transfer`), registered in `SourceRegistry`.

| Part | Label | Debit rule | Credit rule |
|---|---|---|---|
| `to_wip` | Job cost moved to Work in Process | Job In Work in Process | Per branch (auto) |
| `receiptable` | Receiptable cost of service | COSS Receiptable | Job In Work in Process |
| `non_receiptable` | Non-receiptable cost of service | COSS Non-Receiptable | Job In Work in Process |

- Only Approved bills with a job, and only approved expense amounts.
- One entry per **job** and expense branch (`source_ref` = `chevron.job_cost_transfer:{job}-{branch}`), dated by the job's first approved bill.
- Keyed by job so that an earlier bill approved after posting shows **Changed** instead of posting the cost twice.
- A late or un-approved expense also shows as **Changed**.
- A job with no approved expense produces no entry.

Limits to know:

- If an expense was never posted to Parking, the transfer leaves Parking negative until it is posted.
- A change is seen only when the posting period includes the first approved bill's date.
- A posted transfer stays, and must be cancelled by hand, if the job has no approved bill left, all its expenses stop being approved, or an expense is moved to another branch.

## 6. Review (caveman-review)

Handled in this work:

- `MappingResolver.php`: heads are keyed by company, group and type, so `job_cost` is not a rule head type.
- `PartyLedgerService::saveHeads()`: "Each role needs its own group" would reject both COSS roles, so job cost has its own save.
- `PartyLedgerService::linkExisting()`: deletes the replaced ledger, so it is not used for job cost.

Open, present before this work:

- `BillSource.php`: 🟡 risk: bills post revenue in any status, while cost waits for Approved. Filter to Approved (plan 003 gap 4).
- `AccountController::destroy()`: 🟡 risk: deleting any ledger that has a control-head link fails with a database error instead of a message.
- Test suite: 66 tests outside accounting fail on SQLite, mostly on a MySQL-only `MODIFY COLUMN` migration.

## 7. Decisions taken by default

1. **When does cost leave Parking?** When the bill is approved. Work in Process then goes in and out in the same voucher. If it should show unbilled cost on the balance sheet, step 2 needs its own earlier trigger. Confirm with the accountant.
2. **Which COSS ledgers?** The plain ones. A split into `_Import`, `_Export` and `_Warehouse` by job type is not included.

## 8. Tests

- `tests/Feature/Accounting/JobCostLedgerHeadTest.php`: attach, create, repeat safety, rejections, swap, lock, permission, other companies, card states, picker.
- `tests/Feature/Accounting/JobCostTransferSourceTest.php`: lines and voucher, statuses, branches, first bill, no double posting, changed detection.
- `tests/Feature/Accounting/FundLedgerSetupTest.php`: the page now has one more "Save heads" button.

## Progress checklist

- [x] 0. Run `php artisan migrate`
- [x] 1. Constants, service and request
- [x] 2. Card, script and pinned picker options
- [x] 3. `JobCostLedgerHeadTest`
- [x] 4. `JobCostTransferSource`, registry line and `JobCostTransferSourceTest`
- [x] 5. Decision 1 replaced by plan 010: cost enters Work in Process at expense posting, and Cost of Service at bill approval
- [ ] 6. Browser check: set the two COSS rules, post one Head Office and one Chittagong bill
