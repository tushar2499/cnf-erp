# 081 — NAS Freights: status tabs on the customer bill list

Status: Planned
Date: 2026-12-27
Module: NAS Freights
Related: `069-nas-freights-transport-money-receipts.md` (only Approved bills are collected; a fully covered bill becomes Paid)

## 1. What is wanted

Tabs on the customer (transport) bill list: all bills, pending bills, confirmed bills, payment-collected bills.

Page: `nas-freights.customer-bills.index`.

## 2. What the data shows (local database, 2026-12-27, all branches)

| Stored status | Bills | Badge now |
|---|---|---|
| Draft | 289 | DRAFT |
| Submitted (imported) | 199 | SUBMITTED |
| Approved | 1 | CONFIRMED |
| Paid | 1 | PAID |

No schema change and no data change are needed.

## 3. Decisions

| # | Decision |
|---|---|
| D1 | Four tabs: **All Bills** (default, no status filter), **Pending** (Draft + Submitted), **Confirmed** (Approved), **Payment Collected** (Paid). The three status tabs do not overlap. |
| D2 | A partly collected bill stays under **Confirmed** (its Balance cell already shows "Partial"). It moves to Payment Collected when the balance reaches zero. |
| D3 | Each tab shows its bill count. Counts follow the active branch and the date filter, not the search boxes. This is one addition beyond the request; drop it if not wanted. |
| D4 | The tab is kept in the URL (`?tab=pending`), so reload, Back and a shared link open the same tab. An unknown value opens All Bills. |
| D5 | Switching tabs reloads only the table. The date range and column searches stay. Paging returns to page 1. |
| D6 | Columns, row buttons, confirm, delete and export stay as they are. Row buttons already depend on the status. |

## 4. Design

Same look as the customer list tabs (`stakeholders/customers/index.blade.php`): Bootstrap `nav nav-tabs flex-wrap` inside `<nav aria-label="Bill status">`, placed above the card.

- Each tab is a real link (`href="?tab=..."`), so keyboard use and "open in new tab" work.
- The active tab has `active` and `aria-current="page"`; colour is not the only signal.
- The count is a small `badge` after the label. No live region on the badges.
- Empty table text changes from "No bills yet." to "No bills found.", because a tab can be empty while bills exist.

```
[All Bills 490] [Pending 488] [Confirmed 1] [Payment Collected 1]
┌ Bill List ───────────────── from [ ] to [ ] Filter Reset Export ┐
```

## 5. Phases

### Phase 1 — Model and controller

`app/Models/NasFreights/NasFreightsCustomerBill.php`:

```php
/** Bill list tabs: URL value => stored statuses (null = every status). */
public const LIST_TABS = [
    'all'       => null,
    'pending'   => ['Draft', 'Submitted'],
    'confirmed' => ['Approved'],
    'collected' => ['Paid'],
];
```

`CustomerBillController::index()`:

- Build one base query (branch + date range).
- Count it grouped by status in one query, then add up the counts per tab.
- The list query is a clone of the base with `whereIn('status', ...)` for the tab, then `latest()`.
- Return the counts with the table: `->with('tabCounts', $counts)`.
- On the page load, pass the valid `$tab` to the view.

Tasks:

- [ ] 1.1 Add `LIST_TABS` to the model.
- [ ] 1.2 Filter the list by `tab` and return `tabCounts`.
- [ ] 1.3 Pass the active `$tab` to the view.

### Phase 2 — View

`resources/views/nas-freights/customer-bills/index.blade.php`:

- Tab bar above the card.
- DataTable `ajax.data` also sends `d.tab`.
- Tab click: `preventDefault`, move `active` and `aria-current`, `history.replaceState`, `table.ajax.reload()`.
- `xhr.dt` event writes `json.tabCounts` into the badges, so counts refresh after confirm, delete and date filter.

Tasks:

- [ ] 2.1 Add the tab bar.
- [ ] 2.2 Send the tab and switch tabs without a page load.
- [ ] 2.3 Update the badge counts from each table response.
- [ ] 2.4 Change the empty table text.

### Phase 3 — Verify

Add to `tests/Feature/NasFreights/TransportMoneyReceiptTest.php` (it already has the bill and receipt setup).

- [ ] 3.1 Test: each tab returns only its statuses; no tab and an unknown tab return all.
- [ ] 3.2 Test: counts follow the branch and the date range, and do not change with the selected tab.
- [ ] 3.3 Test: `?tab=pending` renders that tab as active.
- [ ] 3.4 Run `php artisan test --compact tests/Feature/NasFreights/TransportMoneyReceiptTest.php`.
- [ ] 3.5 Run `vendor/bin/pint --dirty --format agent`.
- [ ] 3.6 Browser check: switch tabs, filter by date, confirm a bill from Pending, reload on `?tab=confirmed`.

## 6. Review of the current list (found, not part of this plan)

`app/Http/Controllers/NasFreights/CustomerBillController.php`

- L54: 🔴 bug: `latest()` stays ahead of the DataTables order, so clicking a column header does not really sort. Apply `latest()` only when the request has no `order`.
- L58-60: 🔴 bug: dates show as `d M Y` but column search matches the stored `Y-m-d`, so "05 Dec" finds nothing. Add `filterColumn` for the three date columns.
- L84: 🟡 risk: Delete shows on a partly collected bill and the server then refuses it (L523). Hide it when `coveredAmount() > 0`.
- L85: 🔵 nit: the trash button is icon-only with no `title`. Add `title="Delete"`.

`app/Http/Controllers/NasFreights/DashboardController.php`

- L47-49: 🟡 risk: dashboard bill counts cover all branches and "draft" leaves out Submitted, so they will not match the tab counts.

`resources/views/nas-freights/customer-bills/index.blade.php`

- L252-260: 🟡 risk: the table is server-side, so CSV, Excel, PDF and Print export only the page on screen.
