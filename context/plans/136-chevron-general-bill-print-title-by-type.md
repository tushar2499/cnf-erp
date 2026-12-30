# 136: Chevron General bill print: title follows the bill type

**Status:** built and verified 2026-12-30 (431 print tests passed).

## Problem

A Transport bill whose customer has no print format (the General print) shows the heading "C & F BILL". Seen on bill 100530/RP/DHK/2026.

## Cause

Review of the print path:

- `resources/views/chevron/cnf/bills/print.blade.php:L121`: 🔴 bug: heading is the fixed text `C &amp; F BILL`. Build it from `$bill->bill_type`.
- `resources/views/chevron/cnf/bills/print.blade.php:L7`: 🔴 bug: page title is the fixed text `C & F Bill`, so the browser tab and the saved PDF name are wrong too. Use the same variable.
- `tests/Feature/Chevron/BillPrintFormatTest.php:L359`: 🟡 risk: `test_the_title_follows_the_bill_type` runs the customer formats only, not General, so the bug passed. Add General.

The 15 customer formats in `bills/formats/` already pick the title from the bill type. `BillController::print()` already passes the bill with its type, so the controller does not change.

## Title per bill type

| Bill type | Heading |
|---|---|
| C&F, or empty | C & F BILL (as today) |
| Transport | TRANSPORT BILL |
| Advance | ADVANCE BILL |
| Others | OTHERS BILL |

The words are the ones the customer formats already use.

## Phase 1: Fix the view

- [x] In `print.blade.php`, add above `@section('title')`:

```blade
@php
    $title = match ($bill->bill_type) {
        'Transport' => 'TRANSPORT BILL',
        'Advance'   => 'ADVANCE BILL',
        'Others'    => 'OTHERS BILL',
        default     => 'C & F BILL',
    };
@endphp
```

- [x] Line 7: `@section('title', $title.' — '.$bill->bill_no)`
- [x] Line 121: `<div class="bill-title">{{ $title }}</div>`

Style, size and position of the heading stay the same.

## Phase 2: Test

- [x] In `BillPrintFormatTest`, add a test that prints with `format=general` for each of the four bill types and checks the heading and the page title.
- [x] Run `php artisan test --compact tests/Feature/Chevron/BillPrintFormatTest.php tests/Feature/Chevron/BillGeneralPrintJobValuesTest.php tests/Feature/Chevron/BillFormatGuideTest.php`.
- [x] Run `vendor/bin/pint tests/Feature/Chevron/BillPrintFormatTest.php --format agent`.

## Out of scope

- The customer format views.
- Moving the title list to one shared place for all 16 views.
- The rows and totals of the General print.
