# 034 — Customer code, new bill number, job values on the bill form

Status: Built and verified (2026-12-08)
Date: 2026-12-08
Module: Chevron
Related: `004-accounting-customer-party-ledgers.md`, `012-accounting-sales-ledger-head-bill-voucher.md`, `033-chevron-main-branch-job-access.md`, `048-chevron-bill-number-fix.md` (plan only; will replace the code, branch and single series rules)

## 1. Rules

### 1.1 Customer code

- Every Chevron customer has a `code`. It is required.
- It is the first letter of each word of the name, in capitals. `Example Co. Ltd` gives `ECL`.
- A word is a run of letters or digits. Dots, spaces, `&`, brackets, hyphens and slashes only separate words.
- Existing customers get their code by a migration.

| Name | Code |
|---|---|
| Example Co. Ltd | `ECL` |
| A .C. I. LTD. | `ACIL` |
| COCA-COLA (BD) BEVERAGE LTD | `CCBBL` |
| PADMA CANS & CLOSURES LTD. | `PCCL` |

### 1.2 Bill number

```
0001 / ECL / CTG / 2026
 |      |     |     └ year
 |      |     └ branch code (chevron_branches.code: CTG, DK)
 |      └ customer code
 └ serial, at least 4 digits (0001, 0002 … 9999, 10000)
```

Saved without spaces: `0001/ECL/CTG/2026`.

### 1.3 Job values on the bill form

The Job Information panel of the bill create and edit form shows the job's **Invoice Value** and **Assessable Value**.

## 2. Decisions

Confirmed on 2026-12-08:

| # | Decision |
|---|---|
| C1 | The second part is the **customer's** code. |
| C2 | **One serial series** for all branches and all years: 0001, 0002, 0003. It never restarts. |
| C3 | **Existing bills are renumbered** to the new format. |
| C4 | A bill with no linked customer takes the initials of its **party name**. |
| C5 | The new customer column is named `code`. |

Defaults, used in the build:

| # | Default | Other choice |
|---|---|---|
| D1 | A code is unique. A second customer with the same initials gets `ECL2`, then `ECL3`. 58 of 391 local customers need a number. The oldest customer keeps the plain code. | Allow the same code twice |
| D2 | A one-word name gives one letter, as the rule says. 5 local customers: `EUPHORIA.`, `LEOPARD`, `ICDDRB`, `UNICEF`, `845`. | Use the first three letters |
| D3 | The year is the year the bill is made. A renumbered old bill uses the year of its bill date. | Always the year of the bill date |
| D4 | The branch code is that of the branch the bill is saved under, not the job's branch. | Job's branch |
| D5 | An edit that changes the bill's customer changes the code part of the number. Serial, branch and year stay. | The number never changes |
| D6 | Changing a customer's code later does not rename existing bills. | Rename them |
| D7 | Deleting the newest bill frees its serial, as today. | A serial is never used twice |
| D8 | The old **Prefix** field (short form, filled for 368 customers) stays as it is and is not used for the code. | Remove it from the form |
| D9 | Invoice Value shows the amount in the job's currency, then BDT in brackets, in one line. The BDT figure is the one the commission is worked from. | Show only one of the two |

## 3. Effect on existing bills

The renumber migration in 5.2 rewrites every existing bill number in any database it runs on (8 bills locally, `BIL000001` to `BIL000008`, become `0001/…` to `0008/…`).

- Bills already printed or sent to a customer will not match the new number. The old number is kept in `old_bill_no`.
- Posted accounting vouchers are updated to the new number (reference and narration).
- Money receipts link to the bill by id, so they need no change.
- Activity log entries keep the old number. They are history.

## 4. Review of the code today

- `ChevronBill.php:L123-128`: 🔴 bug: `generateBillNo()` reads `SUBSTRING(bill_no, 4)`. On `0001/ECL/CTG/2026` that gives the wrong next number. Keep the serial in its own column.
- `BillController.php:L108-121`: 🟡 risk: the save transaction has no retry. Two saves at once can deadlock on the serial. Pass 3 attempts.
- `BillController.php:L157,L189`: 🔴 bug (after D5): the success message reads the outer `$bill`, so it would show the old number. Return the saved number from the transaction.
- `BillController.php:L773`: 🟡 risk: `party_name` is not required. A bill with no customer and no party name has no initials. Fall back to `CUS`.
- `CustomerController.php:L156-193,L227-261`: 🔴 bug (after the new column): both save lists name every column, so `code` would be dropped. Add it to both.
- `CustomerImportController.php:L234` and four job expense imports: 🔴 bug (after the new rule): they create customers with no code. Fill it in one model `creating` hook.
- `customers/index.blade.php:L1296-1309`: 🟡 risk: only the `name` error shows under its field. A `code` error would go to a popup. Show it under the field.
- `bills/_job-panel.blade.php:L34-39`: 🔴 bug: invoice value and assessable value are sent as hidden fields but not shown, so the user cannot check the commission base. Add both to `$jobInfo`.
- `BillController.php:L143`: ❓ q: on edit the assessable value comes from the job as it is now, the invoice value from the bill's saved copy. The panel shows what will be saved, so this is left as it is.
- `BillEntryFormTest.php:L292-303`: 🟡 risk: a test requires both labels to be absent. Update it.

## 5. Build

### 5.1 Customer code

New class `App\Services\Chevron\CustomerCode`, the one place that holds the rule:

- `initials($name)`: accented letters become plain ones, apostrophes are removed (`Lamb's` is one word), then the first letter of each word, in capitals, at most 17. A name with nothing to take gives `CUS`.
- `unique($name, $exceptId)`: the initials, with 2, 3 and so on added while another customer has them.

Two migrations, so the column change and the data change are apart:

1. `add_code_to_chevron_customers_table`: `code` `string(20)`, nullable, unique, after `customer_id`.
2. `backfill_chevron_customer_codes`: fills every empty `code` in `id` order, in one transaction. It writes with the query builder, so `updated_at` and the ledger observer are not touched.

The column stays nullable in the database. The form and the model hook make it required.

`ChevronCustomer`:

- Add `code` to `$fillable`.
- In `booted()`, on `creating`, fill an empty `code` with `CustomerCode::unique($customer->name)`. This covers the customer import and the four job expense imports.

Validation in `StoreCustomerRequest` and `UpdateCustomerRequest`:

- Trim and uppercase `code` before validation.
- `required`, `max:20`, `regex:/^[A-Z0-9]+$/`, unique (the update ignores its own row). A `/` must never pass, because it separates the parts of the bill number.
- Messages: "Customer code is required.", "Use letters and numbers only.", "Another customer already uses this code."

`CustomerController`:

- `store()` and `updateCustomer()` save `code`.
- New `suggestCode()`: `GET customers/suggest-code?name=&except=` returns `{ "code": "ECL" }`. Route `suggest-code` goes above `/{customer}`. New `SuggestCodeCustomerRequest` allows `cnf.customer.create` or `cnf.customer.edit`.

### 5.2 Bill number

Two migrations:

1. `add_bill_serial_to_chevron_bills_table`: `bill_serial` (unsigned integer, nullable, unique) and `old_bill_no` (string, nullable).
2. `renumber_chevron_bills`, in one transaction:
   - For every bill without a serial, in `id` order: serial from 0001, code from its customer (else party name initials), branch code, year of `bill_date` (else `created_at`).
   - The old number is saved in `old_bill_no`. It writes with the query builder, so `updated_at` does not move and a posted bill does not show as changed.
   - In `acc_vouchers` with `source_type` starting `chevron.` and `source_doc_no` equal to the old number, `source_doc_no`, the narration and the narration of its lines are changed. A line narration is cut at 255 characters.
   - `down()` puts the old numbers back on the bills and vouchers.

`ChevronBill` replaces `generateBillNo()`:

```php
public const SERIAL_START = 1;

public static function nextBillSerial(): int
{
    $last = static::lockForUpdate()->orderByDesc('bill_serial')->value('bill_serial');

    return max((int) $last + 1, self::SERIAL_START);
}

public static function formatBillNo(int $serial, string $customerCode, int $branchId, int $year): string
{
    $branchCode = str_replace('/', '', (string) ChevronBranch::whereKey($branchId)->value('code')) ?: 'XX';

    $paddedSerial = str_pad((string) $serial, 4, '0', STR_PAD_LEFT);

    return "{$paddedSerial}/{$customerCode}/{$branchCode}/{$year}";
}
```

`billNoWithCustomerCode($code)` swaps the second part of the saved number. A number in the old form is left as it is.

Add `bill_serial` to `$fillable`.

`BillController`:

- One private method gives the code part: the customer's `code`, else `CustomerCode::initials()` of the customer name or party name.
- `store()`: after `reserveAdvance()` (it already finds the customer), set `bill_serial` and `bill_no`. Run the transaction with 3 attempts.
- `update()`: rebuild `bill_no` only when `customer_id` changes, or, for a bill with no customer, when `party_name` changes. Keep the serial, branch code and year of the saved number. Return the saved number for the success message.

Lists, search, print, money receipts and reports already show `bill_no` as text. They need no code change. Check that the longer number does not break in the middle (section 7).

### 5.3 Job values on the bill form

No controller or database change. The values already reach the form in the hidden fields `invoice_value`, `currency_type`, `invoice_value_bdt` and `assessable_value`.

`_job-panel.blade.php`, after Goods Description in `$jobInfo`:

```php
'invoiceValue'    => ['Invoice Value', false, true],
'assessableValue' => ['Assessable Value', false, true],
```

`_scripts.blade.php`, `renderJobInfo()`:

```js
var invoice = parseFloat(fieldValue('invoiceValue')) || 0;
var invoiceBdt = parseFloat(fieldValue('invoiceValueBdt')) || 0;
var assessable = parseFloat(fieldValue('assessableValue')) || 0;
```

and in the `info` object:

```js
invoiceValue: joined([
    invoice ? joined([money(invoice), fieldValue('currencyType')], ' ') : '',
    invoiceBdt ? '(BDT\u00a0' + money(invoiceBdt) + ')' : ''
], ' '),
assessableValue: assessable ? 'BDT ' + money(assessable) : ''
```

The assessable value is `chevron_jobs.assessable_value`, which is already BDT. `assessable_value_bdt` is not used, it is not reliable.

## 6. Screen design

### 6.1 Customer form and list

Customer form, Basic Info tab, General section. The code sits beside the name it comes from:

```
Customer / Company Name *                      Customer Code *
[ Example Co. Ltd                          ]   [ ECL        ][ ↻ ]
```

- Name becomes `col-md-9`. Code is `col-md-3`, written out plainly in the Blade file.
- `maxlength="20"`, placeholder `e.g. ECL`, typed letters turn into capitals.
- **Add:** when the user leaves the name field, the code fills in from the server. Once the user types a code, it is never overwritten.
- **Edit:** the code never changes by itself.
- The ↻ button (same style as the one beside Customer ID, `title` and `aria-label` "Make code from name") fills it again on both.
- Empty or wrong code: message under the field, linked with `aria-describedby`, the Basic Info tab opens and the field gets focus.
- No hint text under the field.

Customer list: a **Code** column after Customer ID, with the same search box as the others. It is added so the filled codes can be checked and a customer found by code. It also appears in the exports.

### 6.2 Bill form, Job Information panel

```
Job No             CF_IMCTG-2026-002119
Party Name         BEXIMCO PHARMACEUTICALS LIMITED
Address            …
Goods Description  …
Invoice Value                              Assessable Value
86,295.57 USD (BDT 10,527,… )              BDT 11,…
```

- Same text style and teal left mark as the four items above. The two sit side by side and wrap on a narrow screen.
- A job without a value shows `—`, never `0.00`. In the local data only about 1 job in 10 has these values.
- They change as soon as another job is picked, on create and on edit.
- The other shipment details stay hidden, as today.

The new bill number appears where the old one was. The bill print gets no new field or label.

## 7. Tests and checks

New `tests/Feature/Chevron/CustomerCodeTest.php`:

- Initials for the names in 1.1, one-word name, name with no letters.
- Duplicate gets `ECL2`.
- Create and update: code required, `/` refused, duplicate refused, saved in capitals, own code accepted on update.
- A customer made without a code (import path) gets one.
- Suggest endpoint: answer and permission.
- Migration: existing customers filled, `updated_at` unchanged, second run changes nothing.

New `tests/Feature/Chevron/BillNumberTest.php`:

- First bill is `0001/…`, the next is `0002/…` across branches, customers and years.
- No linked customer: party name initials. No party name: `CUS`.
- Edit with another customer changes only the code part. Edit with the same customer changes nothing.
- A later change of the customer code leaves the bill number.
- Migration: old bills renumbered, vouchers updated, `updated_at` unchanged, `down()` restores.

Existing tests to update:

- Every test that builds `chevron_customers` by hand needs a `code` column. 15 files use `Schema::create`, including `tests/CreatesChevronTransportSchema.php` and `Accounting/AccountingTestCase.php`. `ActivityLog/ChevronMasterActivityLogTest.php` builds it with a helper.
- Tests that save a bill through the controller need `bill_serial` in their `chevron_bills` table.
- Tests that post the customer form need `code` in the request.
- Tests that expect a `BIL…` number from a save need the new format.
- `BillEntryFormTest`: remove `Invoice Value` and `Assessable Value` from the hidden labels, and check that both are shown with `data-info="invoiceValue"` and `data-info="assessableValue"`.

Checks:

- Compare the full suite with its result before the change. It already has failures.
- Run both migrations on the local database. Check the codes in the customer list and the 8 renumbered bills.
- Open with a long number: bill list, bill view, bill print, money receipt create and print, job bill report and its print. Where the number breaks in the middle, keep it on one line.
- Bill create and edit with a job that has both values and one that has none.

## 8. Result

- Full suite: 72 failures before the change and the same 72 after it. 1661 tests pass.
- Local database: 391 customers have 391 different codes. The 8 bills were renumbered `2001/…` to `2008/…`. The start was corrected to 0001 afterwards, in the code only: the local rows are changed by hand.
- Browser check: the longer number did not break on any page listed in section 7, so no page layout was changed. The only layout fix was to keep "BDT" on the line of its number in the Job Information panel.

Found while checking, not changed (it was there before this work):

- `customers/index.blade.php`, `initSelect2()`: `select2('destroy')` is called before the branch box has been set up and throws. The edit form then shows no branch, and Save clears the customer's saved branch.

## Progress checklist

- [x] `CustomerCode` class and tests
- [x] Customer migration, model hook, validation, save
- [x] Customer form field, suggest endpoint, list column
- [x] Bill migration (serial, renumber, vouchers)
- [x] Bill number on create and edit
- [x] Invoice value and assessable value in the bill form's Job Information
- [x] Existing tests updated, new tests pass, Pint run
- [x] Local migration and browser check
