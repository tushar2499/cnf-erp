# Customer Party Ledgers — Plan

Status: In progress. Code, tests, heads and the backfill are done; a new customer now always gets their ledgers (phase 10, 2026-11-24). Only a browser click-through of the card, the ledger page and the customer panel is open (see the checklist in section 9). Date: 2026-11-24. Module: Accounting (Chevron Lines first).

Apply button (change request 2026-11-30): replaces decision 9 and the "removed" note in section 8. The customer card has an "Apply to customers" button that creates the missing ledgers of existing customers. It shows only to users with `admin.accounting.mapping.edit`, when both heads are saved and a ledger is missing; it is disabled while a picked group is unsaved. It asks for confirmation, then calls `POST mappings/party-heads/sync` (`SyncPartyLedgersRequest`, `PartyLedgerService::sync`, 100 customers per request) until done. Running it again creates only what is missing. Each batch that creates ledgers is written to the activity log.

Group locks: since 2026-11-25 a head group is locked only after voucher entries; see [007-accounting-branch-wip-parking-ledgers.md](007-accounting-branch-wip-parking-ledgers.md) section 10, which replaces the lock rules below.

NAS Freights: since 2026-12-30 its customers have ledgers too, once per business. Unlike Chevron, a customer without a ledger first gets the free ledger the chart already has under its name; see [128-accounting-nas-freights-mapping-by-business.md](128-accounting-nas-freights-mapping-by-business.md).

Related: [003-chevron-accounting-flow.md](003-chevron-accounting-flow.md). This plan replaces plan 003's use of the single shared ledgers `0102040000` (A/R) and `0201060000` (Advance) with one ledger per customer. The source fixes in plan 003 section 6 items 1 and 2 (money receipt split, advance adjust part) are the same work as section 7 below. Do them once.

## 1. Goal

Every Chevron customer gets two own ledger heads, created automatically:

| Role | Group (prefix) | Side in mapping | Example ledger |
|---|---|---|---|
| Accounts Receivable | `010204` | Debit | `0102040001` |
| Advance Receipts Against Sales | `020106` | Credit | `0201060001` |

The admin configures the two groups once on the Transaction Mapping page (Chevron tab). After that, creating a new Chevron customer creates both ledgers with no manual step. The ledger code is the group code (prefix, never typed) plus a 4-digit serial that starts at `0001`.

## 2. Current state (checked 2026-11-24)

- The chart of accounts (`acc_accounts`) is shared by all three companies. Four levels with code lengths 2, 4, 6, 10 (`AccAccount::CODE_LENGTHS`).
- Group `010204` has one child, `0102040000 Accounts Receivable`. Group `020106` has one child, `0201060000 Advance Receipts Against Sales`. Both have `party_type = customer` and are shared by all customers. The customer is only recorded on the voucher line (`party_id`).
- A mapping rule (`acc_transaction_mappings`) is one amount part with one Dr account and one Cr account. There is no customer dimension. Server validation requires both accounts to be ledgers (`is_group = 0`).
- Data: 406 Chevron customers, 0 mappings, 2 test voucher lines (accounts 5 and 11, not the A/R or Advance ledgers). Nothing needs migrating.
- Six code paths call `ChevronCustomer::create` (customer form, customer import, four job-expense imports). One model observer covers all of them.
- Trial balance already rolls up by code prefix (`ReportService::trialBalance`, `$level`). Hundreds of customer ledgers do not need a report change.

## 3. Decisions

1. Do not create a mapping rule per customer. Map once to a role ("Customer's own Accounts Receivable"). The resolver swaps in the customer's own ledger when a voucher is built.
2. Configuration lives on the Transaction Mapping page, Chevron tab, in a "Customer ledger heads" card. No separate page, menu item or new permission. Reuse `admin.accounting.mapping.create` and `admin.accounting.mapping.edit`.
3. Prefix is read from the chosen group's code and shown read-only. It is never typed, so a code can never fall outside its group.
4. Serial follows the numbering rules in section 5: the last serial under the group + 1, never lower than the head's counter (`next_serial`). It runs under a row lock, never reuses a number, and cannot collide under concurrent creates.
5. The prefix and the serial are fixed and are never form inputs (decided 2026-11-24). An editable value could produce a wrong code that someone then has to fix by hand. The prefix is the group code shown as text; the serial always starts at `0001`. The only choice the admin makes is the group.
6. Ledger attributes: level 4, `is_group = 0`, type and nature inherited from the group, `party_type = customer`, name = customer name. Keeping `party_type` keeps party stamping on voucher lines and party-filtered ledger reports working.
7. A customer without a ledger must not block customer creation. The observer logs the failure; saving the customer again and the posting step repair it. (Changed 2026-11-24: see decision 10 for the case where the groups are not saved yet.)
9. No bulk "create ledgers" option on the page (decided 2026-11-24). A missing ledger is made automatically: when the customer is added, and when one of the customer's documents is posted. Saving a customer also creates any ledger it is missing (`ChevronCustomerObserver::updated`, safe to repeat). The artisan command `accounting:sync-party-ledgers` stays as the repair tool for a developer. The page instead gets a read-only ledger preview (section 8).
8. The old shared ledgers `0102040000` and `0201060000` are removed (decided and done 2026-11-24). Numbering starts at `0001`, so a `…0000` ledger under a party group is wrong. They were deleted only after checking that nothing referenced them (no voucher lines, rules, party links or children). The chart importer used to recreate them on every import (it merges all rows under a party group into one `…0000` ledger); it now skips that merge for any group whose customers have their own ledgers (phase 8).
10. A new customer always gets their ledgers (change request 2026-11-24, same rule as fund ledgers in [006-chevron-fund-ledgers.md](006-chevron-fund-ledgers.md)). When a role has no group saved yet, `ChevronCustomerObserver::created` first sets it to the suggested group (`010204` Accounts Receivable, `020106` Advance Receipts Against Sales), then creates the ledgers. The suggested group is used only when the role has no head at all (a saved or deactivated head is never changed), the group exists and is a level 3 group of the right type. A group that another head already uses is shared since 2026-11-25 ([007](007-accounting-branch-wip-parking-ledgers.md) section 9). Only customer creation does this; saving an existing customer and posting still never set up a group. The group lock is unchanged: a customer group locks once its first ledger exists (funds lock as soon as the group is saved).

## 4. Data model

New table `acc_party_control_heads`:

| Column | Notes |
|---|---|
| `company_id` | FK companies |
| `party_type` | `customer` (later `supplier`) |
| `role` | `receivable` or `advance` |
| `group_account_id` | FK `acc_accounts`, restrict on delete. Must be a level 3 group; asset for receivable, liability for advance |
| `next_serial` | unsigned integer, default 1 (widened from smallint by migration `2026_11_24_150708`). The next number to issue. Set to 1 when the head is created or its group changes; never typed by a user |
| `is_active` | boolean |

Unique on `(company_id, party_type, role)`.

New table `acc_party_ledgers` (link):

| Column | Notes |
|---|---|
| `company_id`, `party_type`, `party_id`, `role` | identifies the customer and role |
| `account_id` | FK `acc_accounts`, restrict on delete |

Unique on `(company_id, party_type, party_id, role)` and on `account_id`.

Since 2026-11-25 `acc_transaction_mappings` also stores which kind of head each side means, because heads can share a group ([007](007-accounting-branch-wip-parking-ledgers.md) section 9). A rule stores the control group's id in `debit_account_id` or `credit_account_id`. The existing restrict-on-delete foreign key then stops anyone deleting a group that rules use.

## 5. Services and triggers

`PartyLedgerService` (in `app/Services/Accounting`):

- `ensure(party, role)`: idempotent. Inside a transaction, lock the head row, take `next_serial`, skip any code that already exists, create the account, write the link, increment the counter. There is no upper limit: after `9999` the serial goes on as `10000`, `10001` ... and the code gets longer (`01020410000`).
- `ensureAll(party)`: both roles in one transaction so the two serials stay in step.
- `rename(party)`: updates both ledger names when the customer name changes.
- `retire(party)`: on customer delete, delete the ledgers if they have no voucher lines, otherwise deactivate them. `acc_voucher_lines.account_id` is restrict on delete, so lines are never orphaned.
- `syncAll(company, dryRun)`: backfill. Customers in id ascending order, so the oldest customer gets `0001` in both groups. Re-running never duplicates.

### Numbering rules (decided 2026-11-24)

These rules apply to every party ledger created by the observer, the sync button, the artisan command and posting. They live in `PartyLedgerService::ensure`, `nextCode` and `lastSerial`.

1. **Does the party already have this ledger?** Check the link table first. If it has one, use it and create nothing. Names are never matched, because they are not unique.
2. **Read the last serial under the group**, whoever made the ledger (this code, a hand entry, an import). It is the highest number after the group prefix among the accounts directly under the group, including deactivated ones. A leftover `…0000` ledger counts as 0.
3. **Next serial = last serial + 1**, but never lower than the head's counter (`next_serial`). The counter only goes up, so a number freed by a deleted customer is not given to someone else. The check runs on every create, not once at setup.
4. **Does the code already exist?** Before the code is used, check that no account has it (in any group). If one does, take the next serial and check again.
5. **The serial has no upper limit:** padded to 4 digits (`0001`), then `10000`, `10001` ... and the code gets longer.
6. Rules 2 to 5 run inside the head row lock and inside the same transaction as the insert, so two customers created at the same moment cannot get the same code. If one of the two roles fails, both ledgers roll back.

Each role has its own last serial, so the two ledgers of one customer can end up with different numbers (for example `0102040051` and `0201060001`) when one group has hand-made ledgers. The link table is the record of which ledger belongs to which customer.

Triggers:

- `ChevronCustomerObserver` (registered in `AppServiceProvider`): created -> `ensureAll`; updated -> `rename` when the name changed, then `ensureAll` (creates a ledger the customer is missing, does nothing otherwise); deleted -> `retire`. On create it first sets up any missing group from the suggested one (decision 10); on update and in posting it does nothing when the heads are not configured or not active.
- `PostingService::post()` calls `ensureAll` for the entry's customer before resolving. `describe()` is the read-only list view and never creates ledgers.
- Artisan: `php artisan accounting:sync-party-ledgers {company} --dry-run`.

## 6. Resolver and mapping validation

- `MappingResolver`: when a mapped account `is_group`, replace it with the customer's ledger from `acc_party_ledgers`. Resolve both sides first, then apply the negative-amount side swap. Preload the link table once per resolver instance, not per entry. If the customer has no ledger, the part is reported as unmapped with the message "Customer X has no ledger".
- `StoreMappingRequest` and `UpdateMappingRequest`: replace `exists ... is_group = 0` with a rule that accepts a ledger, or a group registered as an active control head for the rule's company. The two sides must differ in account or in kind of head (replaces `different:debit_account_id`, [007](007-accounting-branch-wip-parking-ledgers.md) section 9).
- `AccountController::ledgers` (picker endpoint): accept a `company` parameter and return the company's control heads first, flagged per party, labelled "Per customer (auto) - Accounts Receivable".

## 7. Chevron source changes

Part names follow plan 003.

- `MoneyReceiptSource`: split `received` into `received_bill` (match: bank account; Cr A/R), `received_advance` (match: bank account; Cr Advance) and `advance_adjust` (Dr Advance, Cr A/R). The choice follows `receipt_type` (`Advance` or `Bill`) and the item `payment_type` (`Advance Adjustment` rows have a null `account_id`). No mappings exist, so renaming the part is safe.
- `BillSource`: add an `advance_adjust` part from the bill's `advance_amount` (Dr Advance, Cr A/R).
- `BillSource` customer lookup: the query selects `j.customer_id`, which overrides the bill's own `b.customer_id` (column added 2026-11-19). Prefer `b.customer_id`, fall back to the job's.

## 8. UI (Bootstrap 5, jQuery, Select2, SweetAlert2; ui-ux-pro-max guidance)

Customer ledger heads card, top of the Chevron tab on the Transaction Mapping page, one row per role:

- Group picker (Select2), filtered to level 3 groups; asset groups for receivable, liability groups for advance.
- Prefix: the group code, shown as plain read-only text (`020106`). Not an input.
- Serial: plain read-only text, "Starts at `0001`, then +1 for each customer" (after ledgers exist: "Next is ..."). Not an input.
- Live preview: the first (or next) ledger code, then the rollover shown with full codes only, never a bare serial: "after `0201069999` it continues `02010610000`, `02010610001` …".
- The group picker locks once ledgers exist, with a text note saying why.
- Status line: "406 customers - 0 ledgers - 406 missing".
- Save button. Visible labels, helper text, errors next to the field, focus returns to the trigger after a modal closes.

Bulk "Create ledgers for existing customers" button, preview and progress modal: **removed 2026-11-24** (decision 9). The 406 existing Chevron customers were backfilled once with it before it was removed.

### Ledger preview page (changed 2026-11-24: a separate page, not a dialog; ui-ux-pro-max guidance)

A dialog was built first and rejected: a list of hundreds of rows needs room, a URL that can be bookmarked or shared, and the browser's back button. The same read-only list is now its own page.

- **URL:** `GET admin/accounting/party-ledgers?company=chevron-lines&role=receivable` (route `admin.accounting.party-ledgers.index`). Both parameters are optional on the page and default to the first enabled company and the `receivable` role. Permission `admin.accounting.mapping.list`.
- **One action, two answers** (the project's index pattern): a normal request returns the page, an ajax or JSON request returns the DataTables data.
- **Entry point:** a "View ledgers" link (not a button that opens something) in each role card on the Transaction Mapping page, with the ledger count in its accessible label.
- **Header:** page title "Customer ledgers", the company name, and a "Back to Transaction Mapping" link.
- **Role switch:** `nav-pills` made of real links (`?role=...`), the current one marked `aria-current="page"`, each showing its count. Switching reloads the page, so the URL always matches what is on screen.
- **Summary strip:** the group (`010204 – Accounts Receivable`), the number of ledgers, the number of customers, and the next code that will be issued.
- **Table:** server-side DataTables. Columns `#`, `Code` (monospace), `Ledger name`, `Customer ID` (such as `CUS-000012`), `Status` (text plus icon, never colour alone). Default order by code in number order. Page length 25 (menu 25, 50, 100). The DataTables search box has a visible label and matches code, name and customer id.
- **States:** loading shows the processing indicator; an empty list says "No ledgers yet. They are created when a customer is added."; no match says "No ledger matches your search. Try the code or the customer name."; a role whose group is not set shows a message with a link to Transaction Mapping instead of an empty table.
- **Layout:** the table sits in `table-responsive` so a narrow screen scrolls the table, not the page.
- **No actions:** the list is read-only. Renaming and removing ledgers stay in the chart of accounts and follow the customer.
- **Card text:** the status line still shows how many customers have no ledger. When the number is above 0, the card says they get one when the customer is next saved or a document is posted.

Backend: `PartyLedgerController` (`app/Http/Controllers/Admin/Accounting`) with `PartyLedgersRequest`. The earlier route `GET mappings/party-ledgers` and `MappingController::partyLedgers` are deleted, as are the `sync` route, `SyncPartyLedgersRequest` and the controller action.

### Customer preview from the ledger page (change request 2026-11-24; ui-ux-pro-max guidance)

Each row of the ledger table gets a "View" button that shows the customer behind the ledger, so the admin can check who a ledger belongs to without leaving the list.

- **Pattern:** a slide-over panel from the right (Bootstrap offcanvas), not a dialog and not another page. The list, its search text, page and sort stay exactly where they were (details on demand). A dialog was rejected for the ledger list itself; for a one-customer look-up a side panel keeps the list in view.
- **Entry point:** a real `<button>` with an eye icon and the word "View" in a last `Customer` column. Its accessible label names the customer (`View customer ABC Traders`).
- **Panel header:** the customer name, the customer ID (`CUS-000001`) and an Active or Inactive badge (text plus icon).
- **Panel body, in sections:** Contact (owner, contact person, phone, mobile, fax, email, sales person), Address (address, city, district, division, region, country, postal code), Tax and identity (identity type and number, VAT ID, tax scope), Credit and payment (branch, pay type, credit limit, limit days, maturity days, security deposit, advance balance, discount, commission), and Accounts (the customer's Accounts Receivable and Advance ledgers with code, name and status).
- **States:** loading shows a spinner with a status message; an error shows the message with a "Try again" button; a customer that no longer exists (ledger kept because it has entries) shows an explanatory note and still lists the ledgers; an empty value shows a dash.
- **Behaviour:** Escape or the close button closes it; focus is trapped inside while open and goes back to the row's button on close; long values wrap and never overflow the panel; on a narrow screen the panel takes the full width.
- **Data:** `GET admin/accounting/party-ledgers/{ledger}/customer` returns JSON built from an allow-list of fields. It never returns `portal_password` or any other secret. Values are written into the page as text, never as HTML.
- **Permission:** `admin.accounting.mapping.list` and `cnf.customer.list` (the Customers module's own permission). A user without the second one gets no button and no data, so the preview cannot show customer details they could not open in Customers.
- **Scope:** Chevron Lines only for now; the profile is built by `PartyProfile`, one method per company, so another company's customers are added there.

### Suggested groups on the customer card (change request 2026-11-24; ui-ux-pro-max guidance)

The customer card behaves like the fund card when no group is saved: each role's picker is preselected with the suggested group (`010204`, `020106`) and marked with the badge "Suggested, not saved yet" (text and icon, never colour alone). The prefix and the first ledger code in the preview follow it. Nothing is saved until the admin clicks Save heads, or until the first customer is created. The intro text says new customers get their ledgers automatically and that the suggested groups are used when none is saved. The ui-ux-pro-max search for "prefilled suggested default value" returned no matching guideline (off-topic rows), so the built-in rules apply: visible labels, helper text, no information by colour alone.

### Compact setup card (change request 2026-11-24; ui-ux-pro-max guidance)

The setup card was trimmed to what an admin acts on (progressive disclosure, no repeated facts). Per role: the role name with its Debit or Credit badge, a "Locked" marker with a lock icon once the group is locked, the Group picker, one line with the first or next ledger code, and a "View ledgers" button with the ledger count. Removed: the Prefix row and the Serial row (the picker already shows the group code and the serial is never an input), the rollover sentence ("after ... it continues"), the long intro, the lock sentence (now the marker, with the reason as its tooltip), "N ledgers created" (now the badge on the button), and the footer status lines. The header keeps one status: "407 customers · 0 ledgers missing", with the plural handled. The intro is one sentence on where to use "Per customer (auto)".

Rule modal and table:

- The Dr and Cr pickers show the control heads pinned at the top as "Per customer (auto)". Helper text under the field: "Posts to each customer's own ledger".
- Table rows show a "Per customer" badge with an icon, so the meaning is not carried by colour alone.
- If heads are not configured, an alert on the page tells the admin and points to the card.

Routes (admin accounting prefix): `POST mappings/party-heads` (save) and `GET party-ledgers` (the ledger page and its table data).

## 9. Progress checklist (PHPUnit feature tests)

Tick a box only when the work is done and its tests pass.

### Phase 1 - data, service, triggers

- [x] Migration: `acc_party_control_heads` and `acc_party_ledgers`
- [x] Models `AccPartyControlHead` and `AccPartyLedger`
- [x] `PartyLedgerService`: ensure, ensureAll, rename, retire, sync
- [x] `ChevronCustomerObserver`, registered in `AppServiceProvider`
- [x] Artisan command `accounting:sync-party-ledgers`
- [x] Removed the two unused legacy shared ledgers `0102040000` and `0201060000` from the real chart (checked: no entries, rules, links or children)
- [x] Numbering rules 1 to 6 (section 5) in `PartyLedgerService`, with tests: last serial + 1 on every create, deleted number not reused, long and deactivated codes counted, code taken outside the group skipped, existing party ledger reused
- [x] Tests: idempotent create, serial starts at `0001`, numbering continues past 9999, rename, retire (delete versus deactivate), existing code skipped, both roles in step, one failing role rolls both back

### Phase 2 - mapping page card

- [x] Routes, `MappingController` save and sync endpoints, form requests
- [x] Card UI: group picker, prefix and serial shown as fixed read-only text (no inputs), live preview, status line
- [x] ~~Sync preview modal and chunked progress bar~~ removed in phase 6 (decision 9)
- [x] Tests: wrong group level or type rejected, serial cannot be set from the request, group locked after ledgers exist, dry run, chunked sync, permissions

### Phase 3 - resolver and mapping validation

- [x] `MappingResolver` swaps a control group for the customer's ledger (before the negative-amount swap)
- [x] Mapping request validation accepts a ledger or a registered control group
- [x] Ledger picker endpoint returns the company's control heads first
- [ ] Rule modal option "Per customer (auto)" and table badge (code written, picker endpoint tested; not yet checked in a browser)
- [x] `PostingService::post()` ensures the customer's ledgers; unmapped message names the customer
- [x] Tests: per-customer line on both sides, negative amount, missing ledger reported as unmapped, group rejected unless registered

### Phase 4 - Chevron sources

- [x] `MoneyReceiptSource` split: `received_bill`, `received_advance`, `advance_adjust`
- [x] `BillSource` `advance_adjust` part
- [x] `BillSource` customer from `b.customer_id`, then job
- [x] Tests: advance receipt, bill receipt, advance adjustment, bill with advance applied

### Phase 6 - no bulk button, ledger preview modal

- [x] Plan written and reviewed (this section, `caveman-review` and `ui-ux-pro-max` passes)
- [x] Remove the "Create ledgers for existing customers" button, the sync modal and its script from the card
- [x] Remove `POST mappings/party-heads/sync`, `syncPartyLedgers`, `SyncPartyLedgersRequest` and their endpoint tests (service `sync`, `preview` and the artisan command stay)
- [x] ~~`GET mappings/party-ledgers`: server-side list of a role's ledgers~~ moved to `GET party-ledgers` in phase 7
- [x] ~~"View ledgers" button in each role card and the preview modal~~ replaced by a separate page in phase 7 (a dialog was rejected)
- [x] Card text for customers without a ledger (no button); saving a customer creates its missing ledgers
- [x] Tests: list rows and fields, search by code, name and customer id, long-code order, role and company checks, permission, inactive status, page renders the button and not the old one, saving a customer creates missing ledgers
- [x] ~~Browser check of the modal~~ no longer needed: the modal is gone (see phase 7)

### Phase 7 - ledger preview as a separate page (change request 2026-11-24)

- [x] Plan updated: section 8 rewritten, phase 6 modal items marked replaced, this phase added
- [x] `PartyLedgerController`: `GET accounting/party-ledgers` returns the page, or the DataTables data for an ajax or JSON request; `PartyLedgersRequest` made optional for the page (defaults company and role)
- [x] Old route `mappings/party-ledgers` and `MappingController::partyLedgers` removed
- [x] Page view: header with back link, role links with counts, summary strip, table with search, paging and the three states
- [x] Role not configured: message with a link to Transaction Mapping instead of an empty table
- [x] Card: "View ledgers" is a link to the page; the modal and its script are removed
- [x] Tests: page renders for each role and with defaults, link and counts, group-not-set message, data endpoint still correct, old route gone, permission, unknown company or role
- [ ] Checked in a browser: link opens the page, role links switch, search, paging and sorting work, back link works, narrow screen scrolls the table only (both page scripts pass a Node syntax check and the list query was run on the real MySQL data; nobody has clicked through it yet)

### Phase 8 - chart import must not bring the shared ledger back (found 2026-11-24)

The chart importer merges every row under a party group (`010204`, `020106`, `020101`) into one `…0000` control ledger. Re-importing the chart file would therefore recreate `0102040000` and `0201060000`, which were removed on purpose. Earlier advice here to "take those two rows out of the Excel file" was wrong: the merge ignores the individual rows and builds the `…0000` ledger from the group itself.

- [x] `ChartOfAccountImporter`: skip the merged ledger for a group that is an active party control head (customers have their own ledgers); groups without a head, such as suppliers, behave as before
- [x] Test: after the heads exist and `0102040000` is gone, a preview and a re-import do not create it again, and the supplier control ledger is still created
- [x] Decision 8 corrected

### Phase 9 - customer preview from the ledger page (change request 2026-11-24)

- [x] Plan written and reviewed (this section, `caveman-review` and `ui-ux-pro-max` passes)
- [x] `PartyProfile` service: allow-listed Chevron customer profile in sections, no secrets
- [x] `GET party-ledgers/{ledger}/customer` + `PartyLedgerCustomerRequest` (permission check); 404 for a ledger that is not a customer ledger of an enabled company; handles a customer that no longer exists
- [x] Ledger table: `Customer` column with the View button, only for users who may open customers
- [x] Slide-over panel with header, sections, accounts list, loading, error with retry, missing-customer note
- [x] Focus returns to the row's button on close; text-only rendering of every value
- [x] Tests: allow-listed fields, no `portal_password`, both ledgers listed, missing customer, wrong permission (admin user without `cnf.customer.list`), unknown or non-customer ledger, column hidden without the permission
- [ ] Checked in a browser: button opens the panel, sections show, retry works, Escape closes, focus returns, list state unchanged, narrow screen (the page script passes a Node syntax check and the profile was built from a real customer on MySQL; nobody has clicked through it yet)

### Phase 10 - a new customer always gets their ledgers (change request 2026-11-24)

- [x] Checked: all six `ChevronCustomer::create` paths fire the observer (customer form, customer import, four job-expense imports); no `insert()` or `DB::table` bypass found
- [x] `suggested_code` on `AccPartyControlHead::ROLES`; `PartyLedgerService::setUpHead` generalised from the fund version; `ensureAll(..., setUpHeads: true)`
- [x] `ChevronCustomerObserver::created` sets up missing groups, then creates the ledgers
- [x] Customer card: suggested groups preselected and badged; intro text corrected
- [x] Tests: customer created with no groups gets both groups and both ledgers; one saved group and one missing; saved group never replaced; deactivated group not switched on; suggested group taken or missing leaves that role alone; update does not set up groups; failure never blocks the customer; page shows the suggestion
- [x] Plan 006 and this plan updated, README row updated
- [x] Existing tests that made a customer before the groups now use `chevronCustomerWithoutLedger()`; the "nothing is created when no head is set" test now covers `ensureAll` without set-up (`PartyLedgerServiceTest`)
- [x] Accounting folder and `Chevron/MoneyReceiptTest` green (288 tests); pint clean
- [ ] Browser check: the customer card with suggested groups (no groups saved), and creating a customer in the real form

### Phase 11 - compact setup card (change request 2026-11-24)

- [x] Card shows group, first or next code, ledger count and link, lock marker; header status only; one-line intro
- [x] Prefix and serial rows, rollover text, lock sentence and footer lines removed; script preview simplified
- [x] Tests adjusted (text no longer shown) and green with the Accounting folder (288 tests)
- [ ] Browser check of the compact card

### Phase 5 - rollout

- [x] Run the migration on the real database
- [x] Set the heads on the mapping page (`010204`, `020106`); the serial starts at `0001` by itself (done by the admin on the page)
- [x] Backfill the 406 existing customers (done once with the button, 406 ledgers per group, `…0001` to `…0406`)
- [x] `vendor/bin/pint --dirty --format agent` clean and targeted tests green
- [x] Tick plan 003 section 6 items 1 and 2 as done
- [ ] Set this plan's status to `Implemented` and update the index

## 10. Risks (caveman-review pass)

- Phase 9 review: the customer row holds `portal_password` (hashed). The payload is built from an allow-list of named fields, never from `toArray()`.
- Phase 9 review: a ledger id in the URL could point at a supplier or another company's ledger. The endpoint checks `party_type = customer` and that the company is enabled, and answers 404 otherwise.
- Phase 9 review: a customer can be deleted while its ledger is kept (it has entries). The endpoint answers with a `missing` flag instead of failing.
- Phase 9 review: customer details are shown in an accounting page. The extra `cnf.customer.list` check keeps the Customers module's access rule in force.
- Phase 9 review: values like an address can contain `<` or quotes. The panel writes them with `.text()`, never `.html()`.
- Phase 6 review: with no bulk button, a customer created before the heads existed would stay without a ledger until posting. Fixed by creating missing ledgers on customer save.
- Phase 6 review: Yajra search and order on `name` or `code` is ambiguous once the customer table is joined (both tables have `name`). Every column gets its own `filterColumn` and `orderColumn` against `acc_accounts`.
- Phase 6 review: code order uses `LENGTH(code), code`, so `10000` sorts after `9999`.
- `AccAccount::nextChildCode` (lines 55-69): max-plus-1 races under concurrent creates and can reuse a number. Replaced for party ledgers by the locked counter. It still caps manual ledgers at 10 digits, so do not create ledgers by hand under a party group.
- Typed full code: could fall outside its group and break code-prefix roll-ups such as trial balance by level. Derive the prefix from the group.
- `MappingResolver` lines 37-40: the negative-amount swap runs on account objects. Resolve party ledgers before the swap.
- `MoneyReceiptSource` line 35: an Advance receipt would credit A/R until the split is done.
- `BillSource` line 47: wrong customer for bills without a job.
- The chart is shared by three companies. If Freights and Trading customers later use the same groups, they share one serial counter per group. Give each company its own level 3 group at that point if separate number ranges are wanted.
- Decided 2026-11-24: the serial never stops at `9999`. Codes past that point are 11 digits or longer, which breaks the chart's 10-digit ledger standard on purpose. Handled: `ReportService::trialBalance` keeps the full ledger code and sorts the serial numerically (before this, an 11-digit code was cut to 10 characters and merged into another ledger's row). Not handled, cosmetic only: plain `ORDER BY code` lists (chart of accounts, pickers) sort `10000` between `1000` and `1001`. Chart import still expects 10-digit ledger codes for the rows in the Excel file, which is unaffected because party ledgers are never in it, and it no longer recreates the shared `…0000` ledger of a group with own customer ledgers (phase 8).
- `ChartOfAccountImporter` never deletes accounts, so customer ledgers survive a chart re-import.
- Account picker output can be ambiguous (same customer name under two groups). Show the parent group name beside the code.

- Phase 10 review: with no group saved, `ensureAll` returned nothing, so a customer created before the groups were saved had no ledger until the next save or posting. Fixed by setting up the suggested groups on create.
- Phase 10 review: with only one role saved, the other role's ledger was silently missing. Each missing role is set up on its own.
- Phase 10 review: the suggested group could already belong to another head (for example a fund group). It is skipped, and that role stays unset. Superseded 2026-11-25: the group is now shared ([007](007-accounting-branch-wip-parking-ledgers.md) section 9).
- Phase 10 review: ledger creation still only logs a failure (decision 7). The card's "ledgers missing" status line is how an admin sees it.
- Phase 10 review: two customers created at the same moment, with no group saved, can both try to create the same head. The unique key `(company_id, party_type, role)` lets one win; the other is logged and its customer has no ledger until the next save or a posting. Rare (only until the first group exists), accepted.
- Phase 10 review: imports create many customers in one request. The setup check only runs while a role has no head, so it costs one query per customer until the groups exist.

## 11. Defaults used, change only if wrong

1. Chevron uses the existing groups `010204` and `020106`.
2. Old shared ledgers are removed (changed on 2026-11-24, see decision 8).
3. An inactive customer keeps their ledger active, because their receivable can still be open.
4. Ledger name is the customer name only; the code carries uniqueness.

## 12. Out of scope

- Freights and Trading customers (design allows it: `party_type` and company are already on the head).
- Supplier ledgers (same design, later).
- Everything else in plan 003 (WIP, cost transfer, job dimension, ageing).
