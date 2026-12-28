# 089 — One page setup for every Chevron bill print (Renata's)

Status: Implemented and verified 2026-12-28
Date: 2026-12-28
Module: Chevron (C&F Bills, print)
Related: `035-chevron-customer-bill-print-formats.md` (the formats; D1 and D5 below change part of it), `038-chevron-bill-print-format-switcher.md`, `053-chevron-general-bill-print-values-from-job.md`

## 1. Goal

The Renata print sits correctly on the company pad. Every print of `BillController::print()` must use the same page setup. The setup lives in one place, `formats/_base.blade.php`. Each format keeps its own content.

## 2. The page setup (taken from `renata.blade.php`)

- A4 portrait.
- Margins: top 44 mm, right 5.6 mm, bottom 19 mm, left 8.4 mm.
- Printed width: 527.34 pt (561 pt sheet at scale 0.94).

## 3. Review findings (current state)

Paths are under `resources/views/chevron/cnf/bills/`.

- `formats/_base.blade.php:L41`: 🟡 risk: `@page` sets only the size, so 15 files each set their own margins. Set them here.
- `formats/{bat:L72, beximco:L47, nuvista:L46, everest:L43, syngenta:L71, nevian:L79, radiant:L53, reckitt:L82}`: 🔴 bug: top margin 30–40 mm, not 44 mm. Text can print over the pad. Remove the rule.
- `formats/{dbl-pharma:L30, healthcare-group:L32}`: 🔴 bug: side margins 17.8 mm, edges do not match Renata. Remove the rule.
- `formats/{aristopharma:L64, dhaka-ice-cream:L65, smc:L63, padma:L64}`: 🔵 nit: copy of the Renata margins. Remove.
- `print.blade.php:L146`: 🔴 bug: General has margins 10 mm 12 mm and prints over the pad. Use the base.
- `print.blade.php:L8-35`: 🔵 nit: copy of the toolbar CSS of `_base`. Remove.
- `formats/nevian.blade.php:L83`: 🟡 risk: 866.4 pt × 0.65 = 563 pt, wider than the 555.6 pt left by the new margins. Scale to 0.609.

## 4. Design

In `_base.blade.php`:

```blade
@php($sheetWidth = (float) $__env->yieldContent('sheetWidth', 561))

@page { size: A4 portrait; margin: 44mm 5.6mm 19mm 8.4mm; }
.on-pad { width: {{ $sheetWidth }}pt; zoom: {{ round(527.34 / $sheetWidth, 3) }}; }

<div class="on-pad">@yield('content')</div>
```

In each format:

- Delete the `@page` rule.
- Add `@section('sheetWidth', <width>)`. In `.sheet` (and Nevian `.boxes`) use `width: 100%` and delete `zoom`.
- Update the header comment: the page setup now comes from `_base`.

Fonts, borders, columns, row rules, totals and signatures stay in each format.

| Format | Sheet width pt | Scale now → new |
|---|---|---|
| renata, dhaka-ice-cream | 561 | 0.94 → 0.94 |
| aristopharma | 567.6 | 0.93 → 0.929 |
| padma | 561 | 0.98 → 0.94 |
| smc | 594.6 | 0.93 → 0.887 |
| bat | 598.8 | 0.87 → 0.881 |
| beximco, nuvista, everest | 595.2 | 0.92 → 0.886 |
| reckitt | 580.8 | 0.90 → 0.908 |
| syngenta | 745.5 | 0.72 → 0.707 |
| nevian | 866.4 | 0.65 → 0.609 |
| dbl-pharma, healthcare-group | 466.2 → 561 (columns × 1.2034) | 0.98 → 0.94 |
| radiant | 518.4 → 561 (columns × 1.0822) | 1 → 0.94 |
| General (`print.blade.php`) | 527.34 | 1 → 1 |

General extends `_base`, moves its CSS to `styles` and its body to `content`, and drops the `.page` padding.

## 5. Decisions (defaults, change before the build)

| # | Default | Other choice |
|---|---|---|
| D1 | Scope is the 16 bill prints of `BillController` (15 formats and General). Money receipt, job and expense prints are not touched. | Add them |
| D2 | Common means page setup only: paper, margins, printed width. | Also share fonts and table styles (undoes plan 035 D14) |
| D3 | DBL, Healthcare and Radiant get wider columns, so their text is the same size as Renata's. | Keep the columns and scale up (bigger text) |
| D4 | No format can override the margins. | Allow an override per format |
| D5 | General uses the same setup. Plan 035 had left it unchanged. | Leave General as it is |

## 6. UI checks (`ui-ux-pro-max`)

The skill has no print-page rule. Only its text rules apply:

- Essential text wraps and is never cut or ellipsised.
- Long tokens (B/L, invoice, L/C numbers) use `overflow-wrap: anywhere`.
- The screen toolbar stays as it is and stays hidden in print.

## 7. Risks

- Less height per page for formats that had smaller top and bottom margins (up to 26 mm less). A long bill can move to a second page.
- Text gets smaller on Nevian (about 6%), SMC (5%), Padma, Beximco, Nuvista and Everest (about 4%).

## 8. Progress checklist

### Phase 1 — Tests first (`tests/Feature/Chevron/BillPrintFormatTest.php`)
- [x] Save "before" PDFs of the 16 prints (longest real bill per format) and note the page counts
- [x] Test: each of the 16 prints has exactly one `@page`, with the margins of section 2
- [x] Test: no format view holds `@page` or `zoom:`
- [x] Test: scale × sheet width is 527 pt (±1) on each print
- [x] Test: General extends the base

### Phase 2 — Base and Renata
- [x] Add the page rule and the `.on-pad` wrapper to `_base`, update its comment
- [x] Move Renata to it; its PDF looks the same as before

### Phase 3 — Formats that already have these margins
- [x] aristopharma
- [x] dhaka-ice-cream
- [x] smc
- [x] padma

### Phase 4 — Formats with other margins
- [x] bat
- [x] beximco
- [x] nuvista
- [x] everest
- [x] reckitt
- [x] syngenta
- [x] nevian

### Phase 5 — Narrow formats
- [x] dbl-pharma
- [x] healthcare-group
- [x] radiant

### Phase 6 — General
- [x] `print.blade.php` extends `_base`

### Phase 7 — Verify
- [x] `--filter=Bill`: no new failure from this change (15 fail: 14 failed before it, 1 comes from the bill list change of plan 090)
- [x] Pint on the changed test file only (`--dirty` would reformat the plan 090 work)
- [x] "After" PDFs of the 16 prints: nothing clipped, nothing over the pad, signatures not alone on a page, new second pages listed
- [x] Add a note in plan 035 that points here; update the status here and in `README.md`

## 9. Result (2026-12-28)

- Renata prints the same before and after.
- All 16 prints end at the same right edge as Renata. No text is clipped by this change.
- Page counts are unchanged, except one: a transport bill of about 110 lines in the BAT format goes from 3 to 4 pages, and page 4 holds only the date block and the signatures. No BAT customer bill of that length exists in the local database; the bill was forced into the format.
