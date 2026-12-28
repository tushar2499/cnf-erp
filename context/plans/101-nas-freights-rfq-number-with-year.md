# 101: NAS Freights RFQ number carries the year

Status: Implemented
Date: 2026-12-28
Module: NAS Freights
Related: `058-nas-freights-rfq-master-booking-jobs.md`

## 1. Request

The RFQ number in `RfqController` is `RFQ{last two digits of year}{serial}`, for example `RFQ260001`. Every new RFQ follows it.

## 2. What exists now

`NasFreightsRfq::generateRfqNo()` returns `RFQ` + a 6-digit serial that never restarts. `RfqController::store()` calls it inside a transaction. The local database holds `RFQ000001` to `RFQ000004`.

## 3. Review

- `NasFreightsRfq.php:L159-166`: 🔴 bug: no year in the number, one endless serial. Build the number from a year prefix (section 5).
- `NasFreightsRfq.php:L161-162`: 🟡 risk: the max reads every RFQ. Without a prefix filter the serial never restarts. Filter `rfq_no LIKE 'RFQ{yy}%'`, cast from position 6.
- `RfqController.php:L124`: 🟡 risk: two users saving at the same moment can deadlock, and one save fails. Older behaviour. Not picked.
- `create.blade.php:L110`, `create-import.blade.php:L67`: ❓ q: field shows "Auto Generated". Kept: a previewed number can differ from the saved one.

UI: no screen change. The new number is as long as the old one. `ui-ux-pro-max` returned no verified match for auto-filled read-only fields.

## 4. Decisions (approved 2026-12-28)

| # | Decision |
|---|---|
| D1 | Format is `RFQ` + 2-digit year + 4-digit serial: `RFQ260001`. The "26" and "0001" in the request are read as examples. |
| D2 | The serial restarts at 0001 each year. |
| D3 | The year is the year the RFQ is saved (Asia/Dhaka), not the RFQ Date field. |
| D4 | The old numbers stay. The first new one is `RFQ260001`. |
| D5 | Import and export, all branches, share one serial, as now. |
| D6 | After 9999 the serial grows: `RFQ2610000`. |

## 5. Build

No database change, route, permission or view change.

```php
public static function generateRfqNo(): string
{
    $prefix = 'RFQ'.now()->format('y');

    $last = static::where('rfq_no', 'like', $prefix.'%')
        ->lockForUpdate()
        ->max(DB::raw('CAST(SUBSTRING(rfq_no, 6) AS UNSIGNED)'));

    return $prefix.str_pad(($last ?? 0) + 1, 4, '0', STR_PAD_LEFT);
}
```

## 6. Progress checklist

### Phase 1: number

- [x] 1.1 `NasFreightsRfq::generateRfqNo()`

### Phase 2: checks

- [x] 2.1 `tests/Feature/NasFreights/RfqNumberTest.php`: first of the year, next serial, restart in a new year, old numbers ignored, past 9999
- [x] 2.2 `CustomerBusinessTypeTest`, `FreightImportBookingTest`, `NasFreightsActivityLogTest`: 187 passed. One list search test looked for `RFQ0`; it now searches the RFQ's own number
- [x] 2.3 `vendor/bin/pint --format agent` on the files of this plan (not `--dirty`: another session is editing this tree)
