# Voucher posting from the Money Receipt list (customer advance)

Status: In progress. Revision 2 coded and tested: heads come from the ledger head cards. Open: account `12345678`, role permission, browser check
Date: 2026-11-25
Module: Accounting / Chevron

Related: [004-accounting-customer-party-ledgers.md](004-accounting-customer-party-ledgers.md) (customer ledger heads), [006-chevron-fund-ledgers.md](006-chevron-fund-ledgers.md) (fund ledger heads).

## 1. What was wrong in revision 1

The first version built the voucher from a posting rule (Transaction Mapping, "Step 2: Posting rules"). That was a mistake. The two ledger head cards already say which ledger belongs to each customer and each account, so no posting rule is needed. Without a rule, every receipt was refused with "there is no mapping rule".

## 2. Rule for the voucher

Posting rules (`acc_transaction_mappings`) are **not read**.

| Side | Ledger | Comes from |
|---|---|---|
| Debit | The ledger of the Cash or Bank account on each payment row | Fund ledger heads: Cash at Office (`010201`) or Cash At Bank (`010202`) |
| Credit | The customer's "Advance Receipts Against Sales" ledger | Customer ledger heads (`020106`) |

- Advance receipts only. Bill and legacy receipts get no button and no voucher.
- Accounts Receivable (`010204`) is not used by an advance. It belongs to billing and bill collection.
- Voucher type `receipt`, date = receipt date, branch = receipt branch.
- Several payment accounts give several debit lines and one credit line.

The ledgers are read from `acc_party_ledgers`, which links each customer and account to its own ledger. If a head group is changed on the card, its ledgers move with it, so the voucher follows automatically.

Example, MR000005 (RENATA PLC., Cash):

| | Account | Debit | Credit |
|---|---|---|---|
| Dr | `0102010006` Cash in hand | 5,000 | |
| Cr | `0201060345` RENATA PLC. | | 5,000 |

## 3. Current data (local database, 2026-11-25)

| Receipt | Type | Account on receipt | Debit ledger | Credit ledger | Result after revision 2 |
|---|---|---|---|---|---|
| MR000001 | legacy | 12345678 (Bank) | | | No button |
| MR000002 | Advance 5,000 | 12345678 (Bank) | missing | `0201060264` | Blocked: account has no ledger |
| MR000003 | Bill | 12345678 (Bank) | | | No button |
| MR000004 | Advance 13,000 | 12345678 (Bank), paid "Cash" | missing | `0201060014` | Blocked: wrong account for Cash |
| MR000005 | Advance 5,000 | Cash in hand | `0102010006` | `0201060345` | Ready to post |

All 407 customers have both ledgers. One account has none: `12345678` (Dutch Bangla Bank), the "1 ledger missing" on the Fund ledger heads card.

**Care:** "Save heads" on the Fund ledger heads card creates a ledger for every account that lacks one, including `12345678`. Press it only if that account is real.

## 4. Code changes

| Part | Change |
|---|---|
| `MoneyReceiptVoucherService` | Build the lines from the party ledger links and create the voucher with `VoucherService::create()`. Stop using `PostingService` and `MappingResolver` |
| `PostingService` | Remove `preview()`, which was added only for revision 1 |
| Messages | Name the card to fix, for example "Account 12345678 has no ledger. Set it up under Transaction Mapping, Fund ledger heads." |
| Ledger head cards | Say that the Money Receipt list posts to these ledgers directly and needs no posting rule |
| Tests | Remove the rule setup; add the cases below |

The voucher keeps `source_type = chevron.money_receipt`, `source_id` and `source_ref`, so these stay as already built:

- A posted voucher locks the receipt against edit, update and delete. Cancelling it unlocks the receipt.
- One voucher per receipt (receipt row lock, plus the unique `source_ref` per company).
- Permission `cnf.money-receipt.post-voucher`, routes, controller, list column, confirm dialog and show page.
- Advance receipts require a listed customer and an account that matches the payment type.

No ledger is created while posting. A missing ledger blocks the voucher and is reported.

No migration is needed.

## 5. Tests

- Posts with no posting rule in the database.
- A posting rule that does exist is ignored.
- Debit is the account's own ledger for both cash and bank; credit is the customer's advance ledger, never the receivable.
- A customer or account without a ledger is refused, and no ledger is created.
- A Mobile Banking account is refused, because it has no fund ledger.
- After a head group changes, the voucher uses the moved ledger.
- Existing lock, permission, branch, double posting and list tests still pass.

## 6. Posting screen

`/admin/accounting/posting` still works from posting rules. It is not changed. A receipt posted from the list shows there as "Posted". An unposted one shows "Unmapped" while there is no rule. Do not add an "Advance received" rule, or that screen could post the same receipt to different heads.

## 7. Decisions (recommended default first)

1. Credit head for an Advance receipt: **Advance Receipts Against Sales**. Confirmed on 2026-11-25.
2. Account `12345678`: needs an answer. Real bank account or dummy?
3. Post-dated cheque: **block posting until the cheque date**, to be confirmed with the accountant.
4. Posting screen: **leave it unchanged**. The alternative is to remove money receipts from it.

Out of scope: vouchers for advance applied on bills. Until those are posted, the customer's advance ledger shows only money received and will not match the Advance Balance page after an adjustment.

---

## Progress checklist

Tick a box only when the work is done and tested.

Done in revision 1 and kept:

- [x] Lock rule, lock order in `destroy()` and update
- [x] Permission, routes, controller, form requests
- [x] List column, button, confirm dialog, show page card
- [x] Advance receipt validation and account filtering
- [x] `PermissionSeeder` run on the local database

Revision 2:

- [x] Build the voucher from the ledger heads
- [x] Remove `PostingService::preview()`
- [x] Update messages and ledger head card text
- [x] Update tests

Setup and checks:

- [ ] Resolve account `12345678`
- [ ] Correct the account on MR000004
- [ ] Cancel `JV-2026-00001`
- [ ] Give `cnf.money-receipt.post-voucher` to the accounts role
- [ ] Browser check, then post MR000005 (5,000)
