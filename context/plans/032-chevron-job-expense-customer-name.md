# 032 — Customer name in the Job Expense list and view

Status: Implemented and verified 2026-12-08
Date: 2026-12-08
Module: Chevron
Related: `016-chevron-job-expense-approve-draft.md`, `010-accounting-job-expense-wip-voucher.md`

## 1. Goal

Show the customer of the job in two places:

1. The Job Expenses list.
2. The Job Expense view page.

## 2. Where the name comes from

Use `chevron_jobs.party_name`, through `ChevronJobExpense::job()` (`job_id`). No migration and no new column on the expense.

- The job list, job view, job print, bill list and bill view already show this field.
- Local data, 28,573 expenses: every expense has a job, and every one of those jobs has a `party_name`. 68 of them belong to a job without a `customer_id`.
- 2,699 expenses have a `party_name` spelled differently from the customer record (`HEALTHCARE PHARMACEUTICALS LTD.` against `HEALTH CARE PHARMACEUTICALS LTD.`). The customer record name would disagree with the job screens.

## 3. List page

A **Customer** column directly after **Job No**. The table goes from 15 to 16 columns.

### `app/Http/Controllers/Chevron/JobExpenseController.php`, `index()`

Add `job:id,party_name` to `with()`, so the page does not run one query per row:

```php
$query = ChevronJobExpense::with(['employee', 'job:id,party_name', 'postedVouchers:id,source_id,source_type,voucher_no'])
```

Add the column and its filter:

```php
->addColumn('customer_name', fn ($r) => $r->job?->party_name ?: '—')
->filterColumn('customer_name', fn (Builder $builder, string $keyword) => $builder->whereHas('job', fn (Builder $job) => $job->where('party_name', 'like', "%{$keyword}%")))
```

- The filter serves both the column search box and the table's global search.
- Do not add `customer_name` to `rawColumns`. DataTables then escapes the name.

### `resources/views/chevron/cnf/job-expenses/index.blade.php`

- First header row: `<th>Customer</th>` after `<th>Job No</th>`.
- Second header row, same position: a search input like its neighbours, plus `aria-label="Search customer"`.
- Column definition after `job_no`:

```js
{
    data: 'customer_name',
    name: 'customer_name',
    orderable: false,
    className: 'je-customer'
},
```

- Style, so a long name wraps and the table does not grow wider than needed:

```css
#expTable td.je-customer {
    white-space: normal;
    min-width: 16rem;
    max-width: 16rem;
}
```

UI decisions:

- Wrap, not cut with an ellipsis. The full name stays readable without hover. The column is 16rem wide: at 11rem nearly every row took two lines in the browser check, at 16rem only the longest names do (up to 44 characters).
- Not sortable. An added DataTables column cannot be sorted without extra code, so no sort arrow is shown.
- CSV, Excel, PDF and Print include the new column with no extra code.

## 4. View page

### `JobExpenseController::show()`

Add `job:id,party_name` to the `load()` list.

### `resources/views/chevron/cnf/job-expenses/show.blade.php`

Add directly after the **Job No** block:

```blade
<div class="col-sm-6">
    <dt class="je-label">Customer</dt>
    <dd class="je-value">{{ $expense->job?->party_name ?: '—' }}</dd>
</div>
```

The summary grid then reads:

| Row | Fields |
|---|---|
| 1 | Job No, Customer |
| 2 | Employee, Date, Branch |
| 3 | B/E No, B/L No, Invoice No |
| 4 | Invoice Value (USD) |

No other field changes. `.je-value` already wraps long text. A view-only expense of another branch shows the customer too.

## 5. Tests

Existing test schemas to update:

- `JobExpenseListColumnOrderTest`: 16 header cells in both rows, and Customer directly after Job No.
- `JobExpenseApprovalTest::expenseTables()`: create `chevron_jobs` (`id`, `job_no`, `party_name`, timestamps) with job `10`. The test has no such table today.
- `JobExpenseVoucherTest::expenseTables()`: add `party_name` to its `chevron_jobs` table. `VoucherViewModalTest` does not load the job, so it needs no change.

New cases in `JobExpenseApprovalTest`, which already has the list and view helpers:

- A list row carries the job's customer name.
- The customer column search and the global search find the expense by customer name, and leave out other customers.
- The view page shows the name.
- A name containing `&` and `<` is escaped in the list and on the view page.
- A job without a name shows `—`.

Run:

```bash
php artisan test --compact tests/Feature/Chevron/JobExpenseListColumnOrderTest.php tests/Feature/Chevron/JobExpenseApprovalTest.php tests/Feature/Accounting/JobExpenseVoucherTest.php tests/Feature/Chevron/VoucherViewModalTest.php
vendor/bin/pint --dirty --format agent
```

## 6. Not in this change

The approve dialog, the entry and edit form, the post voucher dialog, the voucher view popup and the reports stay as they are.

## 7. Review of the code around this change

These exist today. They are not part of this plan.

- `JobExpenseController.php:L40`: 🟡 risk: `->latest()` is applied before the DataTables order, so a header click only breaks ties on `created_at`. Apply `latest()` only when the request has no `order`.
- `JobExpenseController.php:L109,L205`: 🟡 risk: `job_no` is saved as the browser sends it and `job_id` is only `required`, so the two can disagree. The new Customer follows `job_id`. Read `job_no` from the job found by `job_id`. Local data has no mismatch today.
- `index.blade.php:L235`: 🔵 nit: Employee shows a sort arrow that does nothing. Set `orderable: false` or add `orderColumn`.
- `index.blade.php:L144-155`: 🔵 nit: apart from Customer, the search boxes have a placeholder but no accessible label. Add `aria-label`.
- `JobExpenseController.php:L316-328`: ❓ q: the job search matches the customer name but the result shows only the job number. Should the entry form show the customer too?

## Progress checklist

- [x] List: eager load, `customer_name` column and filter
- [x] List: header, search box, column definition and wrap style
- [x] View: load the job and show Customer
- [x] Tests updated and new cases passing
- [x] Pint run
- [x] Browser check: list (column search, global search, long name, export) and view page
