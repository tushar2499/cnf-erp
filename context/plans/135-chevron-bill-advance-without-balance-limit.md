# 135: Chevron bill: advance without a balance limit

**Status:** phases 1 to 5 built 2026-12-30; browser check open.

## Revision 2: no limit at the net payable (approved, built)

Replaces D1 and every net payable limit written below. A bill accepts any advance amount, also above its net payable. Due = net payable − advance, so it can be negative (money the customer paid above the bill).

Review findings:

- `BillController.php:L937`: 🔴 bug: advance above the net payable is refused. Remove.
- `bills/_scripts.blade.php`, field `change`: 🔴 bug: the typed amount is cut to the net payable, to 0 when no item is added yet. Stop cutting.
- `bills/_scripts.blade.php`, `validateAdvance()`: 🔴 bug: error above the net payable. Make it a warning: `BDT X more than the bill. Due will be negative.`
- `BillController.php:L268` (once the cap is gone): 🔴 bug: editing a bill with negative due is refused even with no money receipt. Check only when money was collected.
- `NumberHelper::amountInWords()`: 🟡 risk: drops the minus sign, so a print shows `-300.00` with words for 300. Add `MINUS` on the bill print.

What you should know:

- Total receivable on the dashboard and bill list goes down by the extra amount.
- `BillVoucherService.php:L406` refuses to post a voucher when the advance is above the bill amount. Such a bill saves but cannot be posted.

Decided with the defaults:

| # | Question | Default |
|---|----------|---------|
| Q1 | Above the bill: show a negative Due, or keep Due 0 and leave the extra in the customer's advance? | Negative Due. |
| Q2 | Also allow advance on a job with no linked customer? | No. No later receipt can be matched. |
| Q3 | Also allow voucher posting of such a bill? | No. Posting stays as it is. |

### Phase 5: no net payable limit

- [x] `reserveAdvance()`: remove the net payable check.
- [x] `update()`: the "due lower than received" check applies only when money was collected.
- [x] Bill form: no cutting, warning instead of error, Due may be negative.
- [x] Bill print: `MINUS` in the words when Due is negative.
- [x] Check that the money receipt bill list does not offer a bill with negative due.
- [x] Tests in `BillAdvanceTest`: save, edit and print above the net payable; run Pint.

## Goal

The customer advance was collected in the bank but is not entered in the ERP yet. A bill must accept that advance now. The receipt is entered later.

## What changes

A linked customer's recorded advance balance no longer limits the bill's Advance Amount. The balance can go below zero. A negative balance means "bank advance still to be entered".

Unchanged:

- Advance cannot be negative or above the net payable.
- A job with no linked customer cannot take an advance.
- Money refund and "Advance Adjustment" on a money receipt still need a real balance.
- Voucher posting already allows the bill and warns that the advance ledger shows a debit balance until the receipts are posted.
- No migration. `advance_balance` is a signed decimal.

**Risk:** a mistyped advance is no longer caught by the balance. Only the net payable limits it.

## Review findings

- `BillController.php:L944`: 🔴 bug: blocks advance above the recorded balance. Block only a job with no customer.
- `bills/_scripts.blade.php:L1151`: 🔴 bug: same block in the browser. Make it a warning.
- `bills/_scripts.blade.php:L1478`: 🔴 bug: field is cut to `min(available, net)`. Cut to net payable only.
- `MoneyReceiptController.php:L582`: 🔴 bug once balances go negative: every later receipt of that customer is refused, even a late advance that covers only part. Refuse only when the save lowers the balance.
- `MoneyReceiptController.php:L226`: 🔴 bug: same on delete. Same fix.

## Decisions (defaults apply unless you say otherwise)

| # | Question | Default |
|---|----------|---------|
| D1 | Allow advance above the net payable (due goes below zero)? | No. Voucher posting refuses such a bill. |
| D2 | Allow advance on a job with no linked customer? | No. The later receipt has no customer to match, and posting is blocked. |
| D3 | Advance Balances lists only customers who have a receipt, so an over-used customer with none is hidden. List them too? | No, not in this plan. |

## Screen (bill form, no new elements)

| State | Line under Advance Amount |
|-------|---------------------------|
| Within recorded advance | hint: `Recorded advance usable on this bill: BDT X.` |
| Nothing recorded | hint: `No advance is recorded. You can still enter the amount collected.` |
| Above recorded advance | warning (existing `is-warning` style, save allowed): `BDT X more than the recorded advance. Enter the bank receipt later.` |
| Above net payable, negative, no customer | error, as now |

The panel label `Can apply to this bill` becomes `From recorded advance`. "Use maximum" and "Use job advance" still fill recorded money only.

## Phase 1: bill save

- [x] `reserveAdvance()`: drop the balance check for a linked customer; keep the no-customer, negative and net payable checks.

## Phase 2: money receipt guards

- [x] Save: read each party's balance after the locks; refuse only if the new balance is below zero **and** lower than before.
- [x] Delete: same rule. A receipt whose advance a bill already uses still cannot be deleted.

## Phase 3: bill form

- [x] `validateAdvance()`: warning instead of error above the recorded advance; new hint texts.
- [x] Field `change`: limit to net payable for a linked customer.
- [x] `_summary.blade.php`: rename the panel label.

## Phase 4: tests

- [x] `BillAdvanceTest`: rewrite the assertions that expect the balance block (including refunded money and another branch's advance) to expect a saved bill and a negative balance.
- [x] Add: a part late receipt saves; a plain bill receipt saves and deletes while the balance is negative; deleting a used advance receipt is still refused.
- [x] Run `BillAdvanceTest` and the Chevron money receipt tests; run Pint on changed files.
