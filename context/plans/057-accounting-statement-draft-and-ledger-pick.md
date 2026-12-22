# 057. Bank statement upload: statements, ledger pick, partial settlement, audit trail

Status: Built and tested (revision 3), with the upload form on its own create page. Migration run on the local database. Browser check open (task 6.4)
Date: 2026-12-22
Module: Accounting (admin panel), Chevron Lines

Related: [056](056-accounting-bank-statement-upload.md) (this plan replaces its preview and post flow), [006](006-chevron-fund-ledgers.md), [014](014-admin-user-activity-log.md), [054](054-accounting-development-complete-by-15-january.md)

Revision 1 (22 December): upload parked in a draft table, ledger pick, voucher preview after a check.
Revision 2 (22 December): a CRUD list of every uploaded statement, partial settlement in batches, a reference on every row, a settled display with period, file name and fund, and a full tracking trail.
Revision 3 (22 December): a statement with a settled line can never be deleted, the vouchers of a settlement cannot be cancelled outside Undo, and partial settlement is set out as rules.

## 1. Goal

056 reads the file, shows a preview, and posts everything on confirm. Its state lives in a 30-minute cache, the ledger comes only from the Excel text, a ledger that does not match rejects the whole file, and a file cannot be settled in parts.

This plan changes the flow in this order:

1. **The upload is saved first as a statement** in draft tables. Nothing else is saved: no voucher, no ledger entry. The file is read once and never uploaded again.
2. **The upload page lists every statement uploaded before**, like a CRUD screen: create (upload), read, update (pick ledgers, check, settle), delete (discard).
3. On the statement the user sees **every line at once** and picks a **chart head** and a **ledger** for each line. A pick is saved at once.
4. The user **settles in parts**. A part is a run of whole dates from the first unsettled line. The rest waits in the same statement.
5. Only when the user clicks **Check** do the lines of that part **convert into voucher previews**. The part's picks lock. The user reads the **demo vouchers** and **demo ledgers**.
6. Real vouchers are created only on **Settle**. Each settle is a numbered **settlement**.
7. Every line carries a **reference** that says where it came from: file, sheet row, statement, settlement and voucher.
8. When every line is settled the statement shows **Settled**, with its from date, to date, file name and Chevron fund.
9. **Everything is tracked**: who parked, picked, checked, settled, undid or discarded, and when.
10. **After a settle the statement cannot be deleted.** Its settled lines, its settlements and their vouchers are locked. Only Undo of the settlement opens them again.

| Your wish | What the plan does | Section |
|---|---|---|
| Upload goes to a draft table, vouchers only after the check | Statement and line tables; Check converts the batch; Settle posts it | 3, 4, 5.7, 5.9 |
| Previous uploads shown in a table, like CRUD | Statements list with filters, Open, Discard | 6.1 |
| A file settled partly, at different times | Settlement in batches of whole dates; statement stage "Part settled" | 5.7 to 5.10, 5.14 |
| A settled statement cannot be deleted | Discard refused once a line is settled; settled lines, settlements and their vouchers locked; only Undo opens them | 5.11 |
| Reference of each row, for audit | `reference_no` on each line, shown in every table, on the voucher and in the Voucher list | 5.12, 6.5 |
| A fully settled statement shows period, file name and fund | Settled display and list columns | 6.1, 6.7 |
| Rule 1: no ledger of the fund itself in the pick | The fund's own bank or cash ledger and its own contra ledger are never offered | 5.2 |
| Rule 2: head and ledger in Select2, filled only on a match | Preselect per item on an exact code and name match; else empty and required | 5.3 |
| Rule 3: all data at once, parked in the database | All lines in one screen, saved in tables | 4, 6.4 |
| Rule 4: no duplicate data | One open statement per fund, posted lines flagged, same file reopens its statement | 5.6 |
| Rule 5: demo voucher and demo ledger of the picked values | Demo tabs after Check | 6.5 |
| Everything tracked | Per-line trail, history table, activity log | 5.13, 6.8 |

## 2. Words used

| Word | Meaning |
|---|---|
| Statement | One uploaded file of one fund, parked with its lines. Number `STM0007` |
| Line | One transaction row of the file |
| Batch | The lines Check converts and Settle posts: whole dates, from the first unsettled date through a date the user picks |
| Settlement | One posted batch. Numbered 1, 2, 3 within its statement. It is the upload record of plan 056 |
| Reference | `STM0007-R0010`: statement 7, sheet row 10. One per line, never reused |

## 3. Flow and states

```
File ──[Park]──> STATEMENT (open) ──pick head + ledger (saved at once)──[Check through a date]──> batch CHECKED
                   ^     │                                                                          │
                   │     └──[Discard, only when nothing is settled]──> DISCARDED                    │
                   └───────────────[Edit ledgers]───────────────────────────────────────────────────┤
                                                                                                    ▼
                       more dates left: PART SETTLED <──────────────────[Settle]── SETTLEMENT n ── no date left: SETTLED
```

A line has one status:

| Line status | Meaning | Can the user change it |
|---|---|---|
| Pending | Parked. May have a pick | Yes: pick, re-match |
| Checked | In the checked batch. Has a voucher preview | No, until Edit ledgers |
| Settled | A voucher exists. Linked to its settlement and voucher | No. Undo the settlement |
| Skipped | Already posted before this upload (duplicate). Shown, never posted | No |

A statement is stored as **open**, **settled** or **discarded**. The user sees a stage worked out from its lines:

| Stage shown | When |
|---|---|
| Draft | Open. No line checked, none settled |
| Checked | Open. A batch is checked and waits for Settle |
| Part settled | Open. At least one line settled, none checked, some pending |
| Settled | Every line is Settled or Skipped. Stored as settled, with the time |
| Discarded | Removed by the user, only while nothing is settled. Lines deleted, the row and history stay |

Why tables and not the cache of 056:

- 2,000 hand picks must not vanish after 30 minutes or a closed tab.
- The 10 MB file is read once, not at preview, at post and after every change.
- A statement is a list, so the screen shows what is done and what is left.
- Each step can be tracked and audited.

## 4. Data

`acc_statements` (one parked file of one fund)

| Column | Use |
|---|---|
| id | The number. Shown as `STM0007`. Never reused |
| company_id, chevron_account_id, account_id | Company, fund, the fund's bank or cash ledger at park time |
| contra_account_id | The fund's own contra ledger at park time, for rule 1 |
| file_name, file_hash | The file and its fingerprint |
| from_date, to_date | First and last line date of the file |
| opening_balance, closing_balance | From the file |
| lines_total, lines_skipped, lines_settled | Counts, kept by the service and checked by a test against the lines |
| status | open, settled, discarded |
| state | What Check saw: fund ledger, batch, counts, totals, ERP balance. Settle compares it again |
| settled_at | When the last line was settled |
| discard_reason | Required when discarded |
| created_by, updated_by, timestamps | As every table (plan 019) |

`acc_statement_lines` (one line of the file)

| Column | Use |
|---|---|
| statement_id, sheet_row | Place in the file |
| reference_no | `STM0007-R0010`. Unique |
| line_date, details, money (in or out), amount, file_balance | As read |
| file_chart, file_ledger | The two cells as typed in the file |
| line_hash | The line fingerprint of 056 (`bankstmt:{fund}:{sha1}`). It becomes the voucher's `source_ref` |
| chart_account_id, ledger_account_id | The pick. Empty until matched or picked |
| match_status, match_note | matched, head_only, unmatched, picked, with the reason in words |
| status | pending, checked, settled, skipped |
| picked_by, picked_at | Who last picked and when |
| voucher_type, debit_account_id, credit_account_id, party_type, party_id, party_name | The voucher preview. Empty until Check; cleared by Edit ledgers |
| checked_by, checked_at | Who checked and when |
| settlement_id, voucher_id, settled_by, settled_at | Set at Settle; cleared by an undo |
| created_by, updated_by, timestamps | As every table |

Keys: unique (statement_id, line_hash); unique reference_no; index (statement_id, status), (statement_id, sheet_row), line_date.

`acc_statement_events` (history, insert only: never edited or deleted)

| Column | Use |
|---|---|
| statement_id, line_id (empty for a whole-statement event), settlement_id | What it belongs to |
| event | parked, file_reopened, matched, rematched, picked, bulk_picked, checked, ledgers_edited, settled, undone, discarded |
| detail | In words: "Row 10: ledger 0201080001 → 0201080002", "Rows 9 to 12 checked, through 06-11-2025" |
| created_by, created_at | Who and when |

Settlements are the existing `acc_statement_uploads` table, with two new columns: `statement_id` and `settlement_no` (unique together). Its dates, opening, closing, money in, money out and line count now describe the batch. Its status stays posted or undone.

Deletes are restricted in the database: `acc_statement_uploads.statement_id` and `acc_statement_lines.settlement_id` use restrict on delete. No route deletes a statement row; Discard only changes its status (section 5.11).

Vouchers keep their tables. A settled voucher has `source_type` `bank.statement`, `source_id` the settlement, `source_ref` the line hash, `is_auto` true, and `source_doc_no` `STM0007-R0010 · file name row 10` (the reference comes first; the column holds 100 characters). The Voucher list badge, its search, the Voucher screen and the Ledger report already show `source_doc_no`, so the reference appears there without more work.

## 5. Rules

### 5.1 What the file must hold

Unchanged from 056 section 4.1: columns found by header name, `.xlsx` up to 10 MB, saved values of formulas, an opening row without amount makes no line, several accounts one below another.

Still rejects the whole file at upload (nothing is parked), because the file itself is wrong:

- The file has no transaction line, or the selected fund is not in it.
- A line has both Debit and Credit, or neither but a changed balance.
- A running balance does not follow from the line before. A balance formula has no saved value.
- A line is dated after today, or before the line above it (lines must be in date order). A date or amount cannot be read.
- The fund's ledger already has vouchers of another company.
- The fund has no bank or cash ledger.

**No longer rejects:** an empty, missing, inactive, renamed or group Chart_of_Accounts or Ledger cell. That is now an empty select (section 5.3).

**No longer rejects, shown as a banner on the statement instead:** the ERP balance gate of section 5.8. The statement is still parked.

### 5.2 Rule 1: what the ledger select never offers

- The selected fund's own bank or cash ledger.
- The selected fund's own contra ledger.

Both are the fund itself. A line from the fund to its own ledger is not a transaction. The same ledgers are refused if a request sends them.

Other funds' ledgers stay. A transfer to another account of the company is picked as **that fund's contra ledger** (for example `0601010002` for account 338675). The other account's own statement picks the first fund's contra ledger, so each side is posted once and the contra ledgers net to zero. See D1.

A chart head with no ledger left to offer is not in the head list.

### 5.3 Rule 2: what is preselected

The head is a level 3 group with a 6-digit code (55 heads in the chart). The ledger is a level 4 ledger with a 10-digit code under it (1,283). A cell is read as `code_name`.

A part is selected only on an exact match: the code is in the chart, the item is active, and the name equals the chart name (capitals, spaces and punctuation ignored).

| File head | File ledger | Selected when the statement opens | Status |
|---|---|---|---|
| Matches | Matches and sits under that head | Head and ledger | Matched |
| Matches | Empty, not in chart, inactive, a group, or named differently | Head only | Head only |
| Matches | The fund's own bank, cash or contra ledger | Head only | Head only |
| Matches | Matches but sits under another head | Nothing. The file contradicts the chart | Unmatched |
| Empty, not in chart or named differently | Anything | Nothing | Unmatched |

Where a part is not selected, `match_note` says why in words, for example "File says 0201010003 A4B Advertising. It is not in Chart of Accounts." Every line of the batch must end with a head and a ledger before Check. A ledger created later in Chart of Accounts is taken by **Re-match**, which touches only pending lines the user has not picked.

### 5.4 What a pick must satisfy

The server checks each pick, not only the screen:

- The head is an active level 3 group. The ledger is an active level 4 ledger, not a group, under that head.
- The ledger is not the fund's own bank, cash or contra ledger.
- The line is Pending. A Checked, Settled or Skipped line refuses a pick.
- The statement is open.

Warning, not a block: the ledger is another fund's bank or cash ledger. "That account's own statement will also post this transfer. Use its contra ledger to post it once."

### 5.5 Voucher type from the pick

| Line | Voucher | Debit | Credit |
|---|---|---|---|
| Money in, picked ledger not under `060101` | Received | The fund's ledger | The picked ledger |
| Money out, picked ledger not under `060101` | Payment | The picked ledger | The fund's ledger |
| Money in, picked ledger under `060101` | Contra | The fund's ledger | The picked ledger |
| Money out, picked ledger under `060101` | Contra | The picked ledger | The fund's ledger |

The head comes from the picked ledger's real parent in the chart, not from the file text. A ledger linked to a Chevron party (`acc_party_ledgers`) puts the party on the voucher line, as a manual voucher does.

### 5.6 Rule 4: the same data must not post twice

| Case | Result |
|---|---|
| The same file (fingerprint) is uploaded again for a fund that has an open statement of it | That statement is opened. No new rows. "This file is already parked as STM0007." Event `file_reopened` |
| A different file is uploaded for a fund that has an open statement | Refused: "Fund … has STM0007 open (Part settled). Settle or discard it first." (D3, D9) |
| Every line of the file is already posted | Nothing is parked: "Every line of this file is already posted." |
| Some lines are already posted (daily file, then monthly file) | The new lines are parked to pick. The known lines are saved as Skipped, with no pick and no preview, and are counted |
| Equal-looking lines inside one file | The count suffix of the fingerprint keeps both, as in 056 |
| A settlement was undone, then the file is uploaded again | Undo cleared `source_ref`, so its lines are new again |
| Two clicks or two users settle at once | A lock per fund. The second finds the lines already Settled and is refused |
| Check and Settle | Duplicates are read again from the vouchers at both |
| Last guard | The unique key on company and `source_ref` of vouchers refuses a double |

### 5.7 Check: convert one batch into voucher previews

The user picks **Settle through** a date. The default is the last complete day (section 6.4), or the first date while no day is complete. The batch is every Pending line from the first Pending line through the last line dated on or before that date. A batch always holds whole dates and starts at the first unsettled line, so the running balance holds.

Check is allowed when no line is already Checked, and runs in one transaction. It refuses, with the reason beside the button, when:

- A line of the batch has no head or no ledger.
- The balance gate of section 5.8 fails.
- Duplicates read again now differ (a line was posted since). The counts are refreshed and the user checks again.

When it passes, the lines of the batch get their voucher preview columns and status Checked, `checked_by` and `checked_at`, and the statement saves `state`. **Edit ledgers** clears the preview columns and returns the batch to Pending.

### 5.8 Balance gate, by dates

For a batch from date A through date B:

- **Before:** the ERP balance of the fund ledger through the day before A equals the statement balance at the end of that day. For the first batch it is the file's opening balance.
- **After:** the ERP balance through B, plus the batch's money in and minus its money out, equals the statement balance at the end of B.

The statement balance of a date is the Balance of the last line of that date. The gate is read at upload (as a banner), at Check and at Settle. It is the reason a December file can be parked while November is not posted: the banner blocks Check and Settle, not parking.

### 5.9 Settle: post the checked batch

Only a Checked batch settles, with the ticked box and the dialog. It takes the lock of the fund, then:

1. Reads duplicates, the balance gate and `state` again. If anything differs, nothing posts, the batch returns to Pending, and the screen says why.
2. In one transaction: creates the settlement (next number of the statement), creates one voucher per line in sheet order (`VoucherService::create`) with the reference in `source_doc_no`, sets `status`, `settlement_id`, `voucher_id`, `settled_by`, `settled_at` on each line, updates the counts, and sets the statement to settled with `settled_at` when no line is left.
3. One error cancels all of it.

**All lines of a batch post, or none.** The remaining dates stay Pending in the same statement.

### 5.10 Undo a settlement

Only the newest posted settlement of the fund can be undone, with a reason (as in 056). Its vouchers are cancelled; its lines return to **Checked** with their picks and previews, and the statement is open again. The user can settle them again without uploading or picking again. Event `undone`.

### 5.11 Discard, and the lock after a settle

**A statement that has a settled line cannot be deleted.** This is enforced in five places, so no screen, request or script can get round it:

| Where | Rule |
|---|---|
| Server | Discard is refused when any line is Settled or any settlement of the statement is posted: "STM0007 has 4 settled lines. Undo its settlements first." There is no other delete route |
| Screens | The list and the statement page do not show **Discard** for such a statement. They show a lock with the words "Cannot be deleted: 4 lines settled" |
| Lines | A Settled line refuses a pick, a re-match, a bulk set and a delete. Only Undo changes it. The line model refuses the update, so a missed check in a controller cannot break the rule |
| Database | Restrict on delete from settlements to statements and from lines to settlements. The application never removes a statement row |
| Vouchers | The vouchers of a settlement can be cancelled only by Undo of that settlement. The Voucher list and screen show no Cancel for them, and `VoucherService::cancel` refuses them. A voucher cancelled on its own would leave its line Settled while `source_ref` is cleared, and the line could post a second time |

Settlements and history events are never edited or deleted. The statement's file name, fund, dates and fingerprint cannot be edited at all.

**Discard** (Delete in the CRUD list) is allowed only while no line is Settled and no settlement is posted. A reason is required. The lines are deleted; the statement row stays as `discarded` with the reason, and its history stays. The same file can then be uploaded again.

A statement whose settlements were all undone has no settled line, so it can be discarded. Its undone settlements and its history stay (D14).

### 5.12 Reference: where each row comes from

Each line gets `reference_no` at park: `STM{statement number}-R{sheet row}`, for example `STM0007-R0010`. It is shown, and searchable, in:

| Place | What shows |
|---|---|
| Statement lines table | Reference beside each row |
| Demo vouchers and demo ledger | Reference column |
| Line trail (click a reference) | The full trail of the line, see below |
| Voucher number on a settled line (State column and line trail) | Opens the posted voucher in a modal on the same page, see "Voucher modal" below |
| Settlement page and Settlements tab | Reference, voucher number (link), settlement |
| Voucher list, Voucher screen, Ledger report | `source_doc_no`: `STM0007-R0010 · Demo Bank Info.xlsx row 10` |

**Voucher modal.** A voucher number on the statement page never opens another page. Clicking it opens one modal (the same modal as the demo voucher) that first shows "Loading the voucher…", then the posted voucher laid out as the Voucher screen lays it out: Voucher No with a Posted or Cancelled mark, Type, Date, Reference, Document, Narration, Prepared by, then the rows (Parent Code / Description, Code, Account, Party, Debit, Credit) and the totals. A cancelled voucher shows a red "CANCELLED" line with its reason. If the click comes from the line trail, the trail closes first and the voucher modal opens in its place. The link keeps the Voucher page address, so a Ctrl, Shift or middle click still opens the Voucher page in a new tab. Only users with `admin.accounting.voucher.view` see the link and may call the modal's data route. The route is keyed by the line, so a voucher can be read only through a line of the same statement. The Settlement page keeps its plain links to the Voucher page.

The **line trail** answers "where does this come from":

```
Reference     STM0007-R0010
Statement     STM0007 · Demo Bank Info.xlsx · sheet row 10
Fund          1111-001336-301 · Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)
File said     Chart_of_Accounts  020108_Loan From Directors
              Ledger             0201080001_Loan From Managing Directors - A.H.M Abdullah
Matched       from the file when parked, 22-12-2025 10:15
Picked        Loan From Directors › Loan MD     by Accountant on 22-12-2025 11:02   (when picked by a user)
Checked       by Accountant on 22-12-2025 11:40
Settled       Settlement 1 by Accountant on 22-12-2025 11:45
Voucher       RV-2025-00001   (link)
```

It is built from the line's own columns and its events.

### 5.13 Tracking: what is recorded

| What | Where |
|---|---|
| Who parked, when, which file and fingerprint, which fund | `acc_statements` |
| What the file said in each cell | `file_chart`, `file_ledger` |
| Who picked each ledger, when, from which to which | `picked_by`, `picked_at`, events `picked`, `bulk_picked` |
| Who checked which batch | `checked_by`, `checked_at`, event `checked` |
| Who settled, when, which settlement, which voucher | line columns, `acc_statement_uploads`, the voucher's source |
| Who undid a settlement, and why | the settlement, event `undone` |
| Who discarded, and why | `acc_statements`, event `discarded` |
| Every write action | The activity log of plan 014 |

Events are inserted, never changed. A bulk pick writes one event for each line and one summary event.

### 5.14 Partial settlement at a glance

A statement can be settled in as many parts as needed, over days or weeks.

| Rule | Detail |
|---|---|
| How many settlements | Any number for one statement. Each is numbered 1, 2, 3 and has its own vouchers, from date, to date and totals |
| Size of a part | Whole dates, from the first unsettled date through a date the user picks. A date is never split (D10) |
| Order | In date order only. A later date cannot be settled before an earlier one, because a part always starts at the first unsettled line |
| Pending lines meanwhile | Stay editable. The user can pick ledgers for the later dates while the earlier dates are settled |
| Statement stage | Part settled until every line is Settled or Skipped, then Settled |
| Balance gate | Read for each part, by dates (section 5.8) |
| Undo | The newest settlement of the fund first. Its lines return to Checked |
| Delete | Refused from the first settle on (section 5.11) |
| A newer file for the fund | Refused until the statement is settled (D9) |

### 5.15 Ledger report: one way to show a ledger entry

**What was wrong.** The Ledger report (all accounts) lists every voucher line as one row: Parent, Code, Account, Particulars, Debit, Credit. Debit and Credit belong to the row's own account. Particulars named the other side of the voucher in plain text with no mark. For the contra voucher CV-2025-00001 (bank debited 20,000, Cash In Advance at Office CTG credited 20,000) the report read "Cash In Advance at Office CTG, Debit 20,000" and "1111-001336-301 bank, Credit 20,000". The posted figures were right and the same as the voucher, but each head sat beside the opposite amount, so the report looked reversed. The Voucher screen and the voucher dialog name the side with the account, so the two screens disagreed to the eye.

**The rule.** Wherever the books show a side of an entry, it is laid out as the voucher dialog lays it out: the chart head (code and name), then `>>`, then the ledger (code and name) on its own line. A side that is not the row's own account carries a **Dr** or **Cr** mark, with the words Debit or Credit as its title. The mark is text in a bordered box, so it does not depend on colour and it prints. A voucher with several other sides shows them one under the other.

| Screen | Change |
|---|---|
| Ledger report, all accounts (`_ledger-list`) | Particulars lists the other sides of the voucher, each with its Dr or Cr mark. The row's own account stays in Parent, Code and Account |
| Ledger report, one ledger (`_ledger-table`) | Particulars lists the other sides with their marks. With "Show both sides", the ledger's own side comes first with its mark, and the other sides follow as greyed rows |
| Cash / Bank book | Particulars lists the other sides with their marks |
| Statement page, Demo ledger tab | The Entry column is renamed Particulars and shows the other side with its mark, as the Ledger report does |

`ReportService::entries()` and `ledger()` give each row `others`: for each other side its debit, credit, head code, head, ledger code and ledger name. `particulars` and `particulars_with_head` stay as plain text for the callers that use them. The shared layout is the partial `reports/_entry-sides.blade.php`, and its styles are in `partials/entry-side-styles.blade.php`, which the report pages and the statement page include. No figure, total or balance changes.

## 6. Screens

### 6.1 Statement Upload page: the CRUD list

Accounts › Statement Upload. The list of every statement, with the button **New statement upload** in the header (shown only with the upload permission). The upload form is a page of its own (section 6.2).

```
Statements                                         Show discarded [ ]
Fund [ Select fund v ]  Stage [ Select stage v ]  Period from [dd-mm-yyyy] to [dd-mm-yyyy]  Search [ statement, file or reference ]

Statement  Chevron fund                                          File              From        To          Lines  Settled        Pending  Stage          Uploaded            Action
STM0007    1111-001336-301                                       Demo Bank         27-10-2025  18-12-2025     20  ████░ 4 of 20      16  Part settled   Accountant 22-12-2025    [ Open ]
           Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)  Info.xlsx
           Books: Chevron Lines
STM0006    1111-001338-675                                       Jan-Mar.xlsx      01-01-2026  31-03-2026    412  █████ 412 of 412    0  ✓ Settled      Accountant 20-12-2025    [ View ]
           Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)
```

- Server-side DataTable (the project's index pattern). Latest statement first until a header is clicked.
- Columns: Statement (link), Chevron fund (account number, holder, bank, type, books), File name, From date, To date, Lines, Settled (count with a bar and the words "4 of 20"), Pending, Stage (badge with icon and words), Uploaded (user and date), Action.
- A settled statement shows **✓ Settled** with its settled date as a tooltip, and its From, To, file and fund stay in the row.
- Actions: **Open** (read and update: pick, check, settle) on an open statement, **View** on a settled one, **Discard** (delete) only while no line is settled. Discard asks for a reason. Once a line is settled the Discard button is replaced by a lock and the words "Cannot be deleted: 4 lines settled" (section 5.11).
- Filters: fund, stage, period (a statement is listed when its dates overlap the range), and search over statement number, file name and reference number. Discarded statements are hidden unless ticked.
- Empty state: "No statement has been uploaded yet. Choose a fund and a file above."

### 6.2 Upload form: the create page

A page of its own, `GET statement-uploads/create` (Accounts › Statement Upload › New Statement Upload), the create screen of the CRUD. It shows the four steps (Park file, Pick ledgers, Check batch, Settle) with step 1 current, the form, **Download sample** and **Back to list** (shown with the list permission). A user with only the list permission cannot open it. When Park file succeeds, the page opens the statement page, where the next steps (Pick ledgers, Check, Settle) show.

The form is as in 056 step 1: Chevron fund `*`, Statement file `*`, with the button **Park file** (was Preview), the facts line (ledger, contra ledger, ERP balance) and **Download sample**. Placeholders: "Select cash or bank fund", "Choose statement Excel file (.xlsx)". Park shows a busy state ("Reading the file…") and opens the statement page. If the file is already parked, or the fund has another open statement, the message of section 5.6 shows under the form with a link to that statement.

### 6.3 Statement page

```
Accounts › Statement Upload › STM0007             🔒 Cannot be deleted: 4 lines settled     [ Back to list ]

STM0007   Part settled · 4 of 20 lines settled
Chevron fund   1111-001336-301 · Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)      Books  Chevron Lines
File           Demo Bank Info.xlsx
Period         From 27-10-2025   To 18-12-2025          Uploaded   Accountant, 22-12-2025 10:15
Lines          20 · Settled 4 · Checked 0 · Pending 16 · Skipped 0
Opening 0.00 · Money in 7,050,000.00 · Money out 6,355,635.00 · Closing 694,365.00
[ banner when the balance gate fails ]

[ Lines 20 ]  [ Demo ]  [ Settlements 1 ]  [ History 24 ]
```

The header always shows the fund, the file name, From and To. The Demo tab is on after a Check. **Discard** stands in the header only while no line is settled; after the first settle the lock and its words take its place.

### 6.4 Lines tab: match ledgers

```
Ledger chosen 14 of 16 pending lines · 2 left                                        ✓ All changes saved
[ All 20 ] [ Needs ledger 2 ] [ Matched from file 14 ] [ Picked by you 0 ] [ Settled 4 ] [ Skipped 0 ]    [ Re-match ]
Show [ All v ] lines per page        Search [        ]           [ ] tick lines for Bulk set

Ref            Row Date        Details               Chart of account head      Ledger head                 Type     Debit         Credit
STM0007-R0013   13 09-11-2025  Inward Clg Dr. BANK…  Adv. Deposit               CTG Off. Bank               Payment  909,000.00
STM0007-R0022   22 07-12-2025  Inward Clg Dr. ADV…   [ Accounts Payable v ]     [ Select ledger head v ]    —        450,000.00
                                                                                 ✗ Choose a ledger. File says 0201010003 A4B Advertising. It is not in Chart of Accounts.

Settle through [ 18-12-2025 ]   Batch: rows 13 to 28 · 16 lines · 09-11-2025 to 18-12-2025      [ Check batch ]   ✗ 2 lines still need a ledger.
```

- Nothing is confirmed on this tab, so there are no Debit (Dr) and Credit (Cr) voucher-head columns and no fund ledger. Each line shows two columns, **Chart of account head** and **Ledger head**, one Select2 in each, and two amount columns, **Debit** and **Credit**, the sides the statement file prints for the picked ledger: money out is Debit and money in is Credit (the same rule the reader uses). The lines JSON carries `debit` and `credit` so the screen does not work the side out. There is no Balance column. The fund's own ledger is never offered. Debit and Credit voucher heads show only on the demo vouchers after Check (section 6.5).
- Placeholders name what they pick: "Select chart of account head", "Select ledger head under the chart head". Choosing a head empties and refills the ledger select. The search box finds the head and ledger text as well as the reference and details.
- The whole statement is one table. The page length has an **All** entry. Select2 starts on the first click on a cell, so 2,000 lines do not start 4,000 widgets.
- A pick is saved when it changes. A status line says "Saving…", "✓ All changes saved" or "✗ Row 22 not saved: reason", and the select returns to its old value.
- Settled rows show their settlement and voucher number (link). Skipped rows show "Already posted. Skipped." Neither has selects, and neither can be changed.
- The Settle through date lists only the file's dates. The batch line under it updates as the date changes.
- **Complete days.** A day is complete when every pending line dated on or before it has a ledger. Each date in the list says so: "✓ 09-11-2025 · 1 line · complete", "✗ 03-12-2025 · 2 lines · 1 without a ledger", or "… · waits for an earlier day". The page opens with Settle through set to the last complete day (or the first date while no day is complete), so Check batch is ready as soon as the first days are matched. A line under the list says "Complete days: 27-10-2025 to 09-11-2025 · 5 lines. 03-12-2025 has 1 of 2 lines without a ledger." The button **Through last complete day (09-11-2025)** returns to that date after the user chose another. While the user follows the last complete day, the date moves on by itself after each pick is saved; once the user picks a date by hand it stays. A day is never split, so the days after the first day with a missing ledger wait until that ledger is picked.

### 6.5 After Check: demo vouchers and demo ledger

```
✓ 4 lines checked (rows 9 to 12, through 06-11-2025). The vouchers below are a demo. Nothing is posted yet.   [ Edit ledgers ]

[ Demo vouchers 4 ]  [ Demo ledger ]  [ Ledger effect ]

Reference      Row Date        Type      Debit (Dr)                        Credit (Cr)                       Amount        Party  Voucher
STM0007-R0010   10 05-11-2025  Received  010202 – Cash At Bank             020108 – Loan From Directors      1,000,000.00         [ View ]
                                         >>                                >>
                                         0102020001 – Bank 336301          0201080001 – Loan MD

[ ] I have checked the demo vouchers and ledgers                          [ Cancel ]  [ Settle 4 lines ]
```

- **Demo vouchers**: one row per checked line, with its reference. **View** opens the voucher as the Voucher screen lays it out (Parent Code / Description, Code, Account, Party, Debit, Credit, Total, Narration, Document), titled **DEMO, not posted. The voucher number is given at posting.** The Document shows the reference that the real voucher will carry. Clicking the reference opens the line trail (section 5.12).
- **Debit (Dr) and Credit (Cr)** show the chart head on the first line (head code and name), then `>>`, then the ledger (code and name) on the next line, so a long ledger name wraps inside its own cell. A ledger without a head shows only the ledger line. The "File said → you picked" column is removed: the file's ledger stays in the line trail (section 5.12), where it is kept for audit.
- **Demo ledger**: a ledger picker (the fund's ledger first, then every ledger of the batch). It shows "Balance before" the first date of the batch from the books, then each line as Reference, Date, Voucher type, Entry (head › ledger), Debit, Credit, Balance, then Total and "Balance after". For the fund's ledger a column shows the statement balance and a ✓ or ✗ where the two agree or not.
- **Ledger effect**: the table of 056, built from the previews of the batch.
- Everything here reads the saved previews. Nothing writes a voucher.

### 6.6 Settle dialog and the Settlements tab

Dialog (Cancel selected by default; while posting the button shows "Posting…"):

```
Settle 4 lines?

Statement    STM0007 · Demo Bank Info.xlsx
Fund         1111-001336-301 · Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)
Books        Chevron Lines
Batch        Settlement 1 · 27-10-2025 to 06-11-2025
Money in     1,020,000.00
Money out    575.00
Closing      1,019,425.00
After this   16 lines stay pending.

This creates vouchers and ledger entries.                  [ Cancel ]   [ Yes, settle 4 lines ]
```

**Settlements tab**: one row for each settlement: No, From, To, Lines, Money in, Money out, Closing, Settled by and on, Status (Posted or Undone), Action **View** and **Undo** (only the newest of the fund, asks for a reason). The settlement page lists its lines: Reference, Row, Date, Details, Voucher (link), Type, Ledger, Amount.

### 6.7 A settled statement

When no line is left the statement says it plainly, with the facts the user asked for:

```
✓ Statement STM0007 is settled

Chevron fund   1111-001336-301 · Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)
Books          Chevron Lines
File           Demo Bank Info.xlsx
Period         From 27-10-2025   To 18-12-2025
Lines          20 · Settled 20 · Skipped 0
Settlements    2 · Settlement 1 on 22-12-2025, Settlement 2 on 23-12-2025
Settled on     23-12-2025 by Accountant
Closing        694,365.00, the same as the statement
                                                      [ Open ledger ]  [ Upload another file ]
```

The same words and facts show in the list row (section 6.1). The lines stay visible, read only, each with its reference and voucher.

### 6.8 History tab

A table of the events of the statement, newest first: When, Who, Event, Reference (for a line event), Detail. Filters: event type and reference. Insert-only, no buttons. Example rows: "Settled · Settlement 2 · 16 vouchers", "Picked · STM0007-R0022 · ledger empty → 0201010004", "Checked · rows 9 to 12, through 06-11-2025", "Parked · 20 lines, 14 matched, 6 head only, 0 skipped".

### 6.9 Voucher screen

For a voucher with source `bank.statement`, the Document value is a link to its settlement page (which lists the line and the statement). The reference is already in the text. The Cancel button is not shown for these vouchers, in the Voucher list or on the screen, and its tooltip says "Undo the settlement instead." (section 5.11).

### 6.10 Design rules (ui-ux-pro-max)

- Same page style as the other accounting screens: Bootstrap 5, Select2, SweetAlert2, full pages, no popup windows except the confirm dialogs.
- The stage is a badge with an icon and words, never colour alone.
- Visible column headings with `*`; each select also has an `aria-label` with its row ("Chart head, row 22").
- A field error is written on its row, and a summary above the table counts the rows left, with the **Needs ledger** chip as its link. Save results are announced with `aria-live="polite"`.
- Validate when a select changes, not on submit.
- Wide tables scroll sideways inside their card. Money is right aligned with thousand separators.
- A button that cannot be used is off, and the reason is written beside it. Every wait shows a busy state.
- Every input and select has a relevant placeholder. Fields are written out plainly in the view, not built in a loop.

### 6.11 Added beyond your request

| Added | Why |
|---|---|
| Re-match | After a missing ledger is created in Chart of Accounts, lines are matched again without a new upload |
| Bulk set: tick lines, choose a head and ledger once | A 2,000-line file has the same ledger on many lines |
| Chips with counts | The way to the lines that still need a ledger |
| Warning on another fund's bank ledger | A transfer posted from both statements counts twice |
| Reference list in Excel (button on the statement page) | An auditor gets every reference, row, voucher and ledger in one sheet. Drop it if not wanted |

## 7. Build

### 7.1 Code

| Part | File |
|---|---|
| Park, pick, check, edit ledgers, settle, discard, demo | `app/Services/Accounting/StatementService.php` (new) |
| Head and ledger matching, option lists | `app/Services/Accounting/StatementLedgerMatcher.php` (new) |
| Balance gate by dates | In `StatementService`, built on `balances()` of the importer |
| History writer | `app/Services/Accounting/StatementEventLog.php` (new) |
| Models and factories | `AccStatement`, `AccStatementLine`, `AccStatementEvent` in `app/Models/Accounting/`, factories in `database/factories/Accounting/` |
| Settlement model | `AccStatementUpload.php`, with `statement()` and `lines()` |
| Read the file | `BankStatementReader.php`, unchanged |
| Fingerprint, balances, fund ledgers, party links, voucher creation, undo | Reused from `BankStatementImporter.php`. Preview, the cache key and the file at post are removed |
| Controller | `StatementUploadController.php`: list, create, park, statement page, actions, settlement page, undo, sample |
| Requests | `app/Http/Requests/Admin/Accounting/Statement/`: create, park, list, show, show voucher, pick, bulk, check, settle, discard, undo |
| Views | `statement-uploads/index.blade.php` (list), `create.blade.php` (upload form), `statement.blade.php` (new), `settlement.blade.php` (was `show`), `_steps.blade.php` |
| Ledger report, Cash / Bank book, Demo ledger tab | `ReportService` (`entries`, `ledger`, `voucherLines`), `reports/_ledger-list`, `_ledger-table`, `cash-book`, the partial `reports/_entry-sides`, the styles `partials/entry-side-styles`, `StatementService::demoLedger` (section 5.15) |
| Voucher screen and list | `vouchers/show.blade.php`, `VoucherController` (table, show, cancel): the Document link and no Cancel on statement vouchers. `VoucherService::cancel` refuses them outside Undo |
| Migration | One new migration: three tables and the two columns |

### 7.2 Routes

Inside the `accounting` group. Fixed paths come before `{statement}`, so `sample`, `create` and `settlements` are not read as an id:

| Route | Action |
|---|---|
| `GET statement-uploads` | Statements list (AJAX for the table) |
| `GET statement-uploads/create` | Upload form page |
| `GET statement-uploads/sample` | Sample file |
| `POST statement-uploads` | Park the file |
| `GET statement-uploads/settlements/{upload}` | Settlement page |
| `POST statement-uploads/settlements/{upload}/undo` | Undo a settlement |
| `GET statement-uploads/{statement}` | Statement page |
| `GET .../{statement}/lines` | All lines as one JSON, with references |
| `GET .../{statement}/options` | Heads and their ledgers, own ledgers removed |
| `GET .../{statement}/batch` | The batch of a "Settle through" date (`through`; the last complete day when none is given): lines, totals, dates, the days with their complete state, `ready_through`, balance gate problems |
| `GET .../{statement}/lines/{line}/trail` | The trail of one line (section 5.12) |
| `GET .../{statement}/lines/{line}/voucher` | The posted voucher of one settled line, for the modal (section 5.12). Needs `admin.accounting.voucher.view`; 404 when the line has no voucher or belongs to another statement |
| `PATCH .../{statement}/lines/{line}` | Save one pick |
| `POST .../{statement}/lines/bulk` | Save one pick on many lines |
| `POST .../{statement}/rematch` | Match again |
| `POST .../{statement}/check` | Check a batch (`through` date) |
| `POST .../{statement}/reopen` | Edit ledgers |
| `GET .../{statement}/demo` | Demo vouchers and ledger effect |
| `GET .../{statement}/demo/ledger` | Demo ledger of one ledger |
| `POST .../{statement}/settle` | Settle the checked batch |
| `GET .../{statement}/history` | Events |
| `GET .../{statement}/references` | Reference list in Excel |
| `DELETE .../{statement}` | Discard, with a reason |

Permissions: the existing three. `admin.accounting.statement.list` to view; `.upload` to park, pick, check, settle and discard; `.undo` to undo a settlement. No new permission (D5).

### 7.3 Size

Park saves lines in chunks of 500. The statement page takes all lines in one response (about 2,100 for a full year). The browser table pages them and holds the picks. The list is server side. A full year was 2.4 s to read and 24.3 s to post in plan 056; task 6.3 times park, page load, check and settle in three batches.

## 8. Phases

### Phase 1: Park the file and track it

Saves lines and events only. Done when the 20-line example parks as STM0001 with 14 Matched and 6 Head only, every line has a reference, and no voucher exists.

### Phase 2: Pick and check a batch

Done when picks are saved and validated, the own ledgers are never offered, and Check converts one batch of whole dates into previews, with the balance gate by dates.

### Phase 3: Demo vouchers and ledgers

Done when the demo equals, line by line and balance by balance, what Settle then creates.

### Phase 4: Settle, undo and the settled state

Done when two batches settle the 20 lines, the statement turns Settled, an undo returns its lines to Checked, every step is in the history, a statement with a settled line cannot be deleted, and the vouchers of a settlement cannot be cancelled outside Undo.

### Phase 5: Screens

Done when the screens of section 6 work in the browser.

### Phase 6: Final check

Done when the 20 lines and a full-year file pass, and the 056 tests follow the new flow.

## 9. Review findings

Of the 056 code this change touches (caveman-review, one line each).

`app/Services/Accounting/BankStatementImporter.php:L281-L291`: 🔴 risk: a missing, group, inactive, renamed or own ledger is a problem that rejects the whole file. Rule 2 wants an empty select. Move missing, inactive and renamed to the matcher; keep group and own as pick checks.

`app/Services/Accounting/BankStatementImporter.php:L289`: 🔴 risk: the contra ledger of another fund is an error ("file belongs to another account"). Under D1 it is the right pick for a transfer between funds. Remove the check; keep only the own contra excluded.

`app/Services/Accounting/BankStatementImporter.php:L97-L103`: 🔴 risk: `$now` and `$after` use the last date of the file and all new lines. A partial batch would always fail the closing check. Use the batch's last date and only the batch's lines.

`app/Services/Accounting/BankStatementImporter.php:L400-L433`: 🔴 risk: the balance gate takes the whole file (`$from`, `$opening`, `$closing`) and rejects at preview. A batch needs the statement balance at the end of its dates, from the line balances, and the result must be a banner, not a rejection.

`app/Services/Accounting/BankStatementImporter.php:L205-L226`: 🟡 risk: undo cancels vouchers and marks the upload undone but knows no lines. The lines must return to Checked and the statement must reopen, in the same transaction.

`app/Services/Accounting/BankStatementImporter.php:L305`: 🟡 risk: the voucher type comes from the code typed in the file. With picks it must come from the picked ledger's parent, else a picked contra ledger posts as Received or Payment.

`app/Services/Accounting/BankStatementImporter.php:L154-L196`: 🟡 risk: the preview lives 30 minutes in the cache, and post takes the file again. 2,000 hand picks would be lost on expiry. State moves to the tables.

`app/Services/Accounting/BankStatementImporter.php:L252-L254`: 🟡 risk: duplicates are looked up in voucher `source_ref` only. Two open statements of one fund could hold the same line. One open statement per fund (D3).

`app/Services/Accounting/BankStatementImporter.php:L527`: 🟡 risk: `source_doc_no` is the file name first, the row last. For audit the reference must come first, so it is never cut and shows in the Voucher list badge, its search and the Ledger report.

`app/Services/Accounting/BankStatementImporter.php:L504-L531`: 🔵 nit: `write()` takes its lines from the in-memory preview. Settle must read the saved lines.

`app/Http/Controllers/Admin/Accounting/StatementUploadController.php:L47-L96`: 🟡 risk: preview and store each take the 10 MB file again, and store flashes and redirects to the upload. Park takes the file once; settle stays on the statement page.

`app/Http/Controllers/Admin/Accounting/StatementUploadController.php:L145-L189`: 🔵 nit: `table()` lists uploads. The list now shows statements. Reuse the join pattern and keep the comment at L155 (joined, not eager loaded, so the `created_by` value is not replaced).

`resources/views/admin/accounting/statement-uploads/index.blade.php:L330-L341`: 🟡 risk: one DataTable of HTML strings. Two Select2 on each of 2,147 rows is 4,294 widgets. Start Select2 on first click.

`app/Http/Controllers/Admin/Accounting/AccountController.php:L189-L210`: 🔵 nit: the `ledgers` endpoint returns 50 rows, has no head filter, and lists the fund's own ledger. Not usable for the picks. Build the statement options feed.

`app/Http/Controllers/Admin/Accounting/VoucherController.php:L74-L76` and `app/Services/Accounting/VoucherService.php:L100-L123`: 🔴 risk: Cancel is offered and accepted for any posted voucher, auto ones included. A statement voucher cancelled on its own leaves its line Settled, and `source_ref` is cleared (L109), so the line could post again. Refuse a `bank.statement` voucher outside Undo and hide its Cancel button.

`app/Models/Accounting/AccStatementUpload.php:L14-L79`: 🟡 risk: nothing stops `delete()` on a settlement row; the vouchers' `source_id` would point at nothing. Add a model guard and restrict on delete in the migration.

`app/Http/Controllers/Admin/Accounting/VoucherController.php:L112-L118`: 🔵 nit: the Voucher screen prints `source_doc_no` as plain text. For `bank.statement` make it a link to the settlement.

`app/Models/Accounting/AccStatementUpload.php:L72-L78`: ❓ q: undo is "newest upload of the fund". With several settlements of one statement the newest must go first, which is right. Test: settle 1, settle 2, undo 1 is refused.

## 10. Decisions

The plan uses these defaults. Change any of them before its phase starts.

| # | Question | Default |
|---|---|---|
| D1 | What "without fund ledger head" removes | Only the selected fund's own bank or cash ledger and its own contra ledger, the self to self case. Other funds' ledgers stay, so a transfer between two accounts is picked as the other fund's contra ledger. The wider reading is to hide every fund ledger (heads Cash at Office, Cash At Bank and most of Contra Assets). Then a transfer between two accounts cannot be posted from a statement, and a batch with one would never pass Check. Say if you mean that |
| D2 | A head matches, its ledger does not | The head is selected and the ledger stays empty |
| D3 | Open statements per fund | One. A second file waits until the first is settled or discarded. Statements of different funds are independent |
| D4 | How long a statement stays | For ever. Settled and discarded statements stay for audit. Nothing is deleted except the lines of a discarded statement |
| D5 | Permissions and approval | The existing three. The same user parks, checks and settles. No second approval |
| D6 | A ledger missing from the chart | Create it in Chart of Accounts, then Re-match. Or pick another ledger |
| D7 | Discard | Only while no line is settled. A reason is required. Lines are deleted; the row and history stay. After the first settle it is refused (section 5.11) |
| D8 | Undo of a settlement | Its lines return to Checked, the statement reopens, the picks stay |
| D9 | Part-settled statement and a newer file for the same fund | Refused until the first statement is settled. Reason: the same lines could sit in two statements. The older statement can instead be settled through its last date |
| D10 | Unit of a partial settle | Whole dates, from the first unsettled line. A date is never split between two settlements, which keeps the balance gate exact |
| D11 | Reference format | `STM0007-R0010`: statement number and sheet row. Numbers are not reused |
| D12 | Reference list in Excel | Built as a last task, dropped if not wanted |
| D13 | Cancel of a settlement's voucher | Only by Undo of the settlement. Not from the Voucher list or screen |
| D14 | A statement whose settlements were all undone | It can be discarded. The undone settlements and the history stay |

## Progress checklist

Every code task ships with PHPUnit tests and Pint. The migration is written only; it runs only after a yes.

Plan

- [x] Read the 056 code and the chart: heads, ledgers, fund and contra links (22 bank, 4 cash office, 26 fund contra ledgers)
- [x] Review the 056 code against the new rules and the partial settlement (section 9)
- [x] Screen design: list, statement page, demo, settle, settled display, history (section 6)
- [x] Worked example of the 20 lines with two settlements (section 11)
- [x] Revision 2: CRUD list, partial settlement, reference, settled display, tracking
- [x] Revision 3: delete lock after a settle, voucher cancel guard, partial settlement rules (sections 5.11, 5.14)

Phase 1: Park the file and track it

- [x] 1.1 Migration, models and factories: `acc_statements`, `acc_statement_lines`, `acc_statement_events`, two columns on `acc_statement_uploads`, restrict on delete on both new links
- [x] 1.2 `StatementService::park`: file read once, lines saved in chunks, `reference_no` on every line, no voucher
- [x] 1.3 `StatementLedgerMatcher`: head and ledger match, status and note per line (section 5.3)
- [x] 1.4 Duplicates (section 5.6): same file reopens its statement, one open statement per fund, posted lines Skipped, all-posted file refused
- [x] 1.5 File problems that still reject (section 5.1); ledger problems no longer do; the balance gate becomes a banner
- [x] 1.6 History events `parked`, `file_reopened`, `matched`
- [x] 1.7 Tests: park saves lines and nothing else; every row of the matching table; every duplicate case; references are unique

Phase 2: Pick and check a batch

- [x] 2.1 Options: heads with their ledgers, own bank or cash and own contra removed, empty heads hidden
- [x] 2.2 Save one pick with the checks of section 5.4; `picked_by`, `picked_at`, event `picked`
- [x] 2.3 Re-match and bulk set, with their events
- [x] 2.4 Balance gate by dates for a batch (section 5.8)
- [x] 2.5 Check through a date: batch rule, refusals of section 5.7, `state`, previews, `checked_by`, `checked_at`, event
- [x] 2.6 Edit ledgers and Discard (reason, only when nothing is settled), with events
- [x] 2.7 Tests: own ledger refused, other fund's contra accepted, warning on another fund's bank ledger, picks lock after Check, Check refuses with a line left, batch holds whole dates, gate fails on a changed ERP balance

Phase 3: Demo vouchers and ledgers

- [x] 3.1 Demo vouchers from the previews, with reference, the voucher layout and the DEMO mark
- [x] 3.2 Line trail (section 5.12)
- [x] 3.3 Demo ledger: balance before the batch, lines, running balance, statement balance compare
- [x] 3.4 Ledger effect from the previews
- [x] 3.5 Tests: the demo writes nothing; the demo equals the vouchers and balances that Settle creates

Phase 4: Settle, undo and the settled state

- [x] 4.1 Settle: lock, read duplicates, gate and `state` again, one transaction, numbered settlement, `voucher_id` and reference in `source_doc_no`, counts, statement settled with `settled_at` when none is left
- [x] 4.2 Remove the preview key, the cache and the file at post; the old preview and store routes are replaced
- [x] 4.3 Undo a settlement: lines back to Checked, statement reopens, newest settlement first
- [x] 4.4 Activity log for park, check, edit ledgers, settle, undo, discard; events for each
- [x] 4.5 Tests: two batches settle the file; the stage is Part settled, then Settled; counts equal the lines; second click refused; a line posted meanwhile; all or nothing; daily then monthly; undo then settle again; undo order
- [x] 4.6 Lock after a settle (section 5.11): Discard refused by the server once a line is settled; settled lines refuse every change (service and line model); restrict on delete
- [x] 4.7 Voucher cancel guard: `VoucherService::cancel` refuses a `bank.statement` voucher outside Undo; Undo uses its own path
- [x] 4.8 Tests of the lock: discard refused after a settle (service and route); discard allowed with nothing settled and after all settlements are undone; settled line pick, re-match, bulk and delete refused; direct voucher cancel refused; undo still cancels; the list shows the lock, not Discard

Phase 5: Screens

- [x] 5.1 Requests, controller, routes (fixed paths before `{statement}`), activity log route coverage test
- [x] 5.2 Statements list: columns, filters, Open, View, Discard (replaced by the lock once a line is settled), empty state
- [x] 5.3 Upload form: Park file, messages of section 5.6
- [x] 5.4 Statement page header and tabs; Lines tab with lazy Select2, saved state, chips, Settle through
- [x] 5.5 Check, the three demo tabs, voucher dialog, line trail
- [x] 5.6 Settle dialog, Settlements tab, settlement page, settled display (section 6.7)
- [x] 5.7 History tab
- [x] 5.8 Voucher list and screen: the Document links to the settlement; no Cancel button on statement vouchers
- [x] 5.9 Reference list in Excel (section 6.11)
- [x] 5.10 Screen tests: permission, list data, pick, check, settle, discard
- [x] 5.11 Create page for the upload form (`statement-uploads/create`): list page keeps the list and a New statement upload button; Park file opens the statement page with the next steps; a list-only user gets 403 and no button
- [x] 5.12 MySQL check of the read queries: `counts()` used `lines` as a column alias, a reserved word in MySQL, so the statement page failed on MySQL while SQLite passed; the alias is now `total`, and the counts and list subqueries were run on the local MySQL
- [x] 5.13 Lines tab columns: Chart of account head, Ledger head, Type, Debit, Credit, State; the Debit (Dr) and Credit (Cr) voucher-head columns, the fund ledger text and the Balance column are removed; test of the headers
- [x] 5.14 Debit and Credit of the Lines tab follow the file (money out Debit, money in Credit); `debit` and `credit` in the lines JSON; test against the 20 lines (Debit 6,355,635.00, Credit 7,050,000.00)
- [x] 5.15 Complete days: `days` and `ready_through` in the batch, the default batch through the last complete day, the labelled date list, the button and the note, live after each pick; tests of the days, the default and a settle through a complete day while a later day has no ledger
- [x] 5.16 Demo vouchers table: the "File said → you picked" column is removed; Debit (Dr) and Credit (Cr) show the head (code – name), then `>>`, then the ledger (code – name) on the next line; `head_code` is added to each side of the demo and `file_said` and `picked` are dropped from it; tests of the headers, the sides and the page script
- [x] 5.17 Voucher modal: a voucher number on the statement page (State column and line trail) opens the posted voucher in the same modal as the demo voucher, with a loading line, the Voucher screen layout, a Posted or Cancelled mark and the totals; new route `lines/{line}/voucher` with `ShowStatementVoucherRequest` (needs the voucher view permission) and `StatementService::postedVoucher()`; the demo voucher modal and this one share one renderer; tests of the JSON, the 404, the 403 and the page markup
- [x] 5.18 Test helper: a workbook stores the second it was written, so two files built from the same rows differed whenever a second ticked over, and the same-file check (a hash of the bytes) failed about one run in three in `test_the_same_file_again_opens_the_statement_and_another_file_is_refused_with_its_link`; the helper now returns a copy of the first file for the same rows, and the test passed ten runs in a row
- [x] 5.19 Ledger report shows every side as the voucher shows it (section 5.15): the other sides carry a Dr or Cr mark, the chart head, `>>` and the ledger on their own lines, in the Ledger report (all accounts and one ledger, with and without both sides), the Cash / Bank book and the Demo ledger tab; `others` with debit, credit, head code and ledger code in `entries()` and `ledger()`; tests of the row sides, the list, the cash book and the demo ledger

Phase 6: Final check

- [x] 6.1 Update the 056 tests to the new flow. No test file is removed without a yes
- [x] 6.2 The 20 lines: Matched and Head only as the matching table says (the test chart gives 16 Matched and 4 Head only; the real file gives 14 and 6), pick the rest, settle in two batches, the Ledger and Trial Balance equal the demo after the second
- [x] 6.3 Full-year file: time park, page load, Check and Settle in three batches. Measured on in-memory SQLite with 2,100 lines: park 0.9 s, lines JSON 0.5 s, page 0.4 s, Check 1.0 to 1.3 s and Settle 3.1 to 3.3 s for each batch of 700 lines. MySQL timing is not measured
- [ ] 6.4 Browser check of the screens on the local database (includes open task 3.8 of plan 056). Open: the migration is run locally, but the page scripts have only had a syntax check, not a browser run
- [x] 6.5 Plan 056 status and the README index follow; Pint

## 11. Worked example: the 20 lines in two settlements

Account 336301, sheet rows 9 to 28 of `Demo Bank Info.xlsx`, as in plan 056 section 10.

**Park.** Fund `1111-001336-301 · Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank)`. The file becomes statement `STM0001`: 20 lines, references `STM0001-R0009` to `STM0001-R0028`, period 27-10-2025 to 18-12-2025. What the statement shows when it opens:

| Row | File head › ledger | Selected on open | Status |
|--:|---|---|---|
| 9 | Contra Assets › 0601010001 (own contra) | Head Contra Assets; ledger empty | Head only |
| 10, 14, 18, 19, 23 | Loan From Directors › 0201080001 Loan MD | Both | Matched |
| 11, 12, 27 | Financial Expense › 0502040006 Bank Charges | Both | Matched |
| 13 | Advance Deposit and Prepayment › 0102070004 CTG Office Rent | Both | Matched |
| 15, 20, 24 | Contra Assets › 0601010001 (own contra) | Head Contra Assets; ledger empty | Head only |
| 16, 17, 21 | Administrative Expenses › 0502030049 Salaries | Both | Matched |
| 22 | Accounts Payable › 0201010003 A4B (not in chart) | Head Accounts Payable; ledger empty | Head only |
| 25 | Accounts Payable › 0201010012 Bangladesh Brush (not in chart) | Head Accounts Payable; ledger empty | Head only |
| 26, 28 | Loan From Directors › 0201080002 Loan Sorifa | Both | Matched |

Matched 14, Head only 6, Unmatched 0. The list row reads: STM0001 · 1111-001336-301 · Demo Bank Info.xlsx · 27-10-2025 · 18-12-2025 · 20 lines · Settled 0 · Pending 20 · Draft.

**Settlement 1: through 06-11-2025.** The batch is rows 9 to 12 (4 lines). Only row 9 needs a pick: the user picks the ledger the cash deposit belongs to. Balance gate: before, the opening 0.00 equals ERP 0.00; after, 0.00 + 1,020,000.00 in − 575.00 out = 1,019,425.00, the statement balance of row 12. Check, read the demo, Settle. Money in 1,020,000.00, money out 575.00, closing 1,019,425.00. List row: Settled 4 of 20, Pending 16, Part settled. From now the statement cannot be deleted: Discard is refused with "STM0001 has 4 settled lines. Undo its settlements first.", the list shows the lock in place of Discard, and the vouchers of rows 9 to 12 have no Cancel button.

**Settlement 2: through 18-12-2025.** The batch is rows 13 to 28 (16 lines). Rows 15, 20, 24 are transfers to account 338675: pick head Contra Assets and ledger `0601010002` (contra ledger of 338675). Rows 22 and 25: create `0201010003` and `0201010012` under Accounts Payable and press Re-match, or pick other ledgers. Balance gate: before, ERP through 06-11-2025 is 1,019,425.00 = the statement balance of row 12; after, 1,019,425.00 + 6,030,000.00 in − 6,355,060.00 out = 694,365.00, the statement balance of row 28. The two settlements together are 7,050,000.00 in and 6,355,635.00 out, as in plan 056. Row 15 converts as:

| Reference | Row | Type | Debit (Dr) | Credit (Cr) | Amount |
|---|--:|---|---|---|--:|
| STM0001-R0015 | 15 | Contra | Contra Assets › Contra 338675 | Cash At Bank › Bank 336301 | 1,000,000.00 |

**Settled.** The statement page says: ✓ Statement STM0001 is settled. Chevron fund 1111-001336-301 · Chevron Lines (C&F) Ltd. · Mercantile Bank PLC (Bank). File Demo Bank Info.xlsx. From 27-10-2025 To 18-12-2025. 20 lines, 2 settlements. The voucher of row 10 carries `STM0001-R0010 · Demo Bank Info.xlsx row 10` in the Voucher list and the Ledger report, and its trail lists file, row, picker, checker, Settlement 1 and the voucher number.
