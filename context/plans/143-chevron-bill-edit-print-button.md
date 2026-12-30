# 143 — Chevron bill: Print and View buttons on the edit page

**Status:** built and checked 2026-12-30.

## Request

The bill page header, beside `Back to List`, gets a Print button. No print format list: the format is chosen on the print page.

## Design

On the **edit** page only; a new bill is not saved yet, so it has nothing to print.

```
                      [🖨 Print]  [👁 View]  [← Back to List]
```

- `Print` opens the print page in a new tab, in the customer's format.
- Shown only with `cnf.bill.print`.
- `View` (added 2026-12-30) opens the bill view page in the same tab and, like `Back to List`, leaves the form without asking. Shown only with `cnf.bill.list`.
- The print shows the **saved** bill. With unsaved changes on the form, a click asks first: "Unsaved changes are not printed. Print the saved bill?"

The first build also had a list of print formats beside the button. It was removed on 2026-12-30: only Print was wanted.

## Verification (2026-12-30)

- `tests/Feature/Chevron` and `BillVoucherTest`: 1721 pass, 11 fail, the same 11 as before plan 142.
- Headless Chrome on test data: with nothing changed a click does not ask, after a change it does.

## Not included

- The create page, the view page (it has a Print button) and the bill list.
- Any change to the print pages.
