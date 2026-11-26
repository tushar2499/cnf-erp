# Ledger report: show where the voucher entries are

Status: In progress. Code and tests are done on the default decisions in section 6. Open: browser check, and confirm the date of EXP024681.
Date: 2026-11-25
Module: Accounting / Reports

Related: [010-accounting-job-expense-wip-voucher.md](010-accounting-job-expense-wip-voucher.md) (voucher date is the expense date, decision 5)

## 1. Problem

A posted voucher has an entry on a ledger, but the entry is not listed in the Ledger report.

## 2. Cause

The report defaults to the current month (1st of the month to today). An entry outside that period is not listed.

Local data, 2026-11-25:

| Voucher | Date | Ledger | Default period (01-11 to 25-11) |
|---|---|---|---|
| JV-2026-00002 (job expense EXP024681) | 25-01-2026 | `0102100010` Job In Work in Process | No rows. 5,300.00 Dr is inside the opening balance |
| JV-2026-00002 | 25-01-2026 | `0102100014` Parking, Head Office | No rows. 5,300.00 Cr is inside the opening balance |
| RV-2026-00001 | 25-11-2026 | `0102010006`, `0201060345` | Listed |
| JV-2026-00001 | 16-11-2026 | Land, Micro Bus | Listed |

With `from` = 01-01-2026 both JV-2026-00002 rows are listed. Posting is correct. The report query is correct. The page does not say that entries exist outside the period.

An entry dated after `to` is worse: it is not listed and not in any balance.

## 3. Findings

- `ReportController.php:L99-100`: 🔴 bug: default period hides entries and the page gives no hint. Show a notice and a link to the full range.
- `ledger.blade.php:L68`: 🟡 risk: no rows renders a bare table with 0.00 totals. Add a "No entries in this period" row.
- `AccountController.php:L197`: 🟡 risk: the account picker shows only code and name. "RENATA PLC." exists at `0102040345` and `0201060345` (RV-2026-00001 is only on the second), and "Cash in hand" exists twice. Add the parent group name.
- `AccountController.php:L188`: 🟡 risk: the picker hides inactive ledgers, so their history cannot be opened. Include them for the report.

## 4. Changes

### 4.1 Entries outside the period

- `ReportService`: new method `outsidePeriod()` returns the count, first date and last date of posted entries before `from` and after `to`. It uses the same account, company and party filters as `ledger()`; move that filter into one private method so both share it.
- `ReportController@ledger`: pass the result to the view.

### 4.2 Page (`ledger.blade.php`)

| State | What the user sees |
|---|---|
| No rows, entries exist outside the period | Warning above the table: count, dates, and a **Show all entries** button |
| Rows exist, older entries exist | One small info line: older entries are in the opening balance, with the same link |
| Entries dated after `to` exist | Warning: they are not listed and not in the balance |
| No rows in the period | Table row "No entries in this period" |
| Nothing outside the period | No notice |

Since 4.5, the list without an account shows a notice only when it has nothing to list. A chosen account follows the table above.

- **Show all entries** keeps company, account and party, and widens `from` and `to` to cover every entry.
- Each notice has an icon and text (not colour alone), `role="status"`, and `no-print`.
- Existing Bootstrap 5 alert and button classes. No new CSS or JS library.

### 4.3 Account picker (report only)

- `LedgerOptionsAccountRequest`: new optional boolean `report`.
- `AccountController@ledgers`: with `report=1`, include inactive ledgers and label each option `code – name (parent group)`, plus `[inactive]`. Without it, nothing changes, so voucher entry and mapping pickers behave as before.
- `ledger.blade.php`: send `report: 1` and use the same label for the selected option.

### 4.4 Account is optional (added 2026-11-25)

Requested after the first build: From date and To date are the only required filters.

| Filter | Before | After |
|---|---|---|
| From, To | Prefilled | Prefilled and marked required |
| Account | Required: nothing is shown without it | Optional, with a clear button. Blank means all accounts |
| Company, Party type, Party | Optional | Unchanged |

- The report shows on first load. The "Select an account" message is removed.
- `outsidePeriod()` also works without an account. Its text for older entries is "not listed".
- What the page lists without an account is defined in 4.5.

### 4.5 One list of entries, today by default (added 2026-11-25, final layout 2026-11-26)

Two earlier layouts were rejected: a separate table per ledger showed too much, and one total line per ledger removed the entries. The user then gave the columns.

- From and To default to **today** on the Ledger report only. Other reports keep their defaults.
- Without an account, the page is one table: SL, Date, Voucher Type, Code, Account, Narration, Particulars, Debit, Credit.
- One row per voucher line, voucher by voucher: by date, with each voucher's lines together in the order the voucher page shows them (changed 2026-11-26; code order split the vouchers).
- No opening balance, running balance, party column, ledger heading rows or per-ledger totals. The last row is the total debit and total credit.
- The voucher number is not a column; the Voucher Type text opens the voucher. The Account name opens that ledger for the same company, period and party.
- A chosen account keeps its statement with opening and running balance (`_ledger-table.blade.php`).
- `ReportService`: `entries()` builds the list.
- No pagination: a long period over all accounts makes a large page.
- The chosen party's name is looked up in the controller.

## 5. Not changed

- Voucher dates and posted data.
- The default period of the other reports.
- Party type alone does not filter; a party must also be picked.
- Cash book and day book.
- The account picker needs the `admin.accounting.coa.list` permission, so a user with only the ledger report permission cannot search accounts. This is a separate fix.

## 6. Decisions (recommended default first)

1. **Default period:** superseded by 4.5. The Ledger report now defaults to today (it was the current month).
2. **Account picker (4.3):** include it. The alternative is the notice only.
3. **Order (4.5):** voucher by voucher in date order, as the user asked with the voucher page as reference.
4. **Chosen account (4.5):** keeps the statement with balances. The alternative uses the same columns as the full list, without opening balance.

**To check by the user:** is 25-01-2026 the correct date of EXP024681? If not, cancel JV-2026-00002, correct the expense date and post again. This plan does not change data.

## 7. Tests

Add to `tests/Feature/Accounting/VoucherAndReportTest.php`:

- `outsidePeriod()` counts entries before and after, ignores cancelled vouchers, and follows the company and party filters.
- The ledger page shows the notice and the full-range link when entries are outside the period, and no notice otherwise.
- A period without rows shows "No entries in this period".
- The picker with `report=1` returns an inactive ledger with its parent group; without it, the result is unchanged.
- `entries()` returns one row per voucher line in date and voucher order with total debit and credit, ignores cancelled vouchers, and follows the party filter.
- The page without an account defaults to today, has the nine columns in order and one total row, no opening or balance, links each voucher and ledger, keeps the chosen party, and shows the empty message and full-range link when the period has no entries.

Then run `php artisan test --compact tests/Feature/Accounting/VoucherAndReportTest.php` and `vendor/bin/pint --dirty --format agent`.

## Progress checklist

- [x] Cause found and reproduced on local data
- [x] `outsidePeriod()` and controller
- [x] Notices and empty row on the ledger page (`_outside-period.blade.php`)
- [x] Report account picker labels and inactive ledgers
- [x] Account optional, From and To required (4.4)
- [x] One list with the requested columns and total row only, From and To default to today (4.5)
- [x] Tests pass and Pint run (`tests/Feature/Accounting`: 373 passed on 2026-11-25)
- [ ] Browser check
