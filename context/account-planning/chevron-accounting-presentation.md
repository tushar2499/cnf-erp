# Chevron Lines: Steps to Trial Balance and Balance Sheet

Presentation for the software vendor · 20 December 2026

---

## 1. Goal and current position

**Goal: a correct Trial Balance and Balance Sheet for Chevron Lines.**

| Already there | Not there |
|---|---|
| Chart of accounts (1,348 accounts) | No voucher posted, so the Trial Balance is empty |
| Ledgers for 392 customers, cash and bank | Opening balances |
| Voucher posting for job expense, bill, advance receipt | Collection, refund and fund transfer vouchers |
| Trial Balance, Balance Sheet and other reports | Month lock and year-end close |

A Trial Balance always balances, because the system refuses unequal vouchers. It is correct only when it matches customer statements, bank statements and cash counts.

---

## 2. Roadmap

| Step | Work | Focus |
|---|---|---|
| 1 | Accounting setup | |
| 2 | Opening balances, including **customer opening balance** | **FOCUS** |
| 3 | Correct bill posting | |
| 4 | **Bill collection voucher** | **FOCUS** |
| 5 | **Customer refund** | **FOCUS** |
| 6 | **Fund transfer Dhaka to Chattogram** | **FOCUS** |
| 7 | Job expense and office payments | |
| 8 | Data clean-up and bulk posting | |
| 9 | Trial Balance tie-out | **Trial Balance ready** |
| 10 | Period close | **Balance Sheet ready** |

---

## Step 1: Accounting setup

- [ ] 1.1 Decide what is income. Customs duty is about 83% of the net billed value and today all of it goes to Sales
- [ ] 1.2 Add ledgers: service income, VAT, tax receivable, opening balance clearing, fund in transit
- [ ] 1.3 Correct the chart: other companies' accounts, accumulated depreciation under liabilities, unused "Contra Assets" mirror ledgers
- [ ] 1.4 Set the cut-over date

**Done when:** the accountant signs the posting rules.

---

## Step 2: Opening balances (FOCUS: customer)

| Case | Debit | Credit |
|---|---|---|
| **Customer owes Chevron** | Customer receivable | Opening clearing |
| **Chevron holds customer advance** | Opening clearing | Customer advance |
| Cash, bank, fixed assets, unbilled job cost | Asset ledger | Opening clearing |
| Loans, payables, capital, reserves | Opening clearing | Liability or equity ledger |

Today: no entry screen. The customer import file has an opening balance column, but the value is not saved.

- [ ] 2.1 Customer opening balance entry and Excel import, with no duplicate on re-upload
- [ ] 2.2 Allow an opening due to be collected, like a bill
- [ ] 2.3 Include the 969 opening advances that have no cash or bank account
- [ ] 2.4 Enter all other balances from the agreed Trial Balance

**Done when:** opening clearing is zero and each customer matches the signed list.

---

## Step 3: Correct bill posting

| Case | Debit | Credit |
|---|---|---|
| Bill raised | Customer receivable | Service income, VAT payable, Work in Process (cost charged to customer) |
| Job cost not charged | Cost of Service | Work in Process |
| Advance applied | Customer advance | Customer receivable |

- [ ] 3.1 Split the bill into income, VAT and recovered cost
- [ ] 3.2 Handle negative and deduction lines
- [ ] 3.3 Post approved bills only, with one posting route per document

**Done when:** the customer balance equals the bill total less advance.

---

## Step 4: Bill collection voucher (FOCUS)

Today: the collection screen exists, with bill allocation and advance adjustment. **Only the voucher is missing.**

| Case | Debit | Credit |
|---|---|---|
| Money received | Cash or bank | Customer receivable |
| Advance adjusted | Customer advance | Customer receivable |
| Tax deducted by customer | Tax receivable | Customer receivable |

- [ ] 4.1 Post the voucher from the receipt list, with debit and credit preview
- [ ] 4.2 Record the deducted tax, so a paid bill clears to zero
- [ ] 4.3 Lock a posted receipt, and cancel only with a reason

**Done when:** a fully paid bill leaves zero on the customer ledger.

---

## Step 5: Customer refund (FOCUS)

Today: not available.

| Case | Debit | Credit |
|---|---|---|
| Unused advance returned | Customer advance | Cash or bank |

A collection cannot exceed the bill balance. Extra money is recorded as advance, then refunded from there.

- [ ] 5.1 Refund entry: customer, amount, account, reason
- [ ] 5.2 Limit the refund to the unused advance, with approval
- [ ] 5.3 Post the payment voucher, reduce the advance balance, print

**Done when:** the advance ledger equals the advance balance shown for the customer.

---

## Step 6: Fund transfer Dhaka to Chattogram (FOCUS)

Today: manual voucher only. Cash and bank accounts are not linked to a branch.

| Case | Debit | Credit |
|---|---|---|
| Dhaka sends | Fund in transit | Dhaka cash or bank |
| Chattogram receives | Chattogram cash or bank | Fund in transit |
| Bank charge | Bank charge | Sending bank |

- [ ] 6.1 Link each cash and bank account to a branch
- [ ] 6.2 Transfer screen: Dhaka sends, Chattogram confirms
- [ ] 6.3 List of sent, received and pending transfers

**Done when:** Fund in transit holds only transfers not yet received.

---

## Step 7: Job expense and office payments

| Case | Debit | Credit |
|---|---|---|
| Money paid to branch for job work | Branch holding ledger | Cash or bank |
| Job expense approved (built) | Work in Process | Branch holding ledger |
| Salary, rent, office expense | Expense | Cash, bank or payable |

- [ ] 7.1 Payment entry for branch and employee job money, with settlement
- [ ] 7.2 Payment voucher for office and supplier payments

**Done when:** branch cash matches the cash count.

---

## Step 8: Data clean-up and bulk posting

| To fix | Count |
|---|---|
| Bills without line detail | 758 |
| Bills with a negative line | 220 |
| Bills with zero amount | 68 |
| Jobs with expense but no bill | 433 |
| Jobs where cost is higher than the bill | 306 |

- [ ] 8.1 Correct or explain each item above
- [ ] 8.2 Bulk posting with preview and error list, safe to run again
- [ ] 8.3 Post all documents from the cut-over date. From 1 July 2026 there are 2,815 bills and 17,186 approved job expenses

**Done when:** no unexplained unposted document remains.

---

## Step 9: Trial Balance tie-out

| Ledger | Must equal |
|---|---|
| Customer receivable | Unpaid bills and opening dues |
| Customer advance | Unused advance |
| Work in Process | Cost of unbilled jobs |
| Cash and bank | Cash count and bank statements |

- [ ] 9.1 Tie-out report for the table above
- [ ] 9.2 Branch filter, Excel and PDF export, and drill-down to voucher

**Done when:** every line agrees and the accountant accepts the Trial Balance.

---

## Step 10: Period close and Balance Sheet

- [ ] 10.1 Bank reconciliation and month lock
- [ ] 10.2 Depreciation, accruals and tax provision
- [ ] 10.3 Year-end close of profit into retained earnings
- [ ] 10.4 Balance Sheet with previous period, in the auditor's format

**Done when:** the month is locked and the Balance Sheet agrees with its schedules.

---

## Customer test for the focus steps

| Step | Customer owes | Advance held |
|---|---|---|
| Opening balance | 50,000 | 80,000 |
| New bill 100,000 | 150,000 | 80,000 |
| Advance adjusted 60,000 | 90,000 | 20,000 |
| Collected by bank 90,000 | 0 | 20,000 |
| Refund 20,000 | 0 | 0 |

Sample figures.

---

## Decisions needed

| Question | Recommended |
|---|---|
| Is the whole bill income, or only service charges? | Service charges only |
| Cut-over date? | Start of the current financial year |
| 969 opening advances: opening balance or real bank account? | Opening balance |
| Who approves a refund? | Accounts head |
| Transfer in one step or two? | Two, with Fund in transit |
