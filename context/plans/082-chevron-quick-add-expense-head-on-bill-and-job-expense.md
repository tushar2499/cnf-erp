# 082 — Chevron: quick add an expense head from the bill and job expense forms

Status: In progress. Code and tests done 2026-12-27; browser check open
Date: 2026-12-27
Module: Chevron
Related: `059-nas-freights-quick-add-lookups-and-sea-bl-no.md` (same idea on NAS Freights)

## 1. What is wanted

- The head dropdown on the **bill** form and the **job expense** form gets "+ Add new expense head…", as the
  description dropdown of the export booking bill has.
- Only the quick add. No button that switches the field to typed text.
- No expense head permission. Bill or job expense permission is enough.
- Added from a job expense: a **Job** head. Added from a bill: a **Bill** head.

## 2. Facts (local database, 2026-12-27)

- A head must have a category (`expense_category_id` is required).
- 12 active bill categories, 624 active job categories, so the category field must be searchable.
- "General" covers bill and job and holds 1,258 of 3,079 heads.
- `type` is required. The imports save new heads as `External`.

## 3. Decisions

| # | Decision |
|---|---|
| D1 | Bill form needs `cnf.bill.create` or `cnf.bill.edit`. Job expense form needs `cnf.job-expense.create` or `cnf.job-expense.edit`. No `cnf.expense-head.*`. |
| D2 | The route sets the flags, never the request. Bill: `is_bill` on, `is_job` off. Job expense: `is_job` on, `is_bill` off. |
| D3 | The popup has three fields: Category, Expense Head name and Default Amount (optional). Category lists the active categories of that side. It starts on the row's category (bill), else "General". The name starts with the text searched. |
| D4 | A new head is saved as `External`, active, with the typed default amount (or none), no employees, not Customs Duty, not Less E-Payment. |
| D5 | Same name already in that category (ignoring case and end spaces): no second head. This side's flag is turned on and that head is used. The other flag stays. |
| D6 | If that head is inactive, refuse: "This expense head is inactive." |

## 4. Changes

**Service** `app/Services/Chevron/QuickExpenseHead.php`: find or create (D4, D5, D6) in a transaction and write the
`CHEVRON_EXPENSE_HEAD` activity log (create, or update when a flag is turned on). Both controllers use it.

**Controllers**: `quickStoreExpenseHead()` in `BillController` and `JobExpenseController`. It returns
`{id, name, category_id, amount, message}`.

**Requests**: `Bill/QuickStoreExpenseHeadRequest`, `JobExpense/QuickStoreExpenseHeadRequest` (D1).
`name`: required, string, max 255. `expense_category_id`: required, an active category with `is_bill` (bill) or
`is_job` (job expense).

**Routes** (`routes/chevron.php`):

- `POST cnf/bills/quick-expense-head` → `chevron.cnf.bills.expense-head.quick-store`
- `POST cnf/job-expenses/quick-expense-head` → `chevron.cnf.job-expenses.expense-head.quick-store`

**Shared partial** `resources/views/chevron/cnf/_quick-expense-head.blade.php`: the popup (each field with a
placeholder) and the dropdown behaviour:

- The "Add new" option is first. While searching it moves to the end (Select2 `sorter`), so Enter still picks a
  matching head.
- Picking it is stopped at `select2:selecting`, so it is never a selected or submitted value.
- A validation error shows under its field and the popup stays open.

**Bill form** (`bills/_scripts.blade.php`, `bills/create.blade.php`):

- `initRowSelects()` and `filterHeads()` keep the "Add new" option (`filterHeads()` rebuilds the list).
- After save: add the head to `allHeads`, `allExpenseHeads`, the row template and the matching rows. Select the
  category and head in the current row.
- The popup uses the bill categories the form already has.

**Job expense form** (`job-expenses/create.blade.php`):

- `initExpenseHeadSelect()` adds the "Add new" option.
- After save: add the head to every row and the row template. Select it in the current row.
- `create()` and `edit()` pass the active job categories.

## 5. Phases

### Phase 1 — Save

- [x] 1.1 Service `QuickExpenseHead`
- [x] 1.2 Two form requests
- [x] 1.3 Two controller methods and two routes

### Phase 2 — Forms

- [x] 2.1 Shared popup partial
- [x] 2.2 Bill form: create and edit
- [x] 2.3 Job expense form: create and edit

### Phase 3 — Verify

- [x] 3.1 `tests/Feature/Chevron/QuickExpenseHeadTest.php`: flags per route; allowed with only bill or only job
      expense permission; 403 without it; category of the wrong side refused; same name reused and flag turned on;
      inactive head refused; new head accepted by the bill save and the job expense save
- [x] 3.2 Run that file, `BillEntryFormTest.php`, `BillControllerTest.php` and the job expense tests
- [x] 3.3 `vendor/bin/pint --dirty --format agent`
- [ ] 3.4 Browser check on both forms
