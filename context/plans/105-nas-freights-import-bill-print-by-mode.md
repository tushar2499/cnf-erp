# 105 — NAS Freights import bill print by shipment mode

Status: built 2026-12-28. Open: run the `bank_address` migration locally, print preview.

## Goal

The import debit note prints the rows, order and labels of the sample bills (Sea FCL 26213, Sea LCL 26214, Air 26186, Road 26223). No label contains `/`.

## Review of the current print

`resources/views/nas-freights/freight-import-booking-bills/print.blade.php`

- L99-110: 🔴 bug: a container row with no package data counts as a package ("01"). Count a container row only when it has `package_qty`.
- L112-116: 🔴 bug: container numbers and size joined with `/`. Print count by size: `3X40'HQ`.
- L123-142: 🔴 bug: one row list for every mode, so another mode's saved values and rows the sample lacks are printed. One list per mode.
- L127-130: 🔴 bug: `MAWB / B/L No`, `HAWB/HBL No`. Use `MBL`/`HBL` for Sea, `MAWB`/`HAWB` for Air.
- L131: 🔴 bug: `LC/TT/CAD No`. One row per type, from `paymentRefs`.
- L136: 🟡 risk: Sea terms print `FOB / Sea Shipment`; sample prints `FOB / FCL Shipment`. Use `cargo_service_type`.
- L231: 🔴 bug: head `Qty/Unit`. Use `Quantity`.
- L238: 🟡 risk: no unit; samples print `9.758 CBM`, `61 KGS`.
- L266: 🔴 bug: `F/F LICENSE NO`. Use `LICENSE NO`.
- L274-276: 🟡 risk: no SWIFT code (`acc_funds.swift_code` exists) and no bank address (no column).
- Missing: 🔴 bug: no `Shipping Line`, `Airline` or `Shipper` row. `Shipper` is the job's Overseas Agent.

## Shipment rows, in print order

A row with no value is not printed. A job with another service type uses the Sea list.

- **Sea:** HBL No, HBL Date, MBL No, MBL Date, LC No, TT No, CAD No, No. of Container, CBM, Port of Loading, Port of Discharge, Terms, Shipping Line, Package, Gross Weight, Commodity, Shipper
- **Air:** HAWB No, HAWB Date, MAWB No, MAWB Date, LC No, TT No, CAD No, Port of Loading, Port of Discharge, Terms, Airline, Package, Gross Weight, Chargeable Weight, Commodity, Shipper
- **Road:** Consignment Note No, Consignment Note Date, LC No, TT No, CAD No, No. of Packages, Port of Loading, Port of Discharge, Terms, Net Weight, Gross Weight, Commodity, Shipper

Value rules:

- Sea with container rows prints **No. of Container** (`3X40'HQ, 1X20'GP`). Sea without them (LCL) prints **CBM** (`9.758 CBM`). Never both.
- **Terms:** Sea `FOB / FCL Shipment` or `FOB / LCL Shipment`, otherwise `FOB / Sea Shipment`. Air `EXW / Air Shipment`. Road `EXW / Road Shipment`.
- **Quantity:** on a line whose name contains "Freight", add `CBM` when it equals the CBM of a Sea job without containers, or the weight unit when it equals an Air job's chargeable weight.

## Layout

Page margins (plan 030), two-column box, black on white, bold labels, one `Label: value` per line and tabular figures all stay. No redesign. The `ui-ux-pro-max` search returned nothing print-specific.

## Phases

### Phase 1 — Print rows by mode (no migration)

- [x] Row list and labels per mode in `print.blade.php`
- [x] LC, TT and CAD rows from `paymentRefs`; load `paymentRefs` and `shippingCarrier` in `printView()`
- [x] No. of Container by size, CBM for loose sea cargo, package count fix
- [x] Terms with FCL or LCL
- [x] `Quantity` head and freight unit
- [x] `LICENSE NO`

### Phase 2 — Shipper (no migration)

The user's data keeps the shipper in the job's **Overseas Agent**. No new column or form field.

- [x] `Shipper` row on the print reads `overseasAgent`; load it in `printView()`

### Phase 3 — Bank address and SWIFT code (migration)

`acc_funds` is shared, so the new field shows on the fund form of all three companies.

- [x] Migration: nullable `bank_address` on `acc_funds`
- [x] Model fillable, `SaveFundRequest`, fund form input with placeholder
- [x] `BANK ADDRESS` and `SWIFT CODE` on the print (values are typed on the fund; none is saved locally)

### Phase 4 — Verify

- [ ] Ask, then run the `bank_address` migration on the local database
- [x] Update the print tests in `FreightImportBookingBillTest` (labels, license, terms)
- [x] One print test each for Sea FCL, Sea LCL, Air, Road: its labels appear, other modes' labels do not, no label has `/`
- [x] Run the bill and booking test files; run Pint
- [ ] Print preview of one job per mode against its sample

## Defaults to confirm

- **D1:** "No `/`" applies to labels only. Values keep it, as the samples do: Terms, date `10/12/2026`, typed numbers.
- **D2:** The charge head is `Quantity` although the samples print `QTY/UNIT`.
- **D3:** An old LC/TT/CAD value with no type prints as `Ref No`. Choosing the type on the job changes it.
- **D4:** The bill form gets no unit field; the unit is worked out as under "Value rules".

## Not in this plan

Sample 26214 prints `$624.512` and `BDT 78,064.00`. The system rounds a bill amount to 2 decimals, so it prints `$ 624.51` and `78,063.75`. Changing that changes bill calculation, not the print.
