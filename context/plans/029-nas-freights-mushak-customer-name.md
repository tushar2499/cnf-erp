# NAS Freights: Mushak customer name

Status: Implemented
Date: 2026-12-08
Module: NAS Freights

Related: [018-nas-freights-mushak-excel-format.md](018-nas-freights-mushak-excel-format.md) (Mushak-6.3 layout and field mapping).

## Goal

A customer can have an optional **Mushak Customer Name**. The Mushak-6.3 print of a customer bill shows it as the buyer name (ক্রেতার নাম). Without it, the print shows the customer name. This works like the Mushak address.

## Print rule

Buyer name is the first of these that is not blank after trimming:

1. Customer `mushak_customer_name`
2. Customer `name`
3. Bill `customer_name` (only when no customer is linked)

Only the Mushak print changes. The bill form, bill print, Excel export, reports, money receipt and accounting keep the normal name.

Step 2 reads the customer record. Today the print reads the name saved on the bill. After this change, renaming a customer also changes the name on a reprint of an old Mushak, as the address already does. Local check on 2026-12-08: 464 bills, all linked to a customer, none with a different name.

## Changes

| File | Change |
|---|---|
| New migration | `nas_freights_customers.mushak_customer_name`, `string`, nullable, after `name`. `down()` drops it |
| `app/Models/NasFreights/NasFreightsCustomer.php` | Add to `$fillable` |
| `Customer/StoreCustomerRequest.php`, `Customer/UpdateCustomerRequest.php` | `'mushak_customer_name' => ['nullable', 'string', 'max:255']` |
| `NasFreights/CustomerController.php` (`store`, `update`) | `'mushak_customer_name' => $request->mushak_customer_name ?: null` |
| `stakeholders/customers/index.blade.php` | Field, reset, edit fill, AJAX data, inline error |
| `freight-import-bookings/_quick-add.blade.php` | Same field. This modal must hold every field of the customer add form |
| `customer-bills/mushak.blade.php` | `$buyerName`, built like `$buyerAddress`; print it in the ক্রেতার নাম cell with `data-field="buyer-name"` |
| `018-nas-freights-mushak-excel-format.md` | ক্রেতার নাম row of the field mapping |

`CustomerBillController::mushakView` does not change: it already passes `$customer`.

The two other places that create a customer (export booking quick add, export booking import) leave the new column null.

## Form field

- Position: its own full-width row directly under **Name**, in both forms.
- Label: `Mushak Customer Name` with `(optional, used on Mushak-6.3)`, the same style as Mushak Address. Visible label tied to the input with `for`.
- Input: `type="text"`, `maxlength="255"`.
- Placeholder: `Leave blank to use the customer name`.
- Error: customers page shows the server message under the field (`invalid-feedback`, `aria-describedby`). The page today shows only `name` errors. The quick add modal already marks any field.

## Tests

Hand-built test tables need the new column in `CustomerMushakAddressTest`, `CustomerBillReportAmountTest` and `FreightImportBookingTest` (column list near line 67).

- [x] `CustomerMushakAddressTest`: store and update save the name; blank stores null; 256 characters is rejected; `show` returns it.
- [x] `CustomerBillReportAmountTest`: Mushak name printed when set.
- [x] `CustomerBillReportAmountTest`: null, empty and spaces print the customer name.
- [x] `CustomerBillReportAmountTest`: no linked customer prints the bill's name.
- [x] `CustomerBillReportAmountTest`: markup in the name is escaped.
- [x] `FreightImportBookingTest`: `mushak_customer_name` in the quick add field list (after `name`) and in the quick add record.

Run:

```bash
php artisan test --compact tests/Feature/NasFreights/CustomerMushakAddressTest.php tests/Feature/NasFreights/CustomerBillReportAmountTest.php tests/Feature/NasFreights/FreightImportBookingTest.php
vendor/bin/pint --dirty --format agent
```

## Print limit

With a four-line address, a Mushak name of 80 characters prints on one page and 120 characters or more spills to a second page. The longest customer name in the local database is 44 characters.

## Review findings (code before this change)

In scope, fixed by this plan:

- `mushak.blade.php:L310`: buyer name comes only from the bill. No way to print a registered name.
- `customers/index.blade.php:L469`: 🟡 risk: only `name` errors are shown. Any other 422 error is silent.

Out of scope, not changed unless asked:

- `CustomerController.php:L130-165`: 🟡 risk: `update` writes columns the form does not send, so every edit empties `phone`, `owner_name` and others, and resets `status` to `Active`, `pay_type` to `Cash`, `credit_limit` to 0. Local data (84 customers) has none of these set, so nothing is lost there today.
- `customers/index.blade.php:L194`, `_quick-add.blade.php:L49`: 🔵 nit: Mushak Address placeholder says "use the bill address". The print uses the customer address first.
- `customers/index.blade.php:L162-213`: 🔵 nit: labels have no `for`.

## Progress checklist

- [x] Migration and model (local database migrated)
- [x] Validation and controller
- [x] Customers form and quick add modal
- [x] Mushak print
- [x] Tests (122 pass) and Pint
- [x] Headless Chrome check: add, edit, clear and error on the customers form (requests stubbed); Mushak printed with and without a long name. See Print limit
- [x] Update plan 018 field mapping and the plans index
