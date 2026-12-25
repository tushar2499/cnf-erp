# 060 — RFQ booking job is created only when the user confirms

Company: NAS Freights. Follows plan 058.

## Requirement

1. On a Win RFQ, the user clicks **Create Booking Job**.
2. The create job page opens with all the RFQ information. **No job is created**: no record, no job number.
3. The user checks and completes the information.
4. The user clicks **Confirm & Create Job** and answers **Yes** in the confirm box.
5. Only now the job is created, with the reference of the RFQ.

Cancel, Back, closing the page or answering **No** creates nothing.

## Problem

Today the first click saves a real job with a real number and then opens its edit page. Jobs pile up that nobody wanted.

## Review of current code (caveman-review)

- `RfqController.php:L226-245`: 🔴 bug: job saved on first click, before the user confirms. Save only on form submit.
- `rfqs/_booking-jobs.blade.php:L16-22`: 🟡 risk: the button POSTs. Make it a link that only opens the create page.
- `rfqs/create-import.blade.php:L100-106`: 🟡 risk: the RFQ has Place of Receipt and Place of Delivery, the job form does not show them. Show them on the create page and copy them on save.

## What the create job page shows

| RFQ information | On the page |
|-----------------|-------------|
| Customer, shipment details, mode tab, cargo rows, other costs, financial summary | Filled in the form fields. Editable, except the RFQ's customer |
| RFQ No, RFQ Date, Valid Until, Place of Receipt, Place of Delivery | Read only, in the Job Source card. RFQ No links to the RFQ |

The job keeps the RFQ reference (`rfq_id`, `rfq_no`, job source RFQ) and is listed on the RFQ page.

## Design

Reuse the existing New Booking/Job page and save code. No new page, no database change, no migration.

| Item | Change |
|------|--------|
| Routes | Remove `rfqs.convert-freight-booking`. Add `GET rfqs/{rfq}/booking-jobs/create` (`rfqs.booking-jobs.create`) and `POST rfqs/{rfq}/booking-jobs` (`rfqs.booking-jobs.store`), both on `FreightBookingController` |
| `create` | Takes an optional RFQ. With one, the form is filled from `$rfq->draftBookingJob()`, which saves nothing |
| `store` | Takes an optional RFQ. With one, start from the draft, then fill the submitted values |
| `RfqController` | Delete `convertToFreightBooking` and `ConvertRfqRequest` |
| Permission | RFQ flow needs `freight.import-booking.create` and `freight.rfq.convert` (both requests) |

Server rules, on both create and store:

- RFQ of another branch: 404.
- RFQ not Win or not import: back to the RFQ page with the current error messages.
- `job_source`, `rfq_id`, `rfq_no` come from the RFQ in the address, never from the form.
- The RFQ customer, when there is one, wins over the submitted customer.
- A successful save logs the booking `CREATE` and the RFQ `CONVERT`, as today.
- A CFR job (typed by hand) is created as today.

## Screen

- **RFQ show and edit pages:** **Create Booking Job** keeps its look and becomes a link. No confirm box here.
- **Create job page from an RFQ:** the main button reads **Confirm & Create Job**. Its confirm box names the RFQ: "Create a booking job from RFQ000001?" **Back To RFQ** and **Cancel** go to the RFQ.
- **Changed shipment mode:** the existing warning comes first, then the confirm box.
- **Validation error:** the page stays, typed values are kept, nothing is created.
- **Double click:** the button is disabled on submit (existing).

## Defaults chosen

| # | Default | Change if |
|---|---------|-----------|
| D1 | After the job is created, return to the RFQ page | you want the new job's page or the job list |
| D2 | An RFQ may still have many jobs (plan 058) | one RFQ must give only one job |
| D3 | A confirm box follows the Confirm button | the button alone is enough |
| D4 | Place of Receipt and Delivery are read only on the create page | they must be editable on the job |

## Phases

### Phase 1: flow

`routes/nas-freights.php`, `FreightBookingController`, `CreateFreightImportBookingRequest`, `StoreFreightImportBookingRequest`, `RfqController`.

### Phase 2: screen

`rfqs/_booking-jobs.blade.php`, `freight-import-bookings/create.blade.php`, `_source.blade.php`, `_script.blade.php`.

### Phase 3: tests

- `FreightImportBookingTest`: opening the create page from an RFQ shows the RFQ values and creates no job; confirming creates one job with the RFQ reference, rows, other costs, Place of Receipt and Delivery; another branch, export and non-Win RFQs are refused; no `freight.rfq.convert` permission gives 403; a forged customer or `rfq_id` is ignored.
- Move the existing conversion tests to the new routes with one helper that submits what the create page shows.
- `NasFreightsActivityLogTest` and `ActivityLogRouteCoverageTest`: new route and controller method.

## Progress

### Phase 1: flow

- [x] Review the current conversion code
- [x] Routes
- [x] `create` and `store` take the RFQ
- [x] Permissions and RFQ rules
- [x] Remove the old conversion method and request

### Phase 2: screen

- [x] RFQ button becomes a link
- [x] Job Source card with RFQ information, Back and Cancel
- [x] Confirm & Create Job button and confirm box

### Phase 3: tests

- [x] New flow tests
- [x] Move existing conversion tests
- [x] Activity log tests
- [x] Run related tests and Pint
- [ ] Browser check, including the confirm box (the submit script was checked with a Node simulation only)
