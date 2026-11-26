# Fund Ledgers (Cash and Bank) — Plan

Status: In progress. Code and tests are done; only the admin rollout and a browser click-through of the fund card are open. Date: 2026-11-24. Module: Accounting (Chevron Lines first).

Group locks: since 2026-11-25 a head group is locked only after voucher entries; see [007-accounting-branch-wip-parking-ledgers.md](007-accounting-branch-wip-parking-ledgers.md) section 10, which replaces the lock rules below.

Related: [004-accounting-customer-party-ledgers.md](004-accounting-customer-party-ledgers.md). Contra Assets ledgers were added later, see section 11. This plan gives every Chevron fund account its own ledger, using the same control-head mechanism as customer ledgers. It reuses the existing table `acc_party_control_heads`. No new table is created.

## 1. Goal

A "fund" is a row of `chevron_accounts` (Chevron → Settings → Accounts). Its `account_type` is `Bank`, `Cash`, `Mobile Banking` or `Others`.

| Fund type | Group (prefix) | Role | Example ledger |
|---|---|---|---|
| Cash | `010201` Cash at Office | `cash` | `0102010005` |
| Bank | `010202` Cash At Bank | `bank` | `0102020015` |
| Mobile Banking, Others | none | none | no ledger (not used for now) |

Difference from customers: a customer has two ledgers (Accounts Receivable and Advance). A fund has exactly one ledger, under the group of its type.

The admin sets the two groups once on the Transaction Mapping page (Chevron tab). After that, a new Cash or Bank fund gets its ledger automatically. The ledger code is the group code plus a 4-digit serial (same numbering rules as plan 004 section 5).

## 2. Current state (checked 2026-11-24)

- `chevron_accounts` has 1 row (a dummy Bank account).
- Groups `010201` (id 68) and `010202` (id 73) exist. They hold 4 and 14 hand-made ledgers (`0102010001`-`04`, `0102020001`-`14`), all with `is_cash_bank = 1`. They have no voucher lines and no mapping rules.
- `acc_party_control_heads` already holds the two customer heads. It is unique on `(company_id, party_type, role)`, so `party_type = fund` fits with no migration.
- The cash and bank book reports select ledgers with `is_cash_bank = 1` (`ReportService.php:184`, `ReportController.php:87`).
- Money receipt parts `received_bill` and `received_advance` carry the fund id in `match_key` (match type `chevron_account`). Today the admin must create one rule per fund.
- Cash ledgers in the chart are named by purpose ("Cash In Hand at Head Office DHK"). Bank ledgers are named `account_no_account_name_bank_name_branch_name`.

## 3. Decisions

1. Heads: two rows for Chevron, `party_type = fund`, role `cash` (group `010201`) and role `bank` (group `010202`). Both groups are level 3 and asset type. The two roles must use different groups.
2. One ledger per fund. The role follows `account_type`. Mobile Banking and Others get no ledger.
3. The link table `acc_party_ledgers` stores `party_type = fund` and `party_id = chevron_accounts.id`.
4. A fund ledger is `is_cash_bank = true` and `party_type = null`. It is not a party ledger, so voucher lines must not be stamped with a party, and the cash and bank books must list it.
5. `PartyDirectory::TABLES` is not changed, because it feeds the voucher party dropdown. The fund source is read inside `PartyLedgerService`.
6. `AccPartyControlHead::ROLES` stays as it is (customer roles). `FUND_ROLES` and `rolesFor($partyType)` are added, so customer code is untouched.
7. Ledger name: Bank = `account_no_account_name_bank_name_branch_name` (empty parts left out); Cash = `account_name`.
8. One rule covers every fund. The rule picker shows one pinned option "Per fund (auto)". The resolver replaces either fund group with the fund's own ledger, taken from the part's `match_key`. The option is only valid on amount parts whose match type is `chevron_account`.
9. A fund keeps its ledger when it is inactive (same as customers).
10. Type change: blocked when the ledger has voucher lines; otherwise the ledger is replaced under the right group. Changing to Mobile Banking or Others retires the ledger the same way.
11. Existing hand-made ledgers can be linked to a fund instead of creating a new one (phase 5). Names are never matched automatically.
12. A new Cash or Bank account always gets its ledger (change request 2026-11-24). When the group of its role is not saved yet, `ChevronAccountObserver::created` first sets it to the suggested group (`010201` Cash at Office, `010202` Cash At Bank), if that group exists, is a level 3 asset group (a group another head uses is shared since 2026-11-25, [007](007-accounting-branch-wip-parking-ledgers.md) section 9), and the role has no head at all (a saved or deactivated head is never changed). Saving the groups on the mapping page also creates the ledgers of the accounts that already exist. Customers follow the same rule since 2026-11-24 ([004](004-accounting-customer-party-ledgers.md) decision 10); the shared code is `PartyLedgerService::setUpHead`.
13. The card has a "View ledgers" link to a read-only page (`GET admin/accounting/fund-ledgers?company=&role=`), same pattern as the customer ledger page: role links with counts, summary strip, server-side table (Code, Ledger name, Account, Status). Permission `admin.accounting.mapping.list`.
14. A saved fund group is locked at once (change request 2026-11-24): its picker is disabled with the note "The group is saved and cannot be changed.", the server refuses another group for a saved role, and the Save heads button is hidden when every role is saved. This replaces "locked once ledgers exist" for funds only; customer groups still lock when their first ledger exists. Saving the same group again stays allowed.
15. Scope: Chevron only, same as plan 004. Freights and Trading funds are out of scope.

## 4. Data model

No migration. `acc_party_control_heads` rows: `(company_id = Chevron, party_type = fund, role = cash|bank, group_account_id, next_serial, is_active)`. `acc_party_ledgers` rows: `(company_id, party_type = fund, party_id = chevron_accounts.id, role, account_id)`.

## 5. Services and triggers

`PartyLedgerService`:

- `ENABLED['chevron-lines']` becomes `['customer', 'fund']`.
- Fund source: table `chevron_accounts`, name column `account_name`, in the service.
- `ensureFund(Company, ChevronAccount)`: creates the one ledger for the fund's role through the existing locked `ensure()`. Does nothing for Mobile Banking and Others or when the head is not set.
- `ensure()`: for a fund head the ledger gets `is_cash_bank = true` and `party_type = null`, and the fund ledger name.
- `saveHeads`, `overview`, `status`, `preview`, `heads`: take the roles of the party type (`rolesFor`).
- `missingQuery` and the missing count for funds add `p.account_type = <fund type of the role>`.
- `swapFundLedger(ChevronAccount)` for a type change: retire the old ledger (blocked when it has lines), then `ensureFund`.
- `linkExisting(...)` (phase 5).

`ChevronAccountObserver` (registered in `AppServiceProvider`): created → `ensureFund`; updated → rename when number, name, bank or branch changed, swap when the type changed, then `ensureFund` (creates a missing ledger, safe to repeat); deleted → `retire`. A failure is logged and never blocks the fund save.

## 6. Resolver and mapping validation

- `MappingResolver::ledgerFor` receives the part. For a head with `party_type = fund` the fund id is the part's `match_key`, and the link is found for `(company, fund, id)` with any role. No fund id or no link: the part is unmapped, reason "Fund X has no ledger" (name from `MatchOptions::label`).
- `MappingController::validatedRule`: a fund head is accepted only when the component's `match` is `chevron_account`.
- `MappingController::isPartyHead` accepts either fund group. `partyGroupLabels` shows "Per fund (Cash / Bank)" for both.
- `AccountController::partyHeadOptions`: adds one pinned option "Per fund (auto) – Cash / Bank" when the request's `match` is `chevron_account` and a fund head exists. Its id is the lowest-id fund head's group.
- `SavePartyHeadsRequest` and `MappingController::savePartyHeads` take `party_type` (`customer` or `fund`, default `customer`) and validate that type's roles.

Default rules the admin creates once on the page (`chevron.money_receipt`, match "Any"):

| Part | Debit | Credit |
|---|---|---|
| `received_bill` | Per fund (auto) | Per customer (auto) – Accounts Receivable |
| `received_advance` | Per fund (auto) | Per customer (auto) – Advance Receipts |

A rule for one specific fund (`match_key`) still wins over "Any".

## 7. UI (Bootstrap 5, jQuery, Select2, SweetAlert2; ui-ux-pro-max guidance)

Card "Fund ledger heads" on the Chevron tab, under the customer card. The partial `party-heads.blade.php` and its script are reused and driven by the party type.

- Two role blocks: "Cash funds → Cash at Office" and "Bank funds → Cash At Bank". Each has a group picker (Select2, level 3, asset), the prefix and the serial as read-only text, a live preview, and a lock note once ledgers exist.
- When no head is saved, the pickers preselect `010201` and `010202` if those groups exist, marked "Suggested, not saved yet". Nothing saves until the admin clicks Save.
- Helper text: "Mobile Banking and Others funds are not posted to a ledger."
- No list of fund accounts on this page (removed 2026-11-24, change request): the card only has the group pickers, like the customer card. The accounts are managed in Chevron → Settings → Accounts. The status line says how many accounts have no ledger yet.
- The card is compact (see plan 004, "Compact setup card"): per role the group picker, the first or next ledger code, a lock marker, and a "View ledgers" button with the count; no prefix, serial or rollover rows, one-line intro.
- Visible labels, errors next to the field, loading state on Save, success toast, focus returns to the trigger.

## 8. Progress checklist (PHPUnit feature tests)

Tick a box only when the work is done and its tests pass.

### Phase 1 - data and service

- [x] `AccPartyControlHead::FUND_ROLES`, `rolesFor()`, `fundRoleFor()`
- [x] `PartyLedgerService`: fund enabled, fund source, `ensureFund`, fund ledger attributes (`is_cash_bank`, null `party_type`), role-aware `saveHeads`, `overview`, `status`, `preview`, `sync`, missing counts
- [x] A group used by one party type cannot become the group of another (added during build; removed 2026-11-25, [007](007-accounting-branch-wip-parking-ledgers.md) section 9)
- [x] Tests (`FundLedgerServiceTest`): Cash fund under `010201`, Bank under `010202`, Mobile Banking and Others get none, cash/bank flags, numbering continues after hand-made ledgers and never reuses a number, idempotent, both groups must differ, wrong group level or type rejected, missing count ignores Mobile Banking and Others

### Phase 2 - observer, fund form rules, command

- [x] `ChevronAccountObserver`, registered in `AppServiceProvider`; a rename follows only when the number, name, bank, branch or type changed, so a hand-named linked ledger keeps its name
- [x] Type change swap (`refreshFund`) and block (`fundTypeChangeBlocker` in the Chevron `UpdateAccountRequest`)
- [x] `accounting:sync-party-ledgers --party-type=fund` works (no command change needed, the service handles it)
- [x] A ledger used by a mapping rule is deactivated instead of deleted (`ledgerInUse`, also for customers)
- [x] Tests (`ChevronAccountObserverTest`): create, rename, other save keeps a hand-named ledger, type change, delete with and without entries, failure never blocks the save, request blocks a type change with entries

### Phase 3 - resolver and mapping validation

- [x] `MappingResolver` fund heads (fund id from the part's `match_key`, any role), reason "Account X has no ledger yet"
- [x] `PostingService::post()` creates the missing fund ledgers of the document's parts before resolving (added during build)
- [x] `MappingController::validatedRule`, `partyGroups` labels, `savePartyHeads` party type
- [x] `AccountController` pinned "Per fund (auto)" option (only for `chevron_account` parts), `SavePartyHeadsRequest::partyType()`
- [x] Tests (`FundLedgerMappingTest`): bill receipt and advance receipt resolve to the fund's own ledger, cash and bank fund under one rule, cash group works as the head, per-fund override wins, fund without ledger unmapped with reason, Mobile Banking unmapped, posting creates the ledger, fund head accepted or rejected by amount part, non-head group rejected, picker option, page label

### Phase 4 - mapping page card

- [x] `party-heads` partial driven by party type
- [x] ~~`fund-ledgers` partial (table of accounts)~~ removed 2026-11-24 (change request): the page shows no account list
- [x] Prefill of suggested groups `010201` and `010202` marked "Suggested, not saved yet"
- [x] Rule modal: "Per fund (auto)" option and note, table badge and label
- [x] Tests (`FundLedgerSetupTest`): page, counts, no account list, save heads for `fund`, rejected groups, group locked, serial not accepted, party type and company validation, permissions, read-only user sees no Save button

### Phase 5 - link existing ledgers

- [x] `PartyLedgerService::linkExisting`, `unlinkedLedgers`, `headForFund`
- [x] Routes `admin.accounting.mappings.fund-ledgers.options` and `.save`, `LinkFundLedgerRequest`, `FundLedgerOptionsRequest`
- [x] ~~Row picker, Apply and Replace buttons, confirm dialog~~ removed with the account list (2026-11-24). The service method and the two endpoints stay and are tested; no screen uses them yet
- [x] Tests: link an unlinked ledger, reject another group or a ledger of another account, replace an unused auto-created ledger, refuse to replace one with entries, no ledger type or group, permissions

### Phase 6 - rollout and checks

- [x] `vendor/bin/pint --dirty --format agent` clean
- [x] Accounting tests and `Chevron/MoneyReceiptTest` green (250 tests)
- [x] Read-only check on the real database: 1 Bank account, 0 ledgers, 1 missing, nothing written
- [ ] Rollout steps below done by the admin
- [ ] Browser click-through of the fund card (nobody has clicked through it yet; the page script was written but not run in a browser)
- [ ] Set status to `Implemented`

Rollout order (admin): save the two groups on the mapping page (Chevron tab, "Fund ledger heads"); this also creates the ledgers of the accounts that exist. After that each new Cash or Bank account gets its ledger when it is created (and if the groups were never saved, the suggested ones are set up at that moment); then add the two default rules (`received_bill` and `received_advance`, match "Any", Debit "Per fund (auto)"). Existing hand-made ledgers cannot be linked from a screen yet (see phase 5).

### Phase 7 - fund ledger page and ledger at account creation (change request 2026-11-24)

- [x] `FundLedgerController`, `FundLedgersRequest`, route `admin.accounting.fund-ledgers.index`, view `fund-ledgers/index`
- [x] "View ledgers" link in each role block of the fund card (shown once ledgers exist)
- [x] `PartyLedgerService::ensureFund(..., setUpHead: true)` from the observer on create; `setUpFundHead` rules in decision 12
- [x] Saved fund group locked at once (decision 14): service, overview `locked`, disabled picker, lock note, hidden Save button, tests
- [x] `createMissingFundLedgers`, called when the fund groups are saved; the message says how many ledgers were created
- [x] Tests (`FundLedgerListTest`, observer and setup tests): page, counts, next code, data, search, order, paging, inactive and deleted account, validation, permission, link visibility; new account sets up the right group and gets its ledger, saved or deactivated or taken or missing group is left alone, mobile and other types set up nothing, save failure never blocks the account, saving the groups creates the missing ledgers

### Phase 8 - compact setup card (change request 2026-11-24)

- [x] Same compact card as the customer card (shared partial); tests adjusted
- [ ] Browser check of the compact card

## 9. Risks (caveman-review pass)

- Adding `fund` to `PartyDirectory::TABLES` would leak it into the voucher party picker. The source stays in `PartyLedgerService`.
- `ensure()` copies `party_type` from the head. A fund ledger needs null, or `MappingResolver::addLine` stamps the customer's party on the cash line.
- `ensure()` sets `is_cash_bank = false`. A fund ledger needs true, or it is missing from the cash and bank books.
- `missingQuery` counts every `chevron_accounts` row. Without the type filter, Mobile Banking and Others funds would keep "missing" above 0 forever.
- `ledgerFor` reads the customer from the entry. A fund id must come from the part's `match_key`.
- A type change with voucher lines would leave the ledger under the wrong group. It is blocked.
- Importer: the chart import upserts by code, so a later Excel row with the code of a fund ledger would rename it. Low risk, documented only.
- The group lock counts link rows only. The 18 hand-made ledgers do not lock the group; the first fund ledger does.
- Two accounts created at the same moment with no group saved can both try to create the same head; the unique key lets one win and the other is logged, so that account has no ledger until its next save. Rare and accepted.
- Chart is shared by three companies. If Freights or Trading funds later use these groups they share one serial counter per group.
- The job expense credit "Cash In Advance DHK" is a fixed ledger, not a fund. Out of scope.

## 10. Out of scope

- Freights and Trading funds, Mobile Banking and Others funds.
- A preview panel for the account behind a ledger (the Account column already shows its name, number and bank).

## 11. Contra Assets ledgers (change request 2026-11-25)

Every Cash and Bank account also gets a second ledger under Contra Assets, as the chart spreadsheet does (`06 Asset > 0601 Contra Assets > 060101 Contra Assets`, whose ledgers mirror the cash and bank ledgers). This replaces "a fund has exactly one ledger" (section 1) and the Mobile/Others rule stays: they get no ledger at all.

Decisions (chosen by the user 2026-11-25):

- All Cash and Bank accounts get one, not only marked ones, and there is no new account type.
- The group is added with the spreadsheet's codes by migration `2026_11_25_120629_add_contra_asset_groups_to_acc_accounts` (type asset, nature dr; existing rows with these codes are left alone; rollback removes only empty groups). The chart import still skips master `06`, so the spreadsheet's 18 hand contra ledgers are not imported or linked.

Design:

- New party type `fund_contra` with one role `contra` (suggested group `060101`) in `acc_party_control_heads` and `acc_party_ledgers`. No new table. A separate party type keeps type changes, "Per fund (auto)" and linking on the account's own ledger only.
- A contra ledger has the same name as the account's own ledger, `is_cash_bank = false` (otherwise the cash and bank books list every account twice) and no party type.
- Numbering follows the same rules: `0601010001`, `0601010002`, shared by Cash and Bank accounts.
- Created with the account (setting up the suggested group when none is saved), when the head is saved on the mapping page, and when an account is saved again. Renamed with the account. Cash to Bank keeps it; changing to Mobile Banking or Others removes it, and is blocked when it has voucher lines. Deleting the account removes it, or deactivates it when used.
- Nothing posts to it automatically. A mapping rule cannot use the contra group, and there is no "Per fund contra" option. Manual vouchers can use the ledgers.
- A saved contra group is locked at once, like the fund groups.
- Mapping page: a third card, "Contra asset ledger head", with the same compact layout (no Debit/Credit badge). The ledger page `admin/accounting/fund-ledgers` has a third tab, `role=contra`.
- Fix found while building: changing an account's type now sets up the new group when it is not saved yet (before, Bank to Cash with no Cash group left the account without a ledger).

Progress checklist:

- [x] Migration for `06 > 0601 > 060101`
- [x] `TYPE_FUND_CONTRA`, `CONTRA_ROLES`; service (`ensureContra`, refresh, type-change blocker, missing counts, sync, backfill on save)
- [x] Observer: create, update, delete
- [x] Mapping page card, save request, rule-head rejection, ledger page tab
- [x] Tests (`FundContraLedgerTest`, 18); Accounting folder and `Chevron/MoneyReceiptTest` green (306); pint clean
- [ ] Run `php artisan migrate` on the real database (not run by the developer)
- [ ] Save the contra head on the mapping page (creates the contra ledgers of the existing accounts)
- [ ] Browser check of the third card and the contra tab

Review findings (caveman-review pass):

- Using party type `fund` for the contra role would have let a type change unlink it and "Per fund (auto)" pick it. Separate party type.
- A contra ledger flagged cash/bank would double every account in the cash and bank books. Flag is false.
- The sync command for a non-`fund` type would have created ledgers for Mobile Banking accounts. It goes through the Cash/Bank filter.
- The contra group would have been accepted as a rule head and left every line unmapped. Rejected in validation and not offered in the picker.
- Open risk: an account's own and contra ledgers have the same name in account pickers; only the code (`0102...` or `0601...`) tells them apart. This matches the spreadsheet. Add a suffix if it confuses.
- Open risk: master `06` is named "Asset" as in the spreadsheet, next to master `01 Asset`.
