# 116 — RFQ create page: show the next RFQ number

Status: Implemented and verified 2026-12-29 (tests); click-through by hand open
Date: 2026-12-29
Module: NAS Freights (RFQ)

## 1. Goal

The RFQ create page shows the RFQ number that the next save is likely to get. It is for view only. The real number is made at save time.

## 2. Current state

- Both create forms show `Auto Generated` in RFQ No: import (`rfqs/create-import.blade.php`) and export (`rfqs/create.blade.php`).
- `RfqController@store` already makes the number at save time with `NasFreightsRfq::generateRfqNo()`.

## 3. Design

- `RfqController@create` passes `nextRfqNo`, from `NasFreightsRfq::generateRfqNo()`, to both create forms.
- The read-only RFQ No box shows it. The box has no `name`, so it is never sent to the server.
- The success message names the saved number, e.g. `RFQ RFQ260008 created successfully.`
- The edit page does not change. No migration.

If another user saves an RFQ first, the saved number is the one after the number shown.

## 4. Decisions

| # | Decided 2026-12-29 |
|---|---|
| D1 | The success message names the saved number. |

## 5. Progress checklist

### Phase 1 — Test first (`tests/Feature/NasFreights/FreightImportBookingTest.php`)
- [x] Test: the import and export create pages show the next number
- [x] Test: a number taken after the page opened is not reused; the save gets the following one

### Phase 2 — Build
- [x] `RfqController@create` passes `nextRfqNo` to both forms
- [x] Import form shows it
- [x] Export form shows it

### Phase 3 — Verify
- [x] Run the RFQ tests
- [x] Run Pint
