# 059. Quick add for Container, Package and Cargo Service Type; remove Sea B/L No

Status: Built 2026-12-23, affected tests pass. Cargo Service Type restored with Add new (its removal was a mistake). Open: browser check (4.3)
Date: 2026-12-23
Module: NAS Freights

Related: [058](058-nas-freights-rfq-master-booking-jobs.md) (build this on top of it; its two migrations must be run locally before the browser check)

## 1. Goal

1. Remove the **B/L No** input from the Sea section (RFQ and booking job).
2. **Container Size** and **Package** dropdowns get **Add new…**, the same way as the Export Bill item description.
3. Keep **Cargo Service Type** on the RFQ and booking job, with **Add new…**.

## 2. Decisions (defaults used; change before building if wrong)

| # | Decision | Default |
|---|---|---|
| D1 | Sea B/L No data | Input, view row and RFQ-to-job copy are removed. The `bl_no` column and old values stay. Job expense search already falls back to MBL No |
| D2 | Forms that get Add new | Import RFQ, Import job, Export RFQ, Export booking. |
| D4 | Free typed text | Not allowed. A value must be saved through Add new, so the lists stay clean (the bill item allows free text; these do not) |
| D5 | Who sees Add new | Only users with the create permission of that list |
| D6 | Name length | Container 50, Package 100 |
| D7 | Cargo Service Type list | Table `nas_freights_cargo_service_types` (name, max 20). No settings page and no own permission: whoever may open the RFQ or job form may add |

## 3. Review of current code (caveman-review)

- `PackageTypeController.php:68` and the Container Type store: 🔴 bug for new goal: JSON returns `message` only. Return `name` too.
- `_sea.blade.php`, `_road.blade.php`, `_air.blade.php` item templates: 🟡 risk: a new option added only to visible dropdowns is missing from the next **Add Row**. Add it to every `<template>` content as well.
- `rfqs/create.blade.php:366-380`, `freight-export-bookings/create.blade.php:562-590`: 🟡 risk: plain selects. The Add new option works on them as they are.
- All cargo dropdowns: ❓ q: does a saved value that was later switched off stay selected? Verify first (task 2.4), else saving silently clears it.
- `NasFreightsFreightBooking.php:207`, `:314`: 🟡 risk: `bl_no` is listed in `modeFieldLabels` and `rfqCopiedFields`. Remove from both; saving then leaves old values untouched.

- `CargoServiceTypeController@store`: 🟡 risk: no settings page, so a mistyped value cannot be renamed or removed in the app.

## 4. UI/UX rules applied (ui-ux-pro-max)

- **Add new…** is the first option, with a plus icon and text, green like the other quick add buttons. It shows only while the search box is empty, so Enter never picks it by mistake.
- The dialog has one labelled input with a placeholder ("e.g. 40' HC", "e.g. Drum"). Enter saves, Esc cancels.
- Save button is disabled with a spinner while saving. A duplicate name shows the error under the input and keeps the typed text.
- After saving, the new value is selected in the dropdown that opened the dialog, appears in every dropdown of the same list, and focus returns there. Nothing else on the form changes.
- Cancel puts the previous selection back.

## 5. Phases and tasks

### Phase 1. Removed fields

- [x] 1.1 Remove the input from `freight-import-bookings/_sea.blade.php`
- [x] 1.2 Remove `bl_no` from `modeFieldLabels('Sea')` and `rfqCopiedFields()`
- [x] 1.3 Update the `bl_no` cases in `FreightImportBookingTest`: field absent, old value kept after an edit

### Phase 2. One shared "Add new" script

- [x] 2.1 Store actions of Container and Package return `name`
- [x] 2.2 New partial `nas-freights/partials/_lookup-quick-add.blade.php`: Select2 option, dialog, save, add to all dropdowns and row templates. Selects opt in with `data-lookup="container|package"`
- [x] 2.3 Show Add new only with the create permission
- [x] 2.4 Check that a saved, switched-off value stays selected on every form; fix where it does not

### Phase 3. Wire the forms

- [x] 3.1 Import RFQ and Import job: `_common`, `_sea`, `_road`, `_air`
- [x] 3.2 Export RFQ: `rfqs/create.blade.php`, including rows added later
- [x] 3.3 Export booking: `freight-export-bookings/create.blade.php`, including rows added later

### Phase 5. Restore Cargo Service Type with Add new

- [x] 5.1 Input, rule, save, view rows, list column and RFQ-to-job copy
- [x] 5.2 Model, store route, request and activity log
- [x] 5.3 `cargo` kind in the shared Add new script
- [x] 5.4 Tests: asked, saved, shown, copied, added, refused

### Phase 4. Verify

- [x] 4.1 `vendor/bin/pint --dirty --format agent`
- [x] 4.2 Run the affected tests: import booking, RFQ, export booking, activity log, permissions
- [ ] 4.3 Browser check of the four forms at desktop width and 375 px: add, duplicate, cancel, Add Row after adding
