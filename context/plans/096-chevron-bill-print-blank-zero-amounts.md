# 096: Chevron bill prints leave a zero amount blank

## Problem

Every bill print showed `0.00` for an item line without an amount, and most showed `0.00` header values, as a
stored `0.00` counted as filled.

## Rule

- All 16 prints (General and the 15 formats).
- A zero item line keeps its name and note, and its amount cell is blank.
- Zero header values and zero deduction lines are blank.
- `TOTAL` and `BALANCE` still print `0.00`: it says nothing is due.
- Display only. Saved data, the bill form and voucher posting are not changed.

This covers the item lines of plan 095.

## Phase 1: fix

- [x] Item, VAT, commission and deduction cells blank on zero.
- [x] Header values (quantity, weight, invoice value, rate, assessable value) blank on zero.

## Phase 2: verify

- [x] Tests: zero and non-zero amounts on each print.
- [x] Run the Chevron tests and Pint.
