# Chevron: Bill Format Guide

Status: Implemented; click-through in the app open
Date: 2026-12-29
Module: chevron

Related: `035-chevron-customer-bill-print-formats.md`, `038-chevron-bill-print-format-selector.md`,
`040-chevron-bill-header-job-check.md`.

## Problem

Users who did not set up the bill formats do not know what a format prints, or on which form each value is typed.

## Solution

One page, **Bill Format Guide**: pick a format, see its real print filled with sample data, and a table that says
where each value is typed. A click on a table row highlights the value in the print.

- The preview uses the real print view with a sample bill that is never saved. A change to a print changes the
  guide by itself.
- Header rows come from `BillHeaderFields::fields()`, which a test keeps equal to the print views.
- Bill form, charge and total rows are listed in `BillSample`. A row shows only when the print holds its value.
- No migration. No change to any of the 15 format files or the General print.
- Some prints show a value only in one case (Invoice Value BDT when the commission is on it, ETB Date when the job
  has no Berthing Date). Those rows say so in the Field column and cannot be highlighted.
- Permission: `cnf.bill.print` (the same as printing a bill).

Entry points:

1. Bill list: a `Format Guide` button beside `New Bill`, outside the `cnf.bill.create` check.
2. Bill create and edit: a `Preview format` link under the job header box, for the customer's format, in a new tab.

## Progress checklist

### Phase 1: sample bill and preview route

- [x] `App\Services\Chevron\BillSample`: unsaved bill, job, customer and charge lines; guide rows
- [x] `GET bills/format-guide/{format}/sample`: renders the real print view, nothing saved
- [x] The print format dropdown is hidden on a sample print
- [x] Tests: all 16 prints render, nothing is saved, every header field of a print is found in it

### Phase 2: guide page and bill list button

- [x] `GET bills/format-guide`: format dropdown, preview and table
- [x] Row click highlights the value in the preview
- [x] `Format Guide` button on the bill list
- [x] Tests: page, permission, button

### Phase 3: link on the bill form

- [x] `Preview format` link under the job header box, updated when the job or customer changes
- [x] Tests: link on create and edit
- [ ] Click-through in the app (needs a login): row click and scroll, layout, link update on a job change

## Verification (2026-12-29)

- `BillFormatGuideTest` and `BillHeaderFieldsTest`: 31 passed.
- The highlight script was run on all 16 sample prints in headless Edge: every row with a value was marked.
- `tests/Feature/Chevron --filter=Bill`: 13 failures, in code this plan does not change (`BillAdvanceTest` print,
  `BillEntryFormTest` and `ExpenseHeadApplicabilityTest` validation rules, `BillControllerTest` list order).
