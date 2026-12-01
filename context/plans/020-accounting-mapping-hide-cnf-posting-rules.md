# Transaction Mapping: remove the C&F posting rule sections — Plan

Status: In progress. Code, tests and local screen check done (phases 1 to 3). Open: server check and deploy (phase 4).
Date: 2026-12-01
Module: Accounting (Chevron Lines)

Related: `007-accounting-branch-wip-parking-ledgers.md`, `008-accounting-job-cost-ledger-heads.md`, `009-accounting-money-receipt-advance-voucher.md`, `010-accounting-job-expense-wip-voucher.md`, `013-accounting-bill-voucher-job-cost.md`.

## 1. Goal

Remove these four sections from Admin → Accounts → Transaction Mapping, because they are not needed for now:

| Section | Source key |
|---|---|
| C&F Operation — Bill | `chevron.bill` |
| C&F Operation — Job Expense | `chevron.job_expense` |
| C&F Operation — Job Cost Transfer | `chevron.job_cost_transfer` |
| C&F Operation — Money Receipt | `chevron.money_receipt` |

The ledger head cards on the same tab stay. The NAS Freights and NAS Trading sections stay.

"For now" means the sections are hidden, not deleted. The sources, routes, rule table, rule modal and posting logic stay as they are.

## 2. Decisions (recommended defaults)

1. Only the four C&F sections are hidden. The other companies are not touched.
2. Hide on the page only. Nothing is deleted from code or database.
3. A hidden section comes back if it already has a saved rule. A rule that still posts documents must never be invisible.
4. The Voucher Posting screen is not changed.
5. The help box about Debit and Credit rules moves into the posting rules block, so it shows only on tabs that have rule sections.

## 3. What stops being automatic

The posting rules are the only automatic proposal for the cases below. After this change they show as `Unmapped` on Voucher Posting, bulk posting skips them, and each one can still be posted by typing the lines in the review dialog.

| Case | Posting from its own list | After this change |
|---|---|---|
| Bill (not of type Advance) | Yes | Not affected |
| Job expense into Work in Process | Yes | Not affected |
| Advance money receipt | Yes | Not affected |
| Money receipt that is not an Advance (bill collection) | No | Typed lines only |
| Job expense cash side (branch parking against cash) | No | Typed lines only |
| Job Cost Transfer (cost left after the bill) | No | Typed lines only |

For a typed Job Cost Transfer, debit the two Cost of Service ledgers of the Company ledger heads card. A debit to any other ledger is not counted as cost already moved.

**Check this table before approving.** If any "Typed lines only" case is needed every day, keep that one section.

The open items "set the rules" in plans 007 and 008, and "cash side of Parking" in plan 010, are parked by this change.

## 4. Code review findings

Found by reading the code. None has been reproduced by a test.

- `app/Services/Accounting/MappingPageData.php:L73-77`: 🔴 risk: company tabs are built from the source list. Filtering `sources()` or `SourceRegistry` removes the whole Chevron tab, ledger head cards included. Filter only what the rule section loop reads.
- `app/Services/Accounting/Sources/SourceRegistry.php:L15-18`: 🔴 risk: removing the four classes also removes them from Voucher Posting and from voucher labels. Keep the registry as it is.
- `app/Services/Accounting/JobCostLedgerService.php:L289-296`: 🔴 risk: a saved rule locks a company ledger with "Change that rule first". A hidden section would make that impossible. Decision 3 covers this.
- `app/Services/Accounting/MoneyReceiptVoucherService.php:L33-35`: 🟡 risk: only Advance receipts post from the list. Other receipts depend on the rules (section 3).
- `resources/views/admin/accounting/mappings/index.blade.php:L87-90`: 🟡 risk: the "Step 2: Posting rules" heading would stay with nothing under it. Show it only when a section follows.
- `resources/views/admin/accounting/mappings/partials/party-heads.blade.php:L38-50`: 🟡 risk: help text says "In a rule, use Per ... (auto)", which points to a screen that is gone.
- `resources/views/admin/accounting/mappings/partials/job-cost-heads.blade.php:L16-21`: 🟡 risk: same, "lists in a rule" and "Neither needs a posting rule".
- `tests/Feature/Accounting/JobCostLedgerHeadTest.php:L328`: 🟡 risk: the test cuts the HTML at the text "Posting rules", which will not be there.

## 5. Screen changes

Chevron Lines tab:

| Now | After |
|---|---|
| "Step 1: Ledger heads. ... Set these first." | "Ledger heads. Where each kind of ledger lives in the chart of accounts." |
| Customer, Fund, Branch and Company cards | Same cards, without the sentences about rules |
| "Step 2: Posting rules" and four sections | Removed |

UI basis (`ui-ux-pro-max`, UX domain): do not leave an empty section behind (Empty States), and do not number a step when there is no next step (inferred from Progress Indicators). No new colours, classes or components.

NAS Freights and NAS Trading tabs look the same, except that the help box now sits under their "Posting rules" heading.

## 6. Implementation

### Phase 1: page data

`app/Services/Accounting/MappingPageData.php`: add the list and one new view variable. `sources` and `companies` stay unchanged, because the tabs and the rule modal use them.

```php
/** Documents whose posting rules are not used for now. A section still shows when it has a saved rule. */
private const PARKED_RULE_SOURCES = [
    ChevronBill::ACCOUNTING_SOURCE,
    ChevronJobExpense::POSTING_SOURCE,
    JobCostTransferSource::KEY,
    ChevronMoneyReceipt::ACCOUNTING_SOURCE,
];
```

```php
$mappings = $this->mappings();

'ruleSources' => $sources->reject(
    fn (array $source) => in_array($source['key'], self::PARKED_RULE_SOURCES, true) && ! $mappings->has($source['key'])
),
```

To bring a section back later, remove its line from the list.

### Phase 2: views

- `index.blade.php`: at the top of each tab set `$companyRuleSources = $ruleSources->where('company', $company->slug)`. Loop over it. Show the posting rules heading and help box only when it is not empty. Use the "Step 1" and "Step 2" wording only then.
- `party-heads.blade.php` and `job-cost-heads.blade.php`: show the sentences about rules only when `$companyRuleSources` is not empty.
- `party-heads-script.blade.php`: the inactive ledger warning says "nothing can be posted to it" instead of "rules cannot post to it".

### Phase 3: tests

New `tests/Feature/Accounting/MappingParkedRulesTest.php`:

- With the four C&F sources and no rules: the Chevron tab and its head cards show, no `data-source="chevron.…"` button, no "Posting rules" heading, no rule sentences on the cards.
- With one saved C&F rule: only that section shows, with its edit button.
- A NAS Freights section still shows without any rule.

Update `JobCostLedgerHeadTest.php:L328` to cut at another marker. Then run `php artisan test --compact tests/Feature/Accounting`, once before the change for a baseline and once after, and `vendor/bin/pint --dirty --format agent`.

### Phase 4: server

The local database has no C&F rules and no C&F vouchers. The server was not checked. Before deploying, run:

```sql
SELECT source_type, COUNT(*) FROM acc_transaction_mappings
WHERE source_type LIKE 'chevron.%' GROUP BY source_type;
```

If rows come back, those sections stay visible until their rules are deleted on the page. No migration or seeder is needed.

## Progress checklist

- [x] Decisions in section 2 and the table in section 3 confirmed
- [x] Baseline run of the Accounting tests (446 passed)
- [x] Phase 1: page data
- [x] Phase 2: views
- [x] Phase 3: tests and Pint (449 passed)
- [x] Browser check of all three tabs (headless screenshots of the page rendered from local data)
- [ ] Phase 4: server check and deploy

## Found while building

Voucher Posting still says "set up transaction mapping first" and "set up the mapping" for an unmapped C&F document, although its section is hidden. Left as it is (decision 4).
