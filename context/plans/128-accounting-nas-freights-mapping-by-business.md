# NAS Freights account mapping: Transport, Import and Export tabs

- **Status:** Built and tested 2026-12-30 (phases 0 to 8), both local migrations ran the same day
- **Date:** 2026-12-29
- **Module:** Accounting (NAS Freights)
- **Related:** [004](004-accounting-customer-party-ledgers.md) (customer ledgers), [007](007-accounting-branch-wip-parking-ledgers.md) (branch parking), [008](008-accounting-job-cost-ledger-heads.md) and [012](012-accounting-sales-ledger-head-bill-voucher.md) (company ledgers), [020](020-accounting-mapping-hide-cnf-posting-rules.md) (C&F rule sections), [031](031-admin-role-permissions-by-business.md) (same three tabs on the role form), [050](050-nas-freights-customer-business-type.md) (customer business type), [071](071-accounting-central-fund-table.md) (Common Setup)

## 1. Request

On Admin, Accounts, Transaction Mapping, NAS Freights gets the same account mapping as Chevron. NAS Freights has three businesses, Transport, Import and Export. Each gets its own tab, and all three have the same configuration.

Added 2026-12-29, after the plan was approved: posting rules do not belong on the NAS Freights mapping, because the Chevron tab has none. Take them off.

Added 2026-12-30, after phase 7: the Company ledger heads card of NAS Freights looks different from the Chevron one. Make it follow the Chevron card (phase 8).

## 2. Today

| Tab | Ledger head cards | Posting rules |
|---|---|---|
| Common Setup | Cash and Bank funds of all companies | none |
| Chevron | Customer, Branch parking, Company | hidden, because Chevron posts from its own lists |
| NAS Freights | **none** | 7 documents of three businesses in one long list |

The local database holds no posting rule, so taking the sections off the NAS Freights tab hides nothing that works.

## 3. Result

```
Transaction Mapping
[ Common Setup ] [ Chevron ] [ NAS Freights ] [ NAS Trading ]
+----------------------------------------------------------------------+
|  ( Transport )  ( Import )  ( Export )                               |
|                                                                      |
|  Ledger heads                                                        |
|  | Customer ledger heads           6 customers, 4 ledgers missing |  |
|  |   Accounts Receivable 010204      Advance Receipts 020106      |  |
|  |   [Save heads]  [Apply to customers]                           |  |
|  | Branch parking ledger head      2 branches                     |  |
|  |   Head Office   Job In Work in Process Parking_Head Office_Import |
|  | Company ledger heads                                           |  |
|  |   Work in Process, COSS Receiptable, COSS Non_Receiptable      |  |
|  |   Sales, VAT Payable                                           |  |
+----------------------------------------------------------------------+
```

Each tab holds the same three cards as the Chevron tab and nothing else. Common Setup, Chevron and NAS Trading keep what they show today. NAS Trading keeps its posting rules, because its tab holds nothing else.

## 4. Decisions (confirmed 2026-12-29)

| # | Decision | Why |
|---|---|---|
| D1 | The three tabs sit **inside** the NAS Freights tab | Same as the role form. A business added later gets its tab by itself |
| D2 | Every business has its own heads and its own ledgers | One customer can work in two businesses. Renata PLC (Mirpur) has 304 Transport, 1 Import and 100 Export jobs |
| D3 | A tab counts the customers of its business type. An old customer without a type counts where it has jobs, bills or RFQs | 85 of 87 customers have no type yet. Giving every one of them ledgers in all three tabs would make hundreds of empty ledgers |
| D4 | Ledger names end with the business: `Sales A/c_Import`, `Renata PLC_Export`, `Job In Work in Process Parking_Chittagong_Transport` | The chart already names Import and Export ledgers this way |
| D5 | A ledger that is already in the chart is used, not created again. Company ledgers by exact name, as the Chevron card does. Customers when exactly one free ledger in the group has the customer's name and the business ending; capitals, punctuation, Ltd / Limited and Co / Company are ignored | Each of the two groups holds 43 free Import and Export customer ledgers. Without this, "Apply to customers" makes doubles. Chevron keeps its rule: names are never matched. A ledger that came from the chart is only unlinked when its customer goes, never deleted |
| D6 | Each business has its own VAT Payable ledger | One ledger can belong to one setup only. Another ledger can be picked on the card |
| D7 | Posting rules are taken off the NAS Freights tab (asked 2026-12-29) | Same way as the Chevron sections in plan 020: a section comes back only while it has a saved rule, because a rule that still works must stay visible |
| D8 | After a save the page opens on the same tab again, for every company | Today every save goes back to Common Setup. With a second tab row that would cost two clicks each time |
| D9 | Approved 2026-12-30. Every head on the Company ledger card shows one filled Ledger field, on every tab. A ledger the chart does not have yet is shown there as a suggestion and created by Save heads, under the standard group of its head | It is one card for all companies. Chevron's ledgers were in the chart, so its card is filled. Transport has none in the chart, so today its card shows an empty field and asks for a group |

## 5. Confirmed 2026-12-29

**Q1. Five customers whose name differs from the chart.** They are linked by a migration.

| Tab | Customer | Chart ledger (receivable / advance) |
|---|---|---|
| Transport | Alpha Logistics Ltd. (CUS-000084) | `0102040416` / `0201060416` ALPHA LOGISTICS LTD. (no business ending) |
| Import | PADMA LAMITUBE LIMITED (CUS-000092) | `0102040383` / `0201060382` PADMA LAMI TUBE LTD. |
| Import | Renata PLC (Mirpur) (CUS-0000064) | `0102040381` / `0201060380` RENATA PLC., Mirpur address |
| Export | ADVANCED CHENICAL INDUSTRIES LTD (CUS-000090) | `0102040428` / `0201060428` ADVANCED CHEMICAL INDUSTRIES LTD. |
| Export | Square pharmaceuticals Limited (CUS-0000046) | `0102040402` / `0201060401` SQUARE PHARMACEUTICAL |

**Q2. Name ending for Transport.** The chart has no Transport ledgers. New ones end with `_Transport`.

**Q3. Three `_Export` ledgers belong to Chevron customers:** ESKAYEF PHARMACEUTICALS, INCEPTA and ZISKA. They are NAS Freights export customers too. Chevron keeps them and NAS Freights gets new ones.

**Q4. One Renata export ledger, two customers.** `Renata PLC` (32 export jobs) and `Renata PLC (Mirpur)` (100 export jobs). `0102040387` / `0201060436` go to `Renata PLC` by name, and Mirpur gets new ones.

## 6. What the first save does with today's data

The new code creates no ledger for today's customers by itself. Each card creates its ledgers when it is saved, and customer ledgers when "Apply to customers" is pressed. Counts are from the local database, with the defaults above. A trial on a private copy of it on 2026-12-30 gave exactly these numbers.

| | Transport | Import | Export |
|---|---|---|---|
| Customers | 11 | 6 | 13 |
| Customer ledgers used from the chart | 2 | 8 | 12 |
| Customer ledgers created | 20 | 4 | 14 |
| Branch parking ledgers created | 2 | 2 | 2 |
| Company ledgers used from the chart | 0 | 3 (Sales, two COSS) | 3 (Sales, two COSS) |
| Company ledgers created | 5 | 2 (Work in Process, VAT) | 2 (Work in Process, VAT) |

62 customers have no type and no records. They get ledgers when their type is set. Once one has a job, bill or RFQ, that tab counts it and "Apply to customers" gives it its ledgers.

## 7. Review of the current code

Fixed in this plan:

- `PartyLedgerService.php:L32-41`: 🔴 bug: NAS Freights has only funds enabled, so no card shows. Enable customer, branch and job cost.
- `2026_11_24_142856_create_acc_party_ledgers_tables.php:L26,L38`: 🔴 bug: unique keys have no business. Three tabs would overwrite one setup. Add `business_type` to both tables and both keys.
- `MappingController.php:L144-152`, `AccountController.php:L234-286`, `MappingResolver.php:L241-258`: 🔴 bug: a rule cannot say which business it means, so a "Per customer (auto)" rule could post an Import bill to the Export ledger. Keep the heads of a business out of posting rules.
- `PartyLedgerService.php:L581-600`: 🔴 bug: saving a business card would move the rules of every company on the old group. A business card moves no rules.
- `JobCostLedgerService.php:L305-310`: 🟡 risk: a ledger held by another business counts as own, and the save ends in a database error. Compare the business too.
- `PartyLedgerService.php:L430,L445,L657`: 🟡 risk: branches are always read from `ChevronBranch`. Read the company's own branch table.
- `PartyLedgerController.php:L81-87`: 🟡 risk: the ledger list would mix the three businesses. Add the business filter.
- `PartyProfile.php:L22-25`: 🟡 risk: the customer panel would say a NAS Freights customer "no longer exists". Add its profile, field by field, so `portal_password` never leaves the server.
- `PartyLedgerCustomerRequest.php:L15`: 🟡 risk: checks the Chevron customer permission only. Use `freight.customer.list` for NAS Freights.
- `party-heads.blade.php:L68`, `job-cost-heads.blade.php:L38-39`: 🟡 risk: element ids would repeat in three tabs, so a label would point at the wrong field. Add the business.
- `party-heads.blade.php:L36-56`, `job-cost-heads.blade.php:L16-26`: 🔵 nit: the texts speak of posting from the bill, receipt and expense lists, which NAS Freights does not have. Use shorter texts there.
- `2026_12_27_011847_add_missing_ledgers_from_chart_workbook.php:L343`: 🟡 risk: adds Chevron customers through the ledger service, before the new column exists. The services name the column only for a company that is split into businesses, so Chevron, NAS Trading and the funds work without it.

Seen, not changed:

- Without posting rules, a NAS Freights document on Voucher Posting stays "Unmapped" and can only be posted with lines typed by hand, until NAS Freights gets its own list posting as Chevron has.
- Import and Export money receipts have no accounting document, so they cannot be posted yet.
- In the local database `acc_party_control_heads` has lost its foreign keys on company and group. The original migration creates them.
- `PostingService.php:L230`: the Voucher Posting list reads all Chevron expense heads again for every line without a rule, 645 times for one day. The list takes about 11 seconds for three days, with or without this plan.
- `SavePartyHeadsRequest::attributes()` has no name for the VAT Payable fields, so an error there shows the raw field name.

## 8. Design

### Data

| Table | Change |
|---|---|
| `acc_party_control_heads` | `business_type` string(20), default `''`; unique on company, party type, business, role |
| `acc_party_ledgers` | `business_type` string(20), default `''`; unique on company, party type, business, party, role |

- `''` means the company is not split: Chevron, NAS Trading and every fund. It is not NULL, because a unique key lets NULL repeat.
- The new key is made before the old one is dropped. The foreign key on `company_id` uses it.
- No saved row changes its meaning.

Two migrations, each safe to run twice:

1. `add_business_type_to_acc_party_tables`. Rolling it back removes the heads and links of the three businesses, because the old keys have no room for them. The ledgers stay in the chart.
2. `link_nas_freights_customers_to_chart_ledgers`: the confirmed rows of Q1. Customers are found by customer ID and name, ledgers by group and exact name, because an earlier migration may have given a ledger another code on another database. A missing customer or a ledger already in use is skipped.

### Services

- `PartyLedgerService::forBusiness()` and `JobCostLedgerService::forBusiness()` give a copy bound to one business. The business is added in one place, `scope()`. Chevron calls stay as they are.
- The list of businesses comes from `CustomerBusinessTypeEnum`. There is no second list.
- The name match of D5 gets its own small helper. `NasFreightsCustomer::normalizedName()` stays as it is, because the duplicate name check of the customer form uses it.
- The save requests and the activity log carry the business.

### Posting rules

The seven NAS Freights documents join the parked documents of plan 020, so the tab has no rule section. Rules can use fund heads and plain ledgers as before. They never offer, accept or resolve a head that belongs to a business.

### Screen

- Second tab row as pills with icon and text. The open one is marked by fill and `aria-selected`, never by colour alone. Arrow keys work and the focus ring stays visible.
- One partial draws the ledger head cards for Chevron and all three businesses, so the configuration cannot drift apart.
- The open tab is kept in the address, for example `#nas-freights-import`. It survives a save and can be bookmarked, and "Back to Transaction Mapping" returns to it.
- Phone width: pills wrap, and tables scroll inside their card.
- "View ledgers" opens the ledger list of that business. The list page gets the same three pills.
- No new page, menu item, permission or colour.

### Company ledger card (phase 8)

| | Today, ledger not in the chart | After phase 8 | Chevron, for comparison |
|---|---|---|---|
| Ledger field | empty | `0102100014 – Job In Work in Process_Transport` | `0102100010 – Job In Work in Process` |
| Group field | required | not shown | not shown |
| Badge | none | Suggested, not saved yet | Suggested, not saved yet |
| Text | Not in the chart. Saving creates `0102100014` | Not in the chart of accounts yet. Saving creates it. | Found in the chart of accounts. Saving attaches it. |
| After Save heads | Saved ledger. | Saved ledger. | Saved ledger. |

- The groups are the ones Chevron's ledgers are in: Work in Process `010210`, both COSS `050101`, Sales `040101`, VAT Payable `020107`. Nobody can put Work in Process into the Parking group `010223` by mistake any more.
- Another ledger can still be picked. The suggested one stays at the top of the list, as on the Branch parking card.
- When two heads of one group are new, their codes follow each other. They are counted again when one of the two heads gets another ledger.
- The group field shows only when the chart does not have the standard group. Without it the card could not be saved there.
- The card text says "and creates it when it does not" in place of "creates it under the group".
- What Save heads does stays the same: attach the ledger when the chart has it, create it when not. No migration.

What the cards suggest with today's data:

| Head | Transport | Import | Export |
|---|---|---|---|
| Work in Process | new | new | new |
| COSS Receiptable | new | `0501010018` | `0501010020` |
| COSS Non_Receiptable | new | `0501010019` | `0501010021` |
| Sales Accounts | new | `0401010006` | `0401010007` |
| VAT Payable | new | new | new |

### New customers and branches

As for Chevron. A new NAS Freights customer gets both ledgers of its business. A rename follows, setting a type moves it to that business, and a delete removes unused ledgers. A new branch gets one parking ledger per business once the head is saved. A failure is logged and never blocks the save.

## 9. Not included

- Posting rules for NAS Freights, and the split of its Job Expense document that they needed.
- Supplier and overseas agent ledgers. Chevron has no such card either.
- Posting of Import and Export money receipts.
- Posting vouchers from the NAS Freights bill, receipt and expense lists.
- NAS Trading.

## 10. Phases and progress checklist

### Phase 0: Preparation

- [x] Review of the mapping page, services, requests, documents, observers and tests
- [x] Read-only check of the local data and the chart
- [x] Screen design
- [x] D1 to D8 and Q1 to Q4 confirmed 2026-12-29: all defaults, all five rows of Q1
- [x] Plan changed 2026-12-29: posting rules leave the NAS Freights tab (D7)

### Phase 1: Database

- [x] Migration `add_business_type_to_acc_party_tables`
- [x] `business_type` fillable on `AccPartyControlHead` and `AccPartyLedger`
- [x] New migration and the NAS Freights customer, branch and job tables added to the accounting test base
- [x] Test: runs twice, rolls back, old rows keep `''`, the same role can be saved once per business and not twice

### Phase 2: Ledger services

- [x] `PartyLedgerService`: enable NAS Freights, `forBusiness()`, name ending, branch table per company
- [x] `NasFreightsCustomer`: scope for the customers of a business (D3)
- [x] Use a free chart ledger before creating one (D5)
- [x] A business card moves no posting rules
- [x] `JobCostLedgerService`: names with the ending, ledger held by another business refused with a message
- [x] `PartyHeadSaver`, `MappingController`, `SavePartyHeadsRequest`, `SyncPartyLedgersRequest`: `business` field, required for NAS Freights only
- [x] Activity log names the business
- [x] Test: each card saved per business, no effect on the other two or on Chevron
- [x] Test: customer counts per tab, "Apply to customers", chart ledger used, two equal names create a new one
- [x] Existing tests that use NAS Freights as "company without customer ledgers" use NAS Trading instead (`PartyLedgerSetupTest`, `FundLedgerSetupTest`, `JobCostLedgerHeadTest`)

### Phase 3: Posting rules off the NAS Freights tab

- [x] The seven NAS Freights documents join the parked documents of `MappingPageData`
- [x] Rule check, rule picker and `MappingResolver` leave out the heads of a business
- [x] Test: no rule section on the NAS Freights tab, a saved rule brings its section back, NAS Trading keeps its sections
- [x] Test: a rule cannot be saved on a business head, the picker does not list one, posting never uses one

### Phase 4: Screen

- [x] `MappingPageData`: one setup per company, three for NAS Freights
- [x] Partial for one tab body, used by every company
- [x] Transport, Import and Export pills inside the NAS Freights tab
- [x] Unique element ids, `business` in every save, NAS Freights card texts
- [x] Open tab kept in the address, also after a save
- [x] Ledger list: business pills, filter, NAS Freights customer panel and its permission
- [x] Test: each tab shows its three cards with its own heads and counts; Chevron tab unchanged
- [x] Test: ledger list per business, customer panel without `portal_password`, permission refused

### Phase 5: New customers and branches

- [x] `NasFreightsCustomerObserver` and `NasFreightsBranchObserver`
- [x] `accounting:sync-party-ledgers` gets `--business`
- [x] Test: create, rename, type set, type changed, delete, and a failure that does not block the save

### Phase 6: Existing chart ledgers

- [x] Migration `link_nas_freights_customers_to_chart_ledgers` with the confirmed rows of Q1
- [x] Test: links both ledgers, skips a missing customer and a taken ledger, runs twice, rolls back

### Phase 7: Verify

- [x] Tests, compared with a run before the change: all 705 accounting tests pass, and the other groups fail in the same places as before
- [x] Pint on the files of this plan
- [x] Review pass over the finished changes
- [x] Ask, then run the two migrations on the local database (run by hand 2026-12-30)
- [x] Screens checked in headless Chrome on a private copy of the local data: three tabs, desktop and phone width, save returns to the same tab, group change, ledger list, customer panel
- [x] A NAS Freights customer added, renamed, moved to another business and deleted on its own page; its ledgers followed each time
- [x] Voucher lines of every Chevron bill, receipt and expense and the Voucher Posting list of all companies, compared with the code before the change: no difference
- [x] Counts of section 6 checked on the same copy
- [x] Note in plan 004 that NAS Freights matches chart ledgers by name

### Phase 8: Company ledger card like Chevron

- [x] D9 approved 2026-12-30
- [x] `JobCostLedgerService::rows()`: name and code of the ledger that Save heads would create
- [x] `job-cost-heads.blade.php`: suggested ledger in the Ledger field, badge, group field only without the standard group, card text
- [x] `party-heads-script.blade.php`: suggested ledger stays in the list, codes counted again after a change, save request as before
- [x] Test: Transport shows all five heads filled and no group field; Import and Export show the chart ledgers and suggest the other two
- [x] Test: Save heads creates exactly the codes and names the card showed; the group field comes back without the standard group
- [x] Test: Chevron card shows the same ledgers as before
- [x] Two older tests expected no "Suggested" badge anywhere on the page; they now check the group cards only
- [x] All accounting tests (709 pass), Pint, and the four company cards checked in headless Chrome on a private copy of the local data
