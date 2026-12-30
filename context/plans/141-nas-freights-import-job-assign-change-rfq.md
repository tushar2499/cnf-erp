# 141. Import booking job: assign, change or remove its RFQ

Status: Built and checked 2026-12-30. 3.5 done at 1280 and 375 px on a private copy
Date: 2026-12-30
Module: NAS Freights (import booking only)

Related: [058](058-nas-freights-rfq-master-booking-jobs.md)

## 1. Goal

On the Edit page of a Freight Import Booking/Job:

1. A CFR job can be assigned to an RFQ.
2. A job that has an RFQ can be moved to another RFQ.
3. Both are done with one searchable **RFQ** dropdown, saved by the **Update** button.

## 2. Decisions (defaults; change before building if wrong)

| # | Decision | Default |
|---|---|---|
| D1 | What assigning does | Changes the link only (`rfq_id`, `rfq_no`, `job_source`). Cargo, money, B/L, references and the job number stay as they are |
| D2 | Which RFQs are listed | Status Win, type import, active branch, and the same customer as the job (or an RFQ with no customer). The job's current RFQ is always listed |
| D3 | Removing the link | The dropdown can be cleared; the job becomes a CFR job. Added beyond the request, so a wrong assignment can be undone |
| D4 | Customer | Assigning never changes the customer, because bills and receipts follow the job's customer. A job that has an RFQ keeps its customer locked, as today; clear the RFQ and save to unlock it |

No migration: the three columns already exist.

## 3. Review of current code (caveman-review)

- `FreightBookingController.php:211`: 🔴 bug for new goal: `update` never writes `rfq_id`, `rfq_no`, `job_source`. Set all three from a validated `rfq_id`.
- `UpdateFreightImportBookingRequest.php`: 🔴 bug for new goal: no `rfq_id` rule. Add one with D2.
- `_source.blade.php:8-11`: 🔴 bug for new goal: RFQ is a read-only link. Add the select, keep the link.
- `_common.blade.php:120-125`: 🟡 risk: read-only "From RFQ" box repeats the dropdown and goes stale when it changes. Hide it on the job Edit page only.
- `FreightBookingController.php:352-358`: 🟡 risk: the Win + import + branch rule exists only inside `refuseRfq`. Put it in a model scope for the list and the rule.
- `FreightBookingController.php:388`: 🟡 risk: a posted `customer_id` can differ from the RFQ's customer. The D2 rule refuses that when the RFQ is changed.
- `ValidatesFreightImportBooking.php:23`: 🟡 risk, older: the customer of a CFR job can be changed after it has bills or money receipts. Not fixed here.

## 4. UI (ui-ux-pro-max)

- Field in the Job Source card, visible label "RFQ", empty text "No RFQ (CFR job)".
- Reuses the `fb-choice` dropdown: searchable, clearable, named for screen readers.
- Option text: `RFQ260001 — Customer name · Sea · 12 Dec 2026`.
- Error shown under the field and tied to it with `aria-describedby`.
- Changing the customer on a CFR job drops RFQs of other customers from the list and clears such a selection.
- Full width on a phone, one third on desktop. No new styles.

## 5. Phases and tasks

### Phase 1. Server

- [x] 1.1 `NasFreightsRfq`: scope for "Win import RFQ of this branch"
- [x] 1.2 `UpdateFreightImportBookingRequest`: `rfq_id` nullable; a changed value must pass the scope and D2. An unchanged value is accepted even if that RFQ is no longer Win
- [x] 1.3 `FreightBookingController::update`: when `rfq_id` is sent, save `rfq_id`, `rfq_no`, `job_source`; when it is not sent, leave the link alone
- [x] 1.4 `FreightBookingController::edit`: pass the RFQ options to the view

### Phase 2. Edit page

- [x] 2.1 `_source.blade.php`: the dropdown on a saved job; the create-from-RFQ page stays as it is
- [x] 2.2 `_common.blade.php`: hide "From RFQ" on a saved job linked to an RFQ; a job whose RFQ was deleted keeps that box, and so does the RFQ form
- [x] 2.3 `_script.blade.php`: filter the options when the customer changes

### Phase 3. Tests and checks

- [x] 3.1 `FreightImportBookingTest`: CFR to RFQ; RFQ to another RFQ; RFQ to CFR. Other job fields unchanged, change is in the activity log
- [x] 3.2 Same file: refuse a non-Win, export, other branch or other customer RFQ; an unchanged RFQ still saves; a save without `rfq_id` keeps the link
- [x] 3.3 Edit page lists only D2 RFQs
- [x] 3.4 Run the touched tests, then `vendor/bin/pint --dirty --format agent`
- [x] 3.5 Look at the Edit page on a private database copy

## 6. Out of scope

- Export booking jobs.
- The New job page and the job list.
- Copying RFQ fields into an existing job.

## 7. Revision 2: search every Win RFQ by number or customer

Status: Built and checked 2026-12-30

Cause: D2 lists only the job's own customer, so a search for another customer or its RFQ number finds nothing.

| # | Decision | Default |
|---|---|---|
| R1 | What is listed and searched | Every Win import RFQ of the active branch, by RFQ number, customer name or customer ID. Server search as you type, 20 results, like the other pickers. Replaces D2 |
| R2 | RFQ of another customer | The job takes that RFQ's customer; the Customer field changes on screen before Update. Replaces D4 |
| R3 | Job with a bill or money receipt | Any save that would move it to another customer through the RFQ box is refused with a message, because bills and receipts follow the job's customer. Clearing the box also returns the Customer field to the saved customer |
| R4 | Draft, Pending and Lose RFQs | Still not listed |

### Phase 4. Search every Win RFQ

- [x] 4.1 `FreightBookingController`: stop filtering by customer; `update` takes the customer of the newly linked RFQ
- [x] 4.2 `UpdateFreightImportBookingRequest`: replace the same-customer rule with R3
- [x] 4.3 `_source.blade.php` and `_script.blade.php`: list all; picking an RFQ sets the Customer field; changing the customer clears an RFQ of another customer
- [x] 4.4 Tests: search list, customer follows the RFQ, refusal with a bill or receipt
- [x] 4.5 Look at the Edit page on a private database copy
