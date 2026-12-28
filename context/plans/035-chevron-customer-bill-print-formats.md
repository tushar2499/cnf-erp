# 035 — Customer bill print formats (one format per workbook)

Status: Implemented and verified (all 4 phases, 13 formats) on 2026-12-09
Date: 2026-12-09
Module: Chevron (Customers, C&F Bills)
Related: `024-chevron-customer-bill-rules.md` (read the same workbooks), `025-chevron-customer-billing-rules-commission-and-charges.md` and `026-chevron-simple-commission-table.md` (the commission is worked out there, a format only prints it), `034-chevron-customer-code-and-bill-number.md` (the long bill number prints in every format), `030-nas-freights-customer-bill-print-page-setup.md` (NAS Freights has `print-general` and `print-renata`, chosen per bill there)
Update 2026-12-28: the page setup of every print, General included, now comes from `089-chevron-bill-print-common-page-setup.md`. It replaces the margins of each format and "General is not changed".

Revision 2, 2026-12-09. The user asked for **one format for every workbook, each one separate**, so one company's bill can be changed without touching another's, even where two layouts look the same. Revision 1 joined the 13 workbooks into 7 shared formats. This revision replaces it.

## 1. Goal

Each customer can have its own bill print, kept today as an Excel file in `Desktop\project\nas\Bill Format`. The goal:

1. The system has **13 named bill formats, one for each workbook**. They are separate: a change to one format never changes another.
2. In the customer add and edit form, the user picks one format for that customer, or leaves it empty.
3. When a bill is printed, it is printed in the format of its customer.
4. A customer with no format, a bill with no customer, or a format that is missing prints in the **General** format, the print the system has today. A bill must always print.

## 2. The best way, in short

- A format is **a Blade view**. Its layout is code, so it cannot be built from a screen.
- The customer stores **the code of the format** in one new column, `chevron_customers.bill_format`. Empty means General.
- One small class, `App\Services\Chevron\BillFormats`, lists the 13 formats (code and name) and finds the view of a code.
- `BillController::print()` reads the customer's format and shows that view. If anything is wrong it shows today's `print.blade.php`.
- General is **not changed**. No customer changes behaviour until the user picks a format for it.
- **Every format view is complete in itself.** Its CSS, header, table, totals and signatures are in its own file. Formats share nothing but a thin base layout (screen toolbar and the `@page` page size). Some text is repeated from file to file on purpose: that is what makes each one safe to change alone.
- No new table, no change to any bill table, no change to amounts. A format only changes how the same bill is laid out.

This is the idea of NAS Freights (`print_format` and `printViewName()`), with one difference: there the format is saved on each bill, here it belongs to the customer.

### 2.1 Options considered

| Option | Verdict |
|---|---|
| A. Format code on the customer, one self-contained view per format | **Chosen.** Smallest change, easy to test, a new format is one view plus one line in the class. |
| B. A `chevron_bill_formats` table (name, view) and a foreign key on the customer | A format cannot be made from a screen, so the table would only repeat what the code knows, and it can get out of step with the view files. Not chosen. |
| C. Copy the format onto each bill when it is saved (like NAS Freights) | Every existing bill would need a value, and a customer's new format would not reach bills already made. Not chosen (D1). |
| D. A template builder (pick fields, columns and sections on a screen) | The 13 workbooks differ in structure (two-block bills, VAT columns, vendor forms). A builder would be large and still not fit them. Not chosen. |
| E. Fill the Excel workbook itself | The files hold macros, add-in formulas (`SpellTaka`, `CurrencyToEnglish`) and need desktop Excel. Not chosen. |
| F. Shared blocks (a common totals block, a common signature block) used by every format | Less text, but a change for one company then changes every company. The user wants them apart. Not chosen (D14). |

## 3. The 13 workbooks and their formats

Read on 2026-12-09. The sheets named "Statement Info", "Report", "Remarks" and "DATA" are not bills and are ignored. "ACE T" in the Dhaka Ice Cream and Reckitt files is a leftover sheet signed "FOR BADAL AND COMPANY" and is ignored.

| # | Format code | Name in the form | Workbook (bill sheet) | Customers in the local database (jobs) |
|---|---|---|---|---|
| 1 | `aristopharma` | Aristopharma | Aristopharma CTG NEW.xlsx (APL) | Aristopharma 303 (368) |
| 2 | `bat` | British American Tobacco | BRITISH AMERICAN TOBBACO.xlsm (BILL) | British American Tobacco 14 (860) |
| 3 | `beximco` | Beximco | Beximco CTG new.xlsm (Bill) | Beximco 7 (356) |
| 4 | `dbl-pharma` | DBL Pharma | DBL PHARMA CTG.xlsx (PHARMA) | DBL Pharmaceuticals 63 (4) |
| 5 | `dhaka-ice-cream` | Dhaka Ice Cream | DHAKA ICE CREAM IND. LTD.xlsm (DICIL) | Dhaka Ice Cream 264 (202) |
| 6 | `everest` | Everest Pharmaceuticals | Everest Pharmaceuticals CTG.xls (Bill) | Everest 21 (44) |
| 7 | `healthcare-group` | Healthcare Group | Healthcare Group.xlsx (PHARMA, CHEMICAL, DIAGONOSTIC, SHELAIDAH DAIRY) | Health Care Pharmaceuticals 12 and 457, Chemicals 356, Diagnostic 355, Shelaidah Dairy 354, Formulations 359, Life Science 418 |
| 8 | `nevian` | Nevian Life | Nevian Life CTG.xlsm (Dependend Vendor Bill) | Nevian Lifescience 360 (60) |
| 9 | `nuvista` | Nuvista | Nuvista CTG new.xls (Bill) | Nuvista 358 (20) |
| 10 | `radiant` | Radiant Group | Radiant Group CTG -.xlsm (Radiant_Group) | Radiant Nutraceuticals 301, Radiant Pharmaceuticals 349, Pharmacil 323 |
| 11 | `reckitt` | Reckitt Benckiser | Reckitt Benckiser (BD) Ltd _CTG.xlsm (RECKITT) | Reckitt Benckiser 339 (147) |
| 12 | `smc` | SMC | SMC_E CTG.xlsm (SMC) | SMC Enterprise 154 (243) |
| 13 | `syngenta` | Syngenta | Syngenta CTG.xlsx (Bill Template_Chevron Lines) | Syngenta 43 and 332 (48 and 19) |

13 formats is inside the 10 to 15 the user expected. Codes are lower case letters, digits and hyphens, at most 30 characters. The dropdown lists the names A to Z after "General (default)".

Several sheets hold more than one document: the Aristopharma and BAT sheets have a C&F BILL and a TRANSPORT BILL, the Dhaka Ice Cream sheet has OTHER'S COST, TRANSPORT and a C&F BILL. In the system these are **separate bills** (`bill_type` is C&F, Transport, Advance or Others). So **one bill prints as one document**, as today. Each format then takes its title from the bill type (D5).

### 3.1 What each format has that General does not

Read from the cell labels and layout of the sheets. Fonts, borders and column widths were not compared; they are copied from the sheet when the format is built.

| Format | What the sheet shows |
|---|---|
| `aristopharma` | Same skeleton as General: address block, goods, quantity, weight, B/E, L.C., document received, ETA and delivery dates, assessable value, invoice, remarks; sections for customs, expenses, port and miscellaneous; commission with a minimum and a maximum; Total, Less advance, Balance; Checked By. |
| `smc` | Invoice value in USD, rate and amount in BDT in the header; net weight; agreement page references inside the line text (for example "PAGE: 05, IV, SL:01"); "Total port VAT" and "Without port VAT balance" lines; "Less Income Tax On C&F Com." |
| `dhaka-ice-cream` | Same skeleton as General; lines marked "as per agreement"; commission with a minimum. OTHER'S COST and TRANSPORT are separate bills. |
| `beximco`, `nuvista` | The two workbooks have the same layout, and each gets its own format. A "Receiptable Charge" block (customs duty with "Less E-Payment", stamp charge, covervan line), then a "Non Receiptable Charge" block (agency commission, documentation charge); Grand total, Less cash indent, Balance. Header with L.C.A.F no., HS code, number of containers, customs duty, delivered on. A commission calculator sits beside the bill on the sheet; the format prints only the commission amount the system works out. |
| `everest` | Receiptable block and Non receiptable block; header with assessable value, invoice value, currency rate; "Customs duty and tax (paid by Everest)"; non receiptable lines for documentation, LCL assessment handling, examine and sample collection; Grand total, Less advance, Balance. |
| `dbl-pharma`, `healthcare-group` | "To." block; a "Shipment reference" box of two-column fields; columns Particulars and Billed amount; a note on each line "(As per receipt)" or "(As per agreement)"; Total, Less advance, Total payable; "Please make all cheque payable to CHEVRON LINES (C&F) LTD."; Prepared By, Checked By. The Healthcare Group workbook has four company sheets (Pharma, Chemical, Diagnostic, Shelaidah Dairy) with the same layout and a different address. |
| `radiant` | Block "Commission and customs expenses (as per agreement)" and block "Other's expenses" (lines marked "as per receipt"); the customer's name and address come from a DATA sheet. |
| `bat` | Bank details block, VAT registration, vendor code, Attn line, "Sub: Bill for Import Clearance of (1 X 20 Feet DRY) Container", columns Rate / VAT 15% / Taka, part A (agreement, with VAT) and part B (as per receipt) with sub totals, a block of document and delivery dates, two named signatories. |
| `reckitt` | BIN and TIN lines; A. C&F services + VAT 15%; B. Transport + VAT + TDS 2%; C. Reimbursement. |
| `nevian` | Wide shipment block with more dates; columns VAT base / Chargeable bill / VAT / Total; sub totals A, B, C; deductions for non chargeable bill and income tax; VDS; Net payable; a VAT information box. |
| `syngenta` | Vendor bank details box; product type, shipment mode, vendor code, material no., container type, number of trucks; columns Rate x Quantity = Amount; numbered lines with "Regular" and "Irregular" charges. |

`chevron_bill_items` already has `rate` and `qty`. What each format needs beyond the bill's existing fields is in section 4 (D15 and D16) and section 10.

## 4. Decisions

Defaults, used in the build. Change any of them before the build starts.

| # | Default | Other choice |
|---|---|---|
| D1 | The format belongs to the customer. Print reads the customer's **current** format. Reprinting an old bill after the customer changes format uses the new one. Amounts never change. | Save the format on each bill |
| D2 | `chevron_customers.bill_format`, `varchar(30)`, nullable. NULL means General. Every customer is NULL after the migration, so nothing changes until the user picks a format. | A formats table |
| D3 | An empty, unknown or unavailable format, a bill with no customer, or a missing view prints General. No error page. | Show an error |
| D4 | General stays as the file `print.blade.php`, untouched. The 13 formats are views under `formats/`. A customer the user wants on the old print stays empty. | Rename it to `formats/general.blade.php` like NAS Freights |
| D5 | One bill prints as one document. The title of a format follows the bill type: C & F BILL, TRANSPORT BILL, or the bill type name for Advance and Others. | One title for all |
| D6 | **Every bill item prints exactly once and the balance equals the bill's `due_amount`.** A format may group, label or reorder lines, never drop or add one. An item the format has no block for goes to a last block, so it is never lost. A test checks this for every format. | None. This is a rule. |
| D7 | Empty pre-printed rows of the sheets ("Shipping Charge NO:" with no amount) are not printed. Only the lines on the bill print, as General does. | Print the blank rows |
| D8 | A4 portrait, the same margins as General (10 mm top and bottom, 12 mm sides), set in the base layout. A format may set its own margin in its own CSS. See Q1. | Reserve space for a pre-printed pad |
| D9 | The print URL accepts `?format=beximco`. A known code overrides the customer's format for that one print. An unknown code is ignored. There is no screen control. It lets one bill be checked in every format without changing the customer. | No override |
| D10 | No new permission. Saving the format needs the customer create or edit permission the form already uses. Printing needs `cnf.bill.print`, as today. | |
| D11 | A format is named after its company (section 3), not after its layout. | Name by layout |
| D12 | The Customers list gets a **Bill Format** column (name, or a muted "General"), searchable. It is added so the user can see which of about 400 customers have a format. | No column |
| D13 | No bulk assignment tool. The user picks the format in each customer's form, about 25 customers. Section 8 lists the customers that match the workbooks. | A one-off database script |
| D14 | **A format view includes nothing but the base layout.** No shared body block, no shared CSS file, no `@include` of another format. A test reads every file in `formats/` and fails on any other include. | Shared blocks (option F) |
| D15 | Facts that belong to one company are written in that company's view: bank details, vendor code, BIN and TIN, "Attn", fixed lines such as the cheque note, signatory names. A change is an edit of that one file. | Fields on the customer |
| D16 | A format that splits lines into blocks (Receiptable and Non receiptable, "as per agreement" and "as per receipt", A and B and C) decides the block of an item **inside its own view**, by the expense head name or category, with a last block for everything else. No flag is added to the bill items. | A receiptable flag on every bill item |
| D17 | Giving one company its own change later: copy the format view, give it a new code, add one line in `BillFormats::assignable()`, pick it in the customer. Nothing else is touched. | |

## 5. Review of the code this plan touches

- `BillController.php:L262-271`: 🔴 bug if missed: `print()` loads no customer, and `ChevronBill` has no `customer()` relation (it has `job()`, `items()` and `branch()`). The format cannot be read. Add `customer(): BelongsTo` and load `customer:id,bill_format`.
- `BillController.php` (the new `?format=` read): 🔴 bug if missed: the code becomes part of a view name. Check it against `BillFormats::assignable()` **before** it is used, so a text such as `../x` never reaches `view()`. `viewFor()` does this check itself.
- `CustomerController.php:L166-203, L238-272`: 🔴 bug (after the new column): both save lists name every column, so `bill_format` would be dropped. Add it to both. `ChevronCustomer::$fillable` needs it too.
- `StoreCustomerRequest`, `UpdateCustomerRequest`: 🔴 bug if missed: no rule for `bill_format`, so any text could be saved. Add `nullable`, `Rule::in(array_keys(BillFormats::assignable()))`, and turn an empty string into null before validation.
- `customers/index.blade.php:L1319, L1344`: 🔴 bug if missed: the submit data object lists each field, so the select would never be sent. Add `bill_format`.
- `customers/index.blade.php:L1149-1158, L1187-1214`: 🔴 bug if missed: `resetForm()` and the edit loader set each field by hand. Without a line for the new select, a new customer opens with the last customer's format. Reset to empty, fill on edit. `show()` returns the whole model, so the value already arrives.
- `CustomerController.php:L32-62`: 🟡 risk: the list column shows a name but the table holds a code. Search on the name needs `filterColumn` that matches the code of every name that contains the text. Order by `bill_format`.
- `print.blade.php:L6, L158`: 🟡 risk: the title is always "C & F BILL", also for Transport and Others bills. General is not changed (D4), so this stays. The 13 formats follow D5.
- `print.blade.php:L7-147`: 🔵 nit: about 140 lines of CSS sit inside the view. Each format keeps its own copy (D14), so the same CSS will exist 13 times. That is the price of keeping them apart. Only the toolbar and `@page` size go in the base layout.
- `print.blade.php:L145`: ❓ q: `@page` margin is 10 mm and the printed page has no company name, so Chevron may print on a pre-printed pad. The workbooks leave rows 1 to 5 empty, which points the same way. NAS Freights reserves 45 mm on top. See Q1.
- Tests: 🟡 risk: 15 test files build `chevron_customers` by hand (plan 034, section 7). Those that save a customer through the form or print a bill need the `bill_format` column.
- The customer update log uses `changes()`, which compares the whole model, so a changed format is logged without new code. A test confirms it.

## 6. Build

### 6.1 Foundation (Phase 1, built with the first format, `dbl-pharma`)

Everything the DBL Pharma format needs is already in the system. It is built first, so the whole path (column, form, list, print) is proven on one real format.

**Migration** `add_bill_format_to_chevron_customers_table`: `bill_format` `string(30)`, nullable, after `code`. `down()` drops it. No data change.

**`App\Services\Chevron\BillFormats`**, the one place that lists the formats:

```php
final class BillFormats
{
    /** Print view of a bill with no customer format. */
    public const GENERAL_VIEW = 'chevron.cnf.bills.print';

    /**
     * Formats a customer can pick, code => name, in the order of the dropdown. General is not in the
     * list: it is "no format".
     *
     * @return array<string, string>
     */
    public static function assignable(): array
    {
        return [
            'aristopharma'     => 'Aristopharma',
            'bat'              => 'British American Tobacco',
            'beximco'          => 'Beximco',
            'dbl-pharma'       => 'DBL Pharma',
            'dhaka-ice-cream'  => 'Dhaka Ice Cream',
            'everest'          => 'Everest Pharmaceuticals',
            'healthcare-group' => 'Healthcare Group',
            'nevian'           => 'Nevian Life',
            'nuvista'          => 'Nuvista',
            'radiant'          => 'Radiant Group',
            'reckitt'          => 'Reckitt Benckiser',
            'smc'              => 'SMC',
            'syngenta'         => 'Syngenta',
        ];
    }

    public static function name(?string $code): string
    {
        return self::assignable()[$code] ?? 'General';
    }

    /** The view for a code, or the General view when the code is empty, unknown or has no view. */
    public static function viewFor(?string $code): string
    {
        $view = 'chevron.cnf.bills.formats.'.$code;

        return $code !== null && array_key_exists($code, self::assignable()) && view()->exists($view)
            ? $view
            : self::GENERAL_VIEW;
    }
}
```

In Phase 1 the array holds only the formats that are built; a code is added to it in the same change as its view, so the dropdown never offers a format that does not exist. The list above is the final one.

**Models:** `ChevronCustomer::$fillable` gets `bill_format`. `ChevronBill` gets `customer(): BelongsTo`.

**`BillController::print()`:** load `customer:id,bill_format`. The code is `$request->query('format')` when it is a known code, otherwise `$bill->customer?->bill_format`. Return `view(BillFormats::viewFor($code), compact('bill', 'grouped', 'inWords', 'advanceCollections'))`. `PrintBillRequest` is not changed.

**Requests and save:** `bill_format` rule in both customer requests; `bill_format` in `store()` and `updateCustomer()`.

**Views**, in `resources/views/chevron/cnf/bills/formats/`:

- `_base.blade.php`: the HTML shell, the screen toolbar (Print and Close, as General), `@page { size: A4 portrait }`, `@yield('styles')` and `@yield('content')`. Nothing else.
- One view per format, `{code}.blade.php`. Each one is written out plainly and completely, no field built in a loop. Its skeleton:

```blade
@extends('chevron.cnf.bills.formats._base')

@section('title', 'C & F Bill — '.$bill->bill_no)

@section('styles')
{{-- all CSS of this format, only here --}}
@endsection

@section('content')
{{-- header, shipment fields, particulars, totals, signatures: all of this format, only here --}}
@endsection
```

The bill number never breaks in the middle (`white-space: nowrap`), because of the longer number of plan 034.

**DBL Pharma format, field by field** (the DBL sheet; `healthcare-group` starts from the same sheet in Phase 2):

| On the sheet | From the system |
|---|---|
| TO. (name, address) | `party_name`, `party_address` |
| Shipment Date | The bill date. The Statement Info sheet reads this cell as the bill date, so the label is wrong; the print says **Bill Date** (Q6) |
| Bill No, Job No | `bill_no`, `job_no` |
| Name of Item, Quantity | `goods_description`, `quantity` with unit and remark |
| BL No, Gross Weight | `bl_no` with `bl_ref`, `gross_weight` with unit |
| Bill of entry Num, Date | `be_no`, `be_date` |
| Invoice Number, Date | `invoice_no`, `invoice_date` |
| LC NO | `lc_no` with `lc_ref` |
| Invoice value, USD, RATE | `invoice_value`, `currency_type`, `currency_rate` |
| Assessable value in BDT | `assessable_value` |
| Shpt arrived, ETB, Document received date | job `arrived_date`, `etb_date`, `copy_doc_received_date` |
| Delivery date | `delivery_date` |
| Supplier, Chargeable Weight | Not printed. The bill has no supplier and no chargeable weight. The sheet's chargeable weight cell is a copy of the gross weight. |
| Particulars, Billed amount in BDT | The bill items grouped as General groups them, then the commission line with its rate and base, then customs duty (`less_customs_duty_tax`). The "(As per receipt)" and "(As per agreement)" notes have no field and are not printed (Q4). |
| Total, Less Advance, Total Payable | `total_payable`, `advance_amount`, `due_amount` |
| Cheque line, Prepared By, Checked By | Fixed text of this view (D15) |

**Customer form.** In the Bill Rules tab, a new row above "Copy rules from another customer":

```
Bill print format
[ General (default)                    v ]
```

- `col-md-6`, `<label for="cusBillFormat">Bill print format</label>`, a native `form-select form-select-sm`, id `cusBillFormat`.
- The first option has an empty value and reads "General (default)". The other options are the names in `BillFormats::assignable()`, in that order.
- No hint text under it. The existing "Customer updated successfully." message confirms the save.
- Reset to empty on a new customer, filled on edit, sent with the form.

**Customers list.** A **Bill Format** column after Pay Type: the name, or a muted "General". It has the same search box as the other columns.

### 6.2 Phase 2: formats that need nothing new

Built from the existing bill fields only, one view each, in this order: `healthcare-group`, `aristopharma`, `smc`, `dhaka-ice-cream`.

Three of them have the same skeleton as General. They are still built as three complete views from their own sheets (D14), so each can change alone. `healthcare-group` starts as a copy of `dbl-pharma` and then follows its own sheets; the four company sheets differ only in the address, which comes from the bill.

### 6.3 Phase 3: the two-block formats

`beximco`, `nuvista`, `everest`, `radiant`. Each splits the lines into two blocks. By D16 the view of each format decides the block of a line by the expense head name or category, with a last block for everything else. For Beximco the second block holds the agency commission and the documentation charge; the first block holds the rest. The exact head lists are confirmed with the user per format before the build (Q2), because the same head is receiptable for one company and not for another (Stamp Charge: receiptable for Beximco, with the commission for BAT).

### 6.4 Phase 4: the formats with VAT columns and more fields

`bat`, `reckitt`, `nevian`, `syngenta`. By D15 the bank details, vendor code, BIN and TIN, and signatory names are written in each view. VAT stays an ordinary bill line (the heads "VAT ON C&F SERVICES-15%" and "VAT ON TRANSPORT-15%" exist) and is shown as a line or in a VAT column from the line's own amount, never worked out by the format (Q3). A field that changes with every bill and is not on the bill today (container size, material no., product type, number of trucks) is not printed until the user confirms it (Q4). BAT has the most jobs (860) but needs the most, so it comes after the others.

Each format in Phases 2 to 4 is one slice: confirm its open points, build the view, add one line to `assignable()`, add its rows to the tests, check it in headless Chrome against its workbook.

## 7. Screen design (ui-ux-pro-max)

Searches: `form labels` matched (Accessibility, high: every input has a label with `for`) and `confirmation messages` matched (Feedback: confirm a saved action). Searches for a dropdown, print stylesheets and the Laravel stack returned no verified match, so those parts follow the built-in rules below.

- Label visible and linked to the field. The first option names what it stands for ("General (default)"), so an empty select is never mistaken for a missing value.
- Native select: keyboard and screen reader work with no script. 14 options is short enough for a native list. If the list grows past about 25, change it to the Select2 box the form already uses for "Copy rules from another customer".
- Names are company names, in A to Z order, so a clerk finds "Beximco" without knowing a layout name.
- The list shows "General" in muted text for an empty format, so the meaning does not depend on colour or on an empty cell.
- Print: black text on white, grey fills only as the sheet uses them, body text 10 px or more, toolbar hidden with `.no-print`, table rows with `page-break-inside: avoid` so a long bill breaks between lines and not inside one.
- No new colours, icons or animation. The select looks like the other fields in the tab.

## 8. Customers that match the workbooks

For reference. These are the local database ids; check them before relying on them. They are the customers the user would pick a format for.

| Format | Customers |
|---|---|
| `aristopharma` | Aristopharma 303 |
| `bat` | British American Tobacco 14 |
| `beximco` | Beximco 7 |
| `dbl-pharma` | DBL Pharmaceuticals 63 |
| `dhaka-ice-cream` | Dhaka Ice Cream 264 |
| `everest` | Everest 21 |
| `healthcare-group` | Health Care Pharmaceuticals 12 and 457, Health Care Chemicals 356, Health Care Diagnostic 355, Shelaidah Dairy 354, Healthcare Formulations 359, Healthcare Life Science 418 |
| `nevian` | Nevian Lifescience 360 |
| `nuvista` | Nuvista 358 |
| `radiant` | Radiant Nutraceuticals 301, Radiant Pharmaceuticals 349, Pharmacil 323 |
| `reckitt` | Reckitt Benckiser 339 |
| `smc` | SMC Enterprise 154 |
| `syngenta` | Syngenta Bangladesh 43, Syngenta (BD) 332 |
| General (empty) | Every other customer |

Not in the database: Jenphar (BD) Ltd, which the Radiant workbook lists.

Seven customers share `healthcare-group`, three share `radiant`, two share `syngenta`. If one of them needs its own change, D17 gives it a format of its own (Q7).

## 9. Tests and checks

New `tests/Feature/Chevron/BillPrintFormatTest.php` (PHPUnit, `php artisan make:test --phpunit`):

- Every code in `BillFormats::assignable()` has a view, and every view in `formats/` (except `_base`) has a code.
- **Independence (D14):** every file in `formats/` includes or extends nothing but `chevron.cnf.bills.formats._base`.
- No format, an unknown code, a code with no view, and a bill with no customer all show the General view.
- A customer with a format shows that format's view, for each of the 13.
- `?format=beximco` overrides the customer; `?format=nonsense` and `?format=../x` are ignored.
- Printing without `cnf.bill.print` gives 403. A bill of another branch gives 404 (as today).
- For every format (a data provider over the registry): each item name and amount appears once, the balance equals `due_amount`, the advance line shows only when the advance is above 0, the commission line shows its rate and base, the bill number is on one line, an item in no known block still prints.
- A Transport bill prints the title TRANSPORT BILL in a format.

New `tests/Feature/Chevron/CustomerBillFormatTest.php`:

- Create and update save the format. An empty value saves null. An unknown value gives 422.
- `show` returns the format. A new customer's form value is empty after another customer was edited (the reset).
- The list column shows the name, and "General" when empty. Searching a name finds the customer.
- The update log records a changed format.

Existing tests: add `bill_format` to the hand-built `chevron_customers` tables that save a customer or print a bill. Compare the full suite with its result before the change; it already has failures (plan 034 section 8 lists 72).

Commands:

```bash
php artisan test --compact tests/Feature/Chevron/BillPrintFormatTest.php
php artisan test --compact tests/Feature/Chevron/CustomerBillFormatTest.php
vendor/bin/pint --dirty --format agent
```

Checks in headless Chrome, as plan 023 did, for **each format as it is built**:

- Print to PDF with a real bill and put it beside the workbook sheet. Check every label, every number and the line order.
- A bill with 40 lines and a bill with a long address break between lines on page 2 and keep their column widths.
- A long bill number `0001/ECL/CTG/2026`, a bill with no job, no advance, no commission.
- General output is the same as before the change (compare the HTML of one bill).
- Customer form: a new customer shows "General (default)", an edited one shows its format, saving and reopening keeps it.

## 10. Questions to confirm

| # | Question | Answer / default used |
|---|---|---|
| Q1 | Does Chevron print on a pre-printed company pad (blank space on top and bottom, as in NAS Freights)? | **Yes** (user, 2026-12-09). Each format reserves its own top and bottom space on every page (D8, D14). |
| Q2 | For the two-block formats (Phase 3): which expense heads go in the second block of each company? | Default used: Beximco and Nuvista, commission and documentation charge (and the wider non-receiptable word list for Nuvista); the others by head and category name from the real data (D16). |
| Q3 | Is VAT a plain bill line in the VAT formats (Phase 4)? | Default used: yes, a line, never calculated by the format |
| Q4 | Which fields that change with every bill are wanted where the bill has none (supplier, chargeable weight, container size, material no., product type, trucks, "as per receipt" notes)? | Default used: none printed, the boxes stay empty |
| Q6 | The DBL and Healthcare sheets label the bill date "Shipment Date". Keep the label? | **Bill Date** is okay (user, 2026-12-09) |
| Q7 | The Healthcare Group workbook holds four company sheets, the Radiant workbook one sheet for four companies. One format each, as the files are, or one format per company? | One format per workbook, as asked. Add a company's own format by D17 when it needs a change. |

Q5 of revision 1 (names) is closed: names follow the companies (D11).

## 11. As built

Registry (`BillFormats::assignable()`, name order): Aristopharma, Beximco, British American Tobacco, DBL Pharma, Dhaka Ice Cream, Everest Pharmaceuticals, Healthcare Group, Nevian Life, Nuvista, Radiant Group, Reckitt Benckiser, SMC, Syngenta. Each is `resources/views/chevron/cnf/bills/formats/{code}.blade.php`, extends only `_base`, and carries its own CSS and its own constants. Each was drawn in headless Chrome and compared with the picture of its sheet (normal, long, transport and VAT bills).

Choices the formats make that the user may want to change:
- **Derived "MINIMUM" label** (smc, radiant, reckitt): shown when the commission is more than the rate times its base. The bill stores no minimum flag.
- **Fields not on the bill print empty** (Q4): supplier, hawb number, chargeable weight, L/C date, assessment date, pay order date, product type, shipment mode, container type, number of trucks, shipment date in Nevian, "Shipment Cleared On" in BAT.
- **No visible title** in Beximco, Nuvista and Everest follows their sheets (Everest has the "C&F BILL" box; the other two have none). The browser tab title still follows the bill type.
- **Syngenta**: the "For FINANCE USE" box splits the total from the printed lines: freight is the transport block, demurrage the lines whose head says Irregular, Demurrage or Detention, duty the customs lines whose head says duty or DF VAT, the rest is "C&F Comission and Others". Lines whose head says irregular, demurrage or detention are shaded blue as in the sheet.
- **Nevian**: a line prints in the Chargeable Bill and Total Amount columns, a "VAT ON ..." line in the VAT column with its rate read from its head name; the VAT base and rate columns stay empty for other lines because the bill has no per-line VAT. The VAT Information box lists the VAT lines as they are. The VDS rows are not printed (the bill has no VDS); "Less: Advance" is added when there is an advance so the net payable is the bill's balance.
- **BAT**: a Transport bill prints the TRANSPORT BILL layout, every other type the C & F BILL layout. Part B (receiptable) is chosen by category or head name, part A is everything else. The 15% of the sheet is inside its rates, so no VAT is shown except a "VAT ON ..." bill line. The "Sub:" line prints the container count only when the job has one.
- Where a sheet has no advance row and the bill has an advance, a "less advance" row is added so the balance is the bill's `due_amount` (D6).

Test notes: `BillPrintFormatTest` counts how often each amount prints. Nevian prints each line amount twice by design (Chargeable Bill and Total Amount), so that test expects two there. The test amounts avoid sums that match a section total (Reckitt, BAT print section totals).

## 12. Progress checklist

Phase 1: foundation and `dbl-pharma`
- [x] Q1 and Q6 confirmed
- [x] Migration, `ChevronCustomer::$fillable`, `ChevronBill::customer()`, `BillFormats`
- [x] `print()` picks the view, `?format=` override
- [x] `_base` layout and the `dbl-pharma` view
- [x] Customer requests, save lists, form select (reset, fill, send), list column
- [x] `BillPrintFormatTest` and `CustomerBillFormatTest` pass, hand-built test schemas updated
- [x] Headless Chrome check of `dbl-pharma` against the DBL sheet
- [x] Pint run; Chevron and ActivityLog test groups: 13 failures, the same 13 as before the change (`DhkJobExpenseImportTest`, `MoneyReceiptTest`, `SettingsRolePermissionTest`, `ActivityLogRouteCoverageTest`); full suite not run

Phase 2
- [x] `healthcare-group`
- [x] `aristopharma`
- [x] `smc`
- [x] `dhaka-ice-cream`

Phase 3
- [x] `beximco`
- [x] `nuvista`
- [x] `everest`
- [x] `radiant`

Phase 4
- [x] `bat`
- [x] `reckitt`
- [x] `nevian`
- [x] `syngenta`
