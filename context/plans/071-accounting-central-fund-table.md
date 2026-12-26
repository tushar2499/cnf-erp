# One central fund account table for all three companies

Status: Phases 1 to 5 built and tested. Waiting: the local migration and the browser check (6.3 to 6.5). Phase 7 after the data is confirmed.
Date: 2026-12-26
Module: Accounting (Chevron, NAS Freights, NAS Trading)
Related: `006-chevron-fund-ledgers.md`, `022-accounting-fund-ledgers-from-excel.md`, `069-nas-freights-transport-money-receipts.md`

## 1. Goal

- One table, `acc_funds`, holds every fund account. `company_id` says which company owns it.
- Each company panel shows and edits only its own funds.
- Every table that points at a fund uses the column name `fund_id`.
- Chart of accounts mapping works the same way for all three companies.
- Fund ledger heads are set once, in a Common Setup tab on Transaction Mapping, not inside a company tab.

Possible: yes. The mapping tables (`acc_party_control_heads`, `acc_party_ledgers`) are already per company. Only the fund source is tied to Chevron.

## 2. Today

| Table | Rows (local) | Has ledgers | Screen |
|---|---|---|---|
| `chevron_accounts` | 26 (22 Bank, 4 Cash) | Yes | Chevron > Settings > Account No |
| `nas_freights_banks` | 1 | No | NAS Freights > Settings > Banks |
| `nas_trading_banks` | 2 (no account numbers) | No | NAS Trading > Masters > Banks |

### Problems in the current code

- `app/Http/Controllers/Chevron/AccountController.php:L113`: 🔴 bug: a used account can be deleted. `chevron_money_receipt_items.account_id` has no foreign key. Block delete when used.
- `app/Http/Controllers/NasFreights/BankController.php:L95`: 🔴 bug: deleting a bank sets `bank_id` to null on saved bills, so the bank disappears from their print. Block delete when used.
- `app/Http/Controllers/NasTrading/BankController.php:L43,L61`: 🟡 risk: only `name` is validated, `status` is free input. Use the shared request.
- `app/Services/Accounting/PartyLedgerService.php:L33-39`: 🟡 risk: fund ledgers are hard-coded to Chevron. Read `acc_funds` by company.
- `app/Http/Controllers/Admin/Accounting/MappingController.php:L95-108`: 🟡 risk: same hard-coding. Take the company from the fund.
- `app/Http/Controllers/Admin/Accounting/FundLedgerController.php:L44`: 🟡 risk: joins `chevron_accounts` only. Join `acc_funds`.
- Money receipt requests (export and import `L45`, transport `L43`): 🟡 risk: `exists:nas_freights_banks,id` accepts an inactive bank. Add company and active checks.
- `app/Services/Accounting/PartyLedgerService.php:L527-530`: 🟡 risk: the group lock looks at one company only. With one common group it could move for one company and not another. Check all companies.
- `account_type`: 🔵 nit: means Bank or Cash in Chevron, but "CD BDT" in NAS Freights. Split into two columns.

## 3. New table `acc_funds`

| Column | Type | Chevron | NAS Freights | NAS Trading |
|---|---|---|---|---|
| `id` | bigint | same id as before | new | new |
| `company_id` | FK `companies`, restrict | Chevron | Freights | Trading |
| `fund_type` | string(20) | `account_type` | `Bank` | `Bank` |
| `account_name` | string | `account_name` | `account_name` | `name` |
| `account_no` | string(255), null | `account_no` | `account_number` | `account_no` |
| `account_category` | string(50), null | none | `account_type` (CD BDT) | none |
| `bank_name` | string, null | `bank_name` | `bank_name` | `name` |
| `branch_name` | string, null | `branch_name` | `bank_branch` | `branch` |
| `routing_number` | string(50), null | none | `routing_number` | none |
| `swift_code` | string(20), null | none | none | `swift_code` |
| `is_active` | boolean | `is_active` | `is_active` | `status = Active` |
| `legacy_source`, `legacy_id` | null, unique together | old table and id | old table and id | old table and id |
| `created_by`, `updated_by`, timestamps | as other tables | copied | copied | copied |

Unique: (`company_id`, `account_no`).

Not added: currency and opening balance. Nothing in the system reads them.

Chevron rows are copied first and keep their ids. So `acc_party_ledgers.party_id` stays correct with no change. `legacy_source` and `legacy_id` map the old ids and stop a second copy.

## 4. Columns that point at a fund

| Table | Old column | New column |
|---|---|---|
| `chevron_money_receipt_items` | `account_id` | `fund_id` |
| `acc_statements` | `chevron_account_id` | `fund_id` |
| `acc_statement_uploads` | `chevron_account_id` | `fund_id` |
| `nas_freights_freight_export_booking_bills` | `bank_id` | `fund_id` |
| `nas_freights_freight_import_booking_bills` | `bank_id` | `fund_id` |
| `nas_freights_export_money_receipt_items` | `bank_id` | `fund_id` |
| `nas_freights_import_money_receipt_items` | `bank_id` | `fund_id` |
| `nas_freights_transport_money_receipt_items` | `bank_id` | `fund_id` |
| `nas_trading_lcs` | `opening_bank_id` | `opening_fund_id` |

All are foreign keys to `acc_funds` with restrict on delete. New columns are added beside the old ones and filled by migration, so nothing is lost and rollback is easy.

`nas_freights_freight_receipt_items` is not changed. It is only a backup since plan 069.

`account_no` on Chevron receipt items stays as it is (a saved copy of the number).

## 5. Code design (one place to maintain)

- One model: `App\Models\Accounting\AccFund` with `scopeForCompany()`, `optionLabel()`, `FUND_TYPES`.
- One list of panels on the model: company slug to permission prefix, route name, layout and activity log name.
- One controller: `App\Http\Controllers\Shared\FundController` (abstract). The three current controllers extend it and keep their class names, so routes, menus and permission keys do not change.
- One pair of requests (save, delete) and one view, `resources/views/shared/funds/index.blade.php`.
- One observer, `AccFundObserver`, using the fund's own company.

Two rules that every query and request must follow:

1. Filter by `company_id`. All companies now share one table.
2. Edit and delete return 404 when the fund belongs to another company.

## 6. Fund screen

Follows the existing Bootstrap modal and DataTables pattern.

List: SL, Fund Type, Account Name, Account No, Bank and Branch, Status, Action. Filters for Fund Type and Status. Table scrolls sideways on small screens. Empty table says "No fund accounts yet. Add the first one." Icon buttons have `aria-label` and `title`.

Form: flat, Fund Type first. Every input has a visible label and a placeholder. Required fields show `*`. Errors show under the field. Save button is disabled with a spinner while saving.

Fields shown for each fund type:

| Field | Bank | Cash | Mobile Banking, Others |
|---|---|---|---|
| Account Name, Account No | yes | yes | yes |
| Bank Name, Branch Name | yes | no | yes |
| Account Category, Routing No, SWIFT Code | yes | no | no |
| Active | yes | yes | yes |

A hidden field keeps its saved value. Required fields stay as each panel has them today:

| Panel | Required |
|---|---|
| Chevron | Fund Type, Account Name, Account No |
| NAS Freights | Fund Type, Account Name, Account No; for Bank funds also Account Category and Bank Name |
| NAS Trading | Bank Name. An empty Account Name takes the Bank Name |

Delete: allowed only for an unused fund. "Used" means a row in section 4 points at it, or its ledger has voucher entries or a mapping rule. Otherwise show "This account is in use. Make it inactive instead."

## 7. Common Setup tab on Transaction Mapping

Today the page has one tab per company, and the fund card sits inside a company tab.

| Tab | Holds |
|---|---|
| Common Setup (new, first) | Fund ledger heads: Cash at Office, Cash At Bank, Contra Assets |
| Chevron, NAS Freights, NAS Trading | Customer, branch and job cost heads (where used) and posting rules. No fund card |

Storage: no table change. `acc_party_control_heads` keeps one row per company, and the common card writes the same group to all three in one transaction. Each ledger still belongs to its fund's company through `acc_party_ledgers`. Ledger and posting code keeps working as it is.

Rules:

1. If any company's fund ledger has voucher entries, the group is locked for all companies.
2. The account count and missing ledger count are totals of all companies.
3. A company with no head row yet copies the group of another company, not the suggested code.
4. "Create missing ledgers" shows while any ledger is missing, even when the group is locked.
5. A save that does not change a group moves and renumbers no ledger.

Screen: same card style as today. The tab has an icon and the text "Common Setup". The card subtitle says "Used by all companies". One Save button. "View ledgers" opens Fund Ledgers, which gets a Company column and a company filter that starts on All Companies.

Posting rules stay in the company tabs. "Per fund (auto)" posts to the ledger of the fund on the document.

## 8. No disruption to the current system

### Where the data goes

| Data | Table | Filled by |
|---|---|---|
| Existing accounts of the 3 old tables | `acc_funds` | migration |
| Account picked on saved documents | `fund_id`, `opening_fund_id` | migration |
| Fund group heads of NAS Freights and NAS Trading | `acc_party_control_heads` | migration, copied from Chevron |
| Ledgers of existing NAS Freights and NAS Trading funds | `acc_accounts`, `acc_party_ledgers` | "Create missing ledgers" on Common Setup |
| New accounts and their ledgers | `acc_funds`, `acc_accounts`, `acc_party_ledgers` | the fund screen, automatically |
| New documents | `fund_id`, `opening_fund_id` | their forms |

### What stays the same

- Chevron account ids, ledger links, ledger codes and saved posting rules.
- Saved receipts, bills, statements and LCs show the same account. Print text does not change.
- Menus, URLs, permission keys and the required fields of each panel.
- Customer ledger screens.

What users will notice: the fund card moves to Common Setup, a used account can no longer be deleted, and NAS Freights and NAS Trading funds get ledgers.

### Migration safety

1. Table changes and data copies are separate migrations. Each data copy runs in one transaction.
2. The copy checks itself: the same number of accounts per company, and every document points at the same account number as before. Any difference stops it and no row is kept.
3. A document that points at an account already deleted is left empty and listed in the output. The old column keeps its value.
4. Two accounts with the same number in one company stop the copy, with both listed. NAS Trading has no unique rule today.
5. The copy writes rows directly, so no ledger is created while it runs.
6. Old tables and columns are not touched until Phase 7.

Rollback: before anything new is entered, rolling the migrations back returns the old system. After new entries, the old columns do not have them, so fix forward instead.

## 9. Defaults to confirm

| # | Question | Default used by this plan |
|---|---|---|
| D1 | Account `1361-122406-000` is in NAS Freights and also in Chevron's list (written `1361_122406_000`). Chevron's list also has accounts named for NAS Trading. | Each row stays with the company whose books use it. Nothing moves between companies. Each row has its own ledger. |
| D2 | Are NAS Trading "Banks" its own accounts? | Yes. They move in as Bank funds. |
| D3 | Should NAS Freights and NAS Trading funds get ledgers like Chevron (own ledger and contra ledger)? | Yes. |
| D4 | Should the three panels share one set of required fields? | No. Each panel keeps today's required fields, so no saved account is blocked. |
| D5 | Menu labels "Account No" and "Banks" | Keep as they are. |
| D6 | Does any company need its own fund groups? | No. One set for all companies. |
| D7 | Where is the common setup? | A first tab on Transaction Mapping, not a new menu item. |
| D8 | NAS Freights and NAS Trading receipt rules choose by payment mode today. Should they post to the fund's ledger instead? | Not in this plan. |

## 10. Not in this plan

- Voucher posting for NAS Freights and NAS Trading documents. This plan gives their funds ledgers only.
- Bank statement upload for other companies. It stays Chevron only.
- Posting rules by fund for NAS Freights and NAS Trading documents (D8).
- Permission checks for NAS Trading banks. That panel has none today.

## 11. Progress checklist

Phases 1 to 5 ship together: the copy runs once, with the code that reads it.

### Phase 1: table and data

- [x] 1.1 Run the 8 pending migrations `2026_12_24_100001` to `100008` locally (ask first). Three tables in section 4 do not exist without them.
- [x] 1.2 Migration: create `acc_funds`.
- [x] 1.3 Migration: copy Chevron (same ids), then Freights, then Trading. Safe to run twice, with the checks of section 8.
- [x] 1.4 Migration: add the columns of section 4.
- [x] 1.5 Migration: fill the new columns through `legacy_source` and `legacy_id`, in one transaction with its own check.
- [x] 1.6 `AccFund` model and `AccFundFactory`.
- [x] 1.7 Tests: ids kept, references mapped, second run adds nothing, orphan reference reported, duplicate number stops the copy.

### Phase 2: one fund screen

- [x] 2.1 `Shared\FundController`; the three controllers extend it.
- [x] 2.2 Shared save and delete requests with the rules of section 6.
- [x] 2.3 Shared view; remove the three old views and old requests.
- [x] 2.4 Tests per company: list, create, update, delete, delete blocked when used, another company's fund gives 404.

### Phase 3: documents read `acc_funds`

- [x] 3.1 Chevron money receipt (form, save, show, print) and `MoneyReceiptVoucherService`.
- [x] 3.2 Statement upload and statements: `BankStatementImporter`, `StatementService`, `StatementLedgerMatcher`, `StatementUploadController`, `ParkStatementRequest`, views.
- [x] 3.3 `PostingService` and `Sources\MatchOptions`, filtered by company.
- [x] 3.4 NAS Freights export and import bills (form, show, print). Print text must not change.
- [x] 3.5 NAS Freights export, import and transport money receipts, each in its own files.
- [x] 3.6 NAS Trading LC create, edit, show.
- [x] 3.7 Tests: each dropdown lists only its company's active funds; a foreign or inactive fund is rejected; a saved inactive fund stays editable.

### Phase 4: chart of accounts mapping for all companies

- [x] 4.1 `PartyLedgerService`: use `AccFund`; every fund query filters by company (list, totals, missing, sync).
- [x] 4.2 Turn on `fund` and `fund_contra` for `nas-freights` and `nas-trading`.
- [x] 4.3 `AccFundObserver` replaces `ChevronAccountObserver`.
- [x] 4.4 `MappingController` fund ledger actions: company from the fund.
- [x] 4.5 `FundLedgerController`: join `acc_funds`.
- [x] 4.6 Tests: each company gets ledgers under its own heads; no cross-company ledger.
- [x] 4.7 `PartyLedgersRequest`, `SavePartyHeadsRequest`, `SyncPartyLedgersRequest`: take the company list by party type, so customer screens do not gain NAS Freights or NAS Trading. Chevron stays first.

### Phase 5: Common Setup tab

- [x] 5.1 `MappingPageData`: one fund overview for all companies (own and contra).
- [x] 5.2 Add the Common Setup tab; remove the fund card from the company tabs.
- [x] 5.3 Save fund heads for all companies in one transaction, logged once. The request needs no company for fund types.
- [x] 5.4 Apply rules 1 to 4 of section 7.
- [x] 5.5 Fund Ledgers page: Company column and All Companies filter.
- [x] 5.6 Tests: one save gives three equal heads; entries in one company lock all; a failed save changes nothing; company tabs have no fund card.
- [x] 5.7 Migration: copy Chevron's fund and contra heads to NAS Freights and NAS Trading, only where missing.
- [x] 5.8 Apply rule 5 of section 7; test that saving the same groups keeps every Chevron ledger code.

### Phase 6: verify

- [x] 6.1 Update old tests to the new table (none deleted). Compare the full suite with the known failures.
- [x] 6.2 `vendor/bin/pint --dirty --format agent`.
- [ ] 6.3 Browser check: Common Setup tab, three fund screens, one receipt and one bill print per company that has them.
- [ ] 6.4 On the Common Setup tab, save once (or press Create missing ledgers) so NAS Freights and NAS Trading funds get ledgers.
- [ ] 6.5 On local data, compare before and after: documents show the same account, Chevron ledger codes are unchanged, customer ledger screens look the same.

### Phase 7: remove the old structure (only after you confirm the data)

- [ ] 7.1 Migration: drop the old columns of section 4.
- [ ] 7.2 Migration: drop `chevron_accounts`, `nas_freights_banks`, `nas_trading_banks`.
- [ ] 7.3 Delete the three old models and `NasFreightsBankFactory`; drop `legacy_source` and `legacy_id`.

## 12. Build notes (2026-12-26)

- 1.1: no migration was pending when the work started.
- 6.1: all accounting tests pass. The remaining failures are not from this change: MySQL-only migrations (Auth, Profile, Employee import), bill form and expense head rules, the two coverage lists, two print and two booking number checks on NAS Freights, one customer list with a missing rule table, and the import route and permission count tests.
- The activity log keeps each panel's old wording for an account.
- Removed: the unused `nas-trading.banks.show` route.
