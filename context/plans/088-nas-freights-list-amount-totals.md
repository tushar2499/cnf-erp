# 088 — NAS Freights: amount totals in eight list tables, like supplier bills

Status: Built and tested 2026-12-27; browser check open
Date: 2026-12-27
Module: NAS Freights
Related: `068-nas-freights-export-import-money-receipts.md`, `069-nas-freights-transport-money-receipts.md`, `083-nas-freights-supplier-payment-like-money-receipt.md`

## 1. What is wanted

The table head of `supplier-bills` on seven lists: grey header, a total under each amount title, a sticky Total row. The pattern already exists and is reused:

- View: `resources/views/nas-freights/_list-totals.blade.php`
- Controller: `Concerns/TotalsListColumns::listTotals()` through `->withQuery('totals', ...)`
- Model to copy: `SupplierBillController::index()` and `supplier-bills/index.blade.php`

No migration.

## 2. Decisions (defaults)

| # | Decision |
|---|---|
| D1 | Seven lists, transport money receipts included. Freight import bookings added as the eighth (phase 7). |
| D2 | Only the table changes. The card title bar (colour, filters, export menu) stays. |
| D3 | A total is the sum of what the column shows, over every row the filters and searches match, not only the page on screen. |
| D4 | Freight bill lists (changed 2026-12-27 on the owner's word: only a total): one number a column, in BDT, a foreign bill counted at its own exchange rate. Import and export money receipts still total one line per currency. Sections 3 and 4 say otherwise for the bill lists and are superseded. |
| D5 | Received totals money only, not the AIT, VAT and Settled lines under the cell. Total (BDT) stays without VAT, as the cell. |
| D6 | Export booking Expense totals the one expense row the cell shows (lowest id of the booking). |
| D7 | Freight bill lists have no export buttons today. None are added. |

## 3. Totals per list

`MR` = money receipt. Columns are counted for the Total row as `colspan before | totals | colspan after`.

| List | Table id | Total key: source | Method | Total row |
|---|---|---|---|---|
| Transport MR | `mrTable` | `total_amount` | `listTotals` | 8 \| 1 \| 1 |
| Supplier payments | `mrTable` | `amount_paid` | `listTotals` | 8 \| 1 \| 3 |
| Import MR | `mrTable` | `total_amount` | `listCurrencyTotals` | 8 \| 1 \| 1 |
| Export MR | `mrTable` | `total_amount` | `listCurrencyTotals` | 9 \| 1 \| 1 |
| Import bills | `billsTable` | `total_amount`, `received_amount`, `balance`: `listCurrencyTotals`. `total_bdt_amount`: `listTotals` | both | 7 \| 4 \| 1 |
| Export bills | `billsTable` | same as import bills | both | 8 \| 4 \| 1 |
| Export bookings | `exportBookingsTable` | `bill_amount`, `transport_amount`, `expense_amount` | own method | 11 \| 3 \| 1 |

`balance` SQL: `'total_amount + vat_amount - ('.<BillModel>::COVERED_SQL.')'`.

Phase 7, import bookings: table `freightBookingsTable`, `bill_amount` and `expense_amount` by its own `amountTotals()`, Total row 9 | 2 | 1. Expense totals every import expense row, as that cell adds them all.

## 4. Review of the current code

Line numbers per view (`index.blade.php`):

| Place | Transport | Supplier | Import MR | Export MR | Import bill | Export bill | Export booking |
|---|---|---|---|---|---|---|---|
| A: `thead` colour rules | 8-9 | 8-9 | 8-9 | 8-9 | 14, 23 | 14, 23 | 14, 22 |
| B: sticky pagination row | 15 | 15 | 15 | 15 | 45 | 45 | 54 |
| C: outer wrapper `div` | 58 | 58 | 58 | 58 | 84 | 92 | 129 |
| D: amount `th` | 70 | 70 | 70 | 71 | 95-98 | 104-107 | 144-146 |
| E: `dom` | 124 | 130 | 124 | 127 | 155 | 173 | 282 |
| F: `buttons` | 126 | 132 | 126 | 129 | none | none | 285 |

- A: 🟡 risk: the view's `#id thead tr th` rules outrank the partial's `#id>thead>tr>th`, so the freight lists stay dark green. Delete them.
- B, C, E: 🔴 bug once a Total row exists: the sticky pagination row (z-index 3) covers it (z-index 2). Move the scroll box into `dom` and make the pagination row not sticky.
- D: 🔵 nit: freight amount titles are not right aligned. Add `text-end`.
- `_list-totals.blade.php`: 🟡 risk: the search row's `top` is set once, and the number of total lines can change on a filter. Set it again on `draw.dt`.
- `TotalsListColumns.php:18`: 🔴 bug if used on currency columns: one `SUM` adds BDT to USD (local export bills: 206 BDT, 8 USD). Add a per-currency method.
- `TotalsListColumns.php:23`: 🟡 risk: the filtered query keeps the page `limit`, which would cut currency groups. Remove `limit` and `offset` together: an `offset` alone is not valid SQL.
- `FreightExportBookingController.php:91-92`: 🟡 risk: `value()` has no order, and local booking `NASEXP26038` has 2 expense rows. Add `orderBy('id')`. (Booking id 1 also has 2 rows, but no such booking exists, so no list counts them.)
- ❓ q: which row of `NASEXP26038` is correct, 47,673.00 or 54,690.00? This plan does not change data.
- ❓ q: receipt and payment totals add Advance rows and Advance Adjustment money, so they are not cash received or paid. They are the sum of the Amount column.

## 5. Design

### 5.1 Trait

```php
/**
 * Totals of columns held in each row's own currency: one line per currency, the plain number when all is BDT.
 *
 * @param  array<string, string>  $columns  Total name => column or SQL expression written in code, never user input.
 * @return array<string, string>
 */
protected function listCurrencyTotals(Builder $filtered, array $columns): array
{
    $select = collect($columns)->map(fn (string $expression, string $name) => "SUM({$expression}) as {$name}")->implode(', ');

    // unpagedQuery() clones, drops the order and unsets both limit and offset.
    $rows = $this->unpagedQuery($filtered)->select('currency')->selectRaw($select)->groupBy('currency')->orderBy('currency')->get();
    $plain = $rows->count() === 1 && $rows->first()->currency === 'BDT';

    return collect(array_keys($columns))->mapWithKeys(fn (string $name) => [$name => $rows->isEmpty() ? '0.00' : $rows
        ->map(fn (object $row) => ($plain ? '' : $row->currency.' ').number_format((float) $row->{$name}, 2))
        ->implode("\n")])->all();
}
```

### 5.2 Partial

- CSS: `#{{ $table }} [data-total] { white-space: pre; }` so currency lines break. No HTML from the server.
- `bindListTotals()`: on `draw.dt`, set `top` of the second header row to the first row's height.

### 5.3 Export booking totals

```php
private function amountTotals(Builder $filtered): array
{
    $ids = fn () => $this->unpagedQuery($filtered)->select('nas_freights_freight_export_bookings.id');

    $billed = NasFreightsFreightExportBookingBill::whereIn('export_booking_id', $ids())->sum(DB::raw('total_bdt_amount + vat_amount_bdt'));
    $shownExpenses = NasFreightsFreightExportBookingExpense::selectRaw('MIN(id)')->whereIn('booking_id', $ids())->groupBy('booking_id');
    $spent = NasFreightsFreightExportBookingExpense::whereIn('id', $shownExpenses)->sum('total_expense_amount');

    return $this->listTotals($filtered, ['transport_amount' => 'transport_amount']) + [
        'bill_amount'    => number_format((float) $billed, 2),
        'expense_amount' => number_format((float) $spent, 2),
    ];
}
```

### 5.4 View recipe (each of the seven)

1. `@include('nas-freights._list-totals', ['table' => '<id>'])` as the first line of `content`.
2. Places A, B, C, E as in section 4.
3. Amount title: `<th class="text-end list-total">Amount<span class="head-total">Total <span data-total="total_amount">0.00</span></span></th>`.
4. Add `<tfoot>` with the colspans of section 3. Every non-total `td` needs a `colspan`, also `colspan="1"`: the shape test adds them up.
5. `bindListTotals('#<id>')` before `DataTable()`. Amount columns get `className: 'text-end'`.
6. Buttons:
   - Receipt and payment lists keep no Action column and landscape A3: `listExportButtons({ columns: (i) => i !== 1 }).map((b) => b.extend === 'pdf' ? { ...b, orientation: 'landscape', pageSize: 'A3' } : b)`
   - Export bookings: `listExportButtons()`

Controllers: `use TotalsListColumns;`, import `Illuminate\Database\Eloquent\Builder`, chain `->withQuery('totals', ...)` before `->make(true)`.

## 6. Progress checklist

The working tree has uncommitted work in `FreightImportBookingBillController` (plans 086, 087). Edit on top of it. No `git stash`.

### Phase 1 — shared code

- [x] 1.1 `TotalsListColumns::listCurrencyTotals()`
- [x] 1.2 `_list-totals.blade.php`: line breaks and header offset on draw

### Phase 2 — one-currency lists

- [x] 2.1 Transport money receipts: controller and view
- [x] 2.2 Supplier payments: controller and view

### Phase 3 — currency money receipts

- [x] 3.1 Import money receipts: controller and view
- [x] 3.2 Export money receipts: controller and view

### Phase 4 — freight bills

- [x] 4.1 Import booking bills: controller and view
- [x] 4.2 Export booking bills: controller and view

### Phase 5 — export bookings

- [x] 5.1 Controller: `amountTotals()` and ordered expense cell
- [x] 5.2 View

### Phase 6 — verify

- [x] 6.1 `ListTotalsTest::createSchema`: add `received_amount`, `received_ait`, `received_vat`, `settled_amount`, `excess_amount` to both freight bill tables (not fillable, so not generated)
- [x] 6.2 One totals test per list: other branch left out, a filter narrows the total
- [x] 6.3 Tests: BDT with USD gives two lines with `length=1`; all BDT gives the plain number; export booking bill total includes VAT; a second expense row is not counted
- [x] 6.4 Extend the header and Total row shape test to the seven lists (totals per list: 1, 1, 1, 1, 4, 4, 3 in the order of section 3)
- [x] 6.5 Run `ListTotalsTest`, `SupplierPaymentTest`, `TransportMoneyReceiptTest`, `ImportMoneyReceiptTest`, `ExportMoneyReceiptTest`, `FreightImportBookingBillTest`, `FreightExportBookingTest`; then `vendor/bin/pint --dirty --format agent`
- Result 2026-12-27: the seven files and the three other files that open these lists pass, except 3 tests in `FreightExportBookingTest` on code this plan does not touch (bill print cargo totals; booking number expects `FEB-`, gets `NASEXP`). The seven totals queries also ran on local MySQL. `FreightImportBookingBillTest` and `FreightExportBookingTest` got the five collection columns in their schemas, and one `<th>` assertion follows the new header.
- [ ] 6.6 Browser check each list: total under the title, Total row visible while scrolling and not covered, exports without totals

### Phase 7 — import bookings (added 2026-12-27)

- [x] 7.1 Controller: `amountTotals()`
- [x] 7.2 View
- [x] 7.3 Totals test and the shape test
- [ ] 7.4 Browser check
