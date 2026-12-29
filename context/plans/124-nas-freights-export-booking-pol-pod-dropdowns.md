# 124 — NAS Freights export booking: POL and POD dropdowns with "Add new"

Status: built and tested 2026-12-29 with the three recommended answers. Open: run the fill migration locally, browser check.

Plan 121 Phase 2 was built at the same time: its migration creates `nas_freights_lookups` (with the model, enum and `NAS_FREIGHTS_LOOKUP` log name). This plan adds two list types and a second migration that only fills them.

## Goal

On export booking/job create and edit, POL and POD are dropdowns with "+ Add new…". Port names are stored in the database. The booking saves the port's name as text, never its id.

## Review of the current form

- `resources/views/nas-freights/freight-export-bookings/create.blade.php` L358, L363: 🟡 risk: POL and POD are free text, so one place is saved under different spellings (`MYANMAR` / `MAYANMAR`, `YANGON, MYANMAR` / `YANGON,MYANMAR`).
- `StoreFreightExportBookingRequest`, `UpdateFreightExportBookingRequest`: 🟡 risk: no rule for `pol` or `pod`.

Saved values (local database): POL has 5 different names, all loading points (`CHITTAGONG`, `DHAKA`, `DHAKA AIRPORT`, ...). POD has 73, mostly countries.

## Design

- **Table:** `nas_freights_lookups`, as described in plan 121 Phase 2. It does not exist yet, so this plan creates it. Plan 121 Phase 2 then only adds its Incoterm type.
- **Lists:** types `export_pol` and `export_pod` (Q1).
- **Booking:** `pol` and `pod` stay text columns. No id column. No booking row changes.
- **Dropdown:** searchable, clearable, with a placeholder. "+ Add new…" works as on Container Size and Package Type (`_lookup-quick-add`), and stays visible while searching.
- **New name:** trimmed, upper case, at most 100 characters, no duplicate in the same list.
- **Old value:** a saved name that is not in the list shows on that booking's edit page and saves unchanged.
- **Permission:** whoever may create or edit an export booking may add a port.

## Phases

### Phase 1 — Table and lists (migration)

- [x] Migration: fill both lists from the names saved on export bookings (Q2); plan 121 creates the table
- [x] Model `NasFreightsLookup` and enum `LookupTypeEnum`

### Phase 2 — Add new

- [x] Route, form request and controller method in the export booking group, with an activity log entry
- [x] `pol` and `pod` entries in `_lookup-quick-add`

### Phase 3 — Form

- [x] Two dropdowns in `create.blade.php`, each with its error below
- [x] Store and update rules: empty or a listed name (update also the saved name)

### Phase 4 — Verify

- [x] Tests: add a port and save a booking with its name; duplicate refused; no permission gets 403; an old name survives an edit
- [x] Change existing export booking tests that post unlisted ports
- [ ] Ask, then run the migration on the local database
- [x] Run the export booking and activity log tests, and Pint
- [x] `caveman-review` of the diff
- [ ] Browser check of create, edit of an old booking, and "Add new"

## Not in this plan

Import booking, RFQ and Chevron keep their text inputs. There is no settings page to rename or remove a port.

## Questions

- **Q1.** Two lists or one? Recommended: two. One list would show all the destination countries under POL.
- **Q2.** Should the misspelled saved names (`MAYANMAR`, `ZIMABWE`, `BARBADOSE`, `GREAT BRITEN`, `YANGON,MYANMAR`) go into the lists? Recommended: no. Old bookings keep their text either way, and a listed name cannot be removed from the screen.
- **Q3.** Should the Excel upload add new port names to the lists? Recommended: no, the upload stays as it is.

## Test results

`tests/Feature/NasFreights`: 861 pass, 4 fail. The 4 failed before this plan (two `FEB-` number tests, one export bill print, one `renata` print). `ActivityLogRouteCoverageTest` still lists eight Chevron and Accounting routes; the new route is classified.
