# 073 — Chevron: job page header on the job expense and bill pages

Status: Built and tested 2026-12-26; browser check open.
Date: 2026-12-26
Module: Chevron
Related: `072-chevron-change-job-expense-bill-number.md`

## 1. What is wanted

The header bar of the job edit and view pages on the job expense and bill edit and view pages.

```
[icon] Edit Bill — 0015/RPLC/CTG/2026  [0015/RPLC/CTG/2026]  [Change No]        [Back to List]
[icon] Bill — 0015/RPLC/CTG/2026  [Active]                    [Print] [Edit] [Post voucher] [Back]
```

## 2. Pattern

| Part | Edit page | View page |
|------|-----------|-----------|
| Left | Icon, "Edit … — number", number badge, **Change No** | Icon, "… — number", status badge |
| Right | **Back to List** | Actions as now, **Back** last |

- The new-entry pages are the same files, so they get the bar too, with the titles they have now.
- The buttons, their permissions and the pages below the bar do not change. The job pages do not change.

## 3. Build

### Phase 1 — Pages

- [x] 1.1 Shared style `resources/views/chevron/cnf/_page-hdr-styles.blade.php`.
- [x] 1.2 `job-expenses/create.blade.php`: bar instead of the green top bar.
- [x] 1.3 `job-expenses/show.blade.php`.
- [x] 1.4 `bills/create.blade.php`; remove the unused `page-header-top` style.
- [x] 1.5 `bills/show.blade.php`.

### Phase 2 — Verify

- [x] 2.1 Page test for view and edit, in `BillVoucherTest` and `JobExpenseVoucherTest`.
- [ ] 2.2 Check the pages in the browser.
