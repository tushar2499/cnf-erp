# 081 — NAS Freights: status tabs on the customer bill list

Status: Built and tested 2026-12-27, both list bugs fixed; browser check of date filter and confirm open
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

- [x] 1.1 Add `LIST_TABS` to the model.
- [x] 1.2 Filter the list by `tab` and return `tabCounts`.
- [x] 1.3 Pass the active `$tab` to the view.

### Phase 2 — View

`resources/views/nas-freights/customer-bills/index.blade.php`:

- Tab bar above the card.
- DataTable `ajax.data` also sends `d.tab`.
- Tab click: `preventDefault`, move `active` and `aria-current`, `history.replaceState`, `table.ajax.reload()`.
- `xhr.dt` event writes `json.tabCounts` into the badges, so counts refresh after confirm, delete and date filter.

Tasks:

- [x] 2.1 Add the tab bar.
- [x] 2.2 Send the tab and switch tabs without a page load.
- [x] 2.3 Update the badge counts from each table response.
- [x] 2.4 Change the empty table text.

### Phase 3 — Verify

Add to `tests/Feature/NasFreights/TransportMoneyReceiptTest.php` (it already has the bill and receipt setup).

- [x] 3.1 Test: each tab returns only its statuses; no tab and an unknown tab return all.
- [x] 3.2 Test: counts follow the branch and the date range, and do not change with the selected tab.
- [x] 3.3 Test: `?tab=pending` renders that tab as active.
- [x] 3.4 Run `php artisan test --compact tests/Feature/NasFreights/TransportMoneyReceiptTest.php`.
- [x] 3.5 Run `vendor/bin/pint --dirty --format agent`.
- [ ] 3.6 Browser check: switch tabs, filter by date, confirm a bill from Pending, reload on `?tab=confirmed`. Tab switching and counts checked in headless Chrome; date filter and confirm not clicked.

### Phase 4 — List bugs from section 6 (added to the scope 2026-12-27)

- [x] 4.1 `latest()` applies only when no column is sorted.
- [x] 4.2 The three date columns search by the shown date too (`SearchesListColumns::whereShownDate`).
- [x] 4.3 Tests for both; also run once against the local MySQL database.

### Phase 5 — Money receipt numbers (added to the scope 2026-12-27)

A collected bill shows its money receipt numbers, as plain text with no link. A bill with none shows "—".

- [x] 5.1 List column **Money Receipt No**, numbers only, searchable.
- [x] 5.2 Bill view page: the same numbers, and a PAID badge (a Paid bill showed DRAFT).
- [x] 5.3 Tests, and a headless check of the list.

The customer bill import can still save a bill as Paid without a receipt. It is unchanged.

### Phase 6 — Settled column and amount totals (added to the scope 2026-12-27)

Same format as the Chevron job expense list (plan 042): a total under each amount header and a sticky Total row.

- [x] 6.1 **Settled** has its own column; the Received cell keeps only the AIT and VAT lines.
- [x] 6.2 Totals for Sub Total, TDS, Total, Received, Settled and Balance, over every row the tab, date filter and searches match.
- [x] 6.3 Exports keep the plain column titles and have no Total row.
- [x] 6.4 Tests; totals checked on the local MySQL database; headless screenshot.

### Phase 7 — Same header and totals on two more lists (added to the scope 2026-12-27)

Transport booking list and supplier bill list. Style and script are shared by the three lists:
`nas-freights/_list-totals.blade.php` and `NasFreights/Concerns/TotalsListColumns.php`.

- [x] 7.1 Booking list: totals for Item Amount, AIT, TDS, VAT, T. Amount, Dis. and F.Feited.
- [x] 7.2 Supplier bill list: total for Total Amount.
- [x] 7.3 Exports: one header row, plain titles, no Total row.
- [x] 7.4 `tests/Feature/NasFreights/ListTotalsTest.php`; headless check of the three lists on local data.

## 6. Review of the current list (L54 and L58-60 fixed in phase 4; the rest is open)

`app/Http/Controllers/NasFreights/CustomerBillController.php`

- L54: 🔴 bug: `latest()` stays ahead of the DataTables order, so clicking a column header does not really sort. Apply `latest()` only when the request has no `order`.
- L58-60: 🔴 bug: dates show as `d M Y` but column search matches the stored `Y-m-d`, so "05 Dec" finds nothing. Add `filterColumn` for the three date columns.
- L84: 🟡 risk: Delete shows on a partly collected bill and the server then refuses it (L523). Hide it when `coveredAmount() > 0`.
- L85: 🔵 nit: the trash button is icon-only with no `title`. Add `title="Delete"`.

`app/Http/Controllers/NasFreights/DashboardController.php`

- L47-49: 🟡 risk: dashboard bill counts cover all branches and "draft" leaves out Submitted, so they will not match the tab counts.

`resources/views/nas-freights/customer-bills/index.blade.php`

- L252-260: 🟡 risk: the table is server-side, so CSV, Excel, PDF and Print export only the page on screen.
