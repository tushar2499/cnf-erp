# 108 — RFQ view and import booking/job view: full width

**Module:** NAS Freights, RFQ and import booking/job
**Status:** Built 2026-12-29 with D1-D3 defaults. Tests pass; click-through in the browser open.

## Request

1. On both view pages the information uses the full page width.
2. Status moves to a top bar.
3. The Record Info card is not shown.
4. Use design tokens.

Pages:

- `RfqController::show` → `resources/views/nas-freights/rfqs/show.blade.php` (export and import RFQ)
- `FreightBookingController::show` → `resources/views/nas-freights/freight-import-bookings/show.blade.php`

## Current problems (caveman-review)

- `rfqs/show.blade.php:L53,L233`: 🔴 bug: `col-lg-8` / `col-lg-4` split leaves the details two thirds of the page. Use one full-width column.
- `freight-import-bookings/show.blade.php:L121,L257`: 🔴 bug: same split. Same fix.
- `rfqs/show.blade.php:L248`: 🔴 bug: `lost_reason` is `required_if:status,Lose`, but no error is shown, so the update fails silently. Add `@error` under the select.
- `rfqs/show.blade.php:L7`: 🟡 risk: label color `#6b7a99` on the gray page is about 3.9:1, below 4.5:1. Use `#5b6882` (the import view value).
- `rfqs/show.blade.php:L235`, `freight-import-bookings/show.blade.php:L259`: 🔵 nit: Status card repeats the status pill in the title row. Remove the card.
- `rfqs/show.blade.php:L287`, `freight-import-bookings/show.blade.php:L296`: 🔵 nit: Record Info dates repeat the `shared.audit._info` strip. Remove the card.
- `rfqs/show.blade.php:L309`: 🔵 nit: script repeats what L268 already does on the server. Delete it.

## Decisions (change before approval if wrong)

| # | Question | Default |
|---|----------|---------|
| D1 | "Use token" means design tokens (CSS variables), not raw color values? | Yes |
| D2 | Status in a top bar or a side drawer? | Top bar |
| D3 | Keep the bottom "Created by / Last updated by" strip? | Yes, only the Record Info card goes |

## Page order after the change

| RFQ view | Import booking/job view |
|----------|-------------------------|
| Title row with status pill, Edit, Back | Title row with status pill, Edit, Back |
| Update Status bar (lost reason shown in it) | Common Details |
| Booking Jobs (import RFQ only) | Sea / Air / Road Details and cargo table |
| RFQ Information | Notes (only when filled) |
| Cargo / Shipment Details | Expense |
| Booking Information (import RFQ only) | Bills |
| Created by / Last updated by | Financial Summary, then Created by / Last updated by |

Booking Jobs and Notes are in the right column today, so they need a new place. Booking Jobs goes near the top to keep Create Booking Job visible.

## Phase 1 — Tokens

- [x] New `nas-freights/partials/_detail-tokens.blade.php`: CSS variables for label, value, muted text, brand, border, header gradient and status colors, plus the classes both views repeat (`.info-label`, `.info-value`, `.info-sub`, `.section-card`, `.form-header`, `.section-body`, `.cargo-table`, `.status-pill`).
- [x] Both views include it; remove their duplicate rules; page-only rules (status names, financial summary) use the variables.
- [x] Replace inline `#6b7280` styles in `rfqs/_booking-jobs.blade.php` with `.info-sub`.

## Phase 2 — RFQ view

- [x] One full-width column; remove the Status and Record Info cards.
- [x] Update Status as a one-row bar under the title row: four radio options, lost reason select (only for Lose), Update button. It wraps on narrow screens. Same route and fields.
- [x] A rejected update shows the lost reason error under the select and keeps Lose selected.
- [x] Booking Jobs card below the status bar.
- [x] Delete the duplicate script.

## Phase 3 — Import booking/job view

- [x] One full-width column; remove the Status and Record Info cards.
- [x] Notes card full width after the mode details.
- [x] Expense, Bills and Financial Summary stay as they are.

## Phase 4 — Verify

- [x] Tests in `FreightImportBookingTest`: both pages have no "Record Info"; RFQ page still has the status form and Booking Jobs; import job page still shows status and notes; Lose without a reason shows the error.
- [x] Run `FreightImportBookingTest`, `FreightImportBookingBillTest`, `RfqNumberTest`.
- [x] caveman-review of the diff.
- [ ] Browser check on both pages. Screenshots at 1650px from local data look right; radio click and narrow screen not checked.

No controller, route, database or print change. The export booking view is not touched.
