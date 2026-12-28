# 103: NAS Freights LC / TT / CAD as several typed numbers

Status: Built and tested; local migration and browser check open
Date: 2026-12-28
Module: NAS Freights (import RFQ, import booking/job)
Related: `058-nas-freights-rfq-master-booking-jobs.md`

## 1. Request

"LC / TT / CAD No" becomes a type dropdown plus a number input. A record can hold several. Both the RFQ form and the booking form.

## 2. What exists now

- One text input, `lc_tt_cad_no`, in `freight-import-bookings/_common.blade.php`. Both forms include it.
- The column is `string(255)` on `nas_freights_rfqs` and `nas_freights_freight_bookings`.
- Read by: job view, RFQ booking information, import bill info, import bill print.
- A job made from an RFQ copies the value.
- Local data: bare numbers such as `222826013879`. The type is known only where the old `lc_no`, `tt_no` or `cad_no` columns are filled.

## 3. Review

- `_common.blade.php:L129-133`: 🔴 bug: one free text input holds one value and no type. Repeatable rows of type + number.
- `HandlesShipmentForm.php:L116-124`: 🟡 risk: the column is copied from input. Build it from the rows, so the four readers need no change.
- `2026_12_22_120002_*.php:L23`: 🟡 risk: several numbers can pass 255 characters. Widen both columns to `text`.
- `NasFreightsRfq.php:L141-154`: 🔴 bug if missed: the job draft copies only `items` and `otherCosts`. Copy the number rows too.
- `RfqController.php:L186-188`, `FreightBookingController.php:L213-216`: 🔴 bug if missed: update rebuilds child rows. Delete and save the number rows there.
- `_common.blade.php:L117`: 🔵 nit: `align-items-end` misaligns a growing list. Use `align-items-start`.
- `_script.blade.php` `markErrors`: 🟡 risk: errors reach a field only with indexed names. Use `payment_refs[0][type]`, `payment_refs[0][ref_no]`.

## 4. Decisions

| # | Decision |
|---|---|
| D1 | Scope is the import RFQ and the import booking/job. The export booking "LC No" and the export RFQ form are not touched. |
| D2 | New table `nas_freights_payment_refs`, one row per number. `lc_tt_cad_no` stays and holds the joined text. |
| D3 | Joined text is `LC: 222826013879, TT: 045126150276`. It shows on the views and the bill print. A saved record keeps its old text until it is edited. |
| D4 | A row needs both type and number. An empty row is ignored. |
| D5 | Existing values become rows. The type comes from `lc_no`, `tt_no`, `cad_no`. If unknown it stays blank, and the next edit asks for it before saving. |
| D6 | The same number twice is allowed. At most 50 rows, as for HS codes. |

## 5. Design

### 5.1 Screen

"Documents & References" group, width `col-lg-6`, same add and remove pattern as HS Code.

```
LC / TT / CAD No
[Select type v] [e.g. 222826013879          ] [+]
[TT          v] [e.g. 222826013879          ] [x]
```

- Dropdown: `Select type`, `LC`, `TT`, `CAD`.
- One visible group label. Each control has its own `aria-label` with the row number.
- `+` adds a row and focuses its dropdown. The first row cannot be removed.
- Under 576px the number input shrinks; the row stays on one line.

`ui-ux-pro-max`: visible label rule applied. No verified match for repeatable rows, so the HS Code pattern of this form is reused.

### 5.2 Data

| Column | Type |
|---|---|
| `rfq_id` | nullable, foreign key, cascade on delete |
| `freight_booking_id` | nullable, foreign key, cascade on delete |
| `type` | `string(3)`, nullable (blank only for old values) |
| `ref_no` | `string(255)` |

Two migrations: one creates the table and widens both `lc_tt_cad_no` columns to `text`, one backfills. A record that already has rows is skipped.

### 5.3 Code

| File | Change |
|---|---|
| `Models/NasFreights/NasFreightsPaymentRef.php` (new) | `types()`, `joined(array $rows): ?string` |
| `NasFreightsRfq`, `NasFreightsFreightBooking` | `paymentRefs()` relation; job draft copies the rows |
| `Concerns/HandlesShipmentForm` | rows for the form, joined column, `savePaymentRefs()` |
| `Concerns/ValidatesShipmentForm` | rules below, replacing `lc_tt_cad_no` |
| `RfqController`, `FreightBookingController` | save on store; delete and save on update |
| `freight-import-bookings/_common`, `_script`, `_styles` | rows, template, add and remove |

```php
'payment_refs'          => ['nullable', 'array', 'max:50'],
'payment_refs.*.type'   => ['nullable', 'required_with:payment_refs.*.ref_no', Rule::in(NasFreightsPaymentRef::types())],
'payment_refs.*.ref_no' => ['nullable', 'required_with:payment_refs.*.type', 'string', 'max:255'],
```

The activity log records `lc_tt_cad_no`, so changes to the rows are already logged.

## 6. Progress checklist

### Phase 1: data

- [x] 1.1 Migrations: table and column width, backfill
- [x] 1.2 `NasFreightsPaymentRef` model and both relations
- [x] 1.3 Migration test: typed backfill, blank type, second run adds nothing

### Phase 2: saving

- [x] 2.1 Validation rules and attribute names
- [x] 2.2 Save rows and joined column, RFQ and job, store and update
- [x] 2.3 RFQ to job copies the rows

### Phase 3: screen

- [x] 3.1 Rows in `_common.blade.php`
- [x] 3.2 Add, remove, reindex, old input and error marking in `_script.blade.php`
- [x] 3.3 Styles

### Phase 4: checks

- [x] 4.1 Update `FreightImportBookingTest` (test tables and `lc_tt_cad_no` posts)
- [x] 4.2 Tests: several rows, missing type, missing number, edit replaces, delete removes
- [x] 4.3 Run the NAS Freights tests and Pint
- [ ] 4.4 Local migration, only after your yes
- [ ] 4.5 Browser check: both forms, job view, bill print wraps a long value
