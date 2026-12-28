# 104 NAS Freights supplier payment print: logo, heading, signatures, footer

Status: built and tested 2026-12-28 (19 tests pass). Browser check open.

Scope: `resources/views/nas-freights/supplier-payments/print.blade.php` only. No migration, no controller change.

## Changes

| Now | After |
|-----|-------|
| Default logo shows `NA` (first two letters of the company name) | Shows `NAS` (first word of the company name). An uploaded company logo still replaces it |
| Company name, address and phone sit beside the logo, pushed left | Logo and company details move together to the center of the page, logo directly left of the name |
| Two signatures: Received By (Supplier), Authorized Signature | Three blank lines: Received By, Prepared By, Authorized Signature |
| Footer line "Printed on ... SP-000001" | Removed, with its `.footer` style. Payment No stays in the details box |

## Phase 1: print page

- [x] 1.1 `NAS` logo
- [x] 1.2 Centered heading
- [x] 1.3 Three signature places
- [x] 1.4 Remove the footer line

## Phase 2: verify

- [x] 2.1 Add checks to `tests/Feature/NasFreights/SupplierPaymentTest.php` and run it

## Not included

The export, import and transport money receipt prints have the same `NA` logo and "Printed on" line. They stay unchanged unless asked.
