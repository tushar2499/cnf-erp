# Sales ledger head and Bill voucher (Chevron) — Plan

Status: In progress. Code and tests are done on the default decisions in section 7. Open: confirm decisions 1 and 3 with the accountant, save the card, role permission, browser check.
Date: 2026-11-26
Module: Accounting / Chevron

Related: [008-accounting-job-cost-ledger-heads.md](008-accounting-job-cost-ledger-heads.md) (the company card this plan extends), [009-accounting-money-receipt-advance-voucher.md](009-accounting-money-receipt-advance-voucher.md) and [010-accounting-job-expense-wip-voucher.md](010-accounting-job-expense-wip-voucher.md) (same posting pattern), [003-chevron-accounting-flow.md](003-chevron-accounting-flow.md) (bill steps 4 and 5), [013-accounting-bill-voucher-job-cost.md](013-accounting-bill-voucher-job-cost.md) (adds the job cost lines to the bill voucher and replaces section 5).

## 1. Goal

On Transaction Mapping, Chevron Lines tab, add the credit heads of a bill to the company-wide card, next to Job In Work in Process:

- Sales Accounts (Credit)
- Advance Receipts Against Sales

Then post a bill's voucher from the Bill list with these heads. No posting rule is needed.

## 2. The two heads are not the same kind

| Head | Kept | Today | This plan |
|---|---|---|---|
| Sales Accounts (group `040101`) | One ledger for the company | No head | **New head**, like Job In Work in Process |
| Advance Receipts Against Sales (group `020106`) | One ledger per customer (407) | Saved on Customer ledger heads. An Advance money receipt already **credits** it (plan 009) | **No new ledger.** Stays on the Customer ledger heads card only; a new customer gets it automatically |

A second, company-wide advance ledger would split each customer's advance over two places, and the customer balance would be wrong.

On a bill, the advance is **debited** (it is used up), not credited:

| Event | Debit | Credit |
|---|---|---|
| Advance received (done, plan 009) | Cash or Bank | Advance (customer) |
| Bill raised (new) | Accounts Receivable (customer) | Sales |
| Advance applied on the bill (new) | Advance (customer) | Accounts Receivable (customer) |

## 3. Card design

**Changed after review (2026-11-26):** the company card has no advance tile. Advance Receipts Against Sales is shown only on the Customer ledger heads card, which now carries its note and says a new customer gets both ledgers automatically. The sketch and the advance tile rules below are the earlier design.

The "Job cost ledger heads" card becomes **"Company ledger heads"**, with two labelled groups:

```
Company ledger heads                                  One of each for the whole company
Job cost
  [Job In Work in Process] [COSS Receiptable Dr] [COSS Non_Receiptable Dr]
Billing
  [Sales Accounts  Cr]                 [Advance Receipts Against Sales  Per customer]
  Ledger: 0401010001 – Sales A/c        Group 020106, 407 customer ledgers
  Suggested, not saved yet              Credited by an Advance receipt, debited on a bill
                                        View ledgers | Change on Customer ledger heads
                                                                          [Save heads]
```

**Sales head:** same behaviour as the other three: attach the ledger when the chart has it, create it when the chart does not.

| Setting | Value |
|---|---|
| Role key | `sales` (added to `JOB_COST_ROLES`) |
| Title | Sales Accounts |
| Ledger name matched or created | `Sales A/c` (today: `0401010001`) |
| Account type | income |
| Group for a new ledger | `040101` |
| Side badge | Credit |

`_Import`, `_Export`, `_Warehouse`, "Opening Sales A/c" and "Sales Return" do not match by name. The admin can still pick one.

**UI rules:**

- Each group has a heading. Debit, Credit and Per customer are written as text, never shown by colour only.
- The Sales tile has a visible label, an icon with status text, and the error directly under its field.
- The advance tile is read-only text and links. It has no disabled dropdown and must not carry the `job-cost-role` class, so Save ignores it.
- Layout: three columns for job cost and two for billing on large screens, one column on phones.
- Save keeps the current loading state and success message.

**Code changes (no migration):**

| File | Change |
|---|---|
| `Models/Accounting/AccPartyControlHead.php` | `ROLE_SALES`; a `ledger_name` key on each job cost role, because the title and the ledger name now differ |
| `Services/Accounting/JobCostLedgerService.php` | Match and create by `ledger_name` (L136, L238-244); "Each of the three" becomes "Each head" (L110) |
| `Requests/Admin/Accounting/Mapping/SavePartyHeadsRequest.php` | Attribute names for `heads.sales.*` |
| `Services/Accounting/PartyHeadSaver.php` | Message "Company ledger heads saved." |
| `Services/Accounting/MappingPageData.php` | Usage label "Company ledgers" (L26) |
| `Controllers/Admin/Accounting/AccountController.php` | Pinned picker prefix "Company – " (L220) |
| `views/admin/accounting/mappings/partials/job-cost-heads.blade.php` | Title, two groups, advance reference tile |
| `views/admin/accounting/mappings/index.blade.php` | Pass the customer advance overview to the card (L85) |
| `views/admin/accounting/mappings/partials/party-heads.blade.php` | Anchor for the link to the customer card |
| `Controllers/Admin/Accounting/MappingController.php` | **No change.** `savePartyHeads()` already handles this card |

The internal `party_type` stays `job_cost`, so saved data is untouched. One failing head still saves nothing on this card.

## 4. Bill voucher from the Bill list

**Heads** (posting rules are not read):

| Side | Ledger | Comes from |
|---|---|---|
| Debit | Customer's Accounts Receivable | Customer ledger heads |
| Credit | Sales | Company ledger heads |
| Debit | Customer's Advance Receipts Against Sales | Customer ledger heads |
| Credit | Customer's Accounts Receivable | Customer ledger heads |

The last two lines exist only when the bill has an advance amount.

**Example, BIL000005** (total 25,000, advance 12,930, due 12,070):

| | Ledger | Debit | Credit |
|---|---|---|---|
| Dr | Accounts Receivable (customer) | 25,000 | |
| Cr | Sales A/c | | 25,000 |
| Dr | Advance (customer) | 12,930 | |
| Cr | Accounts Receivable (customer) | | 12,930 |

Totals are 37,930 on both sides. The receivable left is 12,070, equal to the bill's due amount.

**Rules:**

- Journal voucher, date = bill date, branch = bill branch.
- Amounts are calculated on the server: item rows plus commission.
- Source key `chevron.bill`, `source_ref = chevron.bill:{id}`. This is the Posting screen's key, so a bill can never be posted twice.
- Refused, with the reason and the card to fix: no customer, total zero, missing or inactive ledger, deductions above zero, bill type "Advance". No ledger is created while posting.
- Note in the preview, without blocking: the customer's posted advance is smaller than the advance on the bill (some receipts are not posted yet).
- A posted voucher locks the bill against edit and delete. Cancelling the voucher unlocks it.

**UI:** same pattern as plan 010.

- List: Voucher column with a filter (All, Not posted, Posted), a Post voucher button with an `aria-label`, and a lock icon with its reason.
- Confirm dialog: bill, customer, job, Debit and Credit table with right-aligned totals, a warning that the bill gets locked. Focus starts on Cancel and the confirm button cannot be pressed twice.
- Reuse `views/shared/accounting/post-voucher-script.blade.php`.

**Code changes:**

| File | Change |
|---|---|
| `Services/Accounting/BillVoucherService.php` (new) | Extends `LedgerHeadVoucherService`: `preview()`, `post()` |
| `Controllers/Chevron/BillVoucherController.php` (new) and two form requests | Preview and post, branch guard |
| `Models/Chevron/ChevronBill.php` | Source key, posted voucher, lock reason |
| `Controllers/Chevron/BillController.php` | Branch guards, server-side totals, lock, list column |
| `Requests/Chevron/Bill/*` | Numeric validation of amounts |
| `routes/chevron.php`, `PermissionSeeder.php` | Voucher routes, `cnf.bill.post-voucher` |
| `views/chevron/cnf/bills/index.blade.php`, `show.blade.php` | Buttons, voucher card, lock text |

## 5. Job cost transfer must change too

Bill status is set only from the advance (`BillController.php` L445), and there is no approve action. A bill without a full advance never becomes `Approved`, so its cost stays in Work in Process while its revenue would be in Sales.

Change `JobCostTransferSource` to trigger on the job's first bill **with a posted voucher**, instead of the first `Approved` bill. Revenue and cost are then recognised from the same event. A cancelled bill voucher must show the transfer as **Changed**.

## 6. Review of the current code (caveman-review)

**Security.** In `BillController.php`, `edit` (L113), `update` (L132), `destroy` (L158) and `print` (L193) do not check the bill's branch; only `show` (L177) does. The form requests check the permission only. A user with those permissions can open, change or delete another branch's bill by its URL. Because `update` writes `branch_id` from the session (L446), saving such a bill also moves it to the user's branch. Fix: the same 404 branch guard as `show` on all four.

- `Chevron/BillController.php:L445`: 🔴 bug: `Approved` only when the advance covers the bill. Cost of other bills never leaves Work in Process. Trigger on the posted voucher (section 5).
- `Chevron/BillController.php:L385`: 🔴 bug: `sub_total` comes from the browser, rows are saved separately. Calculate from the rows.
- `Requests/Chevron/Bill/StoreBillRequest.php:L19-26`: 🟡 risk: row amounts, commission and deductions are not validated, same in `UpdateBillRequest`. Add `numeric`, `min:0`.
- `Chevron/BillController.php:L147`: 🟡 risk: once vouchers exist, `update` and `destroy` would change a posted bill. Lock it.
- `Sources/Chevron/BillSource.php:L43-48`: 🟡 risk: Posting screen offers bills of any status, and a `chevron.bill` rule could use other heads than the list. Do not add such rules.
- `Admin/Accounting/AccountController.php:L342`: 🟡 risk: deleting a ledger linked to a head fails with a database error. Return a 422 message.
- `Admin/Accounting/MappingController.php:L180`: 🔵 nit: duplicate check then insert is not atomic; two saves at once give a 500 from the unique index.
- `Admin/Accounting/MappingController.php:L135-198`: 🔵 nit: rule validation sits in the controller. Move it to the form requests in a separate change.

## 7. Decisions (recommended default first)

Built on the first option of each (2026-11-26).

1. **Advance Receipts Against Sales:** reuse the customer ledgers and show them for reference. Alternative: a bill of type "Advance" credits the customer's advance ledger instead of Sales.
2. **Sales ledger:** one `Sales A/c`. Alternative: split into Import, Export and Warehouse by job type.
3. **Revenue amount:** the whole bill (items plus commission), as in plan 003. Alternative: only commission is revenue and the items are a recovery of cost. Ask the accountant; this changes profit reporting.
4. **Which bills can be posted:** any bill with a customer and an amount; posting is the approval. Alternative: add an Approve action first.
5. **Deductions** (customs duty and tax, income tax on commission): block such bills in the first version. Alternative: add heads now (`0102190002` Ait Receivable for income tax; the duty account is not known).
6. **Job cost transfer:** trigger on the posted bill voucher (section 5).

**Out of scope:** vouchers for Bill money receipts and their "Advance Adjustment" rows, and bulk posting. Until bill receipts are posted, Accounts Receivable does not go down when the customer pays.

## 8. Tests

- `BillVoucherTest` (new): lines with and without advance, balance, each refusal, no double posting, lock and unlock, other branch returns 404, permission, no posting rule needed.
- `JobCostLedgerHeadTest` (updated): four heads; Sales attached, created, rejected for a wrong type; similar names never match; another company does not lock it; advance reference tile.
- `JobCostTransferSourceTest` (updated): trigger on the posted bill voucher, cancelled bill voucher, collected money.
- Existing tests changed, none removed: `BillControllerTest` (voucher table, active branch, voucher column), `CustomerLedgerAutoSetupTest` and `FundLedgerSetupTest` (the company card now suggests the chart's `Sales A/c`), `JobExpenseVoucherTest` (card name in a message).

Result on 2026-11-26: `tests/Feature/Accounting` and `tests/Feature/Chevron`, 664 passed and 11 failed. The same 11 failed before this work (`DhkJobExpenseImportTest`, `SettingsRolePermissionTest`).

## 9. Added while building

- A saved company ledger is locked only by this company's rules and vouchers, because the chart is shared and other companies may use `Sales A/c`.
- Money collected on a bill no longer changes the bill's `updated_at`, so a posted bill does not show as Changed on the Posting screen.
- `update` and `destroy` read the posted voucher with a locking read, so a voucher posted at the same moment is not missed.
- The job expense message now names the "Company ledger heads" card.

Still open from section 6: the delete error in `AccountController`, the two nits in `MappingController`, and the Posting screen's `chevron.bill` source (do not add rules for it).

A bill that cannot be posted (deductions, no customer) does not move its job cost to Cost of Service.

---

## Progress checklist

Tick a box only when the work is done and tested.

- [ ] 1. Confirm decisions 1 and 3 in section 7
- [x] 2. Branch guards, server-side totals and amount validation on bills
- [x] 3. Sales head and advance reference on the company card
- [x] 4. Bill voucher service, routes, permission and lock
- [x] 5. Bill list, view page and confirm dialog
- [x] 6. Job cost transfer trigger
- [x] 7. Tests, then `vendor/bin/pint --dirty --format agent`
- [x] 8. `PermissionSeeder` on the local database
- [ ] 9. Save the card, give the role permission, browser check with one bill
