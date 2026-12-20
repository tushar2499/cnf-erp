# NAS Freights: customer business type (Transport, Import, Export)

**Status:** Plan only
**Date:** 2026-12-20
**Module:** NAS Freights
**Related:** [028-nas-freights-import-booking-requirements.md](028-nas-freights-import-booking-requirements.md) (import quick add), [031-admin-role-permissions-by-business.md](031-admin-role-permissions-by-business.md) (same three business names), [029-nas-freights-mushak-customer-name.md](029-nas-freights-mushak-customer-name.md)

## Goal

- Every new NAS Freights customer belongs to one business type: Transport, Import or Export.
- A customer name is unique inside its business type. The same name may exist once in each type.
- Each business module offers and lists only its own customers.
- More business types will be added later.
- No existing customer row is changed. The new column stays empty on old rows.

## Decisions (defaults used unless changed)

| # | Question | Default |
|---|---|---|
| D1 | Old customers have no type. Where do they show? | In the pickers of **every** module, until someone sets a type on the edit form. Hiding them would empty every dropdown. |
| D2 | What makes a customer unique? | Branch + business type + name. Spaces are collapsed and letter case is ignored. |
| D3 | A new name matches an old untyped customer in the same branch | Blocked. The message says to edit that customer and set its type. |
| D4 | One client works in Transport and Export | Two customer records, each with its own code, due list, receipts and accounting ledger. |
| D5 | Can the type be set or changed on edit? | Only if all of the customer's records belong to the new type. An untyped customer used by two businesses stays untyped. Once set, it cannot be cleared. |
| D6 | Separate permissions per business? | No. The current `freight.customer.*` permissions stay. |
| D7 | Where is the list of types kept? | A PHP enum, stored as a plain string column, so a new type needs no migration. |

Local database on 2026-12-20: 86 customers, 84 distinct names, 11 used by Transport, 13 by Export, 0 by Import, 1 by both Transport and Export, 63 unused.

## Which screen uses which type

"Picker" means the customer search dropdown. A module picker shows its own type plus untyped customers.

| Type | Screen | Code |
|---|---|---|
| Transport (menu: Local Logistics) | Transport Booking form and quick add; Booking Report, Bill Summary, Bill Details filters | `BookingController::searchCustomers`, `bookings/create.blade.php` |
| Transport | Customer Bill form | `CustomerBillController::searchCustomers` |
| Transport | Money Receipt | `MoneyReceiptController::searchCustomers` |
| Transport | Customer Due list | `DueListController::searchCustomers` |
| Transport | Excel imports (bookings, bills, bill summary) | `ImportController::customerId` |
| Import | Freight Import Booking/Job form and quick add | `FreightBookingController::searchCustomers`, `_quick-add.blade.php` |
| Import or Export | RFQ, following the RFQ's own Type field | `RfqController::searchCustomers` |
| Export | Export Booking/Job form and quick add | `FreightExportBookingController::searchCustomers`, `quickStoreCustomer` |
| Export | Export booking API import | `FreightExportBookingImportController` |
| All | Customers page, accounting party picker, dashboard count | `CustomerController`, `PartyDirectory` |

## Screen design

Customers page: tabs are plain links, so each view has its own address (`?business_type=import`, `?business_type=none` for Not set). Tabs wrap on a narrow screen.

```
Customers                                          [+ Add New Customer]
[All] [Transport] [Import] [Export] [Not set]
# | Action | Code | Name | Business Type | BIN No | Group | Mobile | Status
```

- Business Type cell: a badge with the type name, or "Not set". The text carries the meaning, not the colour.
- A module tab lists only that type. Untyped customers are found under All and Not set.
- Add and edit form: **Business Type** is the first field, required, placeholder "Select business type", preselected from the current tab. Its error shows under the field and is linked with `aria-describedby`.
- Quick add inside a booking form: no new dropdown. The type is fixed by the module and the title names it, for example "New Import Customer".
- Sidebar: a **Customers** link inside Local Logistics, Freight Import and Freight Export opens the matching tab. Stakeholders > Customers opens All.

## Review of the current code

Problems that this change would turn into bugs, to be fixed with it:

- `FreightBookingController.php:L236-237`: 🔴 bug: ungrouped `orWhere`; a type filter added here would leak other types. Wrap name and code in one closure.
- `FreightExportBookingController.php:L246-247`: 🔴 bug: same ungrouped `orWhere`. Same fix.
- `RfqController.php:L326-327`: 🔴 bug: same ungrouped `orWhere`. Same fix.
- `ImportController.php:L63-64`: 🔴 bug: customer map is keyed by name over all rows; with one name in two types the last row wins. Load Transport plus untyped only, typed row first.
- `FreightExportBookingImportController.php:L335,L738-749`: 🔴 bug: matches by name over all types and creates without a type. Match Export plus untyped, create as Export.
- `PartyDirectory.php:L70-75`: 🟡 risk: the accounting picker would show two identical names. Append the type name.
- `bookings/create.blade.php:L659-663`: 🟡 risk: quick add shows only "Failed to save customer." and hides the duplicate message. Show the server's message.
- `ValidatesFreightImportBooking.php:L30`, `StoreFreightExportBookingRequest.php:L21`, `UpdateFreightExportBookingRequest.php:L20`, `StoreBookingRequest.php:L22`, `UpdateBookingRequest.php:L22`: 🟡 risk: any customer id is accepted. Check the customer's type. RFQ requests have no customer rule at all.

Seen, not changed here:

- `CustomerController.php:L58,L127,L180`: 🟡 risk: a customer of another branch can be opened, edited or deleted by id.
- Import, Export, RFQ, Customer Bill and Due List pickers search all branches, while the Customers page and Transport Booking use the current branch only. ❓ q: intended?

## Adding a business type later

1. Add a case to the enum.
2. Add its record tables to `businessTypesInUse()`.
3. Filter its picker with `forBusiness()` and give its quick add the fixed type.
4. Add its sidebar Customers link. The tabs, form options and badges read the enum.

## Phases

### Phase 1: Column, types and rules

- [ ] 1.1 Add `App\Enums\NasFreights\CustomerBusinessTypeEnum` (`transport`, `import`, `export`) with a label method.
- [ ] 1.2 Migration: nullable `business_type` string(20) after `branch_id`, unique index on `branch_id`, `business_type`, `name`; `down()` drops both. No data update. Untyped rows are NULL, so the index cannot fail on them.
- [ ] 1.3 Run the migration on the local database, after asking.
- [ ] 1.4 Model: fillable, enum cast, `forBusiness()` scope (that type or NULL), `businessTypesInUse()` (Transport: bookings, customer bills. Import: freight bookings, import RFQs. Export: export bookings, export RFQs), `nameTaken()`.
- [ ] 1.5 `StoreCustomerRequest`: `business_type` required and a valid case; duplicate check against the same type and untyped rows of the branch; error on `name`; spaces in the name collapsed.
- [ ] 1.6 `UpdateCustomerRequest`: D5 rules; duplicate check only when name or type changes, so old duplicate names stay editable. A type-only change is checked against the same type only, so two old rows with one name can be given different types.
- [ ] 1.7 `CustomerController` store and update save the type.
- [ ] 1.8 Tests in `tests/Feature/NasFreights/CustomerBusinessTypeTest.php`: required on create; duplicate blocked in the same type and against untyped; allowed in another type and another branch; old customer editable without a type; type change blocked when records belong elsewhere.

### Phase 2: Customers page and menu

- [ ] 2.1 Tabs and tab filter on the list, type kept in the address.
- [ ] 2.2 Business Type column with badge, included in CSV, Excel, PDF and print.
- [ ] 2.3 Business Type field in the add and edit form, with preselect, reset, load on edit and inline error.
- [ ] 2.4 Sidebar Customers links in the three business sections, menu search entries, and correct active state (only one link lit).
- [ ] 2.5 Tests for the tab filter and the form page.

### Phase 3: Pickers, quick add and saving

- [ ] 3.1 Transport pickers: booking, customer bill, money receipt, due list.
- [ ] 3.2 Import booking picker.
- [ ] 3.3 Export booking picker.
- [ ] 3.4 RFQ picker follows the RFQ Type; changing the Type clears the chosen customer.
- [ ] 3.5 Transport quick add sends `transport` and shows the server's error message.
- [ ] 3.6 Import quick add sends `import` in a hidden field and names the type in its title.
- [ ] 3.7 Export quick add: the server sets `export` and runs the same duplicate check.
- [ ] 3.8 Booking and RFQ requests reject a customer of another type.
- [ ] 3.9 Tests: each picker returns its type plus untyped and nothing else; each quick add saves the right type; wrong type rejected on save.

### Phase 4: Imports and accounting

- [ ] 4.1 Transport Excel imports match Transport and untyped customers only.
- [ ] 4.2 Export API import matches Export and untyped, creates Export customers, and the preview says so.
- [ ] 4.3 Accounting party picker shows the type after the name for typed NAS Freights customers.
- [ ] 4.4 Tests for both imports with one name in two types.

### Phase 5: Verify

- [ ] 5.1 Add the column to the hand-built customer tables in the NAS Freights tests (bill item description, bill capacity filter, bill report amount, Mushak address, quick customer, export bill bank, export import, export booking, import booking).
- [ ] 5.2 Run the affected tests and compare failures with the run before the change.
- [ ] 5.3 Run `vendor/bin/pint --dirty --format agent`.
- [ ] 5.4 Browser check: each tab, add and edit, each picker, each quick add, at desktop and phone width.
- [ ] 5.5 Read-only database check: customer count unchanged and every old row still has no type.
