# 130 — NAS Freights transport booking: reject or refund one van

Status: Built and verified 2026-12-30; local migration open
Date: 2026-12-30
Module: NAS Freights (Transport)

Related: [023](023-nas-freights-booking-list-item-details.md) (van panel in the booking list), [045](045-nas-freights-supplier-bill-view-payment-order-table.md) (payment order view), [075](075-nas-freights-transport-booking-view-totals-no-qty.md) (booking view and totals)

## Goal

A transport booking can hold several cover vans. Sometimes only some of them are rejected or refunded. Each van gets its own status, and a rejected or refunded van cannot be added to a customer bill or a supplier bill (payment order).

## The three statuses

| Status | Meaning | Customer bill | Supplier bill | Booking total |
|---|---|---|---|---|
| Active | Normal van (default) | Can add | Can add | Counted |
| Rejected | The trip did not happen | Blocked | Blocked | Not counted |
| Refunded | Cancelled after money was taken | Blocked | Blocked | Not counted |

- Active can become Rejected or Refunded. A reason is required.
- Rejected or Refunded can go back to Active, to fix a mistake.
- "Billed" is not a status. The bill rows already show it.

## Review of the current code

- `CustomerBillController.php` `loadItems`: 🔴 bug: booking status is never checked, so vans of a rejected booking still load.
- `SupplierBillController.php` `loadItems`: 🔴 bug: same gap.
- Both controllers, `store` and `update`: 🔴 bug: posted rows are not checked, so a page opened before the reject can still bill the van.
- `ImportController.php` customer bill import: 🔴 bug: adds every van of a matched booking.
- `BookingController.php` `update`: 🟡 risk: deletes and recreates every van, so a van status would be lost on each edit.
- `ImportController.php` `bookingsImport`: 🟡 risk: recreates the vans and sets the booking to `Submitted`, which would undo a reject.
- `BookingController.php` `reject`: 🟡 risk: does not check whether the booking is already billed.
- Bill rows: 🟡 risk: `booking_item_id` points to a deleted van on 627 of 1,921 customer bill rows and 535 of 1,385 supplier bill rows (local database, 2026-12-30), so the id alone cannot tell whether a van is billed.

## Rules

- A van is billable only when its status is Active and its booking is not Rejected. One model method (`isBillable`) holds this rule, and every bill path uses it.
- The whole-booking Reject button stays. It blocks every van and does not change the status of each van.
- A van that is on a customer bill or a supplier bill cannot be rejected or refunded. The message names the bill number. The same check applies to rejecting the whole booking.
- A bill row belongs to a van by `booking_item_id`. When that id no longer exists, it is matched by booking and van number. When no van has that number, the row holds every van of the booking (7 local supplier bill rows).
- Van status can be changed while the booking is Draft, Submitted or Approved. It cannot be changed when the booking is Rejected.
- After a status change the server recalculates the booking from its Active vans: TDS, VAT and AIT from the saved percentages, then the total as amount + TDS + VAT + AIT. This is the same sum the booking form uses.
- Refunded is only a mark. It pays nothing back and posts no voucher. A money receipt advance is not touched.

## Decisions

- D1. A van is blocked for both sides together, never for one side only.
- D2. A refund covers the whole van. There is no partial refund.
- D3. The existing permission `freight.booking.reject` covers reject, refund and restore. No new permission.
- D4. Saving a bill that still holds a blocked van is refused, and the message names the van. This also applies to a bill saved before the van was blocked.
- D5. A booking re-import keeps the status of a van with the same van number, and keeps a Rejected booking Rejected.
- D6. When every van is blocked, the booking keeps its own status. Its total becomes 0.

## Known effect

About 29 local bookings have a saved total that differs from the form's sum, because the value came from an import. Changing a van status on one of them recalculates the total by the form's sum. Bookings whose vans are not changed keep their saved total.

## Open question

Rejected job `TMS-DK-2026-0000428` is on draft payment order `SPO-000024` for 25,500.00. Either the row comes off the payment order or the booking was rejected by mistake. This plan does not change that data.

## Phase 1 — Data

- [x] Migration on `nas_freights_booking_items`: `status` (string, default `Active`), `status_reason`, `status_changed_by`, `status_changed_at`. Existing vans become Active through the default. It is run on the local database only after a yes.
- [x] Enum `BookingItemStatusEnum` in `app/Enums/NasFreights`: Active, Rejected, Refunded.
- [x] `NasFreightsBookingItem`: fillable, casts and the `isBillable()` rule.
- [x] One lookup that returns the bill numbers a van is on, using the id first and booking plus van number second.

## Phase 2 — Change a van's status

- [x] Route `PATCH bookings/{booking}/items/{item}/status`, with a form request: permission, status, and a reason required for Rejected and Refunded.
- [x] Refuse a van of another booking or another branch, a van that is on a bill, and a booking that is Rejected.
- [x] Recalculate the booking amounts in the same transaction.
- [x] Activity log entries for reject, refund and restore, with the van number and the reason.
- [x] Whole-booking `reject` is refused when any of its vans is on a bill.

## Phase 3 — Keep the status

- [x] Booking `update` saves vans by id: change existing, add new, delete removed. Blocked vans are never changed or deleted by the form.
- [x] The edit form shows blocked vans as read-only rows with their status, outside the totals.
- [x] Booking re-import follows D5.

## Phase 4 — Block billing

- [x] Customer bill `loadItems` loads billable vans only, and returns how many were left out.
- [x] Supplier bill `loadItems` does the same.
- [x] `store` and `update` of both bills refuse a row whose van is not billable (D4).
- [x] The customer bill import skips vans that are not billable.

## Phase 5 — Screens

- [x] Booking view: Status and Action columns in the Cover Van table. Reject and Refund on an Active van, Restore on a blocked van. This also works on Approved bookings.
- [x] Reject and Refund open a standard-size popup with the van, supplier, amount and a required reason with a placeholder. The button shows a loading state, then a success or error message.
- [x] A blocked van shows a text badge (`REJECTED` or `REFUNDED`), the reason under it, and the amount struck through, so colour is not the only sign.
- [x] Booking list: a short note beside the booking status, such as "1 of 3 rejected", and a badge on each blocked van in the panel. The item amount and its column total count Active vans only.
- [x] Booking view and print: totals count Active vans only. The print marks a blocked van with its status.
- [x] Bill create and edit pages: one line such as "2 vans not loaded: rejected or refunded".
- [x] Booking report, print and downloads: show the van status and leave blocked vans out of the totals.

## Phase 6 — Verify

- [x] Tests for status changes: reject, refund, restore, missing reason, no permission, other branch, van on a customer bill, van on a supplier bill, old bill row with a deleted van id, amounts after each change.
- [x] Tests for billing: a blocked van and a rejected booking do not load, a posted blocked row is refused on store and update of both bills, the bill import skips them.
- [x] Tests for keeping the status: booking edit keeps van ids and statuses, re-import follows D5.
- [x] Run the related booking, customer bill, supplier bill and report tests, then Pint.
- [x] Headless browser check of the booking view, edit, list and print, and both bill pages.
- [x] `caveman-review` of the diff.
