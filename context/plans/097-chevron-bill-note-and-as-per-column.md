# 097: Chevron bill prints show "as per receipt / agreement" and the item note separately

Status: Built and tested 2026-12-28 with defaults D1 to D4. Q1 and Q2 open; no data changed.
Date: 2026-12-28
Module: Chevron
Related: `035` customer print formats, `092` Receiptable or Non-receiptable on each bill item

## 1. Problem

The customer sheets have two different texts on a line:

- **As per column:** `(As per receipt)` or `(As per agreement)`. A fixed choice.
- **Item note:** free text, for example `(01 x 2000)`. It belongs beside the head name.

The system prints the item note in the "as per" column.

## 2. Rule

The existing **Receipt** dropdown of the bill item gives the "as per" text.

| Receipt value | Prints in the "as per" column |
|---|---|
| Receiptable | `(As per receipt)` |
| Non-receiptable | `(As per agreement)` |

The note prints beside the head name.

```
PORT CHARGE NO:                  (As per receipt)      6,550.00
LABOUR CHARGE (01 x 1500)        (As per agreement)    1,500.00
```

No new field and no migration.

## 3. Review of the current code

Paths are under `resources/views/chevron/cnf/bills/`.

- `formats/healthcare-group.blade.php:L190`, `dbl-pharma.blade.php:L188`, `radiant.blade.php:L207`, `nevian.blade.php:L283`: 🔴 bug: the note prints in the "as per" column.
- `formats/healthcare-group.blade.php:L205`, `dbl-pharma.blade.php:L203`: 🔴 bug: the commission row is blank there. The sheet says `(As per agreement)`.
- All 15 formats: 🔴 bug: `trim($item->note, '() ')` removes an inner closing bracket. `Stamp Charge (130 X 08)` prints as `(Stamp Charge (130 X 08)`.
- All prints: 🔴 bug: an imported note repeats the head name, so it prints twice. In the local database 13,809 of 27,720 notes only repeat the head.
- `_items.blade.php:L111`: 🔵 nit: the Note input has no placeholder.

## 4. Which lines are "agreement"

This applies when nothing is saved on the item, which is the case for all imported bills. Every other line is "receipt". A saved dropdown value always wins.

| Format | Head name holds |
|---|---|
| Healthcare Group, DBL Pharma | ASSESSMENT, EXAMINE, LABOUR CHARGE, LABOR CHARGE, CHASSIS PERMISSION, RED WAIVE, AGENCY COMMISSION |
| Nevian Life | AGENCY COMMISSION, LABOR, LABOUR, PRIOR PERMISSION, DRUGS CLEARANCE, IGM AMENDMENT, IP COLLECT |
| Radiant Group | CUSTOMS HANDLING, HYSTER, AGENCY COMMISSION |

## 5. Note cleaning

One method on `ChevronBillItem`, used by every print:

1. If the note starts with the head name, and nothing or only bracket text follows, remove the head name. Case, punctuation and a trailing `NO` or number on the head are ignored.
2. On the four formats with an "as per" column, also remove `(as per ...)` from the note. Other formats keep it, because their sheets print it on the line.
3. Put brackets around the rest only if it has none. Never remove an inner bracket.

| Head | Saved note | Prints beside the head |
|---|---|---|
| PORT CHARGE NO: | `Port Charge:` | nothing |
| STAMP CHARGE | `Stamp Charge (130 X 08)` | `(130 X 08)` |
| WELFARE FUND (IMPORT), on BAT | `Welfare Fund (Import) (as per receipt attached with bill)` | `(as per receipt attached with bill)` |
| SURVEY | `Survey Fee:` | `(Survey Fee:)`, kept because the name is different |

## 6. Decisions (defaults, change before the build if wrong)

- **D1** "Labour charge" is on the Healthcare and DBL sheets twice, once as receipt and once as agreement. The system has one head. Default: agreement, as most saved lines are 500 or 1500. The user changes the dropdown for the other.
- **D2** VAT, customs duty and transport lines print nothing in the "as per" column.
- **D3** Radiant transport prints `(As per Bill)`, as its sheet does. This replaces D2 for that line.
- **D4** Saved notes are not changed in the database. Only the print changes.

## 7. Risks

- A bill of these four formats saved through the form after plan 092 and before this change may hold Non-receiptable on every line. It then prints "agreement" on every line until it is edited. The local database has none.
- The cleaner removes only near-exact repeats. A reworded note still prints.

## 8. Open questions

- **Q1** Healthcare customers have no print format in the local database, so their bills print as General. Set it by hand in the customer form, or by a migration?
- **Q2** Job expense remarks fill the bill note and print for the customer. Should they?

## Phase 1: rules and note

- [x] Add the four format rules of section 4 to `BillReceiptable`.
- [x] Add the note method of section 5 to `ChevronBillItem`.

## Phase 2: prints

- [x] Healthcare Group and DBL Pharma: note beside the head, "as per" column from the dropdown, `(As per agreement)` on the commission row.
- [x] Radiant and Nevian: note beside the head, "as per" column from the dropdown.
- [x] Other 11 formats and General: use the note method.

## Phase 3: bill form

- [x] Placeholder on the Note input: `e.g. 01 x 2000`.

## Phase 4: verify

- [x] Tests: the four format rules, and a saved value winning over the rule.
- [x] Tests: each row of the section 5 table, and an inner bracket kept.
- [x] Tests: the "as per" column and the note position on the four prints.
- [x] Run the Chevron tests and Pint.
- [x] Check the four prints in the browser with the longest head names and notes; nothing is cut. Checked on one local Healthcare bill, rendered headless in all four formats.
