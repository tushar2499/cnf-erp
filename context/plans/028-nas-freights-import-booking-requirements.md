# NAS Freights: import booking to the client's field list

Status: Implemented and verified (2026-12-07)
Date: 2026-12-07 (revision 2: common details, one tab per shipment mode, one financial summary)
Module: nas-freights
Source: client file `booking.docx` (job booking requirements, import)
Related: [023-nas-freights-booking-list-item-details.md](023-nas-freights-booking-list-item-details.md) (TMS bookings, a different module)

Scope: Freight **Import** Booking/Job only. The export booking and the RFQ form do not change. RFQ to booking conversion changes only as far as the new fields need.

The booking page has three blocks:

1. **Common Details**: on every booking.
2. **Shipment Mode tabs**: Sea, Air, Road. The user fills only the tab of the job's mode.
3. **Financial Summary**: one per job, the same for every mode.

## 1. Cross-check

**Have** = works today. **Partial** = exists but differs. **Missing** = no field.

### Common details

| Requirement | Today | Result | Work |
|---|---|---|---|
| Job No, Job date | `freight_booking_no`, `booking_date` | Have | |
| Salesperson | `salesperson_id` | Partial | Wrong foreign key, see review 1 |
| Incoterms, RFQ / Tender No | `incoterms`, `rfq_tender_no` | Have | |
| LC / TT / CAD No | `lc_no`, `tt_no`, `cad_no` | Have | |
| Customer (Importer), Overseas Agent | `customer_id`, `overseas_agent_id` | Have | |
| POL, POD | `pol`, `pod` | Have | |
| Shipped on board / Flight departure / ETD | `etd` | Have | Label follows the tab |
| Arrival / ETA | `eta` | Have | |
| Commodity Description, HS Code | `commodity_description`, `hs_codes` | Have | |
| Country of Origin | one per cargo row | Partial | Move to Common Details |
| Remarks | `remarks` | Have | |
| Customer invoice No, Agent invoice No | `customer_invoice_no`, `agent_invoice_no` | Have | |
| Shipment Mode (Sea, Air, Road) | `service_type` mixes FCL, LCL, Air, SEA, Truck, Road, Handling, Other | Partial | Mode only, chosen by the tab |
| Cargo service type (FCL, LCL, BBK, BULK, RORO, OOG, PROJECT) | only FCL and LCL, inside `service_type` | Missing | New `cargo_service_type` |

### Air

| Requirement | Today | Result | Work |
|---|---|---|---|
| MAWB No and Date, HAWB No and Date | `mbl_mawb_*`, `hbl_hawb_*` | Have | Air tab |
| Airline, Flight No, Flight Date | `shipping_carrier_id`, `flight_no`, `flight_date` | Have | Air tab |
| Net Weight | column hidden, value dropped on save | **Missing** | Keep it for Air |
| Gross Weight, Weight Unit | row fields | Have | |
| No of PKGS / PCS, Package Unit | `quantity`, `package_type` | Have | Add unit "Package" to the list |
| Cargo Type (DG, NO-DG) | `is_dangerous_goods` | Have | Relabel "Cargo Type" |
| Special Handling | `special_handling` | Have | |

### Sea

| Requirement | Today | Result | Work |
|---|---|---|---|
| MBL No and Date, HBL No and Date | `mbl_mawb_*`, `hbl_hawb_*` | Have | Sea tab |
| Package Unit, No of Container / QTY, Container Size, Package QTY | row fields and masters | Have | |
| Shipping Line, Vessel, Voyage | `shipping_carrier_id`, `vessel_name`, `voyage_no` | Have | Sea tab |
| Net, Gross, CBM, Weight Unit, Cargo Type | row fields | Have | |
| Container No, Seal No | `container_no`, `seal_no` | Have | |
| Type of Move (CY-CY, CFS-CFS) | none | Missing | New `move_type` |

### Road

| Requirement | Today | Result | Work |
|---|---|---|---|
| Consignment Note / LR No | none | Missing | New `consignment_note_no` |
| Consignment Note / LR Date | none | Missing | New `consignment_note_date` |
| Truck / Trailer / Vehicle Size | none | Missing | New row field `vehicle_size`, free text |
| Package Unit, QTY, Package QTY, Net, Gross, CBM, Cargo Type, Weight Unit | row fields | Have | |

### Financial summary

| Requirement | Today | Result | Work |
|---|---|---|---|
| Currency, Local currency, Exchange rate | `currency`, `exchange_rate`; BDT implied | Partial | One currency control, inside the summary |
| Buying Rate, Selling Rate | `buy_amount`, `sell_amount` | Have | Rename labels |
| Profit (foreign, BDT), Loss (foreign, BDT) | none | Missing | Calculated, not stored |
| Commission (foreign, exchange rate, BDT) | none | Missing | Three new columns |
| D/O charges (BDT) | none | Missing | `do_charge_bdt` |
| Other costs, with add button | none | Missing | New child table |

## 2. Review of the current code

1. `FreightBookingController.php:L195-201`: 🔴 bug: search returns `employees.id`, but on the local database `nas_freights_freight_bookings.salesperson_id` (and the RFQ table) still references `nas_freights_employees`. 101 of 193 employee ids are not there, so saving one fails. Migration `2026_10_25_211800` is recorded as run. Re-point the key to `employees`.
2. `FreightBookingController.php:L252-258`: 🔴 bug: BDT is the default currency, and with a blank rate `buy_bdt_amount` and `sell_bdt_amount` save as null. Use rate 1 for BDT, as `FreightExportBookingController.php:L382` does.
3. `create.blade.php:L882, L975-981`: 🔴 bug: after a validation error the cargo rows are not rebuilt from `old('items')`. On create, all rows and the four search selects (L406-447) come back empty. Rebuild them from `old()`.
4. `FreightBookingController.php:L113-175`: 🔴 bug: show, edit, update and destroy have no branch check. A permitted user can open another branch's booking by id. Add `abort_unless`, as `BookingController.php:L304` does.
5. `FreightBookingController.php:L154, L238`: 🔴 bug: update writes the session `branch_id`, so saving another branch's booking moves it. Set `branch_id` on create only.
6. `StoreFreightImportBookingRequest.php:L16-45` (and Update): 🟡 risk: `service_type` accepts any string; the other ids, `pol`, `pod`, `status`, `currency` and most row fields have no rules. Bad input gives an SQL error. Add `Rule::in`, `exists`, `max`.
7. `FreightBookingExpenseController.php:L298-302`: 🟡 risk: the expense form copies only `bl_no`. A booking with only an MBL or MAWB number gives a blank. Fall back to `mbl_mawb_no`.
8. `FreightBookingController.php:L347`: 🔵 nit: the activity log rows leave out `seal_no` and `net_weight`. Add them.
9. `index.blade.php:L138`: 🔵 nit: the list has an IGM No column, but the form has no IGM input. Not changed by this plan.

Findings 1 to 8 are not in the client file. They are Phase 0 because 1, 2 and 3 break the new fields.

## 3. Design

### 3.1 Page layout

```
+ Common Details ------------------------------------------------+
| Job Date *    | Service Type | Status             | Incoterms  |
| Customer *                   | Salesperson        | Ov. Agent  |
| POL           | POD          | ETD                | ETA        |
| RFQ/Tender No | LC No        | TT No              | CAD No     |
| Cust. Inv. No | Cust. Date   | Agent Invoice No   | Country    |
| Commodity Description        | HS Code                         |
| Remarks                                                        |
+----------------------------------------------------------------+

Shipment Mode *
[ Sea ] [ Air ] [ Road ]
+ Sea Details ---------------------------------------------------+
| MBL No        | MBL Date     | HBL No             | HBL Date   |
| Shipping Line | Vessel       | Voyage No          | Type of Move
| B/L No                                                         |
| Cargo                                             [+ Add Row]  |
| (rows with the Sea columns)                                    |
+----------------------------------------------------------------+

                         + Financial Summary -------------------+
                         | one per job, same for every mode     |
                         +--------------------------------------+
```

The current four-column grid, responsive cargo table and 44px touch targets stay. No new colours or hint text.

### 3.2 Tabs

| Tab | Header fields | Cargo row columns |
|---|---|---|
| Sea | MBL No, MBL Date, HBL No, HBL Date, Shipping Line / Carrier, Vessel, Voyage No, Type of Move, B/L No | Item Type, Qty, Container Size / Package, Pkg Qty, Pkg Unit, Container No, Seal No, Net, Gross, Weight Unit, CBM, Cargo Type, Special Handling |
| Air | MAWB No, MAWB Date, HAWB No, HAWB Date, Airline, Flight No, Flight Date | Package Unit, No of PKGS / PCS, Net, Gross, Chargeable, Weight Unit, CBM, Cargo Type, Special Handling |
| Road | Consignment Note / LR No, Consignment Note / LR Date, Transporter | Item Type, Qty, Container Size / Package, Vehicle Size, Pkg Qty, Pkg Unit, Net, Gross, Weight Unit, CBM, Cargo Type, Special Handling |

Listed here although the client file does not have them: Transporter, B/L No, Chargeable Weight and CBM for Air, Special Handling for Sea and Road.

### 3.3 Tab behaviour

- The tabs **are** the Shipment Mode field. They are native radios named `service_type`, styled as Bootstrap tabs, so there is no separate dropdown. Arrow keys work, focus is visible, and the tabs wrap on a phone.
- A new booking opens on Sea. Edit opens on the saved mode.
- Each tab body is a `<fieldset>`. Inactive ones are `disabled`, so they are not submitted. What was typed in them stays until the page is left.
- Common Details and the Financial Summary do not change when the tab changes, except the ETD label ("Shipped on Board / ETD" for Sea, "Flight Departure / ETD" for Air, "ETD" for the rest).
- On edit, saving on a different tab than the stored one asks first (SweetAlert2): "Changing from Sea to Air removes the Sea details." After the save, the old mode's header fields are cleared and the cargo rows are the new tab's rows.
- Saving on the stored tab leaves the header fields of other modes untouched.
- After a validation error the page opens on the submitted tab, with its rows.
- Air rows are saved as package rows. RFQ conversion to Air also makes package rows (RFQ rows default to Container).

### 3.4 Form and view page rules

- An error shows under its field (`is-invalid`, `aria-describedby`). The top summary stays and takes focus.
- The save button is disabled after the first click.
- The view page has the same three blocks without tabs: Common Details, one details card for the booking's mode, Financial Summary.

### 3.5 Financial summary

```
Currency [USD]      Exchange rate [110]          Local currency: BDT
                    Amount (USD)      Rate               BDT
Buying Rate         [1,000.00]                     110,000.00
Selling Rate        [1,200.00]                     132,000.00
Commission          [   50.00]        [110]          5,500.00
D/O Charges                                         [3,000.00]
Other cost          [description]                   [2,000.00]  [x]
                    [+ Add cost]
Profit                   104.55                     11,500.00
Loss                          -                             -
```

```
net BDT    = selling BDT - buying BDT - commission BDT - D/O charges - sum(other costs)
profit BDT = max(net, 0)          loss BDT = max(-net, 0)
foreign    = BDT / exchange rate  (not shown when the currency is BDT)
```

- Profit and loss show only when a Selling Rate is entered. They are told apart by the row label, not by colour alone.
- Currency BDT: both rates are 1 and read-only.
- Another currency with an amount: its exchange rate is required. The commission rate starts as the booking rate and can be changed.
- The server calculates every BDT value. The page script is a preview only.

### 3.6 Database

Six migrations, one concern each (schema changes and data steps are not mixed):

1. Add the booking columns: `cargo_service_type`, `move_type`, `consignment_note_no`, `consignment_note_date`, `country_of_origin`, `commission_amount`, `commission_exchange_rate`, `commission_bdt_amount`, `do_charge_bdt`.
2. Re-point `salesperson_id` to `employees` on `nas_freights_freight_bookings` and `nas_freights_rfqs`, only where it still points elsewhere. It stops with a message if a saved id is not an employee.
3. Add `vehicle_size` to the cargo rows.
4. New `nas_freights_freight_booking_other_costs`: `freight_booking_id` (cascade delete), `description`, `amount_bdt`.
5. Data step for older bookings:
   - `FCL` and `LCL` become mode `Sea` with that cargo service type. `SEA` becomes `Sea`. `Truck` becomes `Road`. The `SEA` step does not touch `cargo_service_type`, because MySQL treats `SEA` and `Sea` as equal.
   - Header `country_of_origin` is filled from the distinct row values.
   - BDT bookings with no rate get rate 1 and their BDT amounts.
6. Add package type "Package" if it is missing.

### 3.7 Files

- `NasFreightsFreightBooking` (mode and value lists, `modeFieldLabels($mode)`, `cargoColumns($mode)`, `modeFieldsToShow()`, `cargoColumnsToShow()`, `profitAndLoss()`, `otherCosts()`), `NasFreightsFreightBookingItem`, new `NasFreightsFreightBookingOtherCost`
- `FreightBookingController`, Store and Update requests (shared rules in `ValidatesFreightImportBooking`)
- `freight-import-bookings/create.blade.php` with partials `_common`, `_modes`, `_sea`, `_air`, `_road` (one partial per tab with every input written out), `_financial`, `_styles`, `_script`
- `freight-import-bookings/show`; the list's Service column shows mode and cargo service type
- `RfqController::convertToFreightBooking`, `FreightBookingExpenseController::searchBookings`
- `AuditModelCoverageTest`: the new line model is in `EXCLUDED`

The view page also shows an older value that is outside the booking's mode (for example a flight number on a Sea job), so nothing saved is hidden. Editing and saving an older **Air** booking that has container rows turns them into package rows.

## 4. Defaults used (open for the client)

| # | Question | Default |
|---|---|---|
| 1 | Is Commission a cost or an income? | Cost, deducted from profit |
| 2 | Are D/O charges a cost? | Yes |
| 3 | Are Buying and Selling Rate shipment totals or per kg / container? | Shipment totals, as today |
| 4 | Are Other costs ever in a foreign currency? | No, BDT only |
| 5 | Do booking costs post to accounting, or come from Import Expenses? | Neither. They are typed on the booking and used only for profit and loss. The same D/O cost can also be entered as an import expense |
| 6 | "Cargo Type (DG, NO-DG etc)": what else is in "etc"? | DG and Non-DG only |
| 7 | One Country of Origin per job, or per cargo row? | One per job |
| 8 | Which common fields are compulsory? | Customer and Job Date, plus the Shipment Mode tab, as today |
| 9 | Keep the old Handling and Other modes? | No (user, 2026-12-07). Only Sea, Air and Road. An older booking saved as Handling or Other opens on Sea with its values on every tab, and saving it clears none of them |

## 5. Tests

In `FreightImportBookingTest`:

- Existing tests to update, because the behaviour changes: mode values (`FCL` to `Sea`), Air keeps Net Weight and saves package rows, section order, the `fbServiceType` and `data-weight-col` assertions, Country of Origin leaves the cargo table, RFQ conversion result.
- New tabs: the page has one radio per mode; only the active fieldset is enabled; edit opens the saved tab; each mode saves its own fields; an update on the same mode keeps other header fields and a mode change clears them; a validation failure returns the submitted tab with its rows.
- New fixes: another branch gets 404; a salesperson saves.
- New financial cases: rate 110, buy 1,000, sell 1,200, commission 50, D/O 3,000, other 2,000 gives profit 11,500 BDT and 104.55 USD. Sell 1,050 gives loss 5,000 BDT and 45.45 USD. BDT booking without a rate. Other cost rows add, change and delete. The same totals for Sea, Air and Road.

Tab switching and the confirm dialog run in the browser, so the browser check covers them.

## 6. Quick add (added 2026-12-07)

A missing Customer, Overseas Agent, Shipping Line / Carrier, Airline or Transporter is created from the booking page, without leaving it. It follows the export booking's "New" modals and the inventory project's quick-create modals.

- A "+" button beside each of the five dropdowns opens a modal. "Save & Select" creates the record, picks it in that dropdown and closes the modal. Nothing else on the booking changes.
- A modal saves to the **existing** `store` route of the record's own page, so permission, code numbering and activity log are the same. The three `store` responses now also return `id` and `text`. No new route, controller or table.
- The button and its modal show only to a user with that create permission.
- Each modal has **every field of the record's own add form**, in the same order. The generated code has no field. A field added to a record's own form must also be added to its modal.
- The modals are outside the booking form, so their fields are never sent with the booking and Enter saves only the modal.

| Button beside | Fields (* required) | Route | Permission |
|---|---|---|---|
| Customer (Importer) | Customer Prefix*, Customer Group, Name*, Address, Mushak Address, BIN No, Mobile, Email | `stakeholders.customers.store` | `freight.customer.create` |
| Overseas Agent | Agent Name*, Country*, City, Address, Contact Person, Designation, Email, Phone, Mobile, Payment Terms, Remarks, Active | `settings.overseas-agents.store` | `freight.overseas-agent.create` |
| Shipping Line / Carrier, Airline, Transporter | Name*, SCAC Code, Active | `settings.shipping-carriers.store` | `freight.shipping-carrier.create` |

Limits:

- Shipping lines, airlines and transporters are **one list** (`nas_freights_shipping_carriers` has no type). One added under Air can also be picked under Sea and Road.
- A record saved with Active off is picked on this booking, but the dropdown search does not offer it again.
- The customer route does not check the email format, so the modal checks it in the browser.
- Salesperson has no quick add (not asked; it comes from the employee list).

Difference from the inventory project: there, anyone who can create a sale may quick-create. Here the record's own create permission is required, as the export booking does for overseas agents.

Files: `_quick-add.blade.php` (modals), `_quick-add-script.blade.php`, `_script.blade.php` and `_styles.blade.php` (Select2 inside the modals), the customer groups in `FreightBookingController`, the "+" buttons in `_common`, `_sea`, `_air`, `_road`, and `CustomerController`, `OverseasAgentController`, `ShippingCarrierController` (`store` response).

## Progress checklist

Phase 0: fixes from the review

- [x] Salesperson foreign key migration
- [x] Rate 1 for BDT
- [x] Rebuild the form from `old()` after a validation error
- [x] Branch check; `branch_id` set on create only
- [x] Validation rules in one shared trait
- [x] Expense search falls back to `mbl_mawb_no`; activity log row fields

Phase 1: common details

- [x] Header migration with the data steps
- [x] `_common` partial with Cargo Service Type and Country of Origin

Phase 2: mode tabs

- [x] Tabs as the Shipment Mode field, one disabled fieldset per inactive mode
- [x] Sea tab with Type of Move
- [x] Air tab with Net Weight and package rows
- [x] Road tab with Consignment Note and Vehicle Size
- [x] Handling and Other removed: three tabs only
- [x] Mode change confirm and server-side clearing
- [x] "Package" unit; RFQ conversion and list column

Phase 3: financial summary

- [x] Other costs table and model
- [x] Commission and D/O charges
- [x] Profit and loss, on the server and as a live preview

Phase 4: view and verify

- [x] View page with the three blocks
- [x] `php artisan test --compact tests/Feature/NasFreights/FreightImportBookingTest.php` and the audit tests pass
- [x] `vendor/bin/pint --dirty --format agent`
- [x] Browser check of create, edit and view for Sea, Air and Road, at desktop and phone width

Phase 5: quick add (section 6)

- [x] `store` responses return `id` and `text`
- [x] "+" buttons and the three modals
- [x] Tests
- [x] Browser check at desktop and phone width (server answers supplied by the check, so no record was written)
- [x] All fields of the add forms in the Customer, Overseas Agent and Carrier modals, with tests and browser check
