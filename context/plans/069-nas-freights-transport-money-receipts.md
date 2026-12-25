# 069 NAS Freights: separate money receipts for export, import and transport

Status: Built 2026-12-24. Migrations `2026_12_24_100001` to `100008` not run on the local database. Browser check open.
Date: 2026-12-24
Module: NAS Freights
Related: `068-nas-freights-export-import-money-receipts.md` (this plan replaces its shared design), `067-chevron-money-receipt-partial-collection.md`

## Goal

1. Export, import and transport each get their own money receipt module: controller, requests, service, models, tables, views and tests. A change for one business must not touch the other two.
2. Add transport money receipts with the same options and money rules as export and import.

Export and import keep today's screens, URLs, permissions, numbers and behaviour.

This is deliberately not the shared base controller pattern in `CLAUDE.md`. Do not merge the three back together. The price is that a fix to common behaviour is made three times.

## What each screen has

- Receipt For: Advance (general or job-wise) or Bill.
- Several payment rows: Cash, Cheque, Bank Transfer, Mobile Banking, Card, with bank, holder, cheque or card no, amount, cheque date. Bank is required for Cheque, Bank Transfer and Card.
- Per bill: Amount, AIT, VAT, Settle. Partial collection and over-collection (excess becomes advance).
- Party's advance balance, usable through an "Advance Adjustment" payment row.
- List with date and type filters, view, print, edit, delete.
- Received and Balance columns on the bill list.

| | Export | Import | Transport |
|---|---|---|---|
| Party | Customer or Overseas Agent | Customer | Customer |
| Bills | Saved export booking bills | Saved import booking bills | Confirmed customer bills |
| Job-wise advance | Export booking/job | Import booking/job | Transport booking (`job_no`) |
| Currency | Per receipt, with BDT rate | Per receipt, with BDT rate | BDT only |
| Receipt no | `FEMR-000001` | `FIMR-000001` | `FTMR-000001` |
| Extra field | | | Hard Copy No |

## Separation

`X` is `Export`, `Import` or `Transport`.

| Layer | Own file per business |
|---|---|
| Controller | `Controllers/NasFreights/XMoneyReceiptController`: HTTP only, extends `Controller` |
| Requests | `Requests/NasFreights/XMoneyReceipt/`: `Index`, `Create`, `Store`, `Edit`, `Update`, `Destroy`, `Show`, `Print`, `Lookup` |
| Service | `Services/NasFreights/XMoneyReceiptService`: save, delete, party bills, advance balance, bookings, form and print data |
| Models | `NasFreightsXMoneyReceipt`, `...Item`, `...Allocation` |
| Tables | `nas_freights_x_money_receipts`, `..._items`, `..._allocations` |
| Views | `views/nas-freights/x-money-receipts/`: `index`, `create`, `show`, `print`, each complete, no shared partial |
| Routes | `x-money-receipts.*`, own parameter name (`exportReceipt`, `importReceipt`, `transportReceipt`) |
| Tests | `tests/Feature/NasFreights/XMoneyReceiptTest.php` |

Each table holds only what its business needs. Only export has `party_type` and `overseas_agent_id`. Transport has no `currency` or `exchange_rate` and has `hard_copy_no`.

Removed after the move: `FreightMoneyReceiptController`, `FreightReceiptDirectionEnum`, `Requests/NasFreights/FreightReceipt/`, `NasFreightsFreightReceipt`, `...Item`, `...Allocation`, `views/nas-freights/freight-money-receipts/`.

Stays shared, because it is not NAS Freights receipt logic: `CollectionSplit` and `HasBillCollections` (Chevron uses the same money rules), `ActivityLogService`, `MoneyReceiptActivityEnum`, `NumberHelper`, `HasAuditUsers`, the layout, the routes file and `PermissionSeeder`. A rule that differs for one business goes into that business's service, not into these.

## Decisions (defaults; change before building)

| # | Question | Default |
|---|---|---|
| D1 | New transport screen beside today's "Money Receipts", or replace it? | Replace it. Two screens would give one bill two different balances. |
| D2 | Old transport receipts | Copy into the new tables and keep their numbers. A bill with a short old receipt shows its real balance and returns to Confirmed. |
| D3 | Which transport bills can be collected | Confirmed only, as today. The local database has 0 Confirmed, 199 Submitted and 291 Draft bills, so bills must be confirmed first. |
| D4 | Transport bill total | `total_amount` |
| D5 | Transport permissions | Reuse `freight.money-receipt.*` so roles keep access; add `edit` and `delete`. |
| D6 | Transport menu name | "Transport Money Receipts" under Collections |
| D7 | Accounting | No new voucher rules. The existing transport receipt source reads the new tables. |
| D8 | Old shared export and import tables | Keep the rows as a backup and drop their foreign keys. |
| D9 | `FreightMoneyReceiptTest` | Split into the export and import tests. Removing the old file needs a yes. |

## Code review

Why the shared code is split:
- `FreightReceiptRequest.php:L16`: 🟡 risk: any route that is not export counts as import. Own requests per business.
- `FreightMoneyReceiptController.php:L175, L501`: 🟡 risk: export-only conditions inside shared queries. Own service per business.
- `FreightReceiptDirectionEnum`: 🟡 risk: one file switches both businesses. Remove it.

Today's transport receipt:
- `MoneyReceiptController.php:L104`: 🔴 bug: any amount marks the bill `Paid`. Use the collection columns and balance.
- `MoneyReceiptController.php:L83`: 🟡 risk: bill loaded with no branch or status check. Scope both.
- `MoneyReceiptController.php:L62, L133`: 🟡 risk: bill and customer search not branch scoped.
- `StoreMoneyReceiptRequest::rules`: 🟡 risk: `payment_mode` accepts any value. Validate against the list.
- `CustomerBillController.php:L494`: 🟡 risk: `confirm` has no status check, so a `Paid` bill can go back to `Approved`. Refuse.
- `CustomerBillController::update` and `destroy`: 🟡 risk: no receipt guard. Block delete and a total below the collected amount.
- `ImportController.php:L236, L403`: 🔴 bug: re-import overwrites `total_amount` and `status` of a paid bill. Skip receipted bills and report the count.
- `BookingController::destroy`: 🟡 risk: a booking with a job-wise advance would hit a foreign key error. Block with a message.

## Moving export and import

The local database holds 1 import receipt, so rows are copied, never recreated. New migrations only; `2026_12_24_000002` is not edited.

1. Create the six export and import tables. Name the foreign keys and indexes by hand: the automatic names pass MySQL's 64 characters.
2. Copy rows by `direction`, keeping every `id`, so old links and receipt numbers stay. `export_bill_id` or `import_bill_id` becomes `bill_id`; the booking columns become `booking_id`. Skip ids already copied. Stop with an error if the row count or amount sum of any table differs.
3. Drop the foreign keys of the three old tables. Without this, a backup row would block deleting a bill or booking after its receipt is deleted.

The collection columns on the freight bills already hold the right amounts and are not recalculated. Old activity log rows keep the old class name; no screen loads it.

Code outside the module that must point to the new models:

| File | Change |
|---|---|
| `NasFreightsFreightExportBookingBill::allocations()` | Export allocation |
| `NasFreightsFreightImportBookingBill::allocations()` | Import allocation |
| `FreightExportBookingController::destroy` | Export allocation, `booking_id` |
| `FreightBookingController::destroy` | Import allocation, `booking_id` |
| `tests/CreatesFreightReceiptAllocations` | One trait for export, one for import; update the four tests that use it |
| `AuditModelCoverageTest` excluded list | The item and allocation models of all three |

## Transport

### Bill model

`NasFreightsCustomerBill` uses `HasBillCollections` and adds:
- `allocations()`, `collectableAmount()`, `jobRefNo()` (first job no, `+N` when more: one bill has many bookings, through `items.booking`);
- a `currency` attribute that returns `BDT`;
- status sync: after a collection, `Paid` when the balance is 0 or less, else `Approved`.

The bills of a party are those with its `customer_id`, in the active branch, with status `Approved`. A `Paid` bill is listed only when editing its own receipt. An allocation made on a bill has no booking.

### Database

1. The three transport tables.
2. `nas_freights_customer_bills`: `received_amount`, `received_ait`, `received_vat`, `settled_amount`, `excess_amount`.
3. Permissions `freight.money-receipt.edit` and `.delete`, also in `PermissionSeeder`.
4. Copy old receipts from `nas_freights_money_receipts`, then fill the bill collection columns and status. The old table stays untouched. Skips a `receipt_no` already there.

| Old column | Goes to |
|---|---|
| `receipt_no`, `receipt_date`, `hard_copy_no`, `customer_id`, `customer_name` | same fields on the receipt (`customer_name` to `party_name`) |
| `branch_id` | receipt branch; the bill's branch when empty |
| `bill_id`, `amount_received` | one Bill allocation |
| `payment_mode`, `reference_no` | one payment row; `Online` becomes `Mobile Banking`; reference to cheque or card no |
| `note` | `description` |
| no `bill_id` (bill deleted) | receipt with no allocation; old bill no written into `description` |

### Old screen and other readers

`money-receipts.*` routes, controller, requests and views are removed. The old model and table stay.

| Place | Change |
|---|---|
| Customer Due "Receive Payment" | New form with the customer selected and that bill ticked |
| Customer Bill list | Received, Balance and `Partial` badge |
| Dashboard receipt totals | New tables, money rows only (no Advance Adjustment) |
| Dashboard and Customer Due amounts | Balance, not `total_amount` |
| `Sources/NasFreights/MoneyReceiptSource` | New tables, one entry part per money row |
| `MatchOptions` `freights_payment_mode` | Add `Mobile Banking`, `Card`; keep `Online` |

## Form UI

Each form looks and behaves like today's export and import form, so staff learn it once.

- Every input has a label and an example placeholder; dropdowns name what they pick.
- Inputs are written out one by one, not built in a loop or switch.
- Each error sits under its field and is also announced; a toast alone is not enough.
- Money is right-aligned. Status badges carry text, not colour only.
- Tables scroll inside their own box on small screens.
- Save shows a spinner and is disabled while sending. Delete asks to confirm. Icon buttons have labels.

## Progress checklist

### Phase 1: safety net
- [ ] Split `FreightMoneyReceiptTest` into export and import tests, all cases kept, green on today's code
  - The split was done together with the code change, not on the old code first, so it is left open. The export and import tests are green on the new code.

### Phase 2: export module
- [x] Migration: export tables and data copy, with a count and sum check
- [x] Models, service, requests, controller, routes
- [x] Views: list, form, view, print
- [x] Export bill and booking point to the export allocation; export tests green

### Phase 3: import module
- [x] Migration: import tables and data copy, with a count and sum check
- [x] Models, service, requests, controller, routes
- [x] Views: list, form, view, print
- [x] Import bill and booking point to the import allocation; import tests green

### Phase 4: remove the shared code
- [x] Delete the shared controller, enum, requests, models and views
- [x] Migration: drop the old tables' foreign keys
- [x] Update the test traits and the audit coverage list

### Phase 5: transport module
- [x] Migrations: transport tables, bill columns, permissions; `PermissionSeeder`
- [x] `NasFreightsCustomerBill`: collections, `jobRefNo`, `currency`, status sync
- [x] Models, service, requests, controller, routes
- [x] Views: list, form, view, print; menu, sidebar search, Customer Due link

### Phase 6: transport old data
- [x] Copy migration, tested on short, full, no-bill and second-run cases
- [x] Remove the old screen

### Phase 7: transport guards and totals
- [x] Bill confirm, update and delete guards; booking delete guard; both bill imports skip receipted bills
- [x] Received and Balance on the Customer Bill list and Customer Due; dashboard totals
- [x] Accounting source and payment mode list

### Phase 8: verify
- [x] `TransportMoneyReceiptTest`: partial, AIT/VAT, settle, excess, adjustment, branch scope, permissions, guards
- [x] Search check: no file of one business names a class, table or view of another
- [x] Update the tests that use the old transport routes or table; freight, activity log, audit and accounting tests pass; Pint
- [ ] Browser check of all three forms, lists, views and prints

### Built differently or added
- A transport receipt posted to accounting cannot be edited or deleted: posted vouchers name it by its id.
- A customer bill with money receipts cannot be moved to another customer.
- `CollectionSplit` and `HasBillCollections` stay shared, because Chevron uses them too.
- Migration tests are in `SeparateMoneyReceiptMigrationTest`.

## Out of scope

Supplier payments, voucher posting rules, bulk confirm of bills, splitting the Chevron or NAS Trading receipts.
