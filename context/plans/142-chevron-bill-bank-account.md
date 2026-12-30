# 142 — Chevron bill: choose a bank account, print it on the BAT bill

**Status:** built and tested 2026-12-30 with the D1 to D3 defaults. The local migration (4.3) waits for a yes; the live part of the browser check (4.4) is open.

## Request

The Bill Information card (bill create and edit) gets an optional bank account dropdown. When an account is chosen, its details print on the bill. For now only the British American Tobacco (BAT) print uses it.

The request says "brand dropdown" once and "bank" twice. It is read here as **bank**.

## Decisions (defaults, approved 2026-12-30; D1 changed the same day)

| # | Question | Default | Other choice |
|---|----------|---------|--------------|
| D1 | What does the BAT bill print when no account is chosen? | **No bank lines** (changed 2026-12-30; the first build printed the fixed Mercantile text) | The fixed Mercantile text |
| D2 | Which bills show the dropdown? | Every bill (only BAT prints it for now) | BAT customers only |
| D3 | Which accounts are listed? | All active accounts of type Bank on the Chevron "Account Numbers" screen | A "Show on bill" tick per account |

D3: the local database has 22 such accounts. Several are held in the name of NAS Trading, NAS Freights or individuals, and they would all be listed.

## Design

**Field** (Bill Information, third row):

```
| Bill Type | Bill Date | Billing Case | Quantity Remark |
| OPC/IV/BC/IC           | HS Code                       |
| Remarks                | Bank Account                  |
```

- `Remarks` goes from `col-12` to `col-md-6`; `Bank Account` is `col-md-6` beside it. Both stack on small screens.
- Visible label `Bank Account`, placeholder `Select bank account`, no `*`.
- Select2 (search, because of 22 long options), `allowClear` so the choice can be removed, `width: 100%`.
- Option text is `AccFund::optionLabel()`: bank, branch, account number, account name.
- A validation error shows under the field, tied to it with `aria-errormessage`, as Bill Type does.

**Data:** `chevron_bills.bank_fund_id`, nullable, foreign key to `acc_funds`, restrict on delete (funds are never deleted, plan 132). The bill keeps the account id only and the print reads the account as it is now, the same way plan 131 treats job values.

**Print:** in `formats/bat.blade.php`, both the C & F and the Transport layout use the same bank block.

| Printed label | Source when an account is chosen |
|---------------|----------------------------------|
| Bank Name | `bank_name` |
| Branch Name | `branch_name` |
| A/C Name | `account_name` |
| Routing No | `routing_number` |
| A/C No | `account_no` |

`PO No` and `Vendor Code` do not change. Without an account no bank line prints, and `PO No` shares the `Vendor Code` row. A value the account does not have prints neither its label nor a blank. No bank value is written in the view.

**Moved 2026-12-30:** the bank block prints under the totals, not at the top. It replaces the document dates and the fixed "Standard Chartered Bank" line, so BAT no longer prints Original Document Received On, Arrived On, Shipment Cleared On or Delivery On. `PO No` and `Vendor Code` stay at the top. Each value the account has is one full-width line: the two columns of the first layout left holes where a value was missing.

## Account data that affects the print

Seen in the local database on 2026-12-30. These are corrected on the Account Numbers screen, not in code.

- No Chevron bank account has a routing number. The `140260939` printed today exists only in the BAT view, so a chosen account prints a blank routing number until one is saved.
- Some bank and branch names hold underscores or prefixes (`City_Bank_PLC`, `Dhaka_CDTejgaon Gulshan Link Road`) and print as stored.
- Some accounts have no bank name; the bank is written inside the account name.

## Review of the code this touches

- `bat.blade.php:L150-153`: 🟡 risk: bank name, branch, account and routing are typed into the view. Print from the bill's account.
- `AccFund.php:L105`: 🔴 bug: an account with a branch and no `bank_name` gets a label starting ", ". Join with `implode(', ', array_filter(...))`.
- `StoreBillRequest::rules()`: 🟡 risk: no rule for `quantity_remark` (`varchar(255)`), so a longer value fails at the database. Not part of this plan.
- `bat.blade.php:L344`: ❓ q: "Bank Name: Standard Chartered Bank" under the document dates is also typed in. It is the document bank, not the payment account, and stays.

## Phases

Line numbers in `_scripts.blade.php` and `BillController.php` move often; find places by name.

### Phase 1 — data

- [x] 1.1 Migration: add `bank_fund_id` to `chevron_bills`.
- [x] 1.2 `ChevronBill`: fillable, integer cast, `bankFund()` belongsTo `AccFund`.
- [x] 1.3 `AccFund::optionLabel()`: no leading comma without a bank name.

### Phase 2 — form and save

- [x] 2.1 `BillController::formData()` takes the bill and returns `bankAccounts`: Chevron, type Bank, active, plus the bill's saved account if it is now inactive; ordered by bank name, then account name.
- [x] 2.2 `create.blade.php`: the field above, keeping `old()` after a failed save.
- [x] 2.3 `_scripts.blade.php`: start Select2 on the field.
- [x] 2.4 `StoreBillRequest` (update inherits it): `nullable`, `AccFund::existsRule('chevron-lines')`, type Bank, active or the bill's saved account; attribute name `bank account`.
- [x] 2.5 `BillController::prepareData()`: save `bank_fund_id`, `null` when blank.
- [x] 2.6 `BillController::activitySnapshot()`: log the account's label.

### Phase 3 — print

- [x] 3.1 `BillController::print()`: load `bankFund`.
- [x] 3.2 `bat.blade.php`: bank block from `$bill->bankFund`, none without it (D1). Update the header comment.
- [x] 3.3 Format guide (`BillSample`): give the sample bill an account and add the row "Bank account — Bill form, Bank Account". This goes beyond the request; without it the guide of plan 111 does not say where the BAT bank lines come from.

### Phase 4 — verify

- [x] 4.1 New `tests/Feature/Chevron/BillBankAccountTest.php`:
  - saves a chosen account, and `null` when blank;
  - refuses another company's account, a Cash account and an inactive one;
  - edit keeps a saved account that is now inactive;
  - BAT C & F and Transport prints show the chosen account and not the Mercantile text;
  - BAT print without an account has no bank line;
  - another format's print shows no account.
- [x] 4.2 Run that file, `BillPrintFormatTest`, `BillFormatGuideTest` and `BillEntryFormTest`; run Pint on changed files.
- [ ] 4.3 Run the new migration on the local database, **after a yes**.
- [ ] 4.4 Browser: pick, clear and save the account on create and edit; print a BAT bill with the longest bank and branch names and check that nothing is cut and the signature block stays whole.

## Verification (2026-12-30)

- `BillBankAccountTest`: 13 pass.
- `tests/Feature/Chevron` and `BillVoucherTest`: 1718 pass, 11 fail. The same 11 failed before the change.
- Rendered from test data in headless Chrome: the field is as high as its neighbours and cuts long text with an ellipsis; the BAT print wraps the longest bank, branch and account names without cutting them.
- Still open in the browser: picking, clearing and saving on the real pages (after 4.3), and the printed page break with a full bill.

## Changes against the plan

- 2.1: the list is read inside `formData()`; `ChevronBill::bankAccountChoice()` holds the rule for both the list and the validation.
- 2.5: the column is written only when an account is chosen or one is to be cleared, as `round_off` is.
- Four tests build their schema by hand and now create the two fund tables (`tests/CreatesFundTables.php`). `BillHeaderFieldsTest` lists `bankFund` as not being header information.

## Not included

- Other print formats, the General print and the bill view page.
- A default account per customer.
- Bill imports: imported bills have no account.
