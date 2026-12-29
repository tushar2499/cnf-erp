# 121 — NAS Freights export booking: four Service Type/Mode options, "Add new" Incoterms

Status: built and tested 2026-12-29. Table created in the local database. Browser check open.
Date: 2026-12-29
Module: NAS Freights

## Goal

For the export booking/job only:

- Service Type/Mode offers only **Air**, **Sea**, **By Road** and **Others**.
- Incoterms offers **+ Add new…**, so a missing Incoterm can be added from the form.
- Saved bookings keep the values they have now.
- New dropdown lists and new details about their values must not need new tables.

## Saved values (local database, 2026-12-29)

| Field | Values (number of bookings) |
|---|---|
| Service Type/Mode | Air 206, Sea 86, Handling 10, FCL 5, Road 1 |
| Incoterms | CFR 100, CIF 75, CIP 28, FOB 36, EXW 17, FCA 15, CPT 13, empty 24 |

16 bookings hold a Service Type/Mode that is not in the new list. No migration or script changes any booking row.

## Table solution: one shared lookup table

One table, `nas_freights_lookups`, holds simple dropdown lists. The `type` column says which list a row belongs to.

| Column | Use |
|---|---|
| `id` | Row number |
| `type` | Which list, for example `export_incoterm` |
| `name` | The value shown in the dropdown and saved on the booking |
| `description` | Optional longer text, for example "Free On Board" |
| `extra` | Optional JSON: any other detail a list needs later |
| `sort_order`, `is_active` | Order, and on/off |
| `created_by`, `updated_by`, `created_at`, `updated_at` | Who and when |

`type` and `name` together are unique. So two lists may both hold a value with the same name.

How later needs are handled:

| Later need | What it takes |
|---|---|
| A new dropdown list | One new `type`. No new table. |
| A new detail on a value | A new key in `extra`. No migration. |
| A detail that must be searched, sorted or totalled often | One new column on the same table. A migration, but no new table. |

Limit: this table is for simple lists only. Records with money, links to other records or many required fields (customers, suppliers, banks, expense heads) keep their own tables. Mixing them in one table would make them hard to check and report on.

The container size, package type, cargo service type and bill item description lists have the same shape and could move into this table. No other table links to them by id. That move touches export, import, RFQ and settings pages, so it is not part of this plan (Q5).

## Rules

- A saved value that is not in the list is shown on that booking's edit page and can be saved unchanged. It is not offered on any other booking.
- Once the user changes it and saves, the old value is gone from that booking.
- Import booking, RFQ and Chevron are not changed. They keep their own lists.
- `_lookup-quick-add.blade.php` is shared with the import booking and RFQ forms. The new entry acts only on the export Incoterms dropdown.

## Decisions (approved 2026-12-29)

- Q1. A new booking has no Service Type/Mode preselected.
- Q2. Saved `Road` stays `Road`.
- Q3. Excel import words: `FCL`, `LCL` → Sea. `Road`, `Truck` → By Road. `Handling`, `Other` and unknown words → Others, with a warning.
- Q4. Anyone who may create or edit an export booking may add an Incoterm. No new permission and no settings page.

## Open question for the changed Phase 2

- **Q5.** Move the four existing lists into the shared table too? Default: no. If yes, it gets its own plan after this one.

## Phase 1 — Service Type/Mode

- [x] `NasFreightsFreightExportBooking::serviceTypes()` returns Air, Sea, By Road, Others.
- [x] Form: add the "-- Select Service Type --" option, remove the `FCL` default, keep a saved old value in the list.
- [x] Store request allows the four. Update request allows the four and the booking's saved value.
- [x] Show the field error under Service Type/Mode, not only in the top alert.
- [x] Import maps the Excel words (Q3).
- [x] Change the export booking test data that posted `FCL`, `LCL` or `AIR`, and add tests for the four options, the old value on edit and the import words.
- [x] Run Pint and the NAS Freights and activity log tests.

## Phase 2 — Incoterms "Add new" (approved 2026-12-29)

- [x] Migration: new table `nas_freights_lookups` with the columns above, filled with the 11 Incoterms used now (EXW, FCA, FAS, FOB, CFR, CIF, CPT, CIP, DAP, DPU, DDP) as `export_incoterm`.
- [x] Model `NasFreightsLookup` and enum `LookupTypeEnum` (first case `EXPORT_INCOTERM`).
- [x] Add route, form request (trimmed, upper case, max 20, unique within the type) and controller method in the export booking group.
- [x] Activity log entry for a new Incoterm.
- [x] Add the `incoterm` entry to `_lookup-quick-add` and mark the export Incoterms dropdown with `data-lookup="incoterm"`.
- [x] Form reads the list from the table, plus the booking's saved value.
- [x] Store and update requests allow an empty value or a listed one (update also the saved value).
- [x] Show the field error under Incoterms.
- [x] Import reads the table instead of its own list. An unknown Incoterm is still left empty with a warning.

## Phase 3 — Verify

- [x] New tests: add an Incoterm and save a booking with it; duplicate refused; no permission gets 403; a saved old Incoterm survives an edit; import booking and RFQ forms do not show a new export Incoterm.
- [x] Run the export booking, export import and activity log tests, and Pint.
- [x] Run the new migration on the local database, after asking. Only this migration was run.
- [x] `caveman-review` of the diff.
- [ ] Browser check of create, edit of an old booking, and "Add new".

## Review of the diff (`caveman-review`)

- `quickStoreIncoterm`: risk: two people adding the same name at the same moment; the unique index stops the second with a server error. Very unlikely. Left as is.
- Import confirm (`importFromRows`): nit: does not re-check the Incoterm of a posted row. It did not before either; the rows come from the preview.
- Incoterms dropdown: nit: moving past "+ Add new…" with the arrow keys opens the dialog, as on the other quick-add dropdowns.

## Test results (2026-12-29)

Export booking, export import, import booking, customer business type and quick customer tests: 415 pass, 3 fail. The 3 (two tests expect the old `FEB-` number, one bill print test) failed before any change.

Full `tests/Feature/NasFreights` and `tests/Feature/ActivityLog` run: the other failures are one `renata` print test and eight Chevron and Accounting routes not classified in `ActivityLogRouteCoverageTest`. Neither is from this plan.
