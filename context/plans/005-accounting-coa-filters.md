# Chart of Accounts — complete filters and clear options

Status: In progress
Date: 2026-11-24
Module: accounting

Related: [004-accounting-customer-party-ledgers.md](004-accounting-customer-party-ledgers.md) added the party control flags (`party_type`) that one of the filters below uses.

Screen: `admin.accounting.accounts.index` (`AccountController::index`, `resources/views/admin/accounting/accounts/index.blade.php`).

The work ran in two phases on the same day. Phase 1 built single-select filters. Phase 2 is a revision after review: every filter is multi-select, every select is Select2, and the Level filter always shows ledgers. Sections 3 to 6 describe the target after phase 2.

## 1. Problem

The Chart of Accounts list only filtered by Type and Level. Users could not filter by status, normal balance (Dr/Cr), cash/bank or party control flags, or by "everything under this group". There was also no way to see which filters were active or to clear them in one step. The Code, Name and Parent header inputs also filter the table, but they scroll out of sight and have to be emptied by hand.

## 2. Findings on the original code

| Where | Problem | Fix |
|---|---|---|
| `AccountController.php` index, `type` and `level` | Filter values were not validated. `IndexAccountRequest::rules()` was empty. | Validate in the form request. |
| `index.blade.php`, Level column (`name: 'level'`) | The query joins `acc_accounts as parents`, which also has a `level` column. Sorting by Level may produce an ambiguous `ORDER BY`. | Add `orderColumn('level_name', 'acc_accounts.level $1')` and cover it with a test. |
| `index.blade.php`, filter selects | They only had `aria-label`. After choosing "Asset" nothing said it was a Type filter. | Visible labels above each control. |
| `index.blade.php`, filter state | Filters were not in the URL, so a reload lost them and a filtered view could not be shared. | Sync filters to the query string. |
| `index.blade.php`, header inputs | They filter invisibly and could only be cleared by retyping. | Show them as chips and clear them with the Clear button. |
| `index.blade.php`, `language` | No message for "filters matched nothing". | Custom `zeroRecords` with a Clear link. |
| Export buttons (`buttons: [...]` with `serverSide: true`) | They probably export only the current page. Not part of this change, but filtered exports will make it visible. | Out of scope. Note for later. |

The UI/UX skill search had no filter-specific entry. The layout follows its general rules: visible labels, responsive wrapping, loading and empty-state feedback.

## 3. Filters

All filters are applied on the server. Every column is qualified with `acc_accounts.` because of the `parents` join.

Every filter is a multi-select built with Select2 (`bootstrap-5` theme, small size). Values inside one filter are OR-ed. Different filters are AND-ed.

| Filter | Query parameter | Options | Condition |
|---|---|---|---|
| Type | `type[]` | Asset, Liability, Equity, Income, Expense | `acc_accounts.type in (...)` |
| Level | `level[]` | Master, Sub-1, Sub-2, Ledger | `(acc_accounts.level in (...) or acc_accounts.level = 4)` |
| Normal balance | `nature[]` | Debit (Dr), Credit (Cr) | `acc_accounts.nature in (...)` |
| Status | `status[]` | Active, Inactive | `acc_accounts.is_active in (...)` |
| Flags | `flag[]` | Cash / Bank, Customer control, Supplier control | any of: `is_cash_bank = 1`, `party_type = 'customer'`, `party_type = 'supplier'` |
| Under group | `parent_id[]` | Select2 ajax on route `admin.accounting.accounts.parents` | `acc_accounts.code like '{group code}%'` for any selected group |

Decisions:
- **Level always includes ledgers.** Ledgers (level 4) are the accounts that hold postings, so choosing any level still shows them. "Master" returns masters plus all ledgers, "Sub-1, Sub-2" returns those groups plus all ledgers, and "Ledger" alone returns only ledgers. With no level selected, all levels show. The other filters still narrow the ledgers, because they are AND-ed. The Level label says "ledgers always shown", and the chip reads "Level: Master + Ledger".
- No Group/Ledger filter. It duplicates Level, because a ledger is level 4 and `is_group` is false exactly for level 4.
- No "Any party control" option. With multi-select, picking Customer and Supplier covers it.
- "Under group" matches by code prefix. Child codes extend the parent code (010202 gives 0102020015), so one prefix match returns the whole subtree including the group itself. `code` is already unique-indexed, so a prefix match is cheap. No migration is needed. With several groups, the subtrees are OR-ed.
- The Under group Select2 sends the selected Types to the `parents` route so only groups of those types are offered.
- Validation: each filter is an array. A single scalar value (an old bookmark such as `?type=asset`) is wrapped into an array before validation. Enum items use `Rule::in`. `parent_id` items are integers. The controller looks the groups up and ignores any that no longer exist or are not groups, so a stale bookmarked URL still opens the page.

## 4. Clear and feedback

- **Clear filters button**, right side of the toolbar, disabled while nothing is active. It resets every Select2, the three header inputs, the global search and the column searches, then redraws. It keeps the current sort order.
- **Active filter chips**, in a row under the toolbar, hidden when empty. One chip per filter, with its values joined, for example "Type: Asset, Liability". Each chip has a remove button with an `aria-label` such as "Remove Type: Asset, Liability filter". The row has `aria-live="polite"`. Header-input filters appear as chips too, for example "Code: 0102". After a chip is removed, focus moves to the next chip, or to the first filter when none is left.
- **URL sync** with `history.replaceState`, so reload and shared links keep the filters, written as `type[]=asset&type[]=liability`. The controller passes the validated filters back to the view so the Select2 controls render preselected, with no flash. The selected "Under group" options are rendered server-side, so they need no extra request.
- **Redraw is debounced** by 250 ms, because Select2 stays open while several values are picked.
- **Empty state**: "No accounts match these filters" with a Clear filters link.
- **Loading**: DataTables `processing: true` already shows it.

## 5. Layout

```
Type        Level (ledgers always shown)   Normal balance   Status
Flags       Under group (wide)                              [x Clear filters]
[Type: Asset, Liability x] [Level: Master + Ledger x] [Code: 0102 x]
```

- Small visible label above each Select2, Bootstrap grid `row g-2 align-items-end`.
- Each Select2 shows the placeholder "All types", "All levels", "Dr and Cr", "Active and inactive", "Any flag" or "All groups" while empty, and tags for the picked values. The dropdown stays open while picking (`closeOnSelect: false`). `allowClear` gives a clear-all cross.
- A CSS rule keeps the raw multi-select the height of one input until Select2 has started, so the toolbar does not jump on page load.
- Phone: `col-6` per control, Under group and the Clear button full width.
- Same Bootstrap and `bootstrap-5` Select2 theme as the rest of the admin accounting screens.
- Optional later step: reuse the same toolbar on the Vouchers list, which has the same gaps.

## 6. Implementation steps

### Phase 1 — single-select filters, chips, Clear, URL sync (done)

1. `IndexAccountRequest`: rules and a `filters()` helper that returns only the non-empty values.
2. `AccountController`: `applyFilters()`, view data, `level` order fix.
3. `accounts/index.blade.php`: toolbar, chips, styles and JS.
4. Tests in `ChartOfAccountTest`.

### Phase 2 — multi-select, Select2, ledgers always shown

1. `AccAccount::FLAG_FILTERS`: drop the "Any party control" option.
2. `IndexAccountRequest`: array rules (`type`, `type.*` and so on), `prepareForValidation()` wraps a scalar into an array, `filters()` returns de-duplicated lists.
3. `AccountController`: `whereIn` for type, nature and status, the level rule `(level in (...) or level = 4)`, OR-ed flags, OR-ed group prefixes. `filterGroup()` becomes `filterGroups()` and returns a collection. The view receives `$filterGroups`.
4. `accounts/index.blade.php`:
   - Every filter becomes `<select multiple>` and is initialised with Select2.
   - `selectedFilters()` returns arrays. Chips join the values and add "+ Ledger" to the Level chip.
   - Add the 250 ms debounce, the focus helper for Select2, the Level label note and the no-flash CSS.
5. `ChartOfAccountTest`: update the filter tests for arrays and add tests for:
   - the Level rule (a level plus ledgers, Ledger alone, Level combined with other filters)
   - several values in one filter
   - several groups
   - a scalar value still working
   - the page rendering several preselected values
6. `vendor/bin/pint --dirty --format agent`, then `php artisan test --compact tests/Feature/Accounting`.
7. Browser check of the screen.

The two controller and view files and `ChartOfAccountTest` already have uncommitted changes from other work, so edit in place.

## 7. Progress checklist

Phase 1:
- [x] `IndexAccountRequest` rules and `filters()` (plus `AccAccount::FLAG_FILTERS` for the Flags options)
- [x] `AccountController` filters, view data and level order fix (the Level column's DataTables `name` is now `level_name` so the `orderColumn` key matches)
- [x] View: toolbar, chips, Clear button, URL sync, empty state
- [x] Tests written and passing
- [x] Pint clean

Phase 2:
- [x] `FLAG_FILTERS` without "Any party control"
- [x] `IndexAccountRequest` array rules, scalar wrapping and `filters()`
- [x] `AccountController` multi-value filters, Level + ledgers rule, `filterGroups()`. The `parents` route also accepts a `types[]` list (`OptionsAccountRequest`), which the Under group Select2 uses.
- [x] View: Select2 multi-select for all six filters, chips with joined values, debounce, focus helper, Level label note, no-flash CSS. The page script passes `node --check`.
- [x] Tests updated and passing: 24 tests in `ChartOfAccountTest`, 122 in `tests/Feature/Accounting`
- [x] Pint clean
- [ ] Browser check of filters, Clear, chips, URL reload and the zero-result state (not possible from the CLI session; do it in the browser)
