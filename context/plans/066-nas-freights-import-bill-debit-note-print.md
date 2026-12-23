# 066 NAS Freights: import job bill prints as a Debit Note

Status: Implemented and verified 2026-12-23 (tests, sample rendered to PDF); browser check of a real bill open
Date: 2026-12-23
Module: NAS Freights
Related: `065-nas-freights-import-job-bills.md`

## Goal

The import booking/job bill print looks like the sample Debit Note the user supplied (bill 26223, Xclusive Can Limited). Only the print page changes.

## Layout

1. Title `DEBIT NOTE`, centred and underlined.
2. Right block: BILL NO, Date (`dd/mm/yyyy`), SHIPMENT REF. NO (the job number with the bill's job suffix).
3. INVOICE RECEIVER: the job's customer, address, and ATTN when the bill has one.
4. One bordered box: SHIPMENT DETAILS on the left, CHARGE DETAILS on the right (DESCRIPTION, RATE, QTY/UNIT, TOTAL FREIGHT).
5. Total rows: TOTAL AMOUNT IN USD, RATE OF EXCHANGE, TOTAL AMOUNT IN BDT, IN WORDS.
6. Three numbered payment terms with the company name and F/F licence number.
7. Bank Details of the bank chosen on the bill, then Authorized Signature.

## Decisions

| # | Point | Default used | Alternative (needs new fields) |
|---|---|---|---|
| D1 | A bill line stores only an amount | RATE = the amount, QTY/UNIT = `01` | Add rate and quantity to the bill form |
| D2 | A job has no shipper field | No SHIPPER row | Add Shipper to the import job |
| D3 | A bank has no address or SWIFT code | Both left off | Add both to the bank form |
| D4 | Stamp and signature | Blank space above "Authorized Signature" | Print a stored image |
| D5 | Page margins | Unchanged (51 mm top, 28 mm bottom) for the company pad | Smaller margins for plain paper |
| D6 | Shipment rows the sample lacks (MBL, HBL, chargeable weight, CBM, container, invoice) | Printed only when the job has a value | Never print them |
| D7 | VAT, which the sample lacks | Sub total and VAT rows only when the bill has VAT | |
| D8 | BDT bill | No USD total row | |
| D9 | Sample says TT NO; a job has one LC/TT/CAD field | Label `LC/TT/CAD NO` | Add a TT No field |
| D10 | Bank account type, printed before | Left off, as in the sample | Print it |

## Phase 1: print page

- [x] Rebuild `resources/views/nas-freights/freight-import-booking-bills/print.blade.php` as above.
- [x] Words in the sample's form: `BDT EIGHTY-FOUR THOUSAND ... TAKA FIFTY PAISA ONLY.`

## Phase 2: test and review

- [x] Update the print test in `tests/Feature/NasFreights/FreightImportBookingBillTest.php` and add one for a BDT bill.
- [x] Run the test file and Pint.
- [x] Review the change.
