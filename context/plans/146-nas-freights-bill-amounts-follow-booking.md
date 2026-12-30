# 146: NAS Freights: correct a billed booking, and the bill takes the new amount

**Status:** built and checked 2026-12-30 with D1-D7 as written, except D3. Permission migration `2026_12_30_185827_add_nas_freights_booking_correct_permission` not run yet.

## Goal

A van on a bill is locked in its booking. When its information is wrong, an allowed user corrects it on purpose, and the bill takes the corrected amount.

A bill made at 3,000 whose booking is corrected to 5,000 shows 5,000 on the bill's Edit page, and saves 5,000 on Update.

## Today (read in the code)

| Case | What happens |
|---|---|
| Billed booking, not confirmed | Fully editable. A billed van can be changed, renamed or removed. A renamed van can be billed a second time |
| Billed booking, confirmed | No Edit button, so no correction (268 local billed bookings) |
| Billed van or booking, reject or refund | Refused: "Remove it from there first" |
| Billed booking, delete | Not refused because it is billed |
| Bill Edit page | Shows the amounts stored on the bill, not the booking's |
| Bill save | Trusts the amounts the browser sends |

## The flow

1. A van on a customer or supplier bill is read-only on the booking Edit page and cannot be removed.
2. On the booking View page it has a **Correct** button (next to Reject / Refund, also for a confirmed booking). The user changes the values and writes a reason.
3. Old value, new value, user and reason go to the activity log.
4. The bills that hold the van are marked `Booking changed` in their lists.
5. The user opens the bill, sees `5,000.00` and a count of changed rows above the table, and clicks Update.

## Rule for bill amounts

| Bill | Rate | Demurrage |
|---|---|---|
| Customer | van `customer_rate` | days × `cus_demurrage_charge` |
| Supplier | van `supplier_rate` | days × `sup_demurrage_charge` |

- Van match: `booking_item_id` if it is a van of that booking, else the one van of that booking with the same number. Many saved rows have no usable id.
- No match, or two vans with that number: keep the billed amount and mark the row.
- The server applies the rule on store and update, then computes line, tax and total as now. The browser's rate and demurrage are ignored for booking rows.
- Discount, note, dates and the bill's TDS / AIT / VAT % stay as they are.
- No bulk change. A saved bill changes only when someone opens it and clicks Update. Show and print keep the old amount until then.

## Decisions

| # | Question | Default |
|---|---|---|
| D1 | Demurrage also from the booking, and read-only on the bill (Create and Edit)? | Yes |
| D2 | Booking rate is 0 but the bill has an amount? | Keep the billed amount and mark the row |
| D3 | Show `Was 3,000.00` under a changed amount, and a count above the table? | Count only. The `Was` line was removed on 2026-12-30 at the user's request |
| D4 | Confirmed or paid customer bills also take the new amount on Update? | Yes. A total below money already received stays blocked |
| D5 | What can Correct change? | Both rates, demurrage days and charges, challan no. Not the van number: it ties the bill row to the van. Not the supplier: the supplier bill belongs to that supplier |
| D6 | Who can Correct? | Only users with a new permission `freight.booking.correct` (one migration) |
| D7 | Van on a confirmed or paid supplier bill? Such a bill cannot be edited | Supplier rate and demurrage cannot be corrected; the message names the bill. Customer side stays correctable |

## Saved bills that differ today (local database)

Differing rows only, billed to booking. Check the booking first:

| Bill | Billed | Booking | Note |
|---|---|---|---|
| `NAS-L-DK-IM-2026-0000421` | 45,000 | 450,000 | looks like an extra zero |
| `NAS-L-DK-DS-2026-0000292` | 16,830 | 0 | booking rate missing |
| `NAS-L-DK-IM-2026-0000245` | 21,579 | 12,105 | large drop |
| `SPO-000103` | 33,500 | 55,740 | large rise |
| `SPO-000100` | 21,000 | 30,600 | large rise |
| `SPO-000032` | 11,500 | 16,830 | large rise |

Other customer bills (`NAS-L-DK-DS-2026-0000` + ): 247, 248, 249, 250, 251, 343, 393, 423. Demurrage only: `NAS-L-DK-IM-2026-0000424` (45,000 to 50,000); 250 also gains 2,000 demurrage.

Other supplier bills (`SPO-000` + ): 025, 042, 049, 102, 113, 116, 130, 131, 135, 150, 153, 176, 193.

## Phase 1: lock billed vans

- [x] Booking Edit page: a billed van is a read-only row that still counts in the totals, with its bill numbers (`BookingItemStatusService::billNumbers`).
- [x] `BookingController::saveItems`: skip billed vans, as it already skips rejected and refunded ones.
- [x] `BookingController::destroy`: refuse a billed booking.
- [x] Tests: billed van cannot be changed or removed by a posted form; other vans can.

## Phase 2: Correct action

- [x] Migration: permission `freight.booking.correct` written. Not run: it needs a yes.
- [x] Route, form request (reason required), service method, button and popup on the booking View page.
- [x] Recalculate the booking totals; write the activity log.
- [x] Tests: allowed user, no permission, confirmed booking, confirmed supplier bill.

## Phase 3: bill amounts

- [x] `app/Services/NasFreights/BillBookingAmounts.php`: current amounts for bill rows, one query for all rows.
- [x] `CustomerBillController::store` / `update`: apply them before `calculateBill`.
- [x] `SupplierBillController::store` / `update`: apply them; `line_amount` = rate + demurrage; total from those.
- [x] Both `edit`: current amounts, billed amounts, mark.
- [x] Both `loadItems`: also return current amounts for the rows on screen.
- [x] Both bill lists: `Booking changed` mark.
- [x] Four views: demurrage read-only, count line, Reload Data refreshes amounts.

## Phase 4: verify

- [x] Feature test: 3,000 billed, corrected to 5,000, Edit shows 5,000, Update saves 5,000 and the new total; a stale posted amount is ignored; receipt limit still applies.
- [x] Related booking, bill, receipt and payment tests; Pint.
- [x] Headless Chrome on the booking and bill pages.

## Phase 5: customer bill TDS, AIT and VAT

- [x] Edit page Reload Data keeps the saved bill's TDS / AIT / VAT % (it replaced them with the new booking's).
- [x] Create and Edit: screen rounding matches the server (15% of 14.50 showed 2.17, saved 2.18).
- [x] Test: after a corrected rate, Update works out TDS, AIT, VAT, sub total and total again, with and without VAT on AIT.

Not changed, open for a decision:

- Imported bills carry the sheet's own totals. 20 submitted ones would get a different total on Update (mostly TDS, which the sheet did not add; some have vans missing). Examples: `82/NAS F/AL/EXPORT/DK/2026` 247,000 to 263,550; `176/NAS F/AL/EXPORT/DK/2026` 156,400 to 92,000.
- Create page Load Data takes TDS / AIT / VAT % from the first booking only.

