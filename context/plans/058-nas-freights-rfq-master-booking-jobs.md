# 058. RFQ holds the booking information; many booking jobs per RFQ

Status: Built, 170 related tests pass. Open: 1.10 (migrations not run on the local database yet) and 5.7 (browser look)
Date: 2026-12-22
Module: NAS Freights

Related: [028](028-nas-freights-import-booking-requirements.md), [050](050-nas-freights-customer-business-type.md)

## 1. Goal

1. The RFQ form gets every field the Freight Import Booking/Job form has. The RFQ becomes the master record.
2. One RFQ can have many booking jobs. Today it has one (`converted_freight_booking_id`).
3. LC No, TT No and CAD No become one input.
4. A booking job is either an **RFQ booking job** or a **CFQ booking job** (see D1). The booking job form (Create) makes **CFQ jobs only**. An RFQ job is made only from its RFQ, with **Create Booking Job** on the RFQ page.
5. Every amount in the Financial Summary accepts 3 decimals.

## 2. Decisions (defaults used; change before building if wrong)

| # | Decision | Default |
|---|---|---|
| D1 | What "CFQ booking job" means | **Unconfirmed.** Treated as a job with no RFQ, typed by hand (today's behaviour). Label stays "CFQ Booking Job" until you confirm; only the label and enum value change |
| D2 | RFQ to job link | Copy on create. Fields are filled from the RFQ and stay editable, because each job has its own BL, vessel, containers and money. A later RFQ edit does not change jobs already made |
| D3 | LC / TT / CAD | One text column `lc_tt_cad_no` on RFQ and job. Old `lc_no`, `tt_no`, `cad_no` stay, hold old data, are no longer shown or written |
| D4 | RFQ type | Booking sections show on **Import** RFQs only. Export RFQ form does not change |
| D5 | Which RFQ can start a job | Status **Win**, import, from the RFQ page only. No limit on jobs per RFQ. The customer of an RFQ job is the RFQ's |
| D6 | Container No and Seal No | On the RFQ too, as cargo row columns, so nothing is lost when a job is made. Left blank when not known |
| D7 | Decimals | Stored with 3 decimals. A 4th decimal is rounded. Columns become `decimal(16,3)` so the largest value stays 13 integer digits, as today |
| D8 | Old data | Job with a linked RFQ becomes `job_source = rfq`; all others `cfq`. `rfq_id` is filled from `converted_freight_booking_id` where empty |

## 3. Review of current code (caveman-review)

- `RfqController.php:194-206`: 🔴 bug for new goal: one conversion per RFQ, second job is blocked. Drop the `converted_freight_booking_id` guard.
- `RfqController.php:192`: 🟡 risk: conversion copies only 18 fields. Replace the hand copy with one shared "RFQ to job fields" method.
- `RfqController.php:357-381` `prepareData`: 🔴 bug for new goal: saves none of the booking fields. Add them.
- `RfqController.php:413-420` `activitySnapshot`: 🟡 risk: log misses new rows (other costs). Add them.
- `rfqs/show.blade.php:232-235,285-288`: 🟡 risk: shows one job. Show a jobs table and a Create Job button.
- `FreightBookingController.php:360-362` `toBdt`: 🔴 bug for new goal: `round(..., 2)`. Use 3.
- `ValidatesFreightImportBooking.php:17` `MAX_BDT`: 🔴 bug for new goal: limit of `decimal(15,2)`. Use the `decimal(16,3)` limit.
- `FreightBookingController.php:303-336`: 🟡 risk: `customer_id` always required from the form. In RFQ mode take it from the RFQ, not the request.
- `_script.blade.php:440-449`: 🔴 bug for new goal: `round2` and `minimumFractionDigits: 2`. Use 3.
- `_financial.blade.php`: 🔴 bug for new goal: `step="0.01"` on 5 amount inputs. Use `step="0.001"`.
- `show.blade.php:63`: 🔵 nit: `number_format(..., 2)` on money. Use 3 for Financial Summary values only.

## 4. UI/UX rules applied (ui-ux-pro-max)

- Visible label on every input, plus a relevant placeholder. Never placeholder-only.
- Error shown under its own field; the first invalid field takes focus.
- Amount inputs: `type="number"`, `step="0.001"`, `inputmode="decimal"`, right aligned, `min="0"`. Output cells use `<output>` and fixed 3 decimals so columns line up.
- One form, sections as cards in the working order: RFQ Information, Parties, Route and Schedule, Shipment (Sea, Air, Road tabs), Cargo rows, Financial Summary, Status. Same order and look as the job form.
- Progressive disclosure: booking sections open only for Import; the shipment tab shows its own fields only.
- Job form (Create): CFQ job only, no source control. A saved job shows its source above the form.
- Touch targets 44px high on mobile, no horizontal scroll at 375 px, visible focus ring, labels tied with `for`/`id`.
- Fields are written out plainly, one partial per variant, no loop-built inputs. Existing classes and styles are reused; no new look.

## 5. Phases and tasks

### Phase 1. Database (write migrations; ask before running any)

- [x] 1.1 Migration: add to `nas_freights_rfqs` every booking header column the job table has and the RFQ lacks: `cargo_service_type`, `etd`, `eta`, `rfq_tender_no`, `lc_tt_cad_no`, `customer_invoice_no`, `customer_invoice_date`, `agent_invoice_no`, `country_of_origin`, `hs_codes`, `vessel_name`, `voyage_no`, `move_type`, `flight_no`, `flight_date`, `bl_no`, `mbl_mawb_no`, `mbl_mawb_date`, `hbl_hawb_no`, `hbl_hawb_date`, `consignment_note_no`, `consignment_note_date`, `igm_no`, `delivery_order_no`
- [x] 1.2 Same migration: financial columns on `nas_freights_rfqs`: `exchange_rate` (15,6), `buy_amount`, `buy_bdt_amount`, `sell_amount`, `sell_bdt_amount`, `commission_amount`, `commission_bdt_amount`, `do_charge_bdt` (all 16,3), `commission_exchange_rate` (15,6)
- [x] 1.3 Migration: add `net_weight`, `chargeable_weight`, `package_qty`, `vehicle_size` to `nas_freights_rfq_items`
- [x] 1.4 Migration: create `nas_freights_rfq_other_costs` (`rfq_id`, `description`, `amount_bdt` (16,3), audit columns as the job table has)
- [x] 1.5 Migration on `nas_freights_freight_bookings`: add `lc_tt_cad_no`, `job_source` (`rfq` / `cfq`); widen `buy_amount`, `buy_bdt_amount`, `sell_amount`, `sell_bdt_amount`, `commission_amount`, `commission_bdt_amount`, `do_charge_bdt` to (16,3), keeping nullable and position
- [x] 1.6 Same migration: widen `nas_freights_freight_booking_other_costs.amount_bdt` to (16,3), keeping not null
- [x] 1.7 Backfill (D3, D8): `lc_tt_cad_no` = non-empty of LC, TT, CAD joined with " / "; `rfq_id` from `converted_freight_booking_id`; `job_source`. Re-run safe. `down()` restores the old column types and drops what was added
- [x] 1.8 Models: `fillable` and `casts` (`decimal:3`) on `NasFreightsRfq`, `NasFreightsRfqItem`, `NasFreightsFreightBooking`, `NasFreightsFreightBookingOtherCost`; new `NasFreightsRfqOtherCost`; `NasFreightsRfq::freightBookings()` hasMany on `rfq_id`
- [x] 1.9 Enum `FreightJobSourceEnum` (`Rfq`, `Cfq`) with labels
- [ ] 1.10 Ask the user, then run the migrations on the local database

### Phase 2. Shared form partials

- [x] 2.1 The job form partials (`_common`, `_modes`, `_sea`, `_air`, `_road`, `_financial`, `_styles`, `_script`, quick add) stay in `freight-import-bookings` and the import RFQ form includes them with the RFQ passed as `$freightBooking`. Nothing renamed or moved. `_common` hides job-only fields when `$isRfqForm` is set
- [x] 2.2 In `_common`, replace the three inputs LC No, TT No, CAD No with one input "LC / TT / CAD No" (`lc_tt_cad_no`, `maxlength="255"`, placeholder `e.g. LC-2026-0001 or TT-2026-0001`)
- [x] 2.3 In `_financial` and its template: `step="0.001"` and `inputmode="decimal"` on Buying Rate, Selling Rate, Commission, D/O Charges and Other Cost amount; placeholders with 3 decimals, for example `e.g. 1000.250`
- [x] 2.4 In `_script`: `round2` becomes a 3-decimal round; output formatting uses 3 fraction digits; profit, loss, BDT preview, other-cost totals use it
- [x] 2.5 The job form still renders from the shared partials with no visible change except 2.2 to 2.4
- [x] 2.6 Show page (job): LC / TT / CAD row becomes one row; Financial Summary values use 3 decimals

### Phase 3. RFQ form, controller, requests

- [x] 3.1 Import RFQ has its own page `rfqs/create-import.blade.php` (RFQ Information card + shared sections). `rfqs/create.blade.php` stays the Export form. `create?type=export` opens the export form; the type of a saved RFQ never changes
- [x] 3.2 RFQ cargo rows get the added row columns (net weight, chargeable weight, package qty, vehicle size) as the job rows show them per mode
- [x] 3.3 `RfqController::prepareData` and `saveItems`: save every new field; BDT values worked out on the server with the same rule as the job (BDT rate 1, 3-decimal round)
- [x] 3.4 Other costs: `saveOtherCosts` for the RFQ, replaced on update as items are
- [x] 3.5 `StoreRfqRequest` and `UpdateRfqRequest`: share the job money, rate, weight and date rules; the booking rules apply only when `type = import`; `MAX_BDT` follows D7
- [x] 3.6 `formData`, `edit` and old-input handling give the form its saved values and rows
- [x] 3.7 `activitySnapshot` includes the new fields and other costs
- [x] 3.8 `rfqs/show.blade.php`: show the new sections read only; replace the single job link with a table of its jobs (No, date, mode, status) and a **Create Booking Job** button (Win and Import only)

### Phase 4. Booking job from an RFQ

- [x] 4.1 The Create page of a booking job is the CFQ form only: no Job Source choice, no RFQ picker, no `?rfq_id=` prefill. `NasFreightsRfq::draftBookingJob()` (an unsaved job with rows and other costs) is used only by the RFQ page conversion
- [x] 4.2 Removed: the Job Source choice, the Win RFQ picker, the `search-rfqs` route and its script
- [x] 4.3 The edit page of an RFQ job shows its source and RFQ link, and the customer read only (the RFQ's)
- [x] 4.4 `store` always saves `job_source = cfq`; a posted `job_source` or `rfq_id` is ignored
- [x] 4.5 `RfqController::convertToFreightBooking`: one-time guard and hand-built field list removed; it saves `draftBookingJob()`. Each click makes one more job
- [x] 4.6 Job list shows the RFQ no under the job no; job show page shows Booking Job Type and the RFQ link
- [x] 4.7 `converted_freight_booking_id` is no longer read or written; `rfq_id` only. The old column stays, stale

### Phase 5. Tests and checks

- [x] 5.1 Migration test: backfill of `lc_tt_cad_no`, `rfq_id`, `job_source`; old amounts survive the widening
- [x] 5.2 RFQ feature tests: create and update an import RFQ with every new field; export RFQ ignores them; one LC / TT / CAD input saves
- [x] 5.3 Money tests: 3-decimal buy, sell, commission, D/O and other cost save exactly (for example `1000.125`); BDT value is rounded to 3; a value over the new limit is refused; same on RFQ and job
- [x] 5.4 Job tests: two jobs from one Win RFQ; Create page offers CFQ only; a posted RFQ source is ignored; RFQ job edit page shows its source
- [x] 5.5 Update `FreightImportBookingTest` and `NasFreightsActivityLogTest` for the shared fields and the new rounding. Tests of the job create page now open `?job_source=cfq`
- [x] 5.6 Run only the touched tests, then `vendor/bin/pint --dirty --format agent`
- [ ] 5.7 Look at the RFQ form, the job form and the RFQ show page at 375, 768 and 1280 px

## 5b. Revision 2 (2026-12-23)

### Phase 6. Quick add, jobs on the RFQ pages, job list

- [x] 6.1 Customer and Overseas Agent quick-add buttons and modals are always on the RFQ form and the booking job form (the carrier button still follows `freight.shipping-carrier.create`; the customer button is hidden only when an RFQ job has its RFQ's customer)
- [x] 6.2 Whoever may open these forms (`freight.rfq.create/edit`, `freight.import-booking.create/edit`) may add a customer or an overseas agent: `StoreCustomerRequest` and `StoreOverseasAgentRequest` accept them through `ChecksQuickAddPermission`
- [x] 6.3 RFQ edit page and view page show the Booking Jobs card (`rfqs/_booking-jobs`): every job of the RFQ, and **Create Booking Job** when the saved status is Win
- [x] 6.4 Booking job list: the IGM No column is replaced by **RFQ / Job Type**: the RFQ number (link) for an RFQ job, `CFQ` for any other; column search finds both; the RFQ number under the job number is removed
- [x] 6.5 Tests: quick-add by form permission, carrier by its own permission, no quick add without a form permission, jobs on the RFQ pages, job list column and search

## 6. Out of scope

- Export RFQ form and export bookings.
- Expenses, bills and reports that read job totals: they keep reading the job, which keeps its own values. Their displayed decimals are not changed.
- Dropping the old LC, TT, CAD and `converted_freight_booking_id` columns.
- Anything about the server: deploy, migration on the server, cache.

## 7. Open question

Only D1 needs your word: what does "CFQ booking job" mean? If it is a typing slip for RFQ, the choice becomes "RFQ booking job or booking job without RFQ", and only a label changes.
