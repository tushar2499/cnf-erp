# Fund ledgers linked to the Excel chart

Status: In progress. The local database is done and cross-checked (2026-12-01, for the demo), with the defaults in section 7. Open: the questions in section 7 and the full database. Date: 2026-12-01. Module: Accounting (Chevron Lines).

Sections 2 to 5 describe the state and the plan before the run; sections 6 and 7 say what was done.

Related: [021-accounting-customer-ledgers-from-excel.md](021-accounting-customer-ledgers-from-excel.md) (the same work for customers; its method and lessons apply), [006-chevron-fund-ledgers.md](006-chevron-fund-ledgers.md) (how fund ledgers work).

Source of truth: `Chart of Accounts CHEV_NAS_FRIGHT.xlsx`, sheet `All_CHEV_COA`.

## 1. Goal

- Every cash, bank and contra ledger of the Excel exists in the system with the same code and name.
- Every Chevron fund account is linked to its own ledger and its contra ledger.
- A cross-check report the user can read, as for customers.

**Database only.** No application code is added or changed.

## 2. State of the local database (checked 2026-12-01)

| Excel group | Excel rows | In the system |
|---|---|---|
| `010201` Cash at Office | 4 | 4 ledgers, same names, none linked to a fund account |
| `010202` Cash At Bank | 14 | 14 ledgers, 13 with the same name, none linked; plus `0102020015` for account `12345678` |
| `060101` Contra Assets | 24 | none of the Excel rows; only `0601010001` for account `12345678` |

- Fund accounts (`chevron_accounts`): **one**, `12345678` Dutch Bangla Bank. It is on 4 money receipt payment rows.
- Fund ledger heads are saved: cash `010201`, bank `010202`, contra `060101`.
- Voucher lines and posting rules on these ledgers: none.

## 3. Problems to solve

1. **Code clash:** the system's `0601010001` is the contra of `12345678`; in the Excel it is the contra of Mercantile `1111-001336-301`.
2. **Contra rows were never loaded.** The chart import skips master `06`.
3. **Name differs:** `0102020012` lacks the account number `0806002002189` that the Excel has. The chart import drops a long number at the start of a name.
4. **No fund accounts** exist for the Excel's banks and cash boxes, so there is nothing to link them to.
5. **Pairs do not match inside the Excel:** contra `0601010021` and `0601012015` to `0601012020` have no bank ledger in `010202`; there are 4 cash ledgers and 2 cash contra rows (`0601012001`, `0601012002`); `0601012050` is an adjustment row, not a bank.
6. **Other owners:** the same groups hold accounts of Nas Trading, NAS Freights and individuals. Fund ledgers in the system are for Chevron Lines only.

## 4. Questions for the user

1. Which Excel bank rows are Chevron Lines accounts that must be set up as fund accounts?
2. Is `12345678` a test account? Which account should its 4 receipt payment rows use?
3. Should the banks that appear only in contra get a bank ledger in `010202`?
4. Which contra row belongs to which cash ledger?
5. A fund account needs an account number. What number should each cash box have?

## 5. Steps

1. Cross-check on the full database, without changing anything: Excel ledgers against system ledgers, Excel banks against fund accounts, existing links, and entries or rules on any of these ledgers.
2. The user answers section 4.
3. Back up, then dry run, in one transaction:
   - Correct names that differ from the Excel.
   - Move the contra ledger of `12345678` to a code after the Excel codes if that account stays, then create the contra ledgers from the Excel.
   - Add the confirmed fund accounts without firing the account observer, so no serial ledger is made.
   - Link each account to its ledger (`acc_party_ledgers`: `party_type` `fund`, role `cash` or `bank`) and its contra ledger (`fund_contra`, role `contra`).
4. Apply only when the dry run passes.
5. Verify as in plan 021 section 9: every Excel row matches, no ledger is linked twice, receipts and their pages are unchanged apart from ledger code and name.
6. Report.

Safety rules: never delete a fund account that receipts use, or a ledger with entries; nothing is matched by guess; a fund account of another company is not linked to Chevron.

## 6. Progress checklist

Local database:

- [x] Backup: `storage/app/backups/cnf_erp-before-fund-fix-2026-12-01.sql`
- [x] Dry run, then applied. Record: `storage/app/backups/022-fund-fix-record-2026-12-01.json`
- [x] Verified: 26 fund accounts, each with its own and a contra ledger; Excel rows 4 of 4, 14 of 14, 24 of 24; only four fund tables differ from the backup; pages open; voucher messages unchanged
- [x] Cross-check report: `storage/app/022-fund-crosscheck/`
- [ ] Questions in section 7 answered

Full database:

- [x] Copy of the live data received (2026-12-01)
- [x] Applied and verified with `fix_funds.php` (in `storage/app/021-ledger-fix/`), same defaults; see plan 021 section 10
- [ ] Fixed data on the live server

`fix_funds.php` works from codes and account numbers, not database ids, but stops if one of its account numbers already exists.

## 7. Defaults used, to confirm

1. All fund accounts of the Excel were added and are active, including 12 that are not named Chevron (5 Nas Trading, 4 NAS Freights, 1 Abu Hanif, 2 Sorifa Khatun). Keep, deactivate or remove them?
2. `12345678` was kept, because 4 receipt payment rows use it. Its contra ledger moved from `0601010001` to `0601012051`. Is it a test account?
3. Seven banks are only under Contra Assets in the Excel. Each got a bank ledger with a new code, `0102020016` to `0102020022`. Add them to the Excel under Cash At Bank?
4. Contra `Cash_Head Office` went to Cash In Hand at Head Office and `Cash_Ctg Office` to Cash In Hand at Office CTG. The two advance cash accounts got new contra ledgers `0601012052` and `0601012053`. Right?
5. The cash account numbers `CASH-DHK`, `CASH-DHK-ADV`, `CASH-CTG`, `CASH-CTG-ADV` are placeholders.
6. `0601012050` (Adjustment for Multi Ledger Accounts) is a ledger with no fund account.
