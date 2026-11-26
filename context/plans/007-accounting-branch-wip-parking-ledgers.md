# Branch-wise Job In Work in Process Parking — Plan

Status: In progress. Code and tests are done; only the rollout and a browser check are open. Date: 2026-11-25. Module: Accounting (Chevron Lines).

Related: [003-chevron-accounting-flow.md](003-chevron-accounting-flow.md) (this plan replaces the debit side of its step 1), [004-accounting-customer-party-ledgers.md](004-accounting-customer-party-ledgers.md), [006-chevron-fund-ledgers.md](006-chevron-fund-ledgers.md) (same control-head mechanism), [010-accounting-job-expense-wip-voucher.md](010-accounting-job-expense-wip-voucher.md) (plans a list voucher that credits Parking).

## 1. Goal

When a job expense is posted, the debit goes to the "Job In Work in Process Parking" ledger of the expense's branch. The setup works like the customer and fund ledger heads on the Transaction Mapping page.

"Job In Work in Process Parking" is a separate account from "Job In Work in Process" (`010210`). Group `010210` and its four ledgers are not changed. The parking ledgers go under Contra Assets (`060101`), as the admin directed on 2026-11-25. An earlier version of this plan added a new group `010223` by migration; that migration was removed before it ever ran.

## 2. Current state (checked 2026-11-25)

- No Work in Process Parking account exists in the chart, so the branch ledgers must be created.
- Group `060101` Contra Assets already holds 3 contra ledgers of the Cash and Bank accounts (`0601010001`-`03`) and their control head.
- Chevron branches: `5` Head Office (DK) and `6` Chittagong (CTG).
- Approved job expenses: 1,425 for Head Office, 24,680 for Chittagong.
- There are no mapping rules yet.
- A mapping rule is unique on `(source_type, component, match_key)`, so it cannot differ by branch.
- `SourceEntry::$branchId` is already filled by `JobExpenseSource`.

## 3. New accounts

| Code | Name | Created by |
|---|---|---|
| `0601010004` | Job In Work in Process Parking_Head Office | Saving the head |
| `0601010005` | Job In Work in Process Parking_Chittagong | Saving the head |

The codes are the next free ones on 2026-11-25. The group is shared with the funds' contra ledgers, so a Cash or Bank account added first takes the next code instead.

Any kind of head may share a group; see section 9.

## 4. Approach

Chosen by default: a **"Per branch (auto)"** head, the same pattern as "Per customer (auto)" and "Per fund (auto)". It splits the debit side by branch.

It does not split the credit side. If the cash ledger must also differ by branch, add a Branch column to the mapping rules instead and create the two parking ledgers by hand.

## 5. Design

Flow:

1. Transaction Mapping, Chevron tab: new card "Branch parking ledger head", suggested group `060101`.
2. Save head: every branch without a parking ledger gets one.
3. Rules for Job Expense (receiptable and non-receiptable, "Any (default)"): Debit = "Per branch (auto)", Credit = the cash ledger the admin picks.
4. Posting: the debit becomes the parking ledger of the expense's branch. A branch without a ledger shows Unmapped with the reason.

Data: `acc_party_control_heads` (`party_type = branch`, `role = parking`) and `acc_party_ledgers` (`party_id = chevron_branches.id`). The branch head itself needs no schema change (section 9 adds two columns).

| File | Change |
|---|---|
| `Models/Accounting/AccPartyControlHead.php` | `TYPE_BRANCH`, `ROLE_PARKING`, `BRANCH_ROLES` (asset, side Debit, suggested `060101`); `branch` arm in `rolesFor()`; `RULE_HEAD_TYPES` |
| `Services/Accounting/PartyLedgerService.php` | Enable `branch`; branch source `chevron_branches.name`; create missing branch ledgers, named from the role label and the branch; let heads share a group; no `party_type` on the account |
| `Services/Accounting/MappingResolver.php` | A branch head resolves by `$entry->branchId`; reasons "Branch X has no parking ledger yet" and "The document has no branch" |
| `Services/Accounting/PostingService.php` | Ensure the branch ledger before resolving, as `ensureFundLedgers()` does |
| `Controllers/Admin/Accounting/MappingController.php` | Branch overview and suggestion in `index()`; allow the head in `partyHead()`; create missing ledgers in `savePartyHeads()` |
| `Controllers/Admin/Accounting/AccountController.php` | Pinned picker option "Per branch (auto)" for Chevron rules |
| `Requests/Admin/Accounting/Mapping/SavePartyHeadsRequest.php` | Accept `branch` |
| `Observers/ChevronBranchObserver.php` (new) | Once the head is saved, a new branch gets a ledger; a rename follows, a delete retires it |

`PartyDirectory` is not changed, because it feeds the voucher party picker. No new routes are needed.

## 6. UI

Uses the existing Bootstrap 5, Select2 and SweetAlert2 patterns.

- Card with the same layout as "Fund ledger heads", icon `fa-code-branch`.
- Card body: group select with a visible label, then a table: Branch, Parking ledger (code and name). Wrap it in `table-responsive`.
- A missing ledger shows an icon and the text "No ledger", not colour alone.
- The save button is disabled while saving, then shows success or the error under the field.
- When the head is saved but a branch has no ledger, the button reads "Create missing ledgers".
- Rule form helper text: "Posts to the parking ledger of the document's branch."
- Rules table badge "Per branch" with icon and text.
- The card preview shows the next free ledger code, also for a group that already holds ledgers.

## 7. Review of current code

Items that would have broken if a branch head were added without handling them (all handled):

- `AccPartyControlHead.php:L73`: 🔴 bug: `rolesFor()` default returns customer roles for `branch`. Add a `branch` arm.
- `SavePartyHeadsRequest.php:L27`: 🔴 bug: any non-fund type is treated as `customer`, so a branch save fails validation. Accept `branch`.
- `PartyLedgerService.php:L225`: 🔴 bug: a branch ledger would get `party_type = branch`, and `MappingResolver.php:L160` would then stamp the line with the expense employee. Set null.
- `MappingResolver.php:L111`: 🔴 bug: the head type must equal the entry party type (`employee`), so a branch head never resolves. Handle branch before this check.
- `MappingController.php:L131`: 🔴 bug: `partyHead()` allows only customer and fund, so a branch rule is rejected. Add `branch`.

Already present today, not part of this feature:

- `MappingController.php:L200`: 🟡 risk: "Per customer (auto)" is accepted on Job Expense, which has no customer. Every document then shows "<employee> has no ledger yet". Reject it for sources without a customer.

## 8. Defaults and open points

1. Group: `060101` Contra Assets.
2. Credit side: one ledger for both branches.
3. Moving amounts out of Parking (to Job In Work in Process or to COSS) is not part of this plan. Until that is built or journalled by hand, the parking balance only grows. Planned in [008-accounting-job-cost-ledger-heads.md](008-accounting-job-cost-ledger-heads.md).

## 9. Shared groups for every kind of head (change request 2026-11-25)

This section applies to customer ([004](004-accounting-customer-party-ledgers.md)), fund and contra ([006](006-chevron-fund-ledgers.md)) and branch heads.

**Rule.** Any head may be saved on a group that another head already uses. The server no longer answers "This group already holds ledgers for another kind of account", and the automatic setup of a suggested group no longer skips a group that is in use. These checks stay: a level 3 group, the right account type, each role of one kind on its own group, and the existing group locks.

**Why a rule now records the kind.** A mapping rule stores only the group's id. With several heads on one group, "Debit = this group" could mean a customer, a fund or a branch ledger, and guessing would post to the wrong ledger. So `acc_transaction_mappings` has two new nullable columns, `debit_head_type` and `credit_head_type`.

| Part | Behaviour |
|---|---|
| Migrations `2026_11_25_125251_*` | Add the two columns; then write the kind on existing rules whose group has exactly one rule head |
| Rule picker | A "Per ... (auto)" option value is `<group id>:<kind>` |
| Saving a rule | Stores the kind. A shared group sent without a kind is refused. The same group may be on both sides when the kinds differ |
| Resolver | Uses the stored kind. A rule without one on a shared group is Unmapped with the reason |
| Setup cards | A note, with icon and text, says what else the picked group holds. It does not block |
| Numbering | Heads on one group share its serial; all of them are row-locked before a code is taken |

Contra heads are never rule heads, so they need no kind.

**Review (caveman-review pass):**

- `acc_transaction_mappings`: 🔴 risk: saving a rule fails until the two new migrations run. Run `php artisan migrate`.
- `PartyLedgerService::saveHeads()`: 🟡 risk: nothing stops fund ledgers going inside Accounts Receivable, and a group total then mixes both. Read the card note before saving.
- `MappingController::validatedRule()`: 🟡 risk, present before this change: "Per customer (auto)" is accepted on Job Expense, which has no customer.

## 10. The parking group can be changed (change request 2026-11-25)

Contra Assets (`060101`) was the wrong group. This section replaces the group in sections 1, 3 and 8, and the suggested group in section 6.

- The card suggests the group named "Job In Work in Process Parking". When the chart has none, it offers to create it under Current Assets (`0102`). The admin can pick any other level 3 asset group.
- The group stays changeable until a parking ledger has voucher entries.
- Saving a different group moves the parking ledgers there with new codes, after a confirmation. Each ledger keeps its id, and "Per branch" rules are pointed at the new group.
- A card with ledgers but no saved head is never locked.

**Applied to every group card** (customer [004](004-accounting-customer-party-ledgers.md), fund and contra [006](006-chevron-fund-ledgers.md), branch). This replaces their earlier locks:

- A role's group is locked only when one of its ledgers has voucher entries. Saving a fund head, or having customer ledgers, no longer locks it.
- Changing a group moves that role's ledgers, with new codes, after a confirmation that shows the count. "Per customer", "Per fund" and "Per branch" rules follow the new group.
- Job cost ledgers are unchanged: they are picked individually and locked while a mapping rule uses them.
- The mapping page has two groups ("Step 1: Ledger heads", "Step 2: Posting rules") and one bordered section per kind of party or document, each with its own icon, title and colour. The fund and contra heads share one section, because both belong to the Cash and Bank accounts: one Save button, which saves each kind with its own request.

- On 2026-11-25 the admin saved the head on `010210` Job In Work in Process. The ledgers are now `0102100014` (Head Office) and `0102100015` (Chittagong).

## Progress checklist

- [x] 1. Any head may share a group, with the kind stored on each mapping rule (section 9), and tests in `SharedGroupHeadTest`
- [x] 2. Constants and `rolesFor()`
- [x] 3. `PartyLedgerService`: branch source and ledger creation
- [x] 4. Resolver and posting
- [x] 5. Controllers, request, picker option
- [x] 6. Card, badge, helper text
- [x] 7. `ChevronBranchObserver`
- [x] 8. `tests/Feature/Accounting/BranchParkingLedgerTest.php`: shared group, head save, both branches resolve to their own ledger, missing branch, observer
- [ ] 9. Rollout: migrations run and head saved on `010210`; still open: set the two rules, check one Head Office and one Chittagong expense on the posting screen
- [x] 10. Changeable parking group (section 10), with tests in `BranchParkingLedgerTest`
