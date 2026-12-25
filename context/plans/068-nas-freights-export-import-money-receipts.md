# 068 NAS Freights: export and import money receipts

Status: Built and tested 2026-12-24. Browser check open; migrations not run on the local database
Date: 2026-12-23
Module: NAS Freights
Related: `067-chevron-money-receipt-partial-collection.md`, `061-nas-freights-export-booking-list-bill-amount.md`, `065-nas-freights-import-job-bills.md`, `069-nas-freights-transport-money-receipts.md` (planned: replaces the shared controller, tables and views below with separate ones)

## Goal

Money receipts for freight export bills and freight import bills, working like the Chevron receipt after plan 067. Export and import have separate menu items, lists, forms and permissions. The existing Money Receipts screen (transport customer bills) stays as it is.

Build after 067. Money rules (Amount, AIT, VAT, Settle, excess, balance) are the ones in 067.

## What each screen has

- Receipt For: Advance (general or job-wise) or Bill.
- Several payment rows: type (Cash, Cheque, Bank Transfer, Mobile Banking, Card), bank from Settings > Banks, holder, cheque or card no, amount, cheque date. Bank is required for Cheque, Bank Transfer and Card.
- Per bill: Amount, AIT, VAT, Settle.
- Advance balance of the party, usable through an "Advance Adjustment" payment row.
- List with date filters, view, print, edit, delete.
- Received and Balance columns on the freight bill list.

| | Export | Import |
|---|---|---|
| Party | Customer or Overseas Agent (same split as the bill type) | Customer |
| Bills | Saved export booking bills | Saved import booking bills |
| Job-wise advance | Export booking/job | Import booking/job |
| Receipt no | `FEMR-000001` | `FIMR-000001` |

## Decisions (defaults; change before building)

| # | Question | Default |
|---|---|---|
| D1 | Currency of a receipt | One currency per receipt. It collects only bills in that currency, with balances kept in it. The receipt stores the day's exchange rate for the BDT value (1 for BDT). Advance balances are per currency. |
| D2 | Which bills can be collected | All saved bills (see Build notes) |
| D3 | Bill total used | Total including VAT, in the bill currency (`totalWithVat()`) |
| D4 | Separate advance statement page | No. The form shows the balance. |
| D5 | Accounting voucher posting | Not in this plan |

## Code review (existing freight receipt, do not copy)

- `MoneyReceiptController.php:L104`: 🔴 bug: any amount marks the bill `Paid`. Partial collection is lost.
- `MoneyReceiptController.php:L83`: 🟡 risk: bill loaded with no branch or status check. Scope both in the new code.
- `MoneyReceiptController.php:L62, L133`: 🟡 risk: bill and customer search not branch scoped.
- `FreightExportBookingBillController.php:L222, L313` and `FreightImportBookingBillController.php:L148, L185`: 🟡 risk: update and destroy know nothing about receipts. Add guards.
- Import bill table cascades from the booking. 🟡 risk: deleting a booking with a collected bill would hit a foreign key error. Block with a message.

The first three are in the transport screen and are not fixed by this plan.

## Design

- One shared abstract controller with an Export child and an Import child; the child supplies bill model, party, permission prefix and route prefix.
- Routes: `export-money-receipts.*`, `import-money-receipts.*`.
- Views: shared form, list, view and print; one party partial per variant; fields written out plainly.
- Menu: "Export Money Receipts" and "Import Money Receipts" under Collections, also in sidebar search.
- Permissions: `freight.export-money-receipt.*` and `freight.import-money-receipt.*` (list, view, create, edit, delete, print), added by migration and `PermissionSeeder`.

Tables (with `created_by`, `updated_by`):

| Table | Main columns |
|---|---|
| `nas_freights_freight_receipts` | direction, receipt_no, branch_id, receipt_date, receipt_type, party_type, customer_id, overseas_agent_id, party_name, currency, exchange_rate, total_amount, description |
| `nas_freights_freight_receipt_items` | receipt_id, payment_type, bank_id, cheque_card_holder, cheque_card_no, amount, cheque_date |
| `nas_freights_freight_receipt_allocations` | receipt_id, export_bill_id, import_bill_id, export_booking_id, import_booking_id, amount, ait_amount, vat_amount, settled_amount, excess_amount, is_settled |

Bill foreign keys restrict delete. Both bill tables get `received_amount`, `received_ait`, `received_vat`, `settled_amount`, `excess_amount`.

## Form UI

- Same layout and behaviour as the Chevron form after 067, so staff learn it once.
- Every input has a label and an example placeholder; dropdowns name what they pick.
- Currency and exchange rate sit beside the date. Changing party or currency reloads the bills.
- Errors sit on the field, plus a toast. Save button shows a spinner. Delete asks to confirm.

## Progress checklist

### Phase 1: data and access
- [x] Migrations: three receipt tables, five columns on both bill tables, permissions
- [x] Models, activity log enum cases, receipt number series

### Phase 2: export receipts
- [x] Shared controller, requests, export routes
- [x] Form, list, view, print
- [x] Customer and overseas agent parties, advance and adjustment

### Phase 3: import receipts
- [x] Import controller child, requests, routes, party partial
- [x] Form, list, view, print

### Phase 4: bills and menu
- [x] Received, Balance and status badge on both freight bill lists
- [x] Bill guards: no delete, currency change or total below collected once receipted
- [x] Booking delete guard
- [x] Menu and sidebar search entries

### Phase 5: verify
- [x] Feature tests for both directions: partial, AIT/VAT, settle, excess, adjustment, currency mismatch, branch scope, permissions, bill guards
- [x] Existing freight tests pass; Pint
- [ ] Browser check of both forms, lists and prints

## Build notes (2026-12-24)

- Migrations: `2026_12_24_000002` (tables and bill columns), `2026_12_24_000003` (permissions).
- D2 changed: freight bills are always saved as Draft and have no confirm step, so "Confirmed only" would have left nothing to collect. Every saved bill can be collected.
- Older freight tests that build their own tables use `tests/CreatesFreightReceiptAllocations.php`.

## Out of scope

Transport money receipts, voucher posting, exchange gain or loss entries, supplier payments.
