# 038 — Choose the bill print format on the print page

Status: Implemented and verified 2026-12-10
Date: 2026-12-10
Module: Chevron (C&F Bills)
Related: `035-chevron-customer-bill-print-formats.md` (the 13 formats, `BillFormats`, the `?format=` override this plan builds on), `034-chevron-customer-code-and-bill-number.md`

## 1. Goal

Today a Chevron bill prints in the format of its customer (`chevron_customers.bill_format`), or in General when the customer has none. The only way to see it in another format is to type `?format=code` in the address bar (plan 035, D9).

The goal: on the print page, the user picks any of the 14 prints (General and the 13 formats) from a dropdown in the screen toolbar, and the page shows the bill in that format. Then the user prints it.

1. The page opens in the customer's format, as today. Nothing changes until the user picks another one.
2. The dropdown shows which format is on screen, and which one is the customer's.
3. The choice is for **this print only**. It is not saved on the bill or the customer.
4. The dropdown never prints. Amounts never change; only the layout does.

## 2. The best way, in short

- Reuse the `?format=` address of plan 035. The dropdown is a plain `GET` form that sends `format`. No new route, no migration, no model change, no library.
- Add one explicit value, `general`, so General can be chosen for a customer that has a format. Today `?format=general` is ignored (the existing test says so).
- `BillController::print()` works out which format is really on paper and passes it to the view. The dropdown shows that, never the raw input.
- One small partial holds the dropdown. The toolbar of `_base` (all 13 formats) and the toolbar of `print.blade.php` (General) both include it. The 13 format views are not touched, so plan 035 D14 (formats share nothing but the base) still holds.
- Choosing a format loads the page again at once. There is no Apply button (D3).

### 2.1 Options considered

| Option | Verdict |
|---|---|
| A. Dropdown in the toolbar, loads the page on change, uses `?format=` | **Chosen.** Smallest change, the server already does the work, the address can be shared, nothing to store. |
| B. Dropdown plus an Apply button | The user can pick a format, forget Apply, and press Print. The dropdown says one format and the paper shows another, on a pre-printed company pad. A wrong sheet is worse than one extra click saved. Not chosen (D3). |
| C. Load all 14 layouts in the page and switch with JavaScript, no reload | 14 full bills in every response, 14 sets of CSS in one page that must not meet. Breaks the rule that formats are separate. Not chosen. |
| D. Save the chosen format on the bill (like NAS Freights `print_format`) | Not asked. Plan 035 rejected it (D1). Not chosen. |
| E. "Make this the customer's format" button on the print page | The customer form already sets it. Not asked. See Q1. |

## 3. How it works today

Read on 2026-12-10.

- `BillController::print()` (`BillController.php:263-273`) loads the bill and `customer:id,bill_format`, and returns the view chosen by `printView()`.
- `printView()` (`:279-284`) takes `?format=` when it is in `BillFormats::assignable()`, else the customer's `bill_format`. `BillFormats::viewFor()` checks the code against the list before it becomes a view name and falls back to General.
- The screen toolbar (`div.no-print` with Print and Close) is written twice: in `formats/_base.blade.php:49-52` for the 13 formats and in `print.blade.php:151-154` for General. Both hide it with `@media print`.
- The print page is opened in a new tab from the bill list, the bill page and the advance balance page. None of those links changes.
- The view receives `bill`, `grouped`, `inWords`, `advanceCollections`. It has no idea which format it is.

## 4. Decisions

Defaults, used in the build. Change any of them before the build starts.

| # | Default | Other choice |
|---|---|---|
| D1 | The choice is for one print. Nothing is saved. The next bill, or the same bill opened again, starts in the customer's format. | Save on the bill or the customer (Q1) |
| D2 | The format travels in the address: `?format=beximco`, or `?format=general` for General. The dropdown is a `GET` form to the print route. | A session value |
| D3 | The page loads again as soon as an option is chosen. No Apply button. | Apply button (option B) |
| D4 | Where: the toolbar, after Print and Close. Print and Close keep their place, so the toolbar does not jump after a reload. | Before Print |
| D5 | Options: **General** first, then the 13 formats by name, as the customer form lists them. The option that is the customer's format reads "Name (customer's format)". For a customer with no format or no customer, that is General. The selected option is the format on paper. | Names only |
| D6 | Permission: `cnf.bill.print`, as today. No new permission. Any user who can print a bill can print it in any format. | A permission per format |
| D7 | `general` is a reserved word. It can never be a code in `BillFormats::assignable()`; a test checks that. | |
| D8 | The General sheet (body and CSS) is not changed. Only its toolbar gets the dropdown. | Leave General without it: no, the user must be able to go back to General from any format |
| D9 | After the page loads again, the keyboard focus goes back to the dropdown (`autofocus`, only when the address has `format`). A first visit keeps today's behaviour. | No focus rule |
| D10 | Chevron only. NAS Freights already picks `print-general` or `print-renata` on the bill itself. | |
| D11 | The dropdown is built with a loop over `BillFormats::options()`. The registry is the one list of formats, so a new format shows up with no change here. | 14 hand-written options |

## 5. Review of the code this plan touches

Written with `caveman-review`.

- `BillController.php:L279-284`: 🔴 bug if missed: `?format=general` fails `isAssignable()` and falls to the customer's format. General can never be chosen for a customer that has one. Test `BillPrintFormatTest.php:L124-131` even lists `general` as ignored. Check `$requested === BillFormats::GENERAL` first; update that test.
- `BillController.php:L272`: 🔴 bug if missed: the view gets no format name, so the dropdown cannot show what is on paper. Do not read `$bill->customer->bill_format` in the view: a customer format with no view prints General, and the dropdown would name a format that is not on screen. Derive the active format from the resolved view (`viewFor()` result is `GENERAL_VIEW` means `general`).
- `BillFormats.php:L12-13`: 🟡 risk: only `GENERAL_VIEW` exists. Add `GENERAL = 'general'` and `options()` (`general` then `assignable()`). If `general` ever entered `assignable()`, the customer form rule `Rule::in(assignable())` would save it and `viewFor('general')` would look for a view that does not exist. D7 and a test guard it.
- `_base.blade.php:L49-52` and `print.blade.php:L151-154`: 🟡 risk: two copies of the toolbar. Add the control to one and the other format family has none. One partial, included in both. The partial lives in `resources/views/chevron/cnf/bills/`, **not** in `formats/`, because `BillPrintFormatTest` requires every file in `formats/` to be a format with a code.
- `_base.blade.php:L20-28`, `print.blade.php:L17-24`: 🔵 nit: `.no-print` is a flex row with no wrap. Label plus select plus two buttons is about 520px; on a narrow window it overflows. Add `flex-wrap: wrap` in both.
- `_base.blade.php:L49` and `print.blade.php:L151`: ❓ q: the dropdown reloads on change, so a user on Chrome who presses an arrow key on the closed select reloads at the first arrow and cannot walk the list. Keyboard path: open the list with Alt+Down or Space, move, press Enter (one change event). Accepted trade-off against option B (D3).
- `BillControllerTest.php:L201-202, L228-231, L247-248` and `BillAdvanceTest.php:L428, L439, L454-455`: 🟡 risk: these tests read the printed HTML and assert it does **not** contain `Rate`, `TOTAL`, `ADVANCE`, `Received `, `MISCELLANEOUS`, `LESS CUSTOMS DUTY`, `window.onload` and `afterprint`. The toolbar words ("Print format", "General", the 13 company names, "(customer's format)") and its one `onchange` handler contain none of them. Keep it so; do not add a print-on-load script.
- `BillPrintFormatTest.php:L170-179`: 🟡 risk: the title test looks for `C & F Bill` and `Transport Bill` in the HTML. No toolbar text may contain either.
- `BillPrintFormatTest.php:L186-188`: 🔵 nit: the pad test reads the first `@page { ... margin: ...mm }`. The toolbar CSS must not add an `@page` rule.
- `BillControllerTest.php:L196, L224, L245`, `BillAdvanceTest.php:L584`: 🟡 risk: these call `print(PrintBillRequest::create('/', 'GET'), $bill)` with no route request. The new view variables must come from the controller (not from `request()`), and `route()` in the partial needs only the registered route. Both hold.
- `print.blade.php` (General): 🔵 nit: plan 035 says compare the General HTML before and after. After this change only the toolbar block differs; compare with the toolbar cut out.
- `CustomerController.php` and the customer form: no change. The customer's own format is still set there.

## 6. Build

Five phases, in order (Phase 1 is the plan itself, Phases 4 and 5 are in section 8). This section builds Phases 2 and 3. Each task has a box in section 10; tick it only when the task is done and tested.

### 6.1 Phase 2: `BillFormats`

```php
/** The address value that asks for the General print. Never a format code. */
public const GENERAL = 'general';

/**
 * The prints the user can choose on the print page, code => name: General, then every format.
 *
 * @return array<string, string>
 */
public static function options(): array
{
    return [self::GENERAL => 'General'] + self::assignable();
}
```

`viewFor()`, `isAssignable()`, `name()` and `assignable()` are not changed.

### 6.2 Phase 2: `BillController::print()`

- `printView()` becomes the place that decides the format. It returns the view as today, and `print()` derives two codes from it:
  - `$activeFormat`: the code of the view that is on paper. `general` when the view is `GENERAL_VIEW`, else the code that selected it.
  - `$customerFormat`: the customer's own format, as the page would print it with no `?format=` (`general` when the customer has none, has no valid one, or there is no customer).
- Order of choice: `?format=general` gives General; `?format=` a known code gives that format; anything else (empty, unknown, `../x`) is ignored and the customer's format is used. This keeps the checks of plan 035: the code is compared with the list before it reaches `view()`.
- Pass `activeFormat`, `customerFormat` and `formatChosen` (`$request->query->has('format')`, for D9) to the view next to the four it has.
- `PrintBillRequest` is not changed.

### 6.3 Phase 3: the partial `chevron/cnf/bills/_format-picker.blade.php`

```blade
<form method="get" action="{{ route('chevron.cnf.bills.print', $bill->id) }}" class="format-picker">
    <label for="printFormat">Print format</label>
    <select id="printFormat" name="format" onchange="this.form.submit()" @if ($formatChosen) autofocus @endif>
        @foreach (\App\Services\Chevron\BillFormats::options() as $code => $name)
            <option value="{{ $code }}" @selected($code === $activeFormat)>{{ $name }}@if ($code === $customerFormat) (customer's format)@endif</option>
        @endforeach
    </select>
</form>
```

### 6.4 Phase 3: the two toolbars

In `formats/_base.blade.php` and in `print.blade.php`, after the Close button inside `div.no-print`:

```blade
@include('chevron.cnf.bills._format-picker')
```

CSS, added to the `<style>` of **both** files next to the existing toolbar rules (the same two places the toolbar CSS already lives):

```css
.no-print { flex-wrap: wrap; }
.format-picker { display: flex; align-items: center; gap: 6px; margin-left: 8px; }
.format-picker label { font-size: 12px; font-weight: 600; color: #374151; }
.format-picker select {
    padding: 4px 8px; font-size: 12px; font-family: Arial, sans-serif; color: #111827;
    background: #fff; border: 1px solid #9ca3af; border-radius: 4px; cursor: pointer; max-width: 240px;
}
.format-picker select:focus-visible { outline: 2px solid #1a4a6b; outline-offset: 2px; }
```

The existing `.no-print { display: none !important; }` under `@media print` already hides the form. The 13 format views are not edited.

## 7. Screen design (ui-ux-pro-max)

Searches run on 2026-12-10 against the local database:

- `form labels visible` matched (Accessibility, high): a visible label tied to the field with `for`. Built as "Print format" with `for="printFormat"`.
- `select change navigates keyboard focus` matched only **Focus States** (high): every control shows a visible focus ring. Built: 2px ring in the toolbar colour, the same as the Print and Close buttons. No guideline matched for a select that loads the page on change, so that part is reasoned in D3 and in the review above, not taken from the database.
- `touch target size spacing` matched (web: 24 CSS px minimum, 8px between targets). The select is about 28px high like the buttons and sits 6px from its label and 8px from Close.
- `loading feedback after action` matched (Feedback): match the feedback to the wait, do not flash a spinner for near-instant work. One bill renders in well under a second and the browser shows its own load state, so there is no spinner and no extra text.
- The dropdown has no empty "Select ..." option: every option is a real print, and the label names what it picks.

Layout and behaviour:

- Order in the toolbar: Print, Close, then the label and the dropdown. The two buttons do not move between formats, so a reload does not shift the toolbar.
- The dropdown is a native select: keyboard, screen reader and mobile pickers work with no script. 14 options is a short list.
- The toolbar wraps on a narrow window instead of overflowing.
- The suffix "(customer's format)" is text, so the meaning does not depend on colour.
- Contrast: label `#374151` on `#f1f5f9` is above 4.5:1. The select is black text on white.
- No new colours, icons or animation. Nothing is added to the printed page.

## 8. Tests and checks

### Phase 4: tests

Extend `tests/Feature/Chevron/BillPrintFormatTest.php` (PHPUnit, existing helpers):

- **Change:** `test_an_unknown_format_in_the_address_is_ignored`: remove `general` from the ignored list.
- `?format=general` prints General for a customer that has a format; `?format=general` on a bill with no customer prints General; the customer's format still wins when `format` is empty.
- `BillFormats::options()` is General first, then `assignable()` in order. `general` is not a key of `assignable()` and not a view file in `formats/` (D7).
- For General and for each of the 13 (data provider over `options()`): the page printed in that format has `<select id="printFormat" name="format"`, 14 options, a `<label for="printFormat">`, the form action is the print route of that bill, and exactly one option is `selected`, the one for the format on paper.
- A customer format that has no view prints General and the dropdown selects General, not the stored code.
- The option of the customer's format ends with "(customer's format)"; with `?format=` of another format only that option has it and the other is the selected one; a bill with no customer marks General.
- The dropdown sits inside `class="no-print"`; the `@media print` rule that hides it is present in General and in a format; no `@page` rule is added by the toolbar.
- `autofocus` is present only when the address has `format`.
- Plan 035 checks still pass: independence of the 13 views, every line printed once, titles, pad margins, permission 403, other branch 404.
- Existing tests that read print HTML (`BillControllerTest`, `BillAdvanceTest`, `BillPrintFormatTest`, `BillVoucherTest` print case) pass with no edit except the one above.

Commands:

```bash
php artisan test --compact tests/Feature/Chevron/BillPrintFormatTest.php
php artisan test --compact tests/Feature/Chevron/BillControllerTest.php
php artisan test --compact tests/Feature/Chevron/BillAdvanceTest.php
vendor/bin/pint --dirty --format agent
```

### Phase 5: checks

Checks in headless Chrome, as plans 023 and 035 did, with a real bill:

- Open the print page of a bill whose customer has a format: that format is selected and marked "(customer's format)". Choose General, then another format: each loads at once, the selected option follows, Print and Close stay where they were.
- Print to PDF in General and in two formats: the dropdown is not in the PDF, and the page, margins and company pad space are as before.
- Choose a format with the keyboard (Tab to the dropdown, Alt+Down, arrows, Enter): one reload, focus is back on the dropdown.
- A bill with no customer; a transport bill; a window about 400px wide (toolbar wraps).
- Compare the General HTML before and after with the toolbar block cut out: no difference.

## 9. Questions to confirm

| # | Question | Default used |
|---|---|---|
| Q1 | Should the print page also have a button that saves the chosen format as the customer's format? | No. The customer form does that, and it was not asked (D1). |
| Q2 | Should the page warn when the chosen format is not the customer's (for example a banner)? | No. Only the "(customer's format)" mark on the option. |
| Q3 | Should the choice stay for the next bill the same user prints? | No. Every print starts in the customer's format. |

## 10. Progress checklist

Tick a box only when that task is done and tested. When the last box is ticked, set `Status` at the top and the row in `README.md` to `Implemented and verified`.

Phase 1: plan and decisions
- [x] Print code, `BillFormats` and the existing tests read
- [x] Code review written (section 5, `caveman-review`)
- [x] Screen design checked (section 7, `ui-ux-pro-max`)
- [x] Q1 to Q3: defaults accepted (the user asked for the build on 2026-12-10)

Phase 2: server side
- [x] `BillFormats::GENERAL` constant
- [x] `BillFormats::options()`
- [x] `printView()` accepts `?format=general`
- [x] `print()` works out `activeFormat` and `customerFormat` from the resolved view
- [x] `print()` works out `formatChosen`
- [x] `print()` passes the three new variables to the view

Phase 3: screen
- [x] Partial `chevron/cnf/bills/_format-picker.blade.php`
- [x] Included in the `_base` toolbar
- [x] Included in the `print.blade.php` (General) toolbar
- [x] Picker CSS and `flex-wrap` in `_base`
- [x] Picker CSS and `flex-wrap` in `print.blade.php`

Phase 4: tests
- [x] `test_an_unknown_format_in_the_address_is_ignored` no longer lists `general`
- [x] `?format=general` prints General for a customer with a format, and for a bill with no customer
- [x] `options()` is General then `assignable()`; `general` is not in `assignable()` and not a view in `formats/`
- [x] Every print (General and the 13) shows the dropdown with 14 options, its label, the print route, one selected option
- [x] Customer's-format mark, the no-view fallback and the no-customer case
- [x] Dropdown hidden when printing, no `@page` added by the toolbar, `autofocus` only with `format` in the address
- [x] `BillPrintFormatTest` passes
- [x] `BillControllerTest` passes
- [x] `BillAdvanceTest` passes

Phase 5: checks
- [x] Headless Chrome: the customer's format is selected and marked; General and another format load at once; Print and Close keep their place (screenshots; the choice was driven over the DevTools protocol against a small local server that stood in for the app, because the app needs a login)
- [x] Print to PDF in General and two formats: no dropdown, margins and pad space as before
- [x] Keyboard: Tab, Alt+Down, arrows, Enter gives one reload and focus returns to the dropdown
- [x] A bill with no customer, a transport bill (both in tests), a narrow window (screenshot at 360px: the toolbar wraps)
- [x] General HTML before and after, toolbar cut out: no difference
- [x] Pint run

## 11. As built

Built 2026-12-10 as planned, with these details:

- `BillFormats::printedCode(?string $code)` was added (plan 6.2 said "derive from the resolved view"). It returns the code when the code is a format with a view, else `general`. The controller uses it for both the active format and the customer's format. It is the only new public method besides `options()` and the `GENERAL` constant.
- `BillController::printView()` is replaced by a private `printFormat()` that returns the active code; `print()` passes `activeFormat`, `customerFormat` and `formatChosen` and picks the view with `BillFormats::viewFor($activeFormat)`.
- `?format=GENERAL` (capitals) and `?format[]=x` are ignored like any unknown value; only the exact word `general` is the General print.
- The dropdown is `resources/views/chevron/cnf/bills/_format-picker.blade.php`. It is included in `formats/_base.blade.php` and `print.blade.php` after the Close button. The 13 format views were not edited. Only the toolbar block and the toolbar CSS of General changed (`git diff` shows nothing else).
- Tests: `BillPrintFormatTest` now runs 134 tests (1,014 assertions), counting every data set. One existing test changed: `general` is no longer in the ignored list (it is `GENERAL` now). `BillControllerTest` and `BillAdvanceTest` pass with no edit (44 tests). The Chevron, ActivityLog and `BillVoucherTest` groups give 13 failures, the same 13 as before the change (`DhkJobExpenseImportTest` 10, `MoneyReceiptTest`, `SettingsRolePermissionTest`, `ActivityLogRouteCoverageTest`).
- Keyboard, as the review said: on a closed dropdown an arrow key changes the format and reloads at once (Chrome); with the list open (Alt+Down) arrows only move, and Enter reloads once. Both were seen.

