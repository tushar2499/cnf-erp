# 140: Chevron bill: enter bill items by category

**Status:** built and checked on 2026-12-30, with the three defaults below. No migration.

## Goal

The biller adds a category, then adds its expense heads under it. A head from another category can be added into a category.

Today every row has its own Category and Head dropdown. The category hides all other heads, the head names are cut off, and rows of one category end up scattered.

## Layout

```
Bill Items                                              [+ Add customer charges]
Add category  [ Search a category...                                        v ]

SL  x  Particular Info (Head)                Amount    Receipt          VAT  Note
 PORT & JETTY   2 items                      8,333.30
 1  x  EMPTY CONTAINER CHARGE              1,161.50    Receiptable v    [ ]  [      ]
 2  x  PORT CHARGE NO:                     7,171.80    Receiptable v    [ ]  [      ]
       [ Search a head to add to PORT & JETTY...                             v ]
 General        2 items                      6,206.00
 3  x  COVERVAN DEMURRAGE CHARGE           5,000.00    Receiptable v    [ ]  [      ]
 4  x  LABOUR CHARGE  (JETTY EXPENSES)     1,206.00    Receiptable v    [ ]  [      ]
       [ Search a head to add to General...                                  v ]
```

It stays one table with one sticky header, one line per row, and left-right and up-down scroll. The Category column goes away, so head names get its width.

## How it works

1. **Add category** lists the active bill categories that are not on the bill yet. Picking one opens its block and focuses its head search.
2. **Head search** in a block lists that category's heads first, then every other category's heads under their category names. It searches head and category names.
3. A head from another category is saved under the block's category and prints there. The row shows the head's own category in small text.
4. A head already on the bill is shown disabled, with the block it is in.
5. Picking a head adds the row with its default amount and Receipt value, then focuses Amount. Enter in Amount or Note goes back to the block's head search. Enter never saves the bill.
6. **Add new expense head** in a block's search preselects that block's category.
7. Clicking the head in a row changes it, using the same search.
8. A small **Move** button on a row moves it to another block, from a searchable list. This keeps what the Category dropdown does today.
9. Job expense "+", Add all receiptable, customer charges and container charges put each row in the head's own category block. A missing block is created.
10. An empty block has a remove button and is not saved.
11. Categories with the same name share one block, as the print already joins them by name. Each saved row keeps its own category.
12. The Less E-Payment row stays under the last Customs Duty row. It names its print category when that is a different block.
13. A sub total typed on a bill without rows works as today.

Added beyond the request: the block's item count and total (to check a category at a glance), the Enter loop (faster typing) and the Move button.

## Not changed

Database, save rules, totals, VAT, commission, vouchers, print views, the job expense form and the other companies.

## Review of the form before this change

- `app/Http/Controllers/Chevron/BillController.php:L74-78`: 🔵 nit: the heads are sent three times (row `<option>` list and two JSON lists). Drop the `<option>` list.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L1857`: 🟡 risk: `filterHeads()` hides the heads of other categories. Offer all of them, own category first.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L1490`: 🔴 bug: nothing stops Enter in Amount or Note from saving the whole bill (found by reading the code). Block it in item rows.
- `resources/views/chevron/cnf/bills/_items.blade.php:L87`: 🟡 risk: every row holds its own head list (General alone has 1,217 of 1,764). With all heads offered, a 71-row bill would hold about 125,000 options. Keep only the chosen one per row and search a shared list.
- `app/Services/Chevron/BillReceiptable.php:L100`: 🟡 risk: the form's Receipt default reads the head's category, but the saved item is judged by its own category. They differ once a head sits in another block. Use the block's category.
- `app/Http/Requests/Chevron/Bill/StoreBillRequest.php:L141`: 🟡 risk: a repeated head is refused, but 356 saved bills already repeat one. They cannot be saved from the form until a line is removed. See D3.

## Decisions (defaults taken on approval)

| # | Question | Default |
|---|----------|---------|
| D1 | Rows are saved in the order on screen. Saving an old bill with mixed categories puts same-category lines together. Prints that list lines one after another (DBL Pharma, Healthcare Group, and inside the parts of BAT, Beximco, Everest and Nuvista) show the new order. Is that all right? | Yes |
| D2 | "Add Row" goes away, so every new line starts from a head. Only 3 of 27,762 saved lines have no head, and they still open and save. Is that all right? | Yes |
| D3 | The same head twice on one bill is refused. Keep that rule? | Keep it |

Note: some bill heads belong to categories not marked for bills, such as D/O SECTION and DELIVERY SECTION. The head search finds them in any block. To offer such a category in **Add category**, tick it for bills in Expense Categories.

## Phases

### Phase 1: form data

- [x] 1.1 Remove the head `<option>` list from the row template, so the form searches one shared list.
- [x] 1.2 Give the form the category part of the Receipt rule, so the default follows the block.

### Phase 2: grouped table

- [x] 2.1 `_items.blade.php`: Add category field, block heading, row and block footer templates, hidden category on each row.
- [x] 2.2 `_scripts.blade.php`: build the blocks from the saved or returned rows; count only item rows; number, name and total them.
- [x] 2.3 `_styles.blade.php`: column widths and block headings, keeping the sticky header and both scrolls.

### Phase 3: head search and keyboard

- [x] 3.1 One head search used by block footers and rows: own category first, limited result count, added heads disabled.
- [x] 3.2 "Add new expense head" works inside it; the job expense form stays as it is.
- [x] 3.3 Pick a head, type the amount, press Enter, search the next one.

### Phase 4: other ways of adding

- [x] 4.1 Job expenses, receiptable, customer and container charges go to the right block.
- [x] 4.2 Less E-Payment row, Receipt defaults, VAT notes and the Move button.

### Phase 5: check

- [x] 5.1 Update `BillEntryFormTest` and add tests: a cross-category head saves and prints under the block; the Receipt default follows the block.
- [x] 5.2 Run the bill entry, Less E-Payment, receiptable and print tests, then Pint.
- [x] 5.3 Browser check on a private database copy: new bill by keyboard only, the 71-row bill, a failed save, a narrow screen.

## Checked on 2026-12-30

- Bill, Less E-Payment, bill print and bill voucher tests pass.
- Seven older tests still fail because their test data sends no bill type: six in `BillEntryFormTest` and one in `ExpenseHeadApplicabilityTest`. They were left as they are.
- Browser check on a private database copy: new bill by keyboard, head of another category, Move, remove, failed save, job expense buttons, a 20-line bill saved again with the same lines, the 71-line bill opened, a narrow screen.
- Not clicked in the browser: the customer charge and container charge buttons. They add rows the same way as the job expense buttons.
