# 102: NAS Freights import booking/job number becomes NASIMP + year + serial

Status: Implemented
Date: 2026-12-28
Module: NAS Freights
Related: `101-nas-freights-rfq-number-with-year.md` (same numbering idea for the RFQ)

## 1. Request

A new import booking/job number is `NASIMP{last two digits of year}{serial}`, for example `NASIMP260001`. Every new job follows it.

## 2. What exists now

`NasFreightsFreightBooking::generateFreightBookingNo()` returns `FIB-` + a 4-digit serial that never restarts (`FIB-0001`). `FreightBookingController::store()` is its only caller, for both CFR and RFQ jobs. The local database holds `FIB-0001` to `FIB-0005`.

## 3. Review

- `NasFreightsFreightBooking.php:L158-166`: 🔴 bug: number is `FIB-0001`, with no year. Build it from a `NASIMP{yy}` prefix (section 5).
- `NasFreightsFreightBooking.php:L161-163`: 🟡 risk: `REGEXP` reads and locks every job row. Use `like 'NASIMP{yy}%'`, which can use the unique index.
- `FreightImportBookingTest.php:L451, L475, L563`: 🔴 bug: they assert the `FIB-` prefix and will fail. Change them to `NASIMP`.
- `FreightBookingController.php:L148`: 🟡 risk: two users saving at the same moment can deadlock, and one save fails. Not picked.
- `freight-import-bookings/index.blade.php`: 🔵 nit: the number column sorts as text, so serials past 9999 sort out of order. Not picked.

## 4. Screens and prints

No screen change. The create page shows no number field; the number is given on save.

The number grows from 8 to 12 characters. The debit note (`SHIPMENT REF. NO`) and the import money receipt print have no fixed width or hidden overflow around it, so nothing is cropped. A partial bill still adds its suffix after the number. List search works with both the old and the new format.

## 5. Build

No database change, route, permission or view change.

```php
public static function generateFreightBookingNo(): string
{
    $prefix = 'NASIMP'.now()->format('y');

    $last = static::where('freight_booking_no', 'like', $prefix.'%')
        ->lockForUpdate()
        ->max(DB::raw('CAST(SUBSTRING(freight_booking_no, '.(strlen($prefix) + 1).') AS UNSIGNED)'));

    return $prefix.str_pad(($last ?? 0) + 1, 4, '0', STR_PAD_LEFT);
}
```

## 6. Decisions (approved 2026-12-28)

| # | Decision |
|---|---|
| D1 | Format is `NASIMP` + 2-digit year + 4-digit serial, with no dash: `NASIMP260001`. The "26" and "0001" in the request are read as examples. |
| D2 | The serial restarts at 0001 each year, as in plan 101. The export number (`NASEXP`) does not restart. |
| D3 | The year is the year the job is saved (Asia/Dhaka), not the Booking Date field. |
| D4 | Existing `FIB-` numbers stay. The first new one in 2026 is `NASIMP260001`. |
| D5 | All branches, CFR and RFQ jobs, share one serial, as now. |
| D6 | After 9999 the serial grows: `NASIMP2610000`. |

## 7. Progress checklist

### Phase 1: number

- [x] 1.1 `NasFreightsFreightBooking::generateFreightBookingNo()`

### Phase 2: checks

- [x] 2.1 `tests/Feature/NasFreights/FreightImportBookingTest.php`: update the `FIB-` asserts (the three above, plus the RFQ job pages and job list tests that expect generated numbers); add first of the year, next serial, restart in a new year, old numbers ignored, past 9999
- [x] 2.2 Run `FreightImportBookingTest`, `FreightImportBookingBillTest`, `ImportMoneyReceiptTest`, `NasFreightsActivityLogTest`
- [x] 2.3 `vendor/bin/pint --format agent` on the two edited files
