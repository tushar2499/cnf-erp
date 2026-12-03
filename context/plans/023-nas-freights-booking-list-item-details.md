# 023 Booking list: cover van, capacity and supplier at a glance

Status: In progress. Built and checked on 2026-12-03: Capacity and Supplier columns, comma-joined cells, and a panel for every booking that opens from the customer name. Open: confirm the decisions in section 10, look at it on the live server
Date: 2026-12-03
Module: NAS Freights (TMS Bookings list, `nas-freights.bookings.index`)
Related: none

## 1. Problem

A booking holds one row per cover van (`nas_freights_booking_items`). Each row has its own cover van number, capacity and supplier. The list today shows only the cover van numbers, joined in one cell that is cut at 200px with an ellipsis. Capacity and supplier are not shown at all. With 20 or more vans the user cannot see them, and has to open the edit page just to read them. The edit page is also an edit screen, so a mistake there can change data. The fix must let the user read all of it from the list, with no page change.

## 2. Facts from the data

Read from the local database on 2026-12-03. The live server may differ, so re-check there before release.

- 1,382 bookings, 1.4 items per booking on average.
- 28 bookings have 6 or more items, 13 have 10 or more, 2 have 20 or more. The largest has 29.
- In the bookings with 6 or more items, there are at most 2 different suppliers and at most 1 different capacity. Nearly all the volume is repeated values.
- Longest cover van number 20 characters, longest supplier name 33, longest capacity 10.

What this means for the design:

- Cover van numbers are always different, so they are the only thing that really needs room.
- Capacity and supplier compress very well if shown as distinct values, so they can be plain columns.

## 3. Options considered

| Option | Verdict |
|---|---|
| A. Wrap or widen the cover van cell | Rejected. 29 vans make a 29-line row. The table is already wide and scrolls sideways. |
| B. Hover tooltip or popover | Rejected. Hover only: no keyboard, no touch. Long lists scroll badly inside a tooltip. |
| C. Modal quick view | Rejected. Hides the list, so two bookings cannot be compared. |
| D. Link to a show page | Rejected. This is the exact thing the user wants to avoid. |
| E. Compact summary in the row plus a detail panel under the row | Chosen. The summary answers most questions with no click. One click shows every van with its capacity and supplier, inside the list. |
| F. A chevron column to open the panel | Built first, then replaced (section 4.4). The user did not want an arrow column. |
| G. Click anywhere on the row | Not chosen. It fights with the Action buttons, with copying text, and has no keyboard path. The user chose the customer name instead. |

## 4. Design

### 4.1 Row summary (no click needed)

Three columns, placed together after Customer:

- Cover Van: every van number joined with commas, as the column showed before this plan. A long list is cut with an ellipsis, and the full text is in the tooltip.
- Capacity: the distinct capacities, joined with commas and cut the same way.
- Supplier: the distinct suppliers, joined with commas and cut the same way.

The cells are plain text and are not clickable. The full detail is in the panel (section 4.2). A `+N` count badge was tried first and removed on 2026-12-03 at the user's request, so the columns look as they did before.

### 4.2 Detail panel

The panel opens directly under the booking row, using the DataTables child row. It holds a small table:

```
 | Job No   | ... | Customer         | Cover Van      | Capacity    | Supplier       | From
 | TMS-0112 | ... | Renata PLC (v)   | DM-1001, DM-1002, ... | 03-10 M/T | Mehedi Ent.   | Dhaka
   +---------------------------------------------------------------------+
   | 29 vans . 1 supplier . 1 capacity                                    |
   |  #  Cover Van    Capacity     Supplier        From > To      Qty  Amt |
   |  1  DM-1001      03-10 M/T    Mehedi Ent.     Dhaka > CTG    1.00 ... |
   |  ... scrolls after 8 rows, the header stays in view ...              |
   +---------------------------------------------------------------------+
```

Panel rules:

- Columns: #, Cover Van, Capacity, Supplier, From > To, Qty, Amount.
- Not shown: supplier rate and customer rate (buying and selling price, so margin), challan no. See decision 1 in section 10.
- A count line on top: vans, distinct suppliers, distinct capacities.
- More than 8 items: the body scrolls inside the panel (max height about 260px) and the header row stays fixed.
- Every booking has a panel, also a booking with one item or none. One item repeats what the row shows, but one rule for all rows is easier to learn. A booking with no items shows the line "No cover vans on this booking."
- Several panels may be open at once, so two bookings can be compared.
- The panel stays at the left edge of the visible area when the table is scrolled sideways (see 6.3).

### 4.3 Behaviour

- Open state survives the reload after Confirm or Reject (`table.ajax.reload(null, false)`).
- Open state does not survive paging, sorting or searching. A new result set starts closed.
- Exports (CSV, Excel, PDF, Print) keep the full text of every van, capacity and supplier, not the shortened `DM-1001 +28`.
- Searching the Cover Van, Capacity or Supplier box filters bookings that have any matching item, so a van deep in a 29-van booking is still found.

### 4.4 The control: the customer name (changed 2026-12-03)

The user wants no arrow column. The customer name in each row is the control. Clicking it opens the panel, clicking it again closes it.

- The customer name is a real `button` that looks like text: a dotted underline, a pointer cursor, teal on hover. When its panel is open it is teal and bold. This is the only cue, so the underline must stay.
- The button's visible text is the customer name, which is also its accessible name. It does not get an `aria-label`, because a label would replace the customer name for a screen reader. State is given by `aria-expanded`, and `aria-controls` points at the panel while it is open. `title` says "Show cover vans" or "Hide cover vans".
- A booking with no customer name shows a dash in the same button, so every booking has the control.
- Nothing else in the row is clickable for this. Print, Edit, Confirm and Reject are not affected.
- A click that ends a text selection does not toggle (users copy customer names), so dragging over the name to copy it does not open the panel.
- No extra column. The list goes back to 24 columns (22 original plus Capacity and Supplier).

## 5. UX rules applied (ui-ux-pro-max)

- The control has an accessible name (its visible text) and exposes state: `aria-expanded`, `aria-controls`. The panel is a `role="region"` with a label.
- Keyboard: the control is a real `button`, so Tab, Enter and Space work with no extra code. The visible focus ring is kept. Tab order follows the visual order.
- Not colour alone: the closed and open states differ by weight and the `aria-expanded` state, and the control carries an underline.
- Target size: the button is at least 24px high (WCAG 2.2 minimum is 24px). The table is a dense desktop view, so the 44px touch size is not applied, the same as the existing action buttons.
- Wide table: the existing scroll wrapper stays. The panel is sized to the wrapper, not to the full table width.
- No animation. The panel opens at once, so reduced-motion needs no special case.

## 6. Implementation

### 6.1 Backend: `app/Http/Controllers/NasFreights/BookingController.php`, `index()` (done, unchanged by 4.4)

The items are already eager loaded, so this adds no query.

1. `->setRowId(fn ($r) => 'booking-'.$r->id)` so the browser can find a row after a reload.
2. One column `item_rows`: one entry per item, in `id` order, with `cover_van_no`, `capacity`, `supplier_name`, `location_from`, `location_to`, `qty`, `amount`. No rates, no challan no. The browser escapes every value when it builds the cells and the panel.
3. `filterColumn('capacity_details', ...)` and `filterColumn('supplier_details', ...)`, each a `whereHas('items', ...)` with `like` on `capacity` and `supplier_name`, the same pattern as the existing `item_details` filter.
4. `item_details` is no longer sent (the page builds the van summary from `item_rows`). Its filter stays, because the Cover Van column still searches under that name.
5. Spike result: Yajra escapes every string inside an array, and `rawColumns` is compared with the flattened key (`item_rows.0.cover_van_no`), so a raw array is not possible. `item_rows` is a JSON string in a raw column, and the page runs `JSON.parse` on it. Turning escaping off for the whole table was rejected: it would unescape every other column.
6. `->removeColumn('items')` and `with('items')` (no `products`). Yajra sends every loaded relation, so before this change each list row carried the whole `items` relation, rates included, and the `products` relation. See section 8.

The capacity filter is a plain `like`. `NasFreightsBookingItem::capacityOverlaps()` (range match) is used by the customer bill screens and cannot run in SQL. It is not copied here.

### 6.2 Frontend: `resources/views/nas-freights/bookings/index.blade.php`

Changes for section 4.4, on top of the first version:

1. Remove the control column: its two header cells, its `columns` entry, the `controlCell` and chevron code, and the `columns` filter in `exportOptions` (all columns export again, as before this plan). Keep `orthogonal: 'export'`.
2. Customer column keeps `data: 'customer_name'` and `name: 'customer_name'`, so server search and sort are unchanged. Its `render`, for display, returns the customer button around the name that the server already escaped. For every other type (export, search, sort) it returns the plain name.
3. Cover Van, Capacity and Supplier render comma-joined text with the full text in the tooltip (section 4.1). There are no `+N` badges.
4. One delegated click handler on `.js-items-toggle` opens or closes the panel. It ignores the click when text is selected. It keeps the `Set` of open booking ids and updates `aria-expanded`, `aria-controls` and `title`.
5. The panel builder shows "No cover vans on this booking." for a booking with no items.
6. Keep: `drawCallback` re-opening, `reloadKeepingPanels()` for Confirm and Reject, `setPanelWidth()`.

### 6.3 Styles (same file)

- Customer button: no background, no border, no padding, inherit font and colour, `min-height: 24px`, dotted underline with an offset, pointer cursor. Hover: teal, solid underline. `aria-expanded="true"`: teal, bold. `:focus-visible`: 2px blue outline.
- Remove the chevron and chip styles.
- The existing rules `#bookingsTable th, #bookingsTable td` and `#bookingsTable thead tr:first-child th` are descendant selectors, so they also hit a table inside the panel. The inner table has the class `item-panel-table` and one override block with higher specificity. The existing rules are not changed.
- Panel width: `position: sticky; left: 0; width: var(--wrap-w)`, where `--wrap-w` is the scroll wrapper's `clientWidth`, set at init and on window resize. Left padding becomes 1rem (the chevron column is gone).
- Panel body: `max-height: 260px; overflow: auto`, inner header `position: sticky; top: 0`.

## 7. Review of the current list code (caveman-review)

Findings in code this plan touches or sits next to. Only the first three are fixed by this plan. The rest are reported only, because the request is about the item details. Fixing them needs a clear yes.

- `BookingController.php:L44`: 🔵 nit: `products` is eager loaded but the list never reads it. One wasted query per page. (Fixed: `with('items')` only.)
- `BookingController.php:L54-56`: 🟡 risk: only `cover_van_no` is searchable. Capacity and supplier cannot be searched. (Fixed.)
- `bookings/index.blade.php:L257`: 🟡 risk: the full van list is only in a `title` tooltip, which is hover only. This is the problem itself. (Fixed.)
- `BookingController.php:L75-81`: 🔴 bug: `billed_badge` runs `NasFreightsCustomerBillItem::where('booking_id', ...)->exists()` once per row. A 1000-row page makes 1000 queries. Preload the billed booking ids for the page, or add a `billItems()` relation and use `withExists`. Reported only.
- `BookingController.php:L80`: 🟡 risk: an unbilled booking shows a yellow badge reading "Submitted", the same word as the Status badge. The label should say UNBILLED. Reported only.
- `BookingController.php:L52,L57,L61`: ❓ q: `e()` is applied, and Yajra also escapes columns that are not in `rawColumns`. A name with `&` may show as `&amp;`. Check with one real record. Reported only.
- `BookingController.php:L309`: 🟡 risk: `destroy()` deletes the items but not `products()`, which leaves orphan product rows. Reported only.
- `bookings/index.blade.php` buttons: 🔵 nit: exports include the `#` and Action columns (button text). Not changed.

## 8. Risks and decisions already made

- Payload size: the page size can be 1000. With 1.4 items per booking this is about 1,400 item entries, roughly 200 KB. Acceptable. If a real page ever gets slow, change the panel to load its items on open from a new route and keep the rest of the design.
- Why not a second request per open: embedded data opens at once, has no spinner and no failure mode, and needs no new route or permission.
- Rates are left out of the payload, not just hidden in the page, so they cannot be read from the network response by a user who only has list permission (`freight.booking.list`). Found while building: before this change the list response already carried the full `items` relation of every booking, with `supplier_rate` and `customer_rate`, because Yajra sends loaded relations. `removeColumn('items')` closes that, and a test asserts that no rate, challan no, `items` or `products` key is in the response.
- Three columns read the same `item_rows` field. DataTables allows this, and Yajra finds the search handler by the column `name`, not by `data`.
- The control is the customer name and not the whole row (option G), so that the Action buttons, copying text and keyboard use keep working.

## 9. Tests

`tests/Feature/NasFreights/BookingListItemDetailsTest.php` (done, 10 tests, unchanged by 4.4, because section 4.4 changes only the page): 20 items returned in order, one item, no items, the row id, no rates or challan or raw relations in the response, raw item text, search by supplier, capacity and van, other branch not returned, query count constant.

Run `php artisan test --compact tests/Feature/NasFreights/BookingListItemDetailsTest.php`, then `vendor/bin/pint --dirty --format agent`.

Browser check (the page script has no test harness; done with headless Chrome, the real page script and styles, the real local list response and a mocked server). Checks for 4.4:

- Both header rows and the DataTables column count are the same (24).
- No chevron column and no chevron button anywhere.
- Every booking row has the customer button, also a booking with one item and a booking with no customer name. A booking with no items opens "No cover vans on this booking."
- Click the customer name: the panel opens with every van (the 29-van booking: 29 rows, body scrolls, header fixed). Click again: it closes.
- `aria-expanded` and `aria-controls` change; the button has no `aria-label` and its accessible name is the customer name.
- Enter and Space toggle. The focus ring is visible. The button is at least 24px high.
- Selecting the customer text with the mouse does not toggle. Clicking Print, Edit, Confirm and Reject does not open a panel.
- Cover Van, Capacity and Supplier show the comma-joined list, cut with an ellipsis, with the full text in the tooltip. A click on them does not toggle. There is no `+N` badge.
- Sideways scroll keeps the panel at the visible left edge.
- Confirm reloads the list and keeps the panel open. A new search starts with every panel closed.
- CSV export: header starts at the first column again, full van text, Capacity and Supplier columns.
- Customer text with HTML is shown as text and not run. Customer sort and search still work.
- 500px wide: no page-level sideways scroll.

## 10. Decisions, with the default used

1. Panel columns: Cover Van, Capacity, Supplier, From > To, Qty, Amount. Challan no and both rates are left out. Say so if challan no should be added.
2. Capacity and Supplier are real list columns (summary form). The alternative, showing them only in the panel, is smaller but does not meet "show in the list".
3. Data is embedded in the list response, no new route.
4. The control is the customer name (decided by the user on 2026-12-03). Every booking has it. No arrow column.
5. Optional, only after the main work is accepted: an "Expand all / Collapse all" button for the current page, highlight of the matching van when a van search is active, and a find box inside a panel with more than 10 items.

## 11. Progress checklist

First version (chevron column), done and checked on 2026-12-03:

- [x] Spike: Yajra cannot return a raw array; `item_rows` is a JSON string in a raw column
- [x] `BookingController::index`: `item_rows`, row id, capacity and supplier filters, `products` removed from `with()`, `items` removed from the response
- [x] Capacity and Supplier columns, header rows in step
- [x] Summary render for Cover Van, Capacity, Supplier (display and export forms)
- [x] Detail panel with sticky header and inner scroll
- [x] Panel styles scoped so the table header rules do not leak
- [x] Panel stays in view when the table is scrolled sideways
- [x] Open panels survive the Confirm and Reject reload
- [x] Export keeps full text
- [x] `BookingListItemDetailsTest` (10 tests) passing, Pint run

Change to "click the customer name" (section 4.4):

- [x] Remove the control column (header cells, column, code, styles, export column filter)
- [x] Customer column renders the customer button (display) and plain text (export, search, sort)
- [x] Cover Van, Capacity and Supplier cells are comma-joined text, no `+N` badges
- [x] Panel for every booking, including "No cover vans on this booking."
- [x] Click handler ignores a text selection; `aria-expanded`, `aria-controls`, `title` kept in step
- [x] Customer button styles: underline cue, hover, open, focus ring, 24px height
- [x] Browser check of the list in section 9 rerun and passing (44 checks, headless Chrome; it also found hidden badge text adding page-level sideways scroll at 500px, gone with the badges)
- [x] Pint run, `BookingListItemDetailsTest` and `BookingPrintTest` still passing
- [ ] Decisions in section 10 confirmed
- [ ] Items reported in section 7 answered (fix or leave)
