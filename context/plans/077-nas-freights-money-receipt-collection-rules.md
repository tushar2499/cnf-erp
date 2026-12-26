# 077 — NAS Freights money receipts: bill collection rules (Export, Import, Transport)

Status: In progress. Forms, list tables and print pages built; tests and headless Chrome checks done 2026-12-26; click-through in the running app is open.
Date: 2026-12-26
Module: NAS Freights
Related: `076-chevron-money-receipt-select2-auto-settle.md` (source of the rules), `068`, `069`

## 1. What is wanted

The bill collection rules of the Chevron money receipt, on the three NAS Freights money receipts.

## 2. Rules

| # | Rule |
|---|------|
| R1 | Bill row order: Balance, AIT, VAT, Payable, Amount, Settle, Remaining. |
| R2 | Payable = Balance − AIT − VAT, never below 0, with a total for the ticked bills. |
| R3 | Amount takes Payable when a bill is ticked and follows AIT and VAT until it is typed by hand. |
| R4 | A row that covers the balance is settled by itself: Settle ticked and locked. Below the balance the box is free, and a hand tick writes off the rest. |
| R5 | On edit, a saved full row does not come back as a hand write-off. |
| R6 | Every dropdown is a Select2. |
| R7 | Separate cards in this order: Receipt Information, Outstanding Bills or Booking-wise Advance, Payment Details, Description. |
| R8 | A server error on VAT shows on the bill row. |

## 3. Current state

The three forms are near copies. Line numbers are in each `create.blade.php`, as of 2026-12-26.

| Finding | Export | Import | Transport |
|---------|--------|--------|-----------|
| 🔴 risk: the edit form ticks Settle by hand on a row saved as settled (see below) | L722 | L708 | L699 |
| 🔴 bug: a ticked bill takes the full balance as Amount, so AIT or VAT typed after shows as Excess | L856 | L838 | L825 |
| 🟡 Amount stands before AIT and VAT; no Payable | L176 | L166 | L157 |
| 🟡 Dropdowns that are not Select2 | Currency, Type, Bank | Currency, Type, Bank | Type, Bank |
| 🟡 Bill and advance panels sit inside Receipt Information | L152 | L142 | L133 |
| 🔵 VAT server error is not shown | L728 | L714 | L705 |

**The first finding is live in the working tree.** All three NAS Freights services call `App\Services\MoneyReceipt\CollectionSplit`. Plan 076 changed it to save `is_settled = true` for a fully covered row. The NAS Freights edit forms tick Settle from that value. If the user then lowers the Amount, the tick stays and the rest is written off; only the Remaining column ("Settles x") shows it. Phase 1 closes this.

## 4. Design

- **Files:** the three `create.blade.php` views (create and edit share a view) and their tests. No controller, service, request or database change: `CollectionSplit` already does R4 on the server.
- **Separate businesses:** each view gets its own copy of `select2Box`, `redraw`, `payable`, `fillAmount` and `syncSettle`. No shared partial. Source to copy from: `resources/views/chevron/cnf/money-receipts/create.blade.php`.
- **Row flags:** `typed` on Amount (R3), `byHand` on Settle (R4, R5).
- **Currency:** Export and Import work in the receipt currency, Transport in BDT. Same formula.
- **Payment card:** Total Collected moves from the header to the foot of the payment table. "Add" becomes "Add Payment" (outline button).
- **Unchanged:** Party Type, Currency and Rate, Hard Copy No, advance rules, Customer and Party wording.

Receipt Information fields:

| Export | Import | Transport |
|--------|--------|-----------|
| Date, Party Type, Party, Currency, Rate, Receipt For, Advance For | Date, Customer, Currency, Rate, Receipt For, Advance For | Date, Customer, Hard Copy No, Receipt For, Advance For |

To watch:

- Transport opened from a bill (`?bill_id=`): the preselected row arrives with Amount = balance, so it is not `typed` and follows AIT and VAT.
- Rows fully paid before plan 076 have `is_settled = false`. The form shows them ticked and saves them as settled on the next update. Balances do not change.
- Changing Currency or Party Type reloads the bills (`partyChanged`). Check it still fires with Select2.

## 5. Phases

### Phase 1: Settle box, all three forms

- [x] Export: `syncSettle` and `byHand`; on edit set `byHand` only for a row below the balance.
- [x] Import: the same.
- [x] Transport: the same.

### Phase 2: Export

- [x] Columns per R1, Bill Date under Bill No, Payable total.
- [x] Amount follows AIT and VAT.
- [x] VAT error on the row.
- [x] Cards per R7, Total Collected in the payment table foot, "Add Payment".
- [x] Select2 on Party, Booking/Job, Currency, Type, Bank.
- [x] Tests: column order; a fully paid row is saved as settled without the tick, a part paid row is not.

### Phase 3: Import

- [x] Columns per R1, Bill Date under Bill No, Payable total.
- [x] Amount follows AIT and VAT.
- [x] VAT error on the row.
- [x] Cards per R7, Total Collected in the payment table foot, "Add Payment".
- [x] Select2 on Customer, Booking/Job, Currency, Type, Bank.
- [x] Tests: the same two as Export.

### Phase 4: Transport

- [x] Columns per R1, Bill Date under Bill No, Payable total.
- [x] Amount follows AIT and VAT, also on a preselected bill.
- [x] VAT error on the row.
- [x] Cards per R7, Total Collected in the payment table foot, "Add Payment".
- [x] Select2 on Customer, Booking/Job, Type, Bank.
- [x] Tests: the same two as Export.

### Phase 5: Verify

- [x] `php artisan test --compact --filter=MoneyReceipt` (known failure, not from this work: Chevron `customer list shows the stored advance balance`).
- [x] Pint, page script syntax check.
- [x] Headless Chrome on each form: the settle cases of plan 076, every dropdown Select2, no script error.
- [ ] Click-through in the running app: save and edit one receipt of each kind.

## 6. List tables and print pages (added 2026-12-26)

**List tables** follow the Chevron money receipt list: filters and Export in the card header, a search box per text column, sticky header. Columns are unchanged.

**Print pages** follow the structure of `resources/views/chevron/cnf/money-receipts/print.blade.php`. Each business keeps its own file.

| Part | Content |
|------|---------|
| Toolbar | Print, Close |
| Letterhead | Logo or initials, company, branch and address, phone and email |
| Title | Export / Import / Transport Money Receipt |
| Boxes | Party; Receipt No, Date, Receipt For, Method. Rate / BDT for a foreign currency (Export, Import); Hard Copy No (Transport) |
| Amount | Currency and total, in words |
| Bills | Bill No, Collected Amount, total. Nothing else about the bill on paper (user, 2026-12-26) |
| Advance | #, Booking/Job No, Amount, total |
| Payment details | #, Type, Bank, Holder, Cheque / Card No, Cheque Date, Amount, total |
| End | Remarks, cheque note, two signatures, printed-on footer |

The only code change besides the views is `branch` in each service's `documentData()`.

### Phase 6: List tables

- [x] Export, Import and Transport list pages in the Chevron table style, with column search.
- [x] Payment column search and Type badge in the three controllers.
- [x] Tests and headless Chrome check.

### Phase 7: Print pages

- [x] `branch` in `documentData()` of the three services.
- [x] Export print page.
- [x] Import print page.
- [x] Transport print page.
- [x] Tests: bill receipt and advance receipt show the sheet parts.
- [x] Headless Chrome: the sheet looks right and fits one A4 page.
- [x] Bills table: only the bill and the collected amount, on all three pages, with tests.
- [x] Bills table: two columns only, Bill No and Collected Amount. Payment details kept.
