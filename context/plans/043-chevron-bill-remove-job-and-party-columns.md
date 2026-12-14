# Chevron bill: remove `job_no`, `party_name` and `party_address`

Status: Implemented and verified (2026-12-14)
Date: 2026-12-14
Module: Chevron
Related: [040-chevron-bill-form-print-header-check.md](040-chevron-bill-form-print-header-check.md), [041-chevron-bill-subtotal-entry-and-statement-import.md](041-chevron-bill-subtotal-entry-and-statement-import.md), [042-chevron-job-expense-list-totals.md](042-chevron-job-expense-list-totals.md)

## 1. What is asked

`chevron_bills` keeps its own `job_no`, `party_name` and `party_address`. Remove the three columns and read the values from the linked records.

Where a customer has no address, first store the address from that customer's bills on the customer, so it is not lost. Both steps are migrations.

## 2. Why they were stored

A bill was built as a saved copy of its job: the form copied the job number, party and address (with goods, L/C, B/E and the rest) into the bill, so a bill reprinted as it was made. Old imported bills could also carry a job number with no job link. The price is the same fact in two places, which can drift apart.

The other copied fields (goods, L/C, B/E, invoice, B/L) stay as they are. They were not asked about.

## 3. Local data (4,003 bills)

| Check | Bills |
|---|---|
| Without a job | 0 |
| Without a customer | 0 |
| `job_no` differs from the job's | 0 |
| `party_name` differs from the customer's name | 0 |
| `party_name` differs from the job's party name | 465 |
| `party_address` differs from the customer's address | 0 |
| `party_address` differs from the job's address | 3,942 |

So the name and address come from the **customer**, not from the job.

## 4. Decisions

| # | Decision |
|---|---|
| D1 | Job number: from the bill's job. |
| D2 | Party name: the bill's customer. A bill with no customer takes the job's party name. |
| D3 | Address: the bill's customer. When the customer has none, or the bill has no customer, the job's address, only if the job is for the same party. |
| D4 | A customer with an empty address takes the address of that customer's newest bill that has one (bill date, then id). A filled customer address is never changed. |
| D5 | Saved bills follow the records: a renamed or moved customer changes what old bills show and reprint. Narrations already posted to accounting do not change. |
| D6 | A bill now requires a job (`job_id`). The form already marks Job No as required. |
| D7 | The removing migration stops before dropping anything, and names the bills, when a bill holds a job number, party name or address that its job and customer do not give. A blank value on the bill does not count. There were none locally. |
| D8 | The bill number's customer code changes when the customer changes, or, for a bill with no customer, when the job changes. |

## 5. Review findings this plan must cover

- `BillController::print()` loads `customer:id,bill_format`. Name and address would come out empty. Load them.
- The Bills list searches and sorts `job_no` and `party_name` in `chevron_bills`. Both need the related tables.
- View `chevron_job_bill_view` reads two of the columns. Recreate it before the columns are dropped.
- The print header check reads the party from the job for a new bill, while the print would show the customer. Use the same rule for both.
- `CnfJobController` finds a job's bills by `job_id` or `job_no`. Use `job_id`.
- The statement import matches billed jobs by `job_id` or `job_no`. Use `job_id`.
- Screens that list many bills must load job and customer together, not one query per row.

## 6. Screen

No screen changes its layout. In the print header block, a missing Party Name or Address names where to fill it: the customer form, or the job form when there is no customer.

## Progress checklist

### Phase 1: Migrations
- [x] 1.1 Fill an empty customer address from the bills (D4)
- [x] 1.2 Recreate `chevron_job_bill_view`, stop when a bill value would be lost (D7), drop the three columns; `down()` puts them back from the job and customer

### Phase 2: Model and writing
- [x] 2.1 `ChevronBill`: three read-only values (D1 to D3), removed from `fillable`
- [x] 2.2 `BillController` store and update, `StoreBillRequest` (D6, D8)
- [x] 2.3 Statement import stops writing and reading the columns

### Phase 3: Reading
- [x] 3.1 Bills list: search and sort on Job No and Party Name
- [x] 3.2 Print header check and bill form
- [x] 3.3 Prints, show page, dashboard, money receipts, advance statement
- [x] 3.4 Accounting sources, ledger report job numbers, job delete check

### Phase 4: Tests and checks
- [x] 4.1 Test schemas lose the three columns, tests follow
- [x] 4.2 New tests: both migrations, the values, list search and sort
- [x] 4.3 Migrations run on the local database, values compared before and after
- [x] 4.4 `vendor/bin/pint --dirty`

Verified: Chevron, Accounting, Audit and ActivityLog tests give 1,406 passed and the same 14 failures as before the change. On the local database, job number, party name and address are identical for all 4,003 bills before and after.
