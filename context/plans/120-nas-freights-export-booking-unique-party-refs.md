# 120 — NAS Freights export booking: unique Party Bill Ref No and Party Invoice No

Status: Implemented and verified 2026-12-29; browser check open
Date: 2026-12-29
Module: NAS Freights

## Goal

A Party Bill Ref No or a Party Invoice No that one export booking/job uses cannot be used again. The check is a form request validation rule (`Rule::unique`), the same as Booking/Job No. No unique index and no migration.

## Review of the current code

- `StoreFreightExportBookingRequest.php` L31: 🔴 bug: `party_bill_ref_no` has no unique rule.
- `StoreFreightExportBookingRequest.php` L34: 🔴 bug: `party_documents.*.party_invoice.no` has no unique rule.
- `UpdateFreightExportBookingRequest.php` L35, L38: 🔴 bug: the same two gaps on edit.
- `_party-document.blade.php` L91-93: 🟡 risk: the error text prints at the bottom of the card, away from the field. Print the Party Invoice error under its field and link it with `aria-describedby`.

The import API sets neither value, so it needs no change.

## Duplicates already saved (local database, 2026-12-29)

| Value | Jobs |
|---|---|
| Ref 2026/800109 | NASEXP26106, NASEXP26109 |
| Ref 2026/800151 | NASEXP26150, NASEXP26151 |
| Ref 2026/800156 | NASEXP26144, NASEXP26156 |
| Ref 2026/800254 | 26254, NASEXP26254 |
| Ref 2026/800364 | NASEXP26125, NASEXP26364 |
| Invoice EXP/HL-13/09-26 | NASEXP26144, NASEXP26156 |
| Invoice EXP/MSUG-01/07-26 | NASEXP26012, NASEXP26012_PB |
| Invoice EXP/SL-27/09-26 | NASEXP26150, NASEXP26151 |
| Invoice EXP/UNI-PAK/MNP-05/26 | NASEXP26339, two Party Documents |

No saved data changes.

## Rules

- The check covers all branches, the same as Booking/Job No.
- A deleted booking/job frees its numbers, because the rule reads saved rows only.
- The match ignores letter case.
- Party Documents that are identical in every field are still saved once, so they do not count as a repeat.

## Decisions (approved 2026-12-29)

- D1. A saved booking/job that already holds a duplicate is edited. It saves as long as that value is not changed. A new or changed value must be unique.
- D2. One booking/job has the same Party Invoice No in two Party Documents. Blocked.
- D3. A part booking such as `NASEXP26012_PB` repeats the Party Invoice No of the first booking. Blocked, with no exception for part bookings.

## Phase 1 — Validation

- [x] Add the unique rules for both fields to the store request.
- [x] Add the same rules to the update request, ignoring the booking being edited (D1).
- [x] Block a repeated Party Invoice No inside one form (D2).
- [x] Error messages name the value and say it is already used.

## Phase 2 — Field errors

- [x] Show the Party Invoice No error under its field, with `aria-describedby`.

## Phase 3 — Verify

- [x] Tests in `tests/Feature/NasFreights/FreightExportBookingTest.php`: create blocked, edit of own values allowed, edit to a used value blocked, repeat inside one form blocked, old duplicate still saves.
- [x] Run the test file and Pint.
- [x] `caveman-review` of the diff.
