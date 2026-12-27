# 083 — NAS Freights: supplier payment works like the transport money receipt

Status: Built 2026-12-27 with the section 8 defaults; local migrations and browser check open
Date: 2026-12-27
Module: NAS Freights (transport)
Related: `069-nas-freights-transport-money-receipts.md`, `077-nas-freights-money-receipt-collection-rules.md`, `081-nas-freights-customer-bill-list-tabs.md`

## 1. What is wanted

The supplier payment behaves like the transport money receipt, with these differences:

- We pay the supplier instead of collecting from a customer.
- The supplier gives us their money receipt number and date. Both are optional.
- A supplier bill can be paid only after it is confirmed, as with a customer bill.

## 2. Today against wanted

| Point | Supplier payment today | Wanted (same as money receipt) |
|---|---|---|
| Payment for | One bill | Advance, or Bill (many bills) |
| Payment rows | One mode, one amount | Many rows: type, fund, cheque/card, date, amount |
| Part payment | Bill becomes Paid on any amount | Bill stays Confirmed until balance is 0 |
| AIT, VAT, Settle | None | Per bill row |
| Advance | None | General or job-wise, adjusted later |
| Actions | Create, view | Create, view, print, edit, delete |

Local data on 2026-12-27: supplier bills 264 Draft, 1 Approved, 1 Paid. One payment (SP-000001, 219,500.00, full amount).

## 3. Decisions

| # | Decision |
|---|---|
| D1 | Full parity with the money receipt, including Advance, job-wise advance and Advance Adjustment. |
| D2 | New optional fields on the payment: **Supplier Money Receipt No** and **Supplier Money Receipt Date**. No uniqueness check. |
| D3 | Payable bills: status `Approved`, active branch, selected supplier, balance above 0. A `Paid` bill appears only inside its own payment when editing. |
| D4 | Bill status is `Paid` when the balance is 0, else `Approved`. |
| D5 | Existing numbers (`SP-000001`) and the number format do not change. |
| D6 | `amount_paid` stays the payment total. Payment rows and bill rows move to two new tables. Old columns `bill_id`, `bill_no`, `bill_amount`, `payment_mode`, `reference_no` stay, filled for old rows only. |
| D7 | Never write `Mobile Banking` or `Card` to the old `payment_mode` column: it is an enum without them. |
| D8 | The supplier payment gets its own service. It shares no code with the receipt services except `CollectionSplit` and `HasBillCollections`. |
| D9 | The bill's collected columns keep the trait names (`received_amount`, ...). On a supplier bill, "received" means paid. |
| D10 | Accounting posts money rows only, not Advance Adjustment, AIT or VAT. This matches the money receipt source. |
| D11 | A posted voucher blocks edit and delete of its payment (`freights.supplier_payment:{id}`). |
| D12 | The payment date, money receipt number and date inputs on the supplier bill form stay as they are. |

## 4. Review of the current code

`app/Http/Controllers/NasFreights/SupplierPaymentController.php`

- L59: 🔴 bug: `getBills` has no branch filter or permission check. Replace with a FormRequest lookup scoped to the branch.
- L80: 🔴 bug: no status check, branch check or row lock. A Draft, Paid or other-branch bill can be paid, twice on double submit. Lock the row and require `Approved`.
- L92: 🔴 bug: `amount_paid` has no maximum. Money above the balance must become supplier advance.
- L101: 🔴 bug: the bill becomes `Paid` on any amount, so the rest of the due disappears. Set the status from the balance.
- L115: 🟡 risk: `show` has no branch guard.
- L123: 🟡 risk: `searchSuppliers` reads all branches with no permission check.
- L34: 🟡 risk: `latest()` overrides column sorting. Apply it only when the request has no `order`.

`app/Http/Requests/NasFreights/SupplierPayment/StoreSupplierPaymentRequest.php`

- L23: 🟡 risk: `payment_mode` is only `required`, so a bad value fails in the database. Use `Rule::in` on the row types.

`app/Http/Controllers/NasFreights/SupplierBillController.php`

- L271: 🔴 bug: `confirm` accepts a Paid bill and returns it to `Approved`, so it can be paid again. Allow Draft and Submitted only.
- L217: 🔴 bug: `update` has no status check. Allow Draft and Submitted only.
- L282: 🔴 bug: `destroy` deletes a Paid bill on a direct request. Refuse Paid bills and bills with payments.

`resources/views/nas-freights/supplier-bills/show.blade.php`

- L63-69: 🔴 bug: a Paid bill shows the DRAFT badge. Add the PAID badge.

`app/Http/Controllers/NasFreights/ImportController.php`

- L190-198: 🟡 risk: imported payments get no `branch_id`, so the branch list hides them. Not changed here (Q3).

## 5. Data

One schema migration, one data migration, one permission migration. All with `hasTable` / `hasColumn` guards and short index names.

- `nas_freights_supplier_payments`: add `payment_for` (string 10, default `Bill`), `supplier_mr_no` (string 100, null), `supplier_mr_date` (date, null). `note` is the description. `hard_copy_no` stays.
- `nas_freights_supplier_payment_items` (new): `payment_id` (FK cascade), `payment_type`, `fund_id`, `cheque_card_holder`, `cheque_card_no`, `amount`, `cheque_date`, timestamps.
- `nas_freights_supplier_payment_allocations` (new): `payment_id` (FK cascade), `bill_id` (FK restrict), `booking_id` (FK restrict), `amount`, `ait_amount`, `vat_amount`, `settled_amount`, `excess_amount`, `is_settled`, timestamps.
- `nas_freights_supplier_bills`: add `received_amount`, `received_ait`, `received_vat`, `settled_amount`, `excess_amount` (decimal 15,2, default 0).

Backfill, safe to run twice (skip payments that already have item rows):

1. One item row per payment: `payment_mode`, `reference_no` as cheque/card number, `amount_paid`.
2. For payments with a bill, oldest first: allocate up to the bill's remaining balance, the rest is excess.
3. If the bill is already `Paid` and a balance remains, record it as settled on the last payment, so the bill stays `Paid`.
4. Fill the bill's five collected columns from the allocations.

A payment without a bill keeps `payment_for = Bill` with no bill row, so it adds no advance balance.

## 6. Screens

Copy the money receipt screens and keep their look. Differences:

| Money receipt | Supplier payment |
|---|---|
| Money Receipt Date | Payment Date |
| Customer Name | Supplier Name |
| Collected / Payable / Total Collected | Paid / Payable / Total Paid |
| (none) | Supplier Money Receipt No, placeholder `e.g. MR-2041` |
| (none) | Supplier Money Receipt Date, help text "Optional" |

```
Payment Information
[Payment Date*] [Supplier Name*        ] [Hard Copy No]
[Payment For: Advance | Bill] [Supplier MR No] [Supplier MR Date]
Outstanding Bills      (checkbox, bill no/date, job, amount, paid, balance, AIT, VAT, payable, amount, settle, remaining)
Payment Details        (type, fund, cheque holder, cheque no, amount, cheque date)
Description
[Save] [Cancel]
```

UI rules (from `ui-ux-pro-max`, within the receipt's existing patterns):

- Every input has a visible label and an example placeholder.
- Write the header fields and the two "Payment For" radios out by hand, not in a loop.
- A failed save keeps the typed values, shows the error on the field and moves focus to the first bad field.
- Tables sit in `table-responsive`; amounts are right-aligned.
- Icon-only buttons have `title` and `aria-label`. Status badges carry text, not colour only.
- Save is disabled while the form submits.

## 7. Phases

Build method, to keep token use low: copy each receipt file with `cp`, then change names and labels with targeted edits. Do not retype the 1035-line form. Read only the block being changed.

### Phase 1 — Data

- [x] 1.1 Schema migration (section 5).
- [x] 1.2 Backfill migration (section 5).
- [x] 1.3 Permission migration and `PermissionSeeder`: `freight.supplier-payment.edit`, `.delete`, `.print`. Follow `2026_12_24_100007`.

### Phase 2 — Models

- [x] 2.1 `NasFreightsSupplierPayment`: type and row-type constants, `items()`, `allocations()`, new fillable fields, casts.
- [x] 2.2 New `NasFreightsSupplierPaymentItem` and `NasFreightsSupplierPaymentAllocation`.
- [x] 2.3 `NasFreightsSupplierBill`: `HasBillCollections`, `collectableAmount()`, `allocations()`, status sync (as in the customer bill).

### Phase 3 — Service, requests, controller, routes

- [x] 3.1 `SupplierPaymentService`, copied from `TransportMoneyReceiptService`. Party = supplier of the branch; bill number = `pay_order_no`; job-wise advance = bookings that have an item of this supplier.
- [x] 3.2 Requests: Store, Update, Edit, Destroy, Print, Lookup; adjust Index, Create, Show.
- [x] 3.3 `SupplierPaymentController` mirroring `TransportMoneyReceiptController`, with the branch guard.
- [x] 3.4 Routes: add `search-parties`, `party-bills`, `party-bookings`, `party-advance`, edit, update, destroy, print. Remove `get-bills` and `search-suppliers`.
- [x] 3.5 `SupplierPaymentActivityEnum`: add UPDATE and DELETE; log all three.

### Phase 4 — Payment screens

- [x] 4.1 Create/edit form, with `?bill_id=` pre-selecting a bill (the due list already links this way).
- [x] 4.2 List: type filter, date filter, columns Type, Bill / Job, Payment, Supplier MR No, row buttons. Keep the export buttons.
- [x] 4.3 View page.
- [x] 4.4 Print page. Cells wrap; nothing is cropped.

### Phase 5 — Supplier bill side

- [x] 5.1 Guards on confirm, update, destroy (section 4).
- [x] 5.2 List: **Pay** button on confirmed bills with a balance; column **Payment No**; "Partial" note.
- [x] 5.3 View page: PAID badge, paid amount, balance, payments with supplier MR number and date.

### Phase 6 — Readers of the old columns

- [x] 6.1 `SupplierPaymentSource`: one part per money row; narration lists the allocated bills or "as advance".
- [x] 6.2 Supplier due list and dashboard due: use the balance, not `total_amount`.
- [x] 6.3 Dashboard payment totals: sum money rows, so an adjusted advance is not counted twice.
- [x] 6.4 Supplier payment import: write the item row too; skip a payment that has bill rows, so a re-upload does not overwrite it.

### Phase 7 — Verify

- [x] 7.1 New `tests/Feature/NasFreights/SupplierPaymentTest.php`: full, part and excess payment; AIT, VAT, settle; advance and adjustment; edit and delete restore the bill status; Draft, Paid and other-branch bills refused; optional MR fields; posted voucher blocks change; permissions.
- [x] 7.2 Tests for the bill guards and the backfill (run twice).
- [x] 7.3 Update and run the activity log, import, audit and permission seeder tests that name supplier payments.
- [x] 7.4 `vendor/bin/pint --dirty --format agent`.
- [ ] 7.5 Browser check: confirm a bill, pay part, pay the rest, edit, delete, print.

Migrations are not run on the local database without a yes.

## 8. Open questions (defaults apply if unanswered)

| # | Question | Default |
|---|---|---|
| Q1 | Add status tabs to the supplier bill list, like plan 081? | No |
| Q2 | Remove the money receipt inputs from the supplier bill form now that the payment has them? | Keep (D12) |
| Q3 | Should imported payments get the active branch? | Not changed |
| Q4 | Should AIT and VAT deducted from suppliers post to accounting? | No (D10) |
