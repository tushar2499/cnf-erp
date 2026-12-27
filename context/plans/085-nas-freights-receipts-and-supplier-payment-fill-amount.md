# 085 — NAS Freights: money receipts and supplier payment fill the payment amount

Status: Built and verified 2026-12-27
Date: 2026-12-27
Module: NAS Freights
Related: `084-chevron-money-receipt-auto-fill-payment-amount.md` (the rule, already built on Chevron), `068-nas-freights-export-import-money-receipts.md`, `069-nas-freights-transport-money-receipts.md`, `083-nas-freights-supplier-payment-like-money-receipt.md`

## 1. What is wanted

The Chevron rule of plan 084 on four forms (create and edit). Each is `create.blade.php` in its folder under `resources/views/nas-freights/`.

| Short name | Folder |
|---|---|
| Export | `export-money-receipts` |
| Import | `import-money-receipts` |
| Transport | `transport-money-receipts` |
| Supplier | `supplier-payments` |

- The payment row amount fills itself with the total: the Amount column of the ticked bills, or the job-wise advance amounts.
- If a smaller amount is typed in one row, the rest goes to the next row. **No row is added by itself.** Add Payment adds it, and it gets the rest.

## 2. Decisions (defaults)

| # | Decision |
|---|---|
| D1 | Decisions D3, D4, D5 and D7 of plan 084 apply unchanged: typed and saved amounts stay; Advance Adjustment fills first, up to the balance; General advance fills nothing; no row is added. |
| D2 | Each form gets its own copy of the functions. No shared partial or script, because the businesses are kept separate. |
| D3 | A row is not limited by the account's balance. Supplier payment pays money out and has no such check today either. |
| D4 | A form opened from the due list with a bill picked (Transport, Supplier) fills the first row with that bill's amount. |

## 3. Review of the current code

The four forms share this code, so each finding is written once. Line numbers per form:

| Place | Export | Import | Transport | Supplier |
|---|---|---|---|---|
| A: `addRow`, Type select | 391 | 377 | 368 | 383 |
| B: `addRow`, `.row-amount` input | 395 | 381 | 372 | 387 |
| C: `recalcAll` | 476 | 462 | 453 | 468 |
| D: Add Payment handler | 937 | 919 | 906 | 921 |
| E: `.row-amount` input handler | 950 | 932 | 919 | 934 |
| F: error focus falls back to `itemsTable` | 991-992 | 973-974 | 958-959 | 973-974 |

- B: 🟡 risk: a new row never takes the bill or job total. It is typed twice. Fill from the total.
- B: 🟡 risk: no typed mark on `.row-amount`, so a fill would overwrite typed or saved money. Mark in `addRow` and on `input`.
- C, E: 🟡 risk: `recalcAll` runs on every payment keystroke. Filling there refills a cleared field mid-typing. Totals on `input`, fill on `change`.
- D: 🟡 risk: Add Payment does not call `recalcAll`, so the new row gets nothing.
- A, B, F: 🔵 nit: Type and Amount have no `id`, so an error focuses the whole table. Add ids.

Services: no PHP change. All four already reject totals that do not fit (bill total, advance adjustment, job-wise total).

## 4. Design

Copy from `resources/views/chevron/cnf/money-receipts/create.blade.php`, into each of the four forms:

| Piece | Change |
|---|---|
| `var paySeq`, `addRow` | ids `pay-type-N`, `pay-amount-N`; a row that arrives with an amount is typed |
| `paymentTarget()` | Bill → `allocatedTotal()`; Advance with Job-wise → `jobAssignedTotal()`; else 0 |
| `splitPayment()` | unchanged |
| `spreadPayment()` | unchanged; `adjustmentLabel` is each form's own |
| `recalcAll()` | now `spreadPayment()` then `showTotals()`; the old body is renamed `showTotals()` |
| Add Payment | `addRow(); recalcAll();` |
| `.row-amount` `input` | mark typed (`value !== ''`), `showTotals()` |
| `.row-amount` `change` | `recalcAll()` |

Each form keeps its own wording (Supplier says "Paid", the others "Collected") and its own footer warning, which shows the difference when less than the total is typed.

**UX** (from `ui-ux-pro-max`)

- A validation error focuses the exact Type or Amount field (Error Placement).
- The difference stays visible next to the payment table. No new column, badge or hint.
- The skill had no match for "filled value the user can override". Never overwriting typed money is general practice.

## 5. Cases

Cases 1-10 of plan 084 section 5, on each form. In addition:

| # | Form | Action | Result |
|---|---|---|---|
| 11 | Transport, Supplier | Open from the due list with a bill of 1,000 | Row 1 = 1,000 |
| 12 | Supplier | Type less than the total | No row added. Footer says "Paid …" with the difference |

## 6. Progress checklist

### Phase 1 — Export money receipt

- [x] 1.1 Apply section 4 to `export-money-receipts/create.blade.php`.
- [x] 1.2 `ExportMoneyReceiptTest`: the create page has `splitPayment` and `spreadPayment`.
- [x] 1.3 `ExportMoneyReceiptTest`: a bill receipt into two accounts saves both rows.

### Phase 2 — Import money receipt

- [x] 2.1 Apply section 4 to `import-money-receipts/create.blade.php`.
- [x] 2.2 `ImportMoneyReceiptTest`: the create page has `splitPayment` and `spreadPayment`.
- [x] 2.3 `ImportMoneyReceiptTest`: a bill receipt into two accounts saves both rows.

### Phase 3 — Transport money receipt

- [x] 3.1 Apply section 4 to `transport-money-receipts/create.blade.php`.
- [x] 3.2 `TransportMoneyReceiptTest`: the create page has `splitPayment` and `spreadPayment`.
- [x] 3.3 `TransportMoneyReceiptTest`: a bill receipt into two accounts saves both rows.

### Phase 4 — Supplier payment

- [x] 4.1 Apply section 4 to `supplier-payments/create.blade.php`.
- [x] 4.2 `SupplierPaymentTest`: the create page has `splitPayment` and `spreadPayment`.
- [x] 4.3 `SupplierPaymentTest`: a bill payment from two accounts saves both rows.

### Phase 5 — Verify

- [x] 5.1 Run the four test files with `php artisan test --compact`, then `vendor/bin/pint --dirty --format agent`.
- [x] 5.2 Headless browser check of section 5 on all four forms, with scripted events and no JS errors.
- [x] 5.3 Update the Status here and in `README.md`.
