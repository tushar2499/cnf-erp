# 150: NAS Freights: lock a booking van only when it is on a customer bill

**Status:** built and tested 2026-12-30 with D1-D4 yes. No migration. Not looked at in a browser.

## Goal

On the transport booking Edit page, only a van that is on a **customer bill** is read-only. A van that is only on a supplier bill can be edited. The Correct action does not follow this rule and stays as it is.

## Today (read in the code)

`BookingItemStatusService::billNumbers()` mixes customer and supplier bills, so a van on either one is locked. Plan 146 built it that way.

| Place | Today | After |
|---|---|---|
| Edit page | read-only on either bill | read-only on a customer bill only |
| `UpdateBookingRequest` | same | customer bill only |
| `BookingController::saveItems` | same | customer bill only |
| Correct action | any billed van | unchanged |
| Reject / refund a van, reject / delete a booking | refused on either bill | unchanged |

## What this opens

42 vans in the local database are on a supplier bill only and become editable. None is on a confirmed supplier bill or in an approved booking today.

| Change on the Edit page | Effect on the supplier bill |
|---|---|
| Supplier rate or demurrage | Marked `Booking changed`; takes the new amount on Update |
| Supplier | The bill stays with the old supplier |
| Van number | Load Data offers the van again, so the supplier can be paid twice |
| Van removed | The bill row points to no van |

A confirmed supplier bill cannot be updated, yet its van's supplier rate could be changed here. Correct refuses that change.

## Bill numbers on the van row

Today both kinds of bill are in one line: `On bill NAS-L-DK-IM-2026-0000501, SPO-000217`. It becomes one line per kind:

```
D/M/MA-11-0472  BILLED
Customer bill: NAS-L-DK-IM-2026-0000501
Supplier bill: SPO-000217
Correct
```

- Each bill number is a link to that bill's View page. It opens in a new tab, so unsaved changes on the booking stay.
- A user without `freight.customer-bill.view` or `freight.supplier-bill.view` sees that number as plain text.
- A van on two bills of one kind lists both. A kind with no bill has no line.
- A van on a supplier bill only is editable, and its row shows the `Supplier bill:` line too.

## Decisions

| # | Question | Recommended |
|---|---|---|
| D1 | Supplier-billed van: keep Van No, Supplier and the remove button locked? | Yes |
| D2 | Van on a confirmed or paid supplier bill: keep the whole row locked? | Yes |
| D3 | Give locked rows a grey background, so they do not look like normal rows? | Yes |
| D4 | Show the same two lines and links on the booking View page, which has the same mixed line? | Yes |

With "no" to D1 and D2, a supplier-billed van is fully editable.

## Phase 1: the rule

- [x] `BookingItemCorrectionService::editLocks()`: whole row, or number, supplier and removal only, from `billsByVan()`.
- [x] `BookingController::edit` and `saveItems`: use it.
- [x] `UpdateBookingRequest`: use it. Without this, a supplier-only booking accepts no rows and all its vans are deleted.
- [x] D1, D2 and D3 as answered.

## Phase 2: bill numbers and links

- [x] `BookingItemStatusService::billsByVan`: also return the bill id, for the link.
- [x] `BookingController::edit`: give each van its customer bills and supplier bills, with a link when the user may view them.
- [x] `edit.blade.php`: the labelled lines on locked rows, and the supplier line on supplier-only rows.
- [x] D4 as answered.

## Phase 3: verify

- [x] `BilledBookingCorrectionTest`: a supplier-only van can be changed; a customer-billed van cannot; Correct still works on both; an empty post on a supplier-only booking is refused.
- [x] Tests: each bill number is under its own label with the right link; plain text without the view permission.
- [x] Run the booking and bill tests, then Pint.
