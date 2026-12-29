# 117 — RFQ: import only on the create page

Status: Implemented and verified 2026-12-29 (tests); click-through by hand open
Date: 2026-12-29
Module: NAS Freights (RFQ)
Related: `058-nas-freights-rfq-master-booking-jobs.md`, `116-nas-freights-rfq-create-next-number-preview.md`

## 1. Goal

A new RFQ is an import RFQ. The create page offers no export RFQ.

## 2. Current state

- The import create form header shows an `Import` badge and a `Switch to Export RFQ` link (`rfqs/create-import.blade.php`, added by plan 058).
- That link is the only way in the app to open the export form. The address `rfqs/create?type=export` opens it too.
- A new RFQ is accepted with type `import` or `export`.
- Local database: 5 import RFQs, 0 export RFQs. The live database was not checked.

## 3. Design

- Remove the badge and the link. The header reads `RFQ Information`, the same as on the edit page.
- `RfqController@create` always opens the import form.
- A new RFQ is accepted only with type `import`.
- A saved export RFQ still opens and can be edited, with the same export form as now. No data changes. No migration.

## 4. Decisions (defaults, change before the build)

| # | Default | Other choice |
|---|---|---|
| D1 | No new export RFQ anywhere; saved export RFQs stay viewable and editable. | (a) Remove only the badge and link. (b) Delete the export RFQ form too; saved export RFQs could no longer be edited. |

## 5. Progress checklist

### Phase 1 — Test first
- [x] Create page shows no badge and no switch link
- [x] `rfqs/create?type=export` opens the import form
- [x] A new export RFQ is refused
- [x] Change the tests that open or save a new export RFQ: `test_export_rfq_keeps_its_short_form`, `test_rfq_create_page_follows_the_chosen_type`, `test_rfq_create_pages_show_the_next_number`, the export create page check near line 2946, `test_the_status_popup_of_an_export_rfq_has_no_finance_and_no_job_step` (missed when planning), and the `export RFQ, new` case in `CustomerBusinessTypeTest`

### Phase 2 — Build
- [x] Remove the badge and link from the import form header
- [x] `RfqController@create` always returns the import form
- [x] A new RFQ accepts only type `import`
- [x] Remove the new-record parts of the export form that can no longer run

### Phase 3 — Verify
- [x] Run the RFQ tests
- [x] Run Pint
