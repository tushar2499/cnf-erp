# 118 Chevron PADMA bill print: Transport block, commission under MISCELLENEOUS

Status: built and tested 2026-12-29; browser check open.

## Request

On the PADMA bill print:

1. AGENCY COMMISSION must show in the MISCELLENEOUS category.
2. The transport lines must have their own head, above MISCELLENEOUS.

## Findings

- `resources/views/chevron/cnf/bills/formats/padma.blade.php:L35-L41`: 🔴 bug: there is no block for the `TRANSPORTATION` category, so its lines fall into the last block, `MISCELLENEOUS.`. Add the block before it.
- `resources/views/chevron/cnf/bills/formats/padma.blade.php:L198-L219`: 🟡 risk: the commission prints after the other lines of the block with its label right aligned, so it reads as a summary row. The workbook sheet `BILL (2)` has it directly under the heading, left aligned.
- Bill data, not code: the transport row has amount `0.00`, so its amount prints blank (plan 096). The head `DHAKA AIRPORT TO` names no destination. Text typed in the row's Note column prints in brackets beside the head.

## Result

```
JETTY EXPENSES
COOLIE CHARGES FOR LOADING & UNLOADING
TRANSPORTATION
DHAKA AIRPORT TO (FACTORY, SAVAR)                        1,500.00
MISCELLENEOUS.
AGENCY COMMISSION        [ 26,067.38 ]                   2,000.00
(other miscellaneous lines)
```

The note and the transport amount above are examples.

## Scope

PADMA print view only, used by every PADMA company. No database change, no change to totals, no other bill format.

## Phase 1: print view

- [x] 1.1 Add the `TRANSPORTATION` block between `JETTY EXPENSES` and `MISCELLENEOUS.`
- [x] 1.2 Print the commission as the first line under `MISCELLENEOUS.`, label left aligned; the base box stays

## Phase 2: verify

- [x] 2.1 Add a test in `tests/Feature/Chevron/BillPrintFormatTest.php`: block order, transport lines, commission position
- [x] 2.2 Run `BillPrintFormatTest`, `BillPadmaPrintJobValuesTest` and `BillFormatGuideTest`
- [x] 2.3 Run Pint
- [ ] 2.4 Browser check of a PADMA print

## Verification

`BillPrintFormatTest`, `BillPadmaPrintJobValuesTest` and `BillFormatGuideTest`: 422 passed (2567 assertions).
