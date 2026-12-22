# 056. Bank and cash statement upload

Status: Built, automated tests pass. Task 3.8 is open: the screens were checked with mocked server replies, not on the local database.
Date: 2026-12-21
Module: Accounting (admin panel), Chevron Lines

Related: [006](006-chevron-fund-ledgers.md), [011](011-accounting-ledger-report-entries.md), [054](054-accounting-development-complete-by-15-january.md), [057](057-accounting-statement-draft-and-ledger-pick.md)

Superseded in part by [057](057-accounting-statement-draft-and-ledger-pick.md): the preview and post flow (sections 2, 4.4, 4.8, 5.3 and 5.4). The upload is parked in draft tables, ledgers are picked on screen, and vouchers are previewed only after a check. The file reader, voucher rules, undo and the Ledger screen stay as here.

Source file: `Demo Bank Info.xlsx`, sheet "MBL Bank CHEVRON". Ledger and fund checks were made on the local database.

## 1. Goal

The user selects a Chevron fund and the Excel statement of that fund. The screen shows what is in the file and what will be posted. **Vouchers and ledger entries are created only after the user confirms.**

Each line becomes one voucher. The Ledger, Trial Balance and other report screens then show it, because they already read voucher lines. No separate ledger table is needed.

**All lines post, or none.**

## 2. Best way: preview first, post on confirm

| Stage | What happens | What is saved |
|---|---|---|
| Preview | The server reads and checks the file and shows the result | No voucher, no ledger entry, no upload record |
| Confirm | The user ticks a box, clicks **Post N vouchers** and confirms in a dialog | Nothing yet |
| Post | The server checks the file again and creates everything in one transaction | Upload record, vouchers, voucher lines |

Why this way:

- Nothing reaches the books until a person has seen the lines and agreed.
- The server enforces it, not only the screen. A post without a preview is refused.
- It is the same two-step pattern as the Chart of Accounts import in this project.

Not chosen:

- **Direct upload.** Nothing is checked by a person before it is in the books.
- **Saving the preview as a draft.** It needs two more tables and a clean-up of old drafts. Add it only if a second person must approve a preview later.

## 3. Steps

1. Take the Excel workbook. It may hold several accounts one below another: only the selected fund's rows are read, so choose the same file once for each fund.
2. Create any missing ledger in Chart of Accounts.
3. Open **Accounts › Statement Upload**.
4. Select the Chevron fund, choose the Excel file and click **Preview**.
5. Read the preview. If there are problems, correct the file or the chart and preview again.
6. Tick **I have checked this preview**, click **Post N vouchers** and confirm in the dialog.
7. Open the fund's ledger and compare the closing balance with the statement.
8. If the file was wrong, click **Undo** on that upload.

## 4. The file and the rules

### 4.1 File columns

The headers are the ones in your sheet. Columns are found by header name, not by position.

| Column | Needed | Use |
|---|---|---|
| Date | Yes | Voucher date |
| Details | Yes | Voucher narration |
| Chart_of_Accounts | Yes | `code_name` of the chart head |
| Ledger | Yes | `code_name` of the ledger on the other side |
| Debit | One of the two | **Money out** |
| Credit | One of the two | **Money in** |
| Balance | Yes | Running balance, used for the check |
| SL., Particulars, Voucher_No., Deprtment, Remarks | No | Not read |

- The file is `.xlsx`, up to 10 MB. The first sheet is read.
- One account, or several accounts one below another, each with a title above its header row that names its account number. A repeated header without another number continues the account. The account is found by that number, else by the contra ledger of the fund.
- The file must hold **every** transaction of each date of an account. Rows under the last transaction (totals, titles) are not lines.
- A row with no amount (the "Opening Balance" row) makes no voucher.
- The opening balance is the first row's Balance, minus its Credit, plus its Debit.
- Formula cells are read as the values saved in the file. The balance formulas of your file give 0 if they are calculated again outside Excel.
- An amount typed as text is read as a number. Amounts are compared to two decimals.

### 4.2 The fund

- The list holds the active Chevron funds of type Cash or Bank.
- The bank or cash ledger and the contra ledger come from the fund's ledger links (`acc_party_ledgers`). The file never names the fund's own ledger.
- A fund without a bank or cash ledger cannot be used. The screen says so.
- The vouchers belong to Chevron Lines (see D8).

### 4.3 Voucher rules

| Line | Voucher | Debit | Credit |
|---|---|---|---|
| Money in, ledger not under 060101 | Received | The fund's ledger | The ledger in the file |
| Money out, ledger not under 060101 | Payment | The ledger in the file | The fund's ledger |
| Money in, ledger under 060101 | Contra | The fund's ledger | The contra ledger in the file |
| Money out, ledger under 060101 | Contra | The contra ledger in the file | The fund's ledger |

The chart head on a report always comes from the ledger's parent in Chart of Accounts.

### 4.4 Problems that reject the whole file

- The file has no transaction line.
- Chart_of_Accounts or Ledger is empty on a line with an amount.
- The ledger code is not in Chart of Accounts, is a group, or is inactive.
- The ledger name is not the same as in Chart of Accounts (capital letters, spaces and punctuation ignored).
- The ledger is the selected fund's own bank or cash ledger.
- A line uses the contra ledger of another fund. The file belongs to another account.
- A line has both Debit and Credit, or neither but a changed balance.
- A line is dated after today.
- A running balance does not follow from the line before.
- A balance formula has no saved value. Open and save the file in Excel.
- The ERP balance before the first date is not the file's opening balance.
- The ERP balance after posting would not be the file's closing balance.
- The fund's ledger already has vouchers of another company.
- The file holds several accounts and none of them is the selected fund.

### 4.5 Warnings that do not block

- The chart head in the file is not the ledger's parent. The ERP parent is used.
- A customer ledger has no linked customer. The line posts without a party.

### 4.6 Customer lines

When the ledger is linked to a party of Chevron Lines (`acc_party_ledgers`), the voucher line carries the party, as a manual voucher does.

### 4.7 Uploading the same lines again

A line is known by the fund, date, money in or out, amount, narration and balance. A known line is skipped and counted. So a daily file followed by a monthly file posts each line once. If every line is known, the preview says so and there is nothing to post.

### 4.8 Confirmation rules

1. Preview creates no voucher, ledger entry or upload record.
2. Preview gives a one-time key that holds the user, the fund, a fingerprint of the file, the ERP balance, the line count and the totals. It expires after 30 minutes.
3. Post needs the key, the same file and the ticked box.
4. Post reads and checks the file again. If the file, the fund or the ERP balance has changed, nothing posts and the screen says to preview again.
5. A key works once. A second click or a page refresh cannot post again. Only one upload of a fund can post at a time.
6. All vouchers are created in one transaction. One error cancels all of them.

## 5. Screens

### 5.1 Place

Admin panel, **Accounts** menu, item **Statement Upload**, after Vouchers.

### 5.2 Step 1: select

```
Accounts › Statement Upload                                          [ Download sample ]

(1) Select file     (2) Preview     (3) Confirm     (4) Posted
 ^^^^^^^^^^^^^^^

Chevron fund *                              Statement file *
[ Select cash or bank fund            v ]   [ Choose statement Excel file (.xlsx)     ]

Ledger 0102020001  ·  Contra 0601010001  ·  ERP balance 0.00      (after a fund is selected)

                                                                              [ Preview ]

Posted statements
Date    Fund    Period    Lines    Money in    Money out    Closing    By    Status    Action
No statement has been posted yet.
```

| Field | Shows | Rule | Message under the field |
|---|---|---|---|
| Chevron fund | Account number, holder, bank, type. Example: `1111-001336-301 · Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)` | Required, active, Cash or Bank, has a ledger | "Select a fund." or "This fund has no bank ledger. Set it first." |
| Statement file | "Choose statement Excel file (.xlsx)" | Required, `.xlsx`, up to 10 MB | "Choose an .xlsx file." |

### 5.3 Step 2: preview

```
(1) Select file  ✓     (2) Preview     (3) Confirm     (4) Posted
                       ^^^^^^^^^^^

1111-001336-301  ·  Chevron Lines (C&F) Ltd.  ·  Mercantile Bank PLC            [ Change file ]
Books of Chevron Lines  ·  27-10-2025 to 18-12-2025  ·  statement.xlsx

Lines 20          Received 7            Payment 9              Contra 4
Opening 0.00      Money in 7,050,000.00 Money out 6,355,635.00 Closing 694,365.00
ERP balance now 0.00     After posting 694,365.00     Difference from statement 0.00

[ Transactions 20 ]  [ Problems 0 ]  [ Ledger effect ]

Row  Date        Details                     Debit (Dr)          Credit (Cr)         Type           Amount       Balance
  9  27-10-2025  Cash Deposit MOUDUD AHMED…  Bank 336301         Contra 336301       Contra      20,000.00     20,000.00
 10  05-11-2025  Transfer Credit TRF TO CH…  Bank 336301         Loan MD             Received 1,000,000.00  1,020,000.00
 11  06-11-2025  VAT Debited CDC. 11110013…  Bank Charges        Bank 336301         Payment         75.00  1,019,925.00
 ...

[ ] I have checked this preview                              [ Cancel ]   [ Post 20 vouchers ]
```

On the screen each ledger shows its code and name. Voucher numbers are not shown here, because they are given at posting.

**Ledger effect** tab, showing what each ledger will receive (figures of the 20 lines):

```
Ledger                                  Balance now          Debit         Credit     Balance after
0102020001  Bank 336301                        0.00   7,050,000.00   6,355,635.00     694,365.00 Dr
0102070004  CTG Office Rent (advance)          0.00     909,000.00           0.00     909,000.00 Dr
0201010003  A4B Advertising                    0.00     450,000.00           0.00     450,000.00 Dr
0201010012  Bangladesh Brush                   0.00      36,000.00           0.00      36,000.00 Dr
0201080001  Loan MD                            0.00           0.00   4,900,000.00   4,900,000.00 Cr
0201080002  Loan Sorifa                        0.00   2,000,000.00   2,000,000.00           0.00
0502030049  Salaries                           0.00     260,000.00     130,000.00     130,000.00 Dr
0502040006  Bank Charges                       0.00         635.00           0.00         635.00 Dr
0601010001  Contra 336301                      0.00   2,700,000.00      20,000.00   2,680,000.00 Dr
Total                                                13,405,635.00  13,405,635.00
```

**When there are problems** (these 20 lines today):

```
!  2 lines cannot post: 2 ledgers are not in Chart of Accounts.   Rows 22, 25

[ Transactions 20 ]  [ Problems 2 ]  [ Ledger effect ]

Row  Date        Details                  Money out     Problem
 22  07-12-2025  Advertising For Busi…   450,000.00     x Ledger 0201010003 is not in Chart of Accounts
 25  15-12-2025  Bangladesh Brush…        36,000.00     x Ledger 0201010012 is not in Chart of Accounts

[ ] I have checked this preview  (off)                       [ Cancel ]   [ Post 20 vouchers ] (off)
Correct 2 lines, then preview again.
```

**When the file has no line:** "No transaction lines were found. The header row needs Date, Details, Chart_of_Accounts, Ledger, Debit, Credit and Balance." There is no Post button.

### 5.4 Step 3: confirm

```
Post 20 vouchers?

Fund         1111-001336-301 · Chevron Lines (C&F) Ltd.
Books        Chevron Lines
Period       27-10-2025 to 18-12-2025
Money in     7,050,000.00
Money out    6,355,635.00
Closing      694,365.00

This creates vouchers and ledger entries.

                                        [ Cancel ]   [ Yes, post 20 vouchers ]
```

**Cancel** is selected by default. While posting, the button shows "Posting…" and both buttons are off.

### 5.5 Step 4: posted

```
(1) ✓     (2) ✓     (3) ✓     (4) Posted

✓  20 vouchers posted. Closing balance 694,365.00 matches the statement.

[ Open ledger ]   [ Upload another file ]   [ Undo this upload ]
```

The upload then lists its vouchers. Each voucher number is a link:

| Voucher | Date | Type | Amount |
|---|---|---|--:|
| [CV-2025-00001](#voucher-cv-2025-00001) | 27-10-2025 | Contra | 20,000.00 |
| [RV-2025-00001](#voucher-rv-2025-00001) | 05-11-2025 | Received | 1,000,000.00 |
| [PV-2025-00001](#voucher-pv-2025-00001) | 06-11-2025 | Payment | 75.00 |
| [PV-2025-00002](#voucher-pv-2025-00002) | 06-11-2025 | Payment | 500.00 |
| [PV-2025-00003](#voucher-pv-2025-00003) | 09-11-2025 | Payment | 909,000.00 |
| [All 20 vouchers](#103-voucher-view) | | | |

**Undo** asks for a reason (example: "File of the wrong month") and a confirmation. It cancels all vouchers of the upload, and the same file can then be uploaded again. Only the newest upload of a fund can be undone, so that later balances stay right.

### 5.6 Ledger screen (existing screen, head and "Show both sides" added)

With the switch off, the ledger is one line per voucher, as today. With it on, each voucher also shows the other side:

```
Chevron Lines
Ledger: Cash At Bank › 0102020001 Bank 336301                                 [x] Show both sides
27-10-2025 to 18-12-2025

Date        Voucher        Entry (head › ledger)                                  Debit         Credit            Balance
            Opening balance                                                                                            0.00
27-10-2025  CV-2025-00001  Dr  Cash At Bank › Bank 336301                         20,000.00                      20,000.00 Dr
                           Cr  Contra Assets › Contra 336301                                     20,000.00
05-11-2025  RV-2025-00001  Dr  Cash At Bank › Bank 336301                      1,000,000.00                   1,020,000.00 Dr
                           Cr  Loan From Directors › Loan MD                                  1,000,000.00
06-11-2025  PV-2025-00001  Cr  Cash At Bank › Bank 336301                                            75.00    1,019,925.00 Dr
                           Dr  Financial Expense › Bank Charges                       75.00
...
            Total of this ledger                                          7,050,000.00   6,355,635.00      694,365.00 Dr
```

The other-side line is shown in grey and is not added to the total.

### 5.7 Voucher view (existing screen)

A voucher number, in the upload result or in the ledger, opens `/admin/accounting/vouchers/{id}`. Section 10.3 shows each voucher as that screen lays it out. In this file a voucher link jumps to it.

### 5.8 Form design rules

- Same page style as the other accounting screens: page header, cards, Bootstrap 5, Select2, SweetAlert2. A full page, not a popup window.
- Every field has a visible label, a `*` when required, and a placeholder that says what to pick.
- A field error is written under its field. File problems are counted at the top, and each one is also written on its row.
- Words and a mark, never colour alone.
- Money is right aligned with thousand separators. Wide tables scroll sideways inside their card.
- A button that cannot be used is off, and the reason is written beside it.
- Every wait shows a busy state.

### 5.9 Added beyond your request

| Added | Why |
|---|---|
| Ledger effect tab | Shows the ledger entries before they happen |
| Download sample | Every import screen of this project has one |
| Posted statements list and Undo | A wrong file must be found and reversed |
| "Show both sides" on the Ledger screen | You asked to see head and ledger of both sides |

## 6. Build

### 6.1 Data

One new table, `acc_statement_uploads`: company, fund, fund ledger, file name, file fingerprint, from date, to date, opening, closing, money in, money out, lines posted, lines skipped, status (posted or undone), created by, updated by, times.

Vouchers keep their tables. An uploaded voucher has `source_type` `bank.statement`, `source_id` the upload, `source_ref` `bankstmt:{account}:{hash of the line}`, `source_doc_no` the file name and sheet row, and `is_auto` true. The existing unique key on company and `source_ref` stops a double post. Cancel clears `source_ref`, so undone lines can be uploaded again.

### 6.2 Code

| Part | File |
|---|---|
| Read the file | `app/Services/Accounting/BankStatementReader.php`, with `StatementFileException` for a file that cannot be read |
| Check, post, undo | `app/Services/Accounting/BankStatementImporter.php` |
| Screen and actions | `app/Http/Controllers/Admin/Accounting/StatementUploadController.php` (index, preview, store, show, undo, sample) |
| Validation | `app/Http/Requests/Admin/Accounting/Statement/` (index, show, preview, post, undo) |
| Model and factory | `app/Models/Accounting/AccStatementUpload.php` |
| Views | `resources/views/admin/accounting/statement-uploads/` (index, show, _steps, _undo-script) |
| Routes | `routes/web.php`, inside the `accounting` group |
| Permissions | `admin.accounting.statement.list`, `.upload`, `.undo` in `PermissionSeeder` |
| Menu | `resources/views/admin/layouts/app.blade.php`: the item, the show condition of the section, the menu search list |
| Source label | `AccVoucher::LIST_SOURCE_LABELS` |
| Ledger head and "Show both sides" | `reports/ledger.blade.php`, `reports/_ledger-table.blade.php`, `ReportService::ledger` |
| Activity log | `ActivityLogService::logImport`, as the chart import does |

- **Reading:** read the saved values of formula cells (`getOldCalculatedValue`), as `BillStatementImportController` does.
- **Preview key:** kept in the cache for 30 minutes and removed when used. A lock per fund is held while posting.
- **Posting:** `VoucherService::create` for each line, in sheet order, inside one database transaction.
- **Large files:** the preview sends all lines and the browser table pages them. A full year of one fund is about 2,100 vouchers in one request, which task 4.5 times.

## 7. Phases

### Phase 1: Read and check the file

Saves nothing. Done when a preview of the 20 lines shows the 2 problem lines.

### Phase 2: Confirm, post and undo

Done when the 20 lines post only with a preview key, a second upload posts nothing, and undo returns the balance to zero.

### Phase 3: Screens

Done when the screens of section 5 work in the browser.

### Phase 4: Ledger view and final check

Done when the Ledger and Trial Balance screens show the figures of section 10.

## 8. Review findings

`app/Services/Accounting/MoneyReceiptVoucherService.php:L40`: 🔴 risk: a posted money receipt already debits the bank ledger. The same deposit in a statement would count twice. The closing check rejects the file; a deposit must be posted by one route only. Sheet row 43 already names a money receipt (`CHEVRON MR No. 252`).

`Demo Bank Info.xlsx:K9`: 🔴 risk: the balance is a table formula that gives 0 when the PHP library calculates it. Read the saved value.

`app/Services/Accounting/VoucherService.php:L23`: 🟡 risk: there is no period lock, so an upload can post into any month. Call the lock of plan 054 task 1.4 when it exists.

`app/Observers/ChevronAccountObserver.php:L57`: 🟡 risk: a fund is saved even when creating its ledger fails. The preview must block a fund without a ledger.

`app/Services/Accounting/ReportService.php:L425`: 🟡 risk: the ledger is ordered by date, then voucher id. Create vouchers in sheet order, else same-day balances differ from the statement. Dates in the current file never go backwards.

`app/Services/Accounting/ReportService.php:L440`: 🟡 risk: with no company selected the report mixes all companies. Compare a statement only with its company selected.

`resources/views/admin/layouts/app.blade.php:L152`: 🟡 risk: the Accounts menu shows only for four permissions. A user with only the statement permission would see no menu. Add it to the condition.

`resources/views/admin/accounting/reports/_ledger-table.blade.php:L26`: 🟡 risk: Particulars shows the other ledger without its chart head. Show head › ledger.

`app/Services/Accounting/VoucherService.php:L52`: 🔵 nit: one activity log entry per voucher, so a large file writes thousands. Keep it for audit and time a full file.

`app/Models/Chevron/ChevronAccount.php:L12`: ❓ q: a fund has no company. See D8.

`app/Services/Accounting/ReportService.php:L29`: ❓ q: the opening balance comes only from vouchers. See D1.

## 9. Decisions

The plan uses these defaults. Change any of them before its phase starts.

| # | Question | Default |
|---|---|---|
| D1 | Where history starts | The first line of each file, with opening 0. The opening balance load of plan 054 must then leave out the money already in these ledgers |
| D2 | A line has no ledger | Correct the Excel file. No picking on the screen |
| D3 | Column names | As in your sheet. A cash book with Debit and Credit the other way fails the balance check |
| D4 | Contra lines | The contra heads of your sheet |
| D5 | Second approval | None. The same user previews and confirms |
| D6 | Branch on the voucher | Empty until plan 054 task 3.4 |
| D7 | Scope | This is not in plan 054, whose scope freezes on 24 December. Add it before then |
| D8 | Company of the upload | Chevron Lines, for every Chevron fund. The fund list also holds NAS Freights, NAS Trading and personal accounts, and their statements would be booked in Chevron's books. If they must go to their own company, add one Company field |
| D9 | Wrong-account check | Each account's file uses its own contra ledger, as your current file does. A cash book that works another way needs this rule changed |
| D10 | Menu place | The Accounts section of the admin menu, not the Settings section |

## Progress checklist

Every code task ships with PHPUnit tests and Pint. The migration runs only after a yes.

Plan

- [x] Read the source file and check its ledgers against the local chart
- [x] Review the voucher, report and fund code (section 8)
- [x] Screen design with the confirmation flow (section 5)
- [x] Worked example of 20 lines: current data, double-entry book, voucher views, two-sided ledgers (section 10)

Phase 1: Read and check the file

- [x] 1.1 `BankStatementReader`: header names, saved values of formulas, text amounts, opening balance, one account per file
- [x] 1.2 Fund list of Cash and Bank funds; ledger and contra ledger from the links; block when missing
- [x] 1.3 Ledger checks: missing, group, inactive, name, own ledger, contra ledger of another fund, head warning
- [x] 1.4 Balance and date checks: line by line, before the first date, after the last date, other company, future date
- [x] 1.5 Tests: one per rejection of section 4.4, and preview saves no row

Phase 2: Confirm, post and undo

- [x] 2.1 Migration, model and factory for `acc_statement_uploads`
- [x] 2.2 Preview key: made at preview, checked at post, used once; lock per fund
- [x] 2.3 Post: one voucher per line in one transaction, party on the line, `source_ref`
- [x] 2.4 Skip known lines and count them
- [x] 2.5 Undo: newest upload of the fund only, with a reason
- [x] 2.6 Tests: post without preview, changed file, changed balance, second click, all or nothing, re-upload, daily then monthly, undo then upload, deposit already posted by a money receipt

Phase 3: Screens

- [x] 3.1 Requests, controller, routes, permissions, menu item and menu search
- [x] 3.2 Step 1: form, step indicator, field errors, fund facts
- [x] 3.3 Step 2: totals, Transactions, Problems and Ledger effect tabs, empty state
- [x] 3.4 Step 3: check box and dialog. Step 4: result with voucher links
- [x] 3.5 Posted statements list and upload view
- [x] 3.6 Sample file, activity log, source label
- [x] 3.7 Tests: permission, preview, post, undo
- [ ] 3.8 Browser check of the screens on the local database

Phase 4: Ledger view and final check

- [x] 4.1 Chart head on the Ledger screen and its print
- [x] 4.2 "Show both sides" switch on the Ledger screen and its print
- [x] 4.3 Tests of the Ledger screen: head, both sides, totals unchanged by the switch
- [x] 4.4 The 20 lines: Ledger and Trial Balance equal section 10
- [x] 4.5 Time a full year file of one fund; move posting to the queue only if it is too slow

## Build notes

- A full year of one fund (2,100 lines): preview 2.4 s, posting 24.3 s, on an in-memory test database. MySQL was not timed. No queue was added. The post request is allowed 5 minutes.
- Screens: checked in headless Chrome with mocked server replies. No script errors, and no sideways page scroll at 390 px.
- The sheet's own header totals leave out amounts typed as text (account 336301: Debit 465; account 338675: Debit 300). The upload counts them, and the running balance agrees.

Your workbook, previewed against the local database on 21 December 2026. Nothing was posted. The whole workbook was chosen once for each fund.

| Account | Lines | Closing | What stops it today |
|---|--:|--:|---|
| 336301 | 2,147 | 3,253,839.56 | Ledgers not in the chart: 0201010002, 0201010003, 0201010012, 0201010024, 0201010026, 0201010039, 0201010043, 0201010070, 0201010141. The name of 0201060355 differs. 010210 is a group (row 1952) |
| 338675 | 2,122 | 98,502.62 | Ledger 0201010002 is not in the chart (rows 2568, 2575) |
| 335991 (NAS) | 673 | 5,433,182.66 | Many supplier ledgers (020101...) and 0303020004, 0303020007 are not in the chart. The names of 0201060386 and 0201060445 differ |

## 10. Worked example: 20 transactions

Account 336301, sheet rows 9 to 28, 27-10-2025 to 18-12-2025. Order of this section: the data as it is now (10.1), the double entry of each transaction (10.2), the vouchers (10.3), each ledger with its two sides (10.4) and the balances (10.5).

**The rule of double entry:** every transaction is written twice, the same amount on the **Debit** side of one ledger and on the **Credit** side of another. For a bank account, money in is a Debit of the bank and money out is a Credit of the bank.

**These 20 lines cannot post today.** 2 ledgers are not in the local Chart of Accounts (2 lines, rows 22, 25): `0201010003` A4B Advertising, `0201010012` Bangladesh Brush. Sections 10.2 to 10.5 show the result after they are created.

### 10.1 Current data in the statement

The sheet as it is now: the opening row and the 20 transaction rows. The columns SL., Deprtment and Remarks are empty in these rows and are not shown. In the sheet, Debit is money out and Credit is money in. **This is the bank's view. In the books below it is the other way round.**

| Row | Date | Details | Particulars | Voucher_No. | Chart_of_Accounts | Ledger | Debit | Credit | Balance |
|--:|---|---|---|---|---|---|--:|--:|--:|
| 8 | 27-10-2025 | Opening Balance | 0_ |  |  |  |  |  | 0.00 |
| 9 | 27-10-2025 | Cash Deposit MOUDUD AHMED TT25300MZ6VH |  |  | 060101_Contra Assets | 0601010001_1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 20,000.00 | 20,000.00 |
| 10 | 05-11-2025 | Transfer Credit TRF TO CHEVRON LINES (C&F) FT25309XR4J3/GRN 4660091 |  |  | 020108_Loan From Directors | 0201080001_Loan From Managing Directors - A.H.M Abdullah |  | 1,000,000.00 | 1,020,000.00 |
| 11 | 06-11-2025 | VAT Debited CDC. 1111001336301.0000001 |  |  | 050204_Financial Expense | 0502040006_Bank Charges & Fees (Finance) | 75.00 |  | 1,019,925.00 |
| 12 | 06-11-2025 | Cheque Issue Comm Cr CDC.1111001336301.0000001 |  |  | 050204_Financial Expense | 0502040006_Bank Charges & Fees (Finance) | 500.00 |  | 1,019,425.00 |
| 13 | 09-11-2025 | Inward Clg Dr. BANK ASIA, RELIANCE INSU. PLC FT25313NZIYO 5931201 |  | 0201010002_Reliance Insurance Plc. | 010207_Advance Deposit and Prepayment | 0102070004_CTG Office Rent (advance) | 909,000.00 |  | 110,425.00 |
| 14 | 03-12-2025 | Transfer Credit TRF FROM 1121002613688 FT2S337WKFJW 4660099 |  |  | 020108_Loan From Directors | 0201080001_Loan From Managing Directors - A.H.M Abdullah |  | 1,500,000.00 | 1,610,425.00 |
| 15 | 03-12-2025 | Transfer Chq Dr TRFTO 1111001338675 FT25337QJTWX 5931202 |  |  | 060101_Contra Assets | 0601010001_1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road | 1,000,000.00 |  | 610,425.00 |
| 16 | 04-12-2025 | Inward Clg Dr. FAZLAY RABBY, AB BANK FT25338QM9W5 5931203 |  |  | 050203_Administrative Expenses | 0502030049_Salaries and Allowance Expense | 130,000.00 |  | 480,425.00 |
| 17 | 04-12-2025 | Inward Clg Dr. FAZLAY RABBY, AB BANK FT25338QM9W5 5931203 |  |  | 050203_Administrative Expenses | 0502030049_Salaries and Allowance Expense |  | 130,000.00 | 610,425.00 |
| 18 | 07-12-2025 | Transfer Credit TRF FROM 11212613688 FT25341WPPR4 5733101 |  |  | 020108_Loan From Directors | 0201080001_Loan From Managing Directors - A.H.M Abdullah |  | 500,000.00 | 1,110,425.00 |
| 19 | 07-12-2025 | Transfer Credit TRF FROM 11212613688 FT253415R9CK 5733102 |  |  | 020108_Loan From Directors | 0201080001_Loan From Managing Directors - A.H.M Abdullah |  | 1,200,000.00 | 2,310,425.00 |
| 20 | 07-12-2025 | Transfer Chq Dr TRF TO 1111001338675 FT25341G1722 5931206 |  |  | 060101_Contra Assets | 0601010001_1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road | 1,000,000.00 |  | 1,310,425.00 |
| 21 | 07-12-2025 | Inward Clg Dr. FAZLAY RABBY, AB BANK FT25341XC87F 5931203 |  |  | 050203_Administrative Expenses | 0502030049_Salaries and Allowance Expense | 130,000.00 |  | 1,180,425.00 |
| 22 | 07-12-2025 | Inward Clg Dr. ADVERTISING FOR BUSINESS ( A4B) FT253415NFN7 5931204 |  |  | 020101_Accounts Payable | 0201010003_A4B Advertising For Business | 450,000.00 |  | 730,425.00 |
| 23 | 11-12-2025 | Transfer Credit CITY BANK PLC TRF FRM 1121002613688, ABU HANF MD. ABDULLAH FT25345SMODB 5733103 |  |  | 020108_Loan From Directors | 0201080001_Loan From Managing Directors - A.H.M Abdullah |  | 700,000.00 | 1,430,425.00 |
| 24 | 11-12-2025 | Transfer Chq Dr TRF TO 1111001338675, CHEVRON LINES (C&F) LTD FT2534542JY8 5931207 |  |  | 060101_Contra Assets | 0601010001_1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road | 700,000.00 |  | 730,425.00 |
| 25 | 15-12-2025 | Inward Clg Dr. BANGLADESH BRUSH INDUSTRIES LTD,PRI FT2534984MGB 5931208 |  |  | 020101_Accounts Payable | 0201010012_Bangladesh Brush Industries Ltd. | 36,000.00 |  | 694,425.00 |
| 26 | 18-12-2025 | Outward Clg Cr. 6427898 Insufficent Fund Mutual trust 5737262 FT25352YFCQP |  |  | 020108_Loan From Directors | 0201080002_Loan From Ms. Sorifa Khatun |  | 2,000,000.00 | 2,694,425.00 |
| 27 | 18-12-2025 | Bach Charge 6427898 Insufficent Fund Mutual trust 5737262 FT25352YFCQP |  |  | 050204_Financial Expense | 0502040006_Bank Charges & Fees (Finance) | 60.00 |  | 2,694,365.00 |
| 28 | 18-12-2025 | Cheque 6427898 Insufficent Fund Mutual trust 5737262 FT25352TF05R |  |  | 020108_Loan From Directors | 0201080002_Loan From Ms. Sorifa Khatun | 2,000,000.00 |  | 694,365.00 |

To look at in this data:

- Rows 16 and 17 are one cheque paid and then reversed. Both post, and Salaries nets to zero for that cheque.
- Rows 26 to 28 are a cheque deposit, its charge, and the same cheque bouncing. All three post.
- Row 13 has a ledger (`0201010002_Reliance Insurance Plc.`) typed in Voucher_No. The upload does not read that column; the line posts to CTG Office Rent.

### 10.2 Double-entry book

Each voucher has one Debit line and one Credit line of the same amount. The last column is the bank balance after it.

| Date | Voucher | Entry (head › ledger) | Debit | Credit | Bank balance |
|---|---|---|--:|--:|--:|
| | | Opening balance | | | 0.00 |
| 27-10-2025 | [CV-2025-00001](#voucher-cv-2025-00001) | **Dr** Cash At Bank › Bank 336301 | 20,000.00 | | 20,000.00 Dr |
| | | **Cr** Contra Assets › Contra 336301 | | 20,000.00 | |
| | | *Cash Deposit MOUDUD AHMED TT25300MZ6VH* | | | |
| 05-11-2025 | [RV-2025-00001](#voucher-rv-2025-00001) | **Dr** Cash At Bank › Bank 336301 | 1,000,000.00 | | 1,020,000.00 Dr |
| | | **Cr** Loan From Directors › Loan MD | | 1,000,000.00 | |
| | | *Transfer Credit TRF TO CHEVRON LINES (C&F) FT25309XR4J3/GRN 4660091* | | | |
| 06-11-2025 | [PV-2025-00001](#voucher-pv-2025-00001) | **Dr** Financial Expense › Bank Charges | 75.00 | | 1,019,925.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 75.00 | |
| | | *VAT Debited CDC. 1111001336301.0000001* | | | |
| 06-11-2025 | [PV-2025-00002](#voucher-pv-2025-00002) | **Dr** Financial Expense › Bank Charges | 500.00 | | 1,019,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 500.00 | |
| | | *Cheque Issue Comm Cr CDC.1111001336301.0000001* | | | |
| 09-11-2025 | [PV-2025-00003](#voucher-pv-2025-00003) | **Dr** Advance Deposit and Prepayment › CTG Office Rent | 909,000.00 | | 110,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 909,000.00 | |
| | | *Inward Clg Dr. BANK ASIA, RELIANCE INSU. PLC FT25313NZIYO 5931201* | | | |
| 03-12-2025 | [RV-2025-00002](#voucher-rv-2025-00002) | **Dr** Cash At Bank › Bank 336301 | 1,500,000.00 | | 1,610,425.00 Dr |
| | | **Cr** Loan From Directors › Loan MD | | 1,500,000.00 | |
| | | *Transfer Credit TRF FROM 1121002613688 FT2S337WKFJW 4660099* | | | |
| 03-12-2025 | [CV-2025-00002](#voucher-cv-2025-00002) | **Dr** Contra Assets › Contra 336301 | 1,000,000.00 | | 610,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 1,000,000.00 | |
| | | *Transfer Chq Dr TRFTO 1111001338675 FT25337QJTWX 5931202* | | | |
| 04-12-2025 | [PV-2025-00004](#voucher-pv-2025-00004) | **Dr** Administrative Expenses › Salaries | 130,000.00 | | 480,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 130,000.00 | |
| | | *Inward Clg Dr. FAZLAY RABBY, AB BANK FT25338QM9W5 5931203* | | | |
| 04-12-2025 | [RV-2025-00003](#voucher-rv-2025-00003) | **Dr** Cash At Bank › Bank 336301 | 130,000.00 | | 610,425.00 Dr |
| | | **Cr** Administrative Expenses › Salaries | | 130,000.00 | |
| | | *Inward Clg Dr. FAZLAY RABBY, AB BANK FT25338QM9W5 5931203* | | | |
| 07-12-2025 | [RV-2025-00004](#voucher-rv-2025-00004) | **Dr** Cash At Bank › Bank 336301 | 500,000.00 | | 1,110,425.00 Dr |
| | | **Cr** Loan From Directors › Loan MD | | 500,000.00 | |
| | | *Transfer Credit TRF FROM 11212613688 FT25341WPPR4 5733101* | | | |
| 07-12-2025 | [RV-2025-00005](#voucher-rv-2025-00005) | **Dr** Cash At Bank › Bank 336301 | 1,200,000.00 | | 2,310,425.00 Dr |
| | | **Cr** Loan From Directors › Loan MD | | 1,200,000.00 | |
| | | *Transfer Credit TRF FROM 11212613688 FT253415R9CK 5733102* | | | |
| 07-12-2025 | [CV-2025-00003](#voucher-cv-2025-00003) | **Dr** Contra Assets › Contra 336301 | 1,000,000.00 | | 1,310,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 1,000,000.00 | |
| | | *Transfer Chq Dr TRF TO 1111001338675 FT25341G1722 5931206* | | | |
| 07-12-2025 | [PV-2025-00005](#voucher-pv-2025-00005) | **Dr** Administrative Expenses › Salaries | 130,000.00 | | 1,180,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 130,000.00 | |
| | | *Inward Clg Dr. FAZLAY RABBY, AB BANK FT25341XC87F 5931203* | | | |
| 07-12-2025 | [PV-2025-00006](#voucher-pv-2025-00006) | **Dr** Accounts Payable › A4B Advertising | 450,000.00 | | 730,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 450,000.00 | |
| | | *Inward Clg Dr. ADVERTISING FOR BUSINESS ( A4B) FT253415NFN7 5931204* | | | |
| 11-12-2025 | [RV-2025-00006](#voucher-rv-2025-00006) | **Dr** Cash At Bank › Bank 336301 | 700,000.00 | | 1,430,425.00 Dr |
| | | **Cr** Loan From Directors › Loan MD | | 700,000.00 | |
| | | *Transfer Credit CITY BANK PLC TRF FRM 1121002613688, ABU HANF MD. ABD…* | | | |
| 11-12-2025 | [CV-2025-00004](#voucher-cv-2025-00004) | **Dr** Contra Assets › Contra 336301 | 700,000.00 | | 730,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 700,000.00 | |
| | | *Transfer Chq Dr TRF TO 1111001338675, CHEVRON LINES (C&F) LTD FT25345…* | | | |
| 15-12-2025 | [PV-2025-00007](#voucher-pv-2025-00007) | **Dr** Accounts Payable › Bangladesh Brush | 36,000.00 | | 694,425.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 36,000.00 | |
| | | *Inward Clg Dr. BANGLADESH BRUSH INDUSTRIES LTD,PRI FT2534984MGB 59312…* | | | |
| 18-12-2025 | [RV-2025-00007](#voucher-rv-2025-00007) | **Dr** Cash At Bank › Bank 336301 | 2,000,000.00 | | 2,694,425.00 Dr |
| | | **Cr** Loan From Directors › Loan Sorifa | | 2,000,000.00 | |
| | | *Outward Clg Cr. 6427898 Insufficent Fund Mutual trust 5737262 FT25352…* | | | |
| 18-12-2025 | [PV-2025-00008](#voucher-pv-2025-00008) | **Dr** Financial Expense › Bank Charges | 60.00 | | 2,694,365.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 60.00 | |
| | | *Bach Charge 6427898 Insufficent Fund Mutual trust 5737262 FT25352YFCQP* | | | |
| 18-12-2025 | [PV-2025-00009](#voucher-pv-2025-00009) | **Dr** Loan From Directors › Loan Sorifa | 2,000,000.00 | | 694,365.00 Dr |
| | | **Cr** Cash At Bank › Bank 336301 | | 2,000,000.00 | |
| | | *Cheque 6427898 Insufficent Fund Mutual trust 5737262 FT25352TF05R* | | | |
| | | **Total** | **13,405,635.00** | **13,405,635.00** | **694,365.00 Dr** |

### 10.3 Voucher view

Click a voucher number anywhere in this section to open it.

| Row | Date | Voucher | Type | Debit ledger | Credit ledger | Amount |
|--:|---|---|---|---|---|--:|
| 9 | 27-10-2025 | [CV-2025-00001](#voucher-cv-2025-00001) | Contra | Cash At Bank › Bank 336301 | Contra Assets › Contra 336301 | 20,000.00 |
| 10 | 05-11-2025 | [RV-2025-00001](#voucher-rv-2025-00001) | Received | Cash At Bank › Bank 336301 | Loan From Directors › Loan MD | 1,000,000.00 |
| 11 | 06-11-2025 | [PV-2025-00001](#voucher-pv-2025-00001) | Payment | Financial Expense › Bank Charges | Cash At Bank › Bank 336301 | 75.00 |
| 12 | 06-11-2025 | [PV-2025-00002](#voucher-pv-2025-00002) | Payment | Financial Expense › Bank Charges | Cash At Bank › Bank 336301 | 500.00 |
| 13 | 09-11-2025 | [PV-2025-00003](#voucher-pv-2025-00003) | Payment | Advance Deposit and Prepayment › CTG Office Rent | Cash At Bank › Bank 336301 | 909,000.00 |
| 14 | 03-12-2025 | [RV-2025-00002](#voucher-rv-2025-00002) | Received | Cash At Bank › Bank 336301 | Loan From Directors › Loan MD | 1,500,000.00 |
| 15 | 03-12-2025 | [CV-2025-00002](#voucher-cv-2025-00002) | Contra | Contra Assets › Contra 336301 | Cash At Bank › Bank 336301 | 1,000,000.00 |
| 16 | 04-12-2025 | [PV-2025-00004](#voucher-pv-2025-00004) | Payment | Administrative Expenses › Salaries | Cash At Bank › Bank 336301 | 130,000.00 |
| 17 | 04-12-2025 | [RV-2025-00003](#voucher-rv-2025-00003) | Received | Cash At Bank › Bank 336301 | Administrative Expenses › Salaries | 130,000.00 |
| 18 | 07-12-2025 | [RV-2025-00004](#voucher-rv-2025-00004) | Received | Cash At Bank › Bank 336301 | Loan From Directors › Loan MD | 500,000.00 |
| 19 | 07-12-2025 | [RV-2025-00005](#voucher-rv-2025-00005) | Received | Cash At Bank › Bank 336301 | Loan From Directors › Loan MD | 1,200,000.00 |
| 20 | 07-12-2025 | [CV-2025-00003](#voucher-cv-2025-00003) | Contra | Contra Assets › Contra 336301 | Cash At Bank › Bank 336301 | 1,000,000.00 |
| 21 | 07-12-2025 | [PV-2025-00005](#voucher-pv-2025-00005) | Payment | Administrative Expenses › Salaries | Cash At Bank › Bank 336301 | 130,000.00 |
| 22 | 07-12-2025 | [PV-2025-00006](#voucher-pv-2025-00006) | Payment | Accounts Payable › A4B Advertising | Cash At Bank › Bank 336301 | 450,000.00 |
| 23 | 11-12-2025 | [RV-2025-00006](#voucher-rv-2025-00006) | Received | Cash At Bank › Bank 336301 | Loan From Directors › Loan MD | 700,000.00 |
| 24 | 11-12-2025 | [CV-2025-00004](#voucher-cv-2025-00004) | Contra | Contra Assets › Contra 336301 | Cash At Bank › Bank 336301 | 700,000.00 |
| 25 | 15-12-2025 | [PV-2025-00007](#voucher-pv-2025-00007) | Payment | Accounts Payable › Bangladesh Brush | Cash At Bank › Bank 336301 | 36,000.00 |
| 26 | 18-12-2025 | [RV-2025-00007](#voucher-rv-2025-00007) | Received | Cash At Bank › Bank 336301 | Loan From Directors › Loan Sorifa | 2,000,000.00 |
| 27 | 18-12-2025 | [PV-2025-00008](#voucher-pv-2025-00008) | Payment | Financial Expense › Bank Charges | Cash At Bank › Bank 336301 | 60.00 |
| 28 | 18-12-2025 | [PV-2025-00009](#voucher-pv-2025-00009) | Payment | Loan From Directors › Loan Sorifa | Cash At Bank › Bank 336301 | 2,000,000.00 |

#### Voucher CV-2025-00001

**Chevron Lines** · **CONTRA VOUCHER**

Voucher No: **CV-2025-00001** · Date: 27-10-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 9 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 20,000.00 |  |
| 060101 – Contra Assets | 0601010001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 20,000.00 |
| | | | **Total** | **20,000.00** | **20,000.00** |

**Narration:** Cash Deposit MOUDUD AHMED TT25300MZ6VH

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0601010001](#ledger-0601010001)

#### Voucher RV-2025-00001

**Chevron Lines** · **RECEIVED VOUCHER**

Voucher No: **RV-2025-00001** · Date: 05-11-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 10 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 1,000,000.00 |  |
| 020108 – Loan From Directors | 0201080001 | Loan From Managing Directors - A.H.M Abdullah |  |  | 1,000,000.00 |
| | | | **Total** | **1,000,000.00** | **1,000,000.00** |

**Narration:** Transfer Credit TRF TO CHEVRON LINES (C&F) FT25309XR4J3/GRN 4660091

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0201080001](#ledger-0201080001)

#### Voucher PV-2025-00001

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00001** · Date: 06-11-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 11 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 050204 – Financial Expense | 0502040006 | Bank Charges & Fees (Finance) |  | 75.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 75.00 |
| | | | **Total** | **75.00** | **75.00** |

**Narration:** VAT Debited CDC. 1111001336301.0000001

[Voucher list](#103-voucher-view) · [Ledger 0502040006](#ledger-0502040006) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher PV-2025-00002

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00002** · Date: 06-11-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 12 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 050204 – Financial Expense | 0502040006 | Bank Charges & Fees (Finance) |  | 500.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 500.00 |
| | | | **Total** | **500.00** | **500.00** |

**Narration:** Cheque Issue Comm Cr CDC.1111001336301.0000001

[Voucher list](#103-voucher-view) · [Ledger 0502040006](#ledger-0502040006) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher PV-2025-00003

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00003** · Date: 09-11-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 13 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010207 – Advance Deposit and Prepayment | 0102070004 | CTG Office Rent (advance) |  | 909,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 909,000.00 |
| | | | **Total** | **909,000.00** | **909,000.00** |

**Narration:** Inward Clg Dr. BANK ASIA, RELIANCE INSU. PLC FT25313NZIYO 5931201

[Voucher list](#103-voucher-view) · [Ledger 0102070004](#ledger-0102070004) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher RV-2025-00002

**Chevron Lines** · **RECEIVED VOUCHER**

Voucher No: **RV-2025-00002** · Date: 03-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 14 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 1,500,000.00 |  |
| 020108 – Loan From Directors | 0201080001 | Loan From Managing Directors - A.H.M Abdullah |  |  | 1,500,000.00 |
| | | | **Total** | **1,500,000.00** | **1,500,000.00** |

**Narration:** Transfer Credit TRF FROM 1121002613688 FT2S337WKFJW 4660099

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0201080001](#ledger-0201080001)

#### Voucher CV-2025-00002

**Chevron Lines** · **CONTRA VOUCHER**

Voucher No: **CV-2025-00002** · Date: 03-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 15 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 060101 – Contra Assets | 0601010001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 1,000,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 1,000,000.00 |
| | | | **Total** | **1,000,000.00** | **1,000,000.00** |

**Narration:** Transfer Chq Dr TRFTO 1111001338675 FT25337QJTWX 5931202

[Voucher list](#103-voucher-view) · [Ledger 0601010001](#ledger-0601010001) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher PV-2025-00004

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00004** · Date: 04-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 16 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 050203 – Administrative Expenses | 0502030049 | Salaries and Allowance Expense |  | 130,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 130,000.00 |
| | | | **Total** | **130,000.00** | **130,000.00** |

**Narration:** Inward Clg Dr. FAZLAY RABBY, AB BANK FT25338QM9W5 5931203

[Voucher list](#103-voucher-view) · [Ledger 0502030049](#ledger-0502030049) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher RV-2025-00003

**Chevron Lines** · **RECEIVED VOUCHER**

Voucher No: **RV-2025-00003** · Date: 04-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 17 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 130,000.00 |  |
| 050203 – Administrative Expenses | 0502030049 | Salaries and Allowance Expense |  |  | 130,000.00 |
| | | | **Total** | **130,000.00** | **130,000.00** |

**Narration:** Inward Clg Dr. FAZLAY RABBY, AB BANK FT25338QM9W5 5931203

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0502030049](#ledger-0502030049)

#### Voucher RV-2025-00004

**Chevron Lines** · **RECEIVED VOUCHER**

Voucher No: **RV-2025-00004** · Date: 07-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 18 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 500,000.00 |  |
| 020108 – Loan From Directors | 0201080001 | Loan From Managing Directors - A.H.M Abdullah |  |  | 500,000.00 |
| | | | **Total** | **500,000.00** | **500,000.00** |

**Narration:** Transfer Credit TRF FROM 11212613688 FT25341WPPR4 5733101

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0201080001](#ledger-0201080001)

#### Voucher RV-2025-00005

**Chevron Lines** · **RECEIVED VOUCHER**

Voucher No: **RV-2025-00005** · Date: 07-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 19 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 1,200,000.00 |  |
| 020108 – Loan From Directors | 0201080001 | Loan From Managing Directors - A.H.M Abdullah |  |  | 1,200,000.00 |
| | | | **Total** | **1,200,000.00** | **1,200,000.00** |

**Narration:** Transfer Credit TRF FROM 11212613688 FT253415R9CK 5733102

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0201080001](#ledger-0201080001)

#### Voucher CV-2025-00003

**Chevron Lines** · **CONTRA VOUCHER**

Voucher No: **CV-2025-00003** · Date: 07-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 20 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 060101 – Contra Assets | 0601010001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 1,000,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 1,000,000.00 |
| | | | **Total** | **1,000,000.00** | **1,000,000.00** |

**Narration:** Transfer Chq Dr TRF TO 1111001338675 FT25341G1722 5931206

[Voucher list](#103-voucher-view) · [Ledger 0601010001](#ledger-0601010001) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher PV-2025-00005

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00005** · Date: 07-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 21 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 050203 – Administrative Expenses | 0502030049 | Salaries and Allowance Expense |  | 130,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 130,000.00 |
| | | | **Total** | **130,000.00** | **130,000.00** |

**Narration:** Inward Clg Dr. FAZLAY RABBY, AB BANK FT25341XC87F 5931203

[Voucher list](#103-voucher-view) · [Ledger 0502030049](#ledger-0502030049) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher PV-2025-00006

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00006** · Date: 07-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 22 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 020101 – Accounts Payable | 0201010003 | A4B Advertising For Business *(to be created)* |  | 450,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 450,000.00 |
| | | | **Total** | **450,000.00** | **450,000.00** |

**Narration:** Inward Clg Dr. ADVERTISING FOR BUSINESS ( A4B) FT253415NFN7 5931204

[Voucher list](#103-voucher-view) · [Ledger 0201010003](#ledger-0201010003) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher RV-2025-00006

**Chevron Lines** · **RECEIVED VOUCHER**

Voucher No: **RV-2025-00006** · Date: 11-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 23 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 700,000.00 |  |
| 020108 – Loan From Directors | 0201080001 | Loan From Managing Directors - A.H.M Abdullah |  |  | 700,000.00 |
| | | | **Total** | **700,000.00** | **700,000.00** |

**Narration:** Transfer Credit CITY BANK PLC TRF FRM 1121002613688, ABU HANF MD. ABDULLAH FT25345SMODB 5733103

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0201080001](#ledger-0201080001)

#### Voucher CV-2025-00004

**Chevron Lines** · **CONTRA VOUCHER**

Voucher No: **CV-2025-00004** · Date: 11-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 24 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 060101 – Contra Assets | 0601010001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 700,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 700,000.00 |
| | | | **Total** | **700,000.00** | **700,000.00** |

**Narration:** Transfer Chq Dr TRF TO 1111001338675, CHEVRON LINES (C&F) LTD FT2534542JY8 5931207

[Voucher list](#103-voucher-view) · [Ledger 0601010001](#ledger-0601010001) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher PV-2025-00007

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00007** · Date: 15-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 25 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 020101 – Accounts Payable | 0201010012 | Bangladesh Brush Industries Ltd. *(to be created)* |  | 36,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 36,000.00 |
| | | | **Total** | **36,000.00** | **36,000.00** |

**Narration:** Inward Clg Dr. BANGLADESH BRUSH INDUSTRIES LTD,PRI FT2534984MGB 5931208

[Voucher list](#103-voucher-view) · [Ledger 0201010012](#ledger-0201010012) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher RV-2025-00007

**Chevron Lines** · **RECEIVED VOUCHER**

Voucher No: **RV-2025-00007** · Date: 18-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 26 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  | 2,000,000.00 |  |
| 020108 – Loan From Directors | 0201080002 | Loan From Ms. Sorifa Khatun |  |  | 2,000,000.00 |
| | | | **Total** | **2,000,000.00** | **2,000,000.00** |

**Narration:** Outward Clg Cr. 6427898 Insufficent Fund Mutual trust 5737262 FT25352YFCQP

[Voucher list](#103-voucher-view) · [Ledger 0102020001](#ledger-0102020001) · [Ledger 0201080002](#ledger-0201080002)

#### Voucher PV-2025-00008

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00008** · Date: 18-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 27 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 050204 – Financial Expense | 0502040006 | Bank Charges & Fees (Finance) |  | 60.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 60.00 |
| | | | **Total** | **60.00** | **60.00** |

**Narration:** Bach Charge 6427898 Insufficent Fund Mutual trust 5737262 FT25352YFCQP

[Voucher list](#103-voucher-view) · [Ledger 0502040006](#ledger-0502040006) · [Ledger 0102020001](#ledger-0102020001)

#### Voucher PV-2025-00009

**Chevron Lines** · **PAYMENT VOUCHER**

Voucher No: **PV-2025-00009** · Date: 18-12-2025 · Source: Bank statement upload · Document: Demo Bank Info.xlsx row 28 · Job No: —

| Parent Code / Description | Code | Account | Party | Debit | Credit |
|---|---|---|---|--:|--:|
| 020108 – Loan From Directors | 0201080002 | Loan From Ms. Sorifa Khatun |  | 2,000,000.00 |  |
| 010202 – Cash At Bank | 0102020001 | 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road |  |  | 2,000,000.00 |
| | | | **Total** | **2,000,000.00** | **2,000,000.00** |

**Narration:** Cheque 6427898 Insufficent Fund Mutual trust 5737262 FT25352TF05R

[Voucher list](#103-voucher-view) · [Ledger 0201080002](#ledger-0201080002) · [Ledger 0102020001](#ledger-0102020001)

### 10.4 Ledger view (two sides)

Each ledger has its Debit side on the left and its Credit side on the right. **To** names the ledger that gave the other side of a debit, **By** of a credit. **Balance c/d** is added on the smaller side so both sides total the same; **Balance b/d** brings it forward.

#### Ledger 0102020001

**010202 Cash At Bank › 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road** · balance **694,365.00 Dr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 27-10-25 | [CV-2025-00001](#voucher-cv-2025-00001) | To Contra 336301 | 20,000.00 | 06-11-25 | [PV-2025-00001](#voucher-pv-2025-00001) | By Bank Charges | 75.00 |
| 05-11-25 | [RV-2025-00001](#voucher-rv-2025-00001) | To Loan MD | 1,000,000.00 | 06-11-25 | [PV-2025-00002](#voucher-pv-2025-00002) | By Bank Charges | 500.00 |
| 03-12-25 | [RV-2025-00002](#voucher-rv-2025-00002) | To Loan MD | 1,500,000.00 | 09-11-25 | [PV-2025-00003](#voucher-pv-2025-00003) | By CTG Office Rent | 909,000.00 |
| 04-12-25 | [RV-2025-00003](#voucher-rv-2025-00003) | To Salaries | 130,000.00 | 03-12-25 | [CV-2025-00002](#voucher-cv-2025-00002) | By Contra 336301 | 1,000,000.00 |
| 07-12-25 | [RV-2025-00004](#voucher-rv-2025-00004) | To Loan MD | 500,000.00 | 04-12-25 | [PV-2025-00004](#voucher-pv-2025-00004) | By Salaries | 130,000.00 |
| 07-12-25 | [RV-2025-00005](#voucher-rv-2025-00005) | To Loan MD | 1,200,000.00 | 07-12-25 | [CV-2025-00003](#voucher-cv-2025-00003) | By Contra 336301 | 1,000,000.00 |
| 11-12-25 | [RV-2025-00006](#voucher-rv-2025-00006) | To Loan MD | 700,000.00 | 07-12-25 | [PV-2025-00005](#voucher-pv-2025-00005) | By Salaries | 130,000.00 |
| 18-12-25 | [RV-2025-00007](#voucher-rv-2025-00007) | To Loan Sorifa | 2,000,000.00 | 07-12-25 | [PV-2025-00006](#voucher-pv-2025-00006) | By A4B Advertising | 450,000.00 |
|  |  |  |  | 11-12-25 | [CV-2025-00004](#voucher-cv-2025-00004) | By Contra 336301 | 700,000.00 |
|  |  |  |  | 15-12-25 | [PV-2025-00007](#voucher-pv-2025-00007) | By Bangladesh Brush | 36,000.00 |
|  |  |  |  | 18-12-25 | [PV-2025-00008](#voucher-pv-2025-00008) | By Bank Charges | 60.00 |
|  |  |  |  | 18-12-25 | [PV-2025-00009](#voucher-pv-2025-00009) | By Loan Sorifa | 2,000,000.00 |
|  |  |  |  |  |  | **Balance c/d** | 694,365.00 |
| | | **Total** | **7,050,000.00** | | | **Total** | **7,050,000.00** |
| | | **Balance b/d** | **694,365.00** | | | | |

#### Ledger 0102070004

**010207 Advance Deposit and Prepayment › CTG Office Rent (advance)** · balance **909,000.00 Dr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 09-11-25 | [PV-2025-00003](#voucher-pv-2025-00003) | To Bank 336301 | 909,000.00 |  |  | **Balance c/d** | 909,000.00 |
| | | **Total** | **909,000.00** | | | **Total** | **909,000.00** |
| | | **Balance b/d** | **909,000.00** | | | | |

#### Ledger 0201010003

**020101 Accounts Payable › A4B Advertising For Business** · balance **450,000.00 Dr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 07-12-25 | [PV-2025-00006](#voucher-pv-2025-00006) | To Bank 336301 | 450,000.00 |  |  | **Balance c/d** | 450,000.00 |
| | | **Total** | **450,000.00** | | | **Total** | **450,000.00** |
| | | **Balance b/d** | **450,000.00** | | | | |

#### Ledger 0201010012

**020101 Accounts Payable › Bangladesh Brush Industries Ltd.** · balance **36,000.00 Dr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 15-12-25 | [PV-2025-00007](#voucher-pv-2025-00007) | To Bank 336301 | 36,000.00 |  |  | **Balance c/d** | 36,000.00 |
| | | **Total** | **36,000.00** | | | **Total** | **36,000.00** |
| | | **Balance b/d** | **36,000.00** | | | | |

#### Ledger 0201080001

**020108 Loan From Directors › Loan From Managing Directors - A.H.M Abdullah** · balance **4,900,000.00 Cr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
|  |  | **Balance c/d** | 4,900,000.00 | 05-11-25 | [RV-2025-00001](#voucher-rv-2025-00001) | By Bank 336301 | 1,000,000.00 |
|  |  |  |  | 03-12-25 | [RV-2025-00002](#voucher-rv-2025-00002) | By Bank 336301 | 1,500,000.00 |
|  |  |  |  | 07-12-25 | [RV-2025-00004](#voucher-rv-2025-00004) | By Bank 336301 | 500,000.00 |
|  |  |  |  | 07-12-25 | [RV-2025-00005](#voucher-rv-2025-00005) | By Bank 336301 | 1,200,000.00 |
|  |  |  |  | 11-12-25 | [RV-2025-00006](#voucher-rv-2025-00006) | By Bank 336301 | 700,000.00 |
| | | **Total** | **4,900,000.00** | | | **Total** | **4,900,000.00** |
| | | | | | | **Balance b/d** | **4,900,000.00** |

#### Ledger 0201080002

**020108 Loan From Directors › Loan From Ms. Sorifa Khatun** · balance **0.00**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 18-12-25 | [PV-2025-00009](#voucher-pv-2025-00009) | To Bank 336301 | 2,000,000.00 | 18-12-25 | [RV-2025-00007](#voucher-rv-2025-00007) | By Bank 336301 | 2,000,000.00 |
| | | **Total** | **2,000,000.00** | | | **Total** | **2,000,000.00** |

#### Ledger 0502030049

**050203 Administrative Expenses › Salaries and Allowance Expense** · balance **130,000.00 Dr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 04-12-25 | [PV-2025-00004](#voucher-pv-2025-00004) | To Bank 336301 | 130,000.00 | 04-12-25 | [RV-2025-00003](#voucher-rv-2025-00003) | By Bank 336301 | 130,000.00 |
| 07-12-25 | [PV-2025-00005](#voucher-pv-2025-00005) | To Bank 336301 | 130,000.00 |  |  | **Balance c/d** | 130,000.00 |
| | | **Total** | **260,000.00** | | | **Total** | **260,000.00** |
| | | **Balance b/d** | **130,000.00** | | | | |

#### Ledger 0502040006

**050204 Financial Expense › Bank Charges & Fees (Finance)** · balance **635.00 Dr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 06-11-25 | [PV-2025-00001](#voucher-pv-2025-00001) | To Bank 336301 | 75.00 |  |  | **Balance c/d** | 635.00 |
| 06-11-25 | [PV-2025-00002](#voucher-pv-2025-00002) | To Bank 336301 | 500.00 |  |  |  |  |
| 18-12-25 | [PV-2025-00008](#voucher-pv-2025-00008) | To Bank 336301 | 60.00 |  |  |  |  |
| | | **Total** | **635.00** | | | **Total** | **635.00** |
| | | **Balance b/d** | **635.00** | | | | |

#### Ledger 0601010001

**060101 Contra Assets › 1111-001336-301_Chevron Lines (C&F) Ltd._Mercantile Bank PLC_Dhaka_CDTejgaon Gulshan Link Road** · balance **2,680,000.00 Dr**

| Date | Voucher | Debit side | Debit | Date | Voucher | Credit side | Credit |
|---|---|---|--:|---|---|---|--:|
| 03-12-25 | [CV-2025-00002](#voucher-cv-2025-00002) | To Bank 336301 | 1,000,000.00 | 27-10-25 | [CV-2025-00001](#voucher-cv-2025-00001) | By Bank 336301 | 20,000.00 |
| 07-12-25 | [CV-2025-00003](#voucher-cv-2025-00003) | To Bank 336301 | 1,000,000.00 |  |  | **Balance c/d** | 2,680,000.00 |
| 11-12-25 | [CV-2025-00004](#voucher-cv-2025-00004) | To Bank 336301 | 700,000.00 |  |  |  |  |
| | | **Total** | **2,700,000.00** | | | **Total** | **2,700,000.00** |
| | | **Balance b/d** | **2,680,000.00** | | | | |

### 10.5 Ledger balances

| Chart head | Code | Ledger | Debit | Credit |
|---|---|---|--:|--:|
| 010202 Cash At Bank | [0102020001](#ledger-0102020001) | Bank 336301 | 694,365.00 |  |
| 010207 Advance Deposit and Prepayment | [0102070004](#ledger-0102070004) | CTG Office Rent | 909,000.00 |  |
| 020101 Accounts Payable | [0201010003](#ledger-0201010003) | A4B Advertising | 450,000.00 |  |
| 020101 Accounts Payable | [0201010012](#ledger-0201010012) | Bangladesh Brush | 36,000.00 |  |
| 020108 Loan From Directors | [0201080001](#ledger-0201080001) | Loan MD |  | 4,900,000.00 |
| 020108 Loan From Directors | [0201080002](#ledger-0201080002) | Loan Sorifa | 0.00 | 0.00 |
| 050203 Administrative Expenses | [0502030049](#ledger-0502030049) | Salaries | 130,000.00 |  |
| 050204 Financial Expense | [0502040006](#ledger-0502040006) | Bank Charges | 635.00 |  |
| 060101 Contra Assets | [0601010001](#ledger-0601010001) | Contra 336301 | 2,680,000.00 |  |
| **Total** | | | **4,900,000.00** | **4,900,000.00** |

| Check | Result |
|---|---|
| Vouchers | 20 (Received 7, Payment 9, Contra 4) |
| Double entry | Debit 13,405,635.00 = Credit 13,405,635.00 |
| Money in and out | 7,050,000.00 in, 6,355,635.00 out |
| Closing bank balance | 694,365.00 Dr, the same as sheet row 28 |
| Running balance | The same as the sheet on all 20 lines |
| Ledger balances | Debit 4,900,000.00 = Credit 4,900,000.00 |

Contra 336301 keeps a balance because the money moved to account 338675 is entered on the other side only when that account is uploaded. These balances are equal on both sides, but Profit and Loss and Balance Sheet are not complete from bank lines alone.
