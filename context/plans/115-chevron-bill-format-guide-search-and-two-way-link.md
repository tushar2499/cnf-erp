# 115 — Bill Format Guide: search by name, and both sides linked

Status: Implemented and verified 2026-12-29 (headless Chrome); click-through by hand open
Date: 2026-12-29
Module: Chevron (C&F Bills)
Related: `111-chevron-bill-format-guide.md`

## 1. Goal

On the guide page, find a row by its name, and click a value on the bill to see which field it comes from.

## 2. Current state

- A click on a row of the table marks its value on the bill.
- A click on a value of the bill does nothing.
- The table has no search.

## 3. Design

Only the guide page changes (`chevron/cnf/bills/format-guide.blade.php`). The bill prints, the sample data and the table rows stay as they are.

**Search box**

- One box above the table, placeholder `Search a name, e.g. LC No`.
- It filters as you type, on `Data on bill`, `Filled in` and `Field`.
- When nothing matches, the table says `No field matches`.

**Bill to table**

- Every value on the bill that a row explains shows a pointer cursor.
- A click on it marks the value, selects its row on the right and scrolls the table to that row.
- If the search box hides that row, the search is cleared.
- Text that no row explains (labels, headings) does nothing.

**Table to bill:** works as it does now.

## 4. Decisions (defaults, change before the build)

| # | Default | Other choice |
|---|---|---|
| D1 | A search box you type in. | A dropdown that lists the names |
| D2 | A value that two rows share (for example the same amount) selects both rows and scrolls to the first. | Select only the first |
| D3 | A normal click on the bill. | The right mouse button |

## 5. Progress checklist

### Phase 1 — Test first (`tests/Feature/Chevron/BillFormatGuideTest.php`)
- [x] Test: the page has the search box with its placeholder and the no-match row

### Phase 2 — Search
- [x] Search box above the table and the filter script

### Phase 3 — Bill to table
- [x] Make each explained value on the bill clickable
- [x] A click selects and shows its row

### Phase 4 — Verify
- [x] Run `BillFormatGuideTest`
- [x] Browser check on General and Healthcare Group: search, row to bill, bill to row
- [x] Update the status here and in `README.md`

## 6. Result (2026-12-29)

- Headless Chrome on all 16 prints: every value click selects its row and scrolls to it, every row click marks its values as before, the search and the no-match row work.
