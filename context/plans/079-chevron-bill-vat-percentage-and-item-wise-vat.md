# 079 — Chevron bill: VAT percentage and item-wise VAT

Written 2026-12-27. Status: built 2026-12-27 with defaults D2 to D6. The same day the user removed D1: no VAT on commission. The migration ran locally with its earlier version, so the local database still has an unused `commission_apply_vat` column. Browser check of create and print open (5.4).

## 1. What is asked

- The bill has a VAT percentage.
- Each bill item says whether VAT applies to it. Not every item has VAT.
- The VAT amount is never typed. It is worked out from the percentage.

## 2. Review of the current code (caveman-review)

- `BillController.php:L1007`: 🔴 bug: `total_payable` is sub total + commission. Add `vat_amount`.
- `BillController.php:L1064`: 🔴 bug: `saveItems()` would drop `apply_vat`. Save it.
- `BillController.php:L202`: 🔴 bug: `edit()` row map has no `apply_vat`. Every edit would clear the ticks.
- `BillController.php:L909`: 🟡 risk: activity log row text has no VAT mark. A tick change logs nothing.
- `_scripts.blade.php:L1671`: 🔴 bug: browser total has no VAT term.
- `_scripts.blade.php:L1471`: 🔴 bug: `addRow()` does not restore the tick.
- `BillVoucherService.php:L386`: 🔴 bug: voucher total is rows + commission. VAT would be missing.
- `Sources/Chevron/BillSource.php:L61`: 🔴 bug: no VAT part for the Posting screen.
- All 15 prints: 🔴 bug: no row for a bill-level VAT, so the printed lines would not add up to the total.
- `formats/syngenta.blade.php:L62`: 🟡 risk: `$others` is total minus three blocks, so VAT falls into it with no label.
- `formats/nevian.blade.php:L294`: 🟡 risk: block total is lines + commission, which no longer equals the bill total.
- Data: 🟡 risk: VAT is already billed as ordinary rows (`ADD VAT ON TRANSPORT` 305 rows, `ADD VAT` 272, `VAT ON` 261). Keeping such a row and also ticking VAT charges it twice.

## 3. Design

### 3.1 Data (one migration)

| Table | Column | Type |
|---|---|---|
| `chevron_bills` | `vat_rate` | decimal(5,2), nullable |
| `chevron_bills` | `vat_amount` | decimal(15,2), default 0 |
| `chevron_bill_items` | `apply_vat` | boolean, default false |

Saved bills keep their amounts: every default means "no VAT".

### 3.2 Calculation

```
base          = ticked item amounts (never the Less E-Payment row)
vat_amount    = round(base × vat_rate / 100, 2)
total_payable = sub_total + commission + vat_amount
net_payable and due_amount: unchanged formulas
```

- `sub_total` stays the sum of the items, without VAT.
- The server works out the amount on save. The browser shows the same figure with the same half-up rounding.

### 3.3 Bill form (ui-ux-pro-max)

- **Bill Items table:** new column `VAT` after `Amount`, one checkbox per row, `aria-label="Apply VAT"`, the whole cell clickable.
- **Summary, under Comm. Rate:** one row `VAT %`, laid out like the commission row: percentage input (`min 0`, `max 100`, `step 0.01`, placeholder `e.g. 15`) and a read-only amount.
- **Error:** shown under `VAT %` and linked by `aria-describedby`.
- **Double VAT warning:** when `VAT %` is above 0 and a row's head starts with `VAT` or `ADD VAT`, show one line with an icon and text. It does not block the save.
- **Show page:** `VAT @ 15%` row above Total payable, and the text `(VAT)` after each ticked item.

### 3.4 Validation

- `vat_rate`: nullable, numeric, 0 to 100.
- `rows.*.apply_vat`: boolean.
- Something is ticked but `vat_rate` is blank: error "Enter the VAT %, or untick VAT."

### 3.5 Prints

All prints change only when `vat_amount > 0`. A bill without VAT prints exactly as now.

| Group | Formats | Change |
|---|---|---|
| Simple | General, aristopharma, beximco, dbl-pharma, dhaka-ice-cream, everest, healthcare-group, nuvista, radiant, smc | One `VAT @ x%` row above the total |
| Special | bat | VAT goes into its VAT row and the part totals |
| Special | nevian | VAT base, rate and VAT columns filled for ticked lines; VAT information box |
| Special | reckitt | Their sheet: VAT of blocks A and B goes into their own `ADD VAT` rows. The sheet has none on C, so a row for it prints only when ticked |
| Special | renata | VAT row after the transport VAT lines |
| Special | syngenta | Own VAT line. In the GL block it stays in "C&F Comission and Others" |

Block prints (nevian, reckitt) share `vat_amount` through one `ChevronBill` method. The last block takes the rounding remainder, so the blocks always add up to the bill.

### 3.6 Accounting

- **Voucher from the bill:** Sales is credited with total minus VAT. A new line credits VAT Payable with `vat_amount`.
- **Ledger head:** new role `vat_payable` in `AccPartyControlHead::JOB_COST_ROLES` (ledger name `Vat Payable Acc`, group `020107`, liability). The Company ledger heads card then offers the existing ledger.
- **Note:** that card has to be saved once. Until then the voucher preview of a bill with VAT says the ledger is not set up. Bills without VAT are not affected.
- **Posting screen:** `BillSource` gets a `vat` part.

## 4. Decisions (defaults used unless you change them)

| # | Question | Default | Other choice |
|---|---|---|---|
| D1 | Can the commission have VAT? It is not a bill item | **No. Items only** (user, 2026-12-27) | A checkbox for the commission, removed |
| D2 | Tick state of a new row (also customer charges) | Unticked | Ticked |
| D3 | Bill with no items, typed sub total | No VAT | VAT on the typed sub total |
| D4 | Ticked, but no percentage | Block the save | Save with VAT 0 |
| D5 | Existing VAT heads in a row | Warn only (**added beyond your list**) | No warning, or block |
| D6 | Starting percentage | Blank | 15 |

## 5. Tasks

The bill and format files have uncommitted changes. Edit them in place; do not stash or revert.

### Phase 1 — Data and calculation
- [x] 1.1 Migration with the four columns (written; not run on the local database)
- [x] 1.2 `ChevronBill` and `ChevronBillItem`: fillable and casts; one method for the VAT amount and one for the block shares
- [x] 1.3 `StoreBillRequest`: rules, attribute names, the D4 check (`UpdateBillRequest` inherits)
- [x] 1.4 `BillController`: `prepareData()`, `saveItems()`, `edit()` row map, activity snapshot
- [x] 1.5 Add the columns to the test schemas that save or read bills
- [x] 1.6 VAT tests in `BillEntryFormTest` (its schema is reused): mixed ticks, commission without VAT, blank rate error, rate above 100, edit keeps ticks, Less E-Payment ignored, bill without VAT unchanged

### Phase 2 — Screens
- [x] 2.1 `_items.blade.php`: VAT column and row template
- [x] 2.2 `_summary.blade.php`: VAT % row
- [x] 2.3 `_scripts.blade.php`: `recalcAll()`, `addRow()`, old input after a validation error, D5 warning
- [x] 2.4 `_styles.blade.php`: column width and row layout
- [x] 2.5 `show.blade.php`: VAT row and `(VAT)` mark
- [x] 2.6 Tests for the edit form and show page

### Phase 3 — Accounting
- [x] 3.1 `vat_payable` role; check the Company ledger heads card with five roles
- [x] 3.2 `BillVoucherService`: VAT line and total
- [x] 3.3 `BillSource`: `vat` part
- [x] 3.4 Tests: `BillVoucherTest`, `ChevronSourcesPostingTest`, `JobCostLedgerHeadTest`

### Phase 4 — Prints
- [x] 4.1 The 10 simple prints
- [x] 4.2 bat, renata, syngenta
- [x] 4.3 nevian, reckitt
- [x] 4.4 `BillPrintFormatTest`: every format shows the VAT and the right total; no VAT row when the amount is 0

### Phase 5 — Verify
- [x] 5.1 `vendor/bin/pint --dirty --format agent`
- [x] 5.2 `php artisan test --compact` on the bill and accounting test files
- [x] 5.3 caveman-review of the diff; fix the findings
- [ ] 5.4 Browser check: create, edit, print one simple and one block format (form script and layout checked in headless Edge; an edit saved on the local database stored correct figures; create and print still open)

## 6. Not in this plan

- Old VAT rows on saved bills stay as they are. No data is converted.
- Bill imports (statement, bill details workbook) save no VAT percentage.
- VAT deducted by the customer on a money receipt (`received_vat`) is a different figure and does not change.
