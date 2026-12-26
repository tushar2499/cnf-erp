# 074 — Chevron: expense line date starts from the job expense date

Status: In progress. Code, tests and headless script check done 2026-12-26; save and reopen in the running app is open.
Date: 2026-12-26
Module: Chevron
Related: `073-chevron-job-expense-bill-page-header.md` (same page)

## 1. What is wanted

On the job expense form, a new expense line takes its Expense Date from the header **Date**. The user can change the date of any line.

Before this change, every new line took today's date, whatever the header Date says.

## 2. Behaviour

| Action | Line date |
|--------|-----------|
| Open the new-expense page | The blank line has the header Date (today) |
| Add Row | The header Date at that moment |
| Change a line date by hand | Stays as typed |
| Change the header Date | New lines still on the default follow it (D1) |
| Open a saved expense | Saved line dates, never changed automatically |
| Save refused by validation | Typed dates stay; an empty line date takes the header Date |

**D1. Header Date changed after lines exist.**

- **A (default).** Lines still on the default follow. Lines changed by hand and saved lines stay. Without this, the first blank line keeps today's date after the user picks another header Date.
- B. Only lines added afterwards take the new Date.

## 3. Scope

- One file of code: `resources/views/chevron/cnf/job-expenses/create.blade.php` (create and edit).
- No change to `JobExpenseController`, the form requests, the database or the imports. `saveRows()` already stores each line's `expense_date`, both requests require it, and the imports already set it from the header date.
- Not added: hint text, "apply to all lines" button, highlight for a different date, limit on the line date.

## 4. Review of the current page

Line numbers are from the working tree on 2026-12-26.

| Line | Finding | Fix |
|------|---------|-----|
| L204 | 🔴 gap: a line without a date takes `$today`. | Fall back to `$headerDate`. |
| L247 | 🔴 gap: row template is preset to `$today`, so Add Row ignores the header Date. | Empty template value; fill on add. |
| L138-139 | 🟡 risk: header date input has no `id`, label not linked. | `id="expenseDate"`, `for="expenseDate"`. |
| L204, L247 | 🟡 risk: line date inputs have no accessible name. | `aria-label="Expense date"`. |
| L328, L353 | 🟡 risk: field names are set by input position. | Keep the default flag in `data-auto`, add no input to the row. |
| L316-322, L259 | 🔵 nit: empty loop, unused `TODAY`. | Not part of this change. |

## 5. Design

PHP block, used by the header input and the lines:

```php
$headerDate = old('date', $expense?->date?->format('Y-m-d') ?? $today);
```

Server-rendered line. `data-auto` marks a date that is still the default; it is set only on the new-expense page:

```blade
@php $lineDate = $row['expense_date'] ?? $headerDate; @endphp
<input type="date" name="rows[{{ $i }}][expense_date]" class="form-control form-control-sm item-date"
       value="{{ $lineDate }}" aria-label="Expense date" {{ ! $expense && $lineDate === $headerDate ? 'data-auto' : '' }}>
```

Row template:

```blade
<input type="date" name="" class="form-control form-control-sm item-date" data-auto aria-label="Expense date">
```

Script:

```js
// Add Row, before the row is appended
$tr.find('.item-date').val($('#expenseDate').val());

// Lines still on the default follow the header Date
$('#expenseDate').on('change', function () {
    if (this.value) {
        $('#rowsBody .item-date[data-auto]').val(this.value);
    }
});

// A date set by hand stays
$(document).on('input change', '#rowsBody .item-date', function () {
    $(this).removeAttr('data-auto');
});
```

Known limit: after a refused save on the edit page, lines added before the save no longer follow the header Date.

## Progress checklist

### Phase 1 — Page

- [x] 1.1 `$headerDate`; header input gets `id` and a linked label.
- [x] 1.2 Server-rendered lines: fallback to `$headerDate`, `data-auto`, `aria-label`.
- [x] 1.3 Row template: no preset date, `data-auto`, `aria-label`.
- [x] 1.4 Script: fill on Add Row, follow the header Date, stop after a hand change.

### Phase 2 — Verify

- [x] 2.1 Test in `tests/Feature/Accounting/JobExpenseVoucherTest.php`: after a refused save, a line without a date shows the header date (not today).
- [x] 2.2 Same file: the edit page shows each saved line date, without `data-auto` on saved lines.
- [x] 2.3 `php artisan test --compact tests/Feature/Accounting/JobExpenseVoucherTest.php` and `vendor/bin/pint --dirty --format agent`.
- [x] 2.4 Headless Edge, new and edit page: add a row, change the header Date, change one line by hand, change the header Date again.
- [ ] 2.5 Running app: save an expense with different line dates and reopen it.
