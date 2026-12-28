# 095: Print a bill expense head without an amount (Chevron)

**Status:** Done 2026-12-28. The print change was made under plan 096; this plan added the save test.

**Goal:** A bill can carry an expense head with no amount. The head prints on the bill and its amount cell is empty.

## Code before the change

- `app/Http/Requests/Chevron/Bill/StoreBillRequest.php:L49`: `rows.*.amount` is nullable. A row with only a head is already accepted.
- `app/Http/Controllers/Chevron/BillController.php:L1020`: `rowAmount()` saves a blank amount as `0.00`. Nothing drops the row.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L1198`: picking a head with a default amount fills it. The user clears the box to leave it without an amount.
- `resources/views/chevron/cnf/bills/print.blade.php:L227` and every file in `formats/`: a row with no amount prints `0.00`. **This is the gap.**

## Approach

- Every print leaves the amount cell empty when the line amount is 0.
- No migration. No change to the bill form, validation, saving or voucher posting.
- Totals and sub totals still print numbers, `0.00` included.
- The bill view page is unchanged.

## Decisions (confirmed 2026-12-28)

- [x] **D1:** The amount cell is **empty** (recommended), not `-` or `0.00`.
- [x] **D2:** Saved bills change too. The local database has 8 lines at `0.00` on 4 bills. They will print empty on reprint. A typed `0` and a blank amount are saved the same way, so both print empty.

## Phase 1: Prove the current save

- [x] 1.1 Test in `tests/Feature/Chevron/BillEntryFormTest.php`: a row with a head and a blank amount is saved as `0.00`, the sub total counts only the other rows, and it is still there after an edit and save.

## Phase 2 to 4: Print

Replaced by [plan 096](096-chevron-bill-print-blank-zero-amounts.md), which blanks zero amounts on General and all 15 formats. `amountText()` was not added. `BillPrintZeroAmountTest` passes (4 tests).
