# BAT bills priced by container count

Status: Planned, not started. Open questions are in section 3
Date: 2026-12-28
Module: Chevron
Related: `024` to `026` customer billing rules, `035` print formats, `079` bill VAT, `091` job container and LCL lines
Source: `BRITISH AMERICAN TOBBACCO.xlsm`, sheet `BILL` (cell formulas and cell notes)

## 1. What changes

British American Tobacco (BAT) prices its C & F and Transport bills by the number of containers. The customer's fixed charges get three settings, and "Add customer charges" on the bill works out each amount from the job's container lines.

Customer form, fixed charges (same flat table, three new columns):

```
Category | Head                | Case | Amount   | Per         | Free containers | VAT % | Note
C&F      | Per additional ...  | FCL  | 3,304.35 | Container   | 1               | 15    |
C&F      | Examination ...     | FCL  | 5,956.52 | Consignment |                 | 15    | up to 3 containers
```

Bill for a job with 5 containers, case FCL: the first row gives (5 - 1) x 3,304.35 = 13,217.40, note `x 4`, VAT ticked, VAT % 15. The amount stays editable.

The same job lines drive both bills. The C & F bill uses case `FCL` or `LCL`. The Transport bill uses a case such as `40 ft: Gazipur`.

No new table and no BAT-only calculation code. Saved bills are not changed.

## 2. Review of the current code

- `app/Services/Chevron/CustomerBillingRules.php:L195`: 🟡 risk: a charge is one flat amount. It cannot use a container count. Add basis, free containers and VAT %.
- `app/Services/Chevron/CustomerBillingRules.php:L96`: 🔴 bug (data): BAT's only commission rule is `LCL`, so a new FCL bill picks it and fills 10,000. An agency commission row would charge it twice. Remove the rule.
- `app/Models/Chevron/ChevronCustomer.php` `syncHeadAmounts`: 🔴 bug if missed: it lists its columns. Add the three new ones.
- `app/Http/Controllers/Chevron/BillController.php:L455`: 🔴 bug if missed: `customerRules` lists the charge fields the rules card gets.
- `resources/views/chevron/cnf/bills/_scripts.blade.php:L829`: 🟡 risk: the button sends amount and note only. It must also tick VAT and set the VAT %.
- `resources/views/chevron/cnf/bills/_items.blade.php`: ❓ q: the bill form has no Qty or Rate inputs. The count goes into the note (D7).
- `formats/bat.blade.php:L223`: 🟡 risk: VAT prints as one line. The sheet shows rate without VAT and 15% on each line.
- `formats/bat.blade.php:L192`: 🔵 nit: the subject has no container size. The sheet shows `(5X40 Feet DRY)`.
- BAT customer (local database): 🔴 bug (data): no bill format, so it prints General. Transport charges hold the old cell-note rates, chassis is 2,500 per container, FCL examination is missing.
- Expense heads: 🟡 risk: "after 1" and "after 3" share the head `SEA PER ADDITIONAL CONTAINER AFTER CONTAINER CTG`, and a bill takes one charge per head.

## 3. Decisions (defaults, change before the build if wrong)

**Confirm D1, D2 and D3 before phase 3 and phase 4. They change money or the printed bill.**

| # | Question | Default |
|---|---|---|
| D1 | Rate per container after 3 | **3,478.26 + 15% = 4,000** (sheet formula and old bills). The cell note says 6,500 |
| D2 | Transport rates | **Sheet formulas** (20 ft Gazipur 39,826.09 + 15% = 45,800, used on old bills). The cell notes say 43,000 and are treated as old |
| D3 | How VAT prints | **Rate without VAT and 15% on each line**, as on the sheet. The bill total can differ from the sheet by 0.01 |
| D4 | Manik rates (only in a cell note) | The two Manik charges stay as they are: no VAT %, per consignment |
| D5 | Dhaka rate (no formula in the sheet) | No Dhaka charge. The user picks Savar or Gazipur |
| D6 | On-chassis delivery permission | 5,700 + 15% per consignment for FCL and LCL, as the sheet formula does |
| D7 | Where the count shows | In the note (`GAZIPUR, TRAILER x 2`). No Qty or Rate columns on the bill form |
| D8 | Job with no container lines | Per-container charges are not added. A message asks to add the lines on the job. The 987 existing BAT jobs have none (local database) |
| D9 | Job with both 20 ft and 40 ft | All containers are counted. The user corrects the Transport rows |
| D10 | Heads for "after 1" and "after 3" | Two new heads. The old head stays for old bills |
| D11 | BAT commission rule | Removed. Agency commission is a charge row, as on the sheet |
| D12 | BAT billing notes "per additional container" (3,800 and 6,500) | Removed, the charge rows replace them. The other four notes stay |

VAT % is one more setting than the two proposed first (Per, Free containers). Without it the button cannot tick VAT, and D3 cannot work.

## 4. Data and rules

### 4.1 New columns on `chevron_customer_head_amounts`

| Column | Type | Default | Meaning |
|---|---|---|---|
| `charge_basis` | string 12 | `consignment` | `consignment` or `container` |
| `free_containers` | unsigned small integer | 0 | Containers not charged. Used only with `container` |
| `vat_rate` | decimal 5,2, nullable | null | When set, the added row has VAT ticked |

Existing charges of other customers keep working as before with the defaults. `amount` stays the rate.

### 4.2 Calculation (only in `CustomerBillingRules`)

- Container count: the sum of the quantity of the job's container lines. With no lines, the job's `no_of_container` when it is a whole number. Else unknown.
- `consignment`: amount = rate.
- `container`: quantity = count - free containers. Amount = quantity x rate, 2 decimals. The note gets `x quantity`. Quantity 0 or less: the charge is not offered. Count unknown: not added, with the message of D8.
- VAT %: the button ticks VAT on the row. It fills the bill's VAT % only when that field is blank.
- A head already on the bill keeps its amount, as today.

### 4.3 BAT charges (rates without VAT, all VAT % 15)

| Case | Head | Rate | Per | Free |
|---|---|---|---|---|
| FCL | `SEA AGENCY COMMISSION FOR ST CONTAINER CTG` | 10,000.00 | consignment | |
| FCL | `SEA PER ADDITIONAL CONTAINER AFTER 1 CONTAINER CTG` (new) | 3,304.35 | container | 1 |
| FCL | `EXAMINATION AT PORT UP TO CONTAINERS` | 5,956.52 | consignment | |
| FCL | `SEA PER ADDITIONAL CONTAINER AFTER 3 CONTAINERS CTG` (new) | 3,478.26 | container | 3 |
| FCL | `ON CHASSIS DELIVERY PERMISSION FOR TAKING OUT FCL CONTAINERS PER CONSIGNMENT` | 5,700.00 | consignment | |
| FCL | `STAMP CHARGE WITH COMMISSION`, note `110 x 8` | 880.00 | consignment | |
| LCL | agency commission head as above | 8,695.65 | consignment | |
| LCL | examination head as above | 4,347.83 | consignment | |
| LCL | on-chassis permission head as above | 5,700.00 | consignment | |
| LCL | stamp head as above, note `110 x 8` | 880.00 | consignment | |

Transport charges, head `CTG PORT TO`, per container, free 0:

| Case | Rate | Note |
|---|---|---|
| 20 ft: Gazipur | 39,826.09 | `GAZIPUR, TRAILER` |
| 20 ft: Savar | 39,826.09 | `SAVAR, TRAILER` |
| 20 ft: Kushtia | 65,043.48 | `KUSHTIA, TRAILER` |
| 40 ft: Gazipur | 40,608.70 | `GAZIPUR, TRAILER` |
| 40 ft: Savar | 43,043.48 | `SAVAR, TRAILER` |
| 40 ft: Kushtia | 69,565.22 | `KUSHTIA, TRAILER` |
| Cover van | 22,956.52 | `COVERVAN` |

Receiptable charges (welfare fund, survey, wharf rent and so on) are not fixed charges. They come from the job expenses as today.

### 4.4 BAT print (`formats/bat.blade.php`)

- Part A line with VAT ticked: RATE = the line amount, Quan/Vat = `15%`, TAKA = amount plus its VAT. The last such line takes the rounding difference, so part A adds up to the saved bill. No separate VAT line in part A.
- Lines without VAT, part B and the Transport layout print as today.
- Subject: from the job's container lines, for example `(5X40 Feet DRY)`. Size is the leading digits of the container type. `RF` or `HR` in the type means `REEFER`, else `DRY`. Two sizes join with `+`. With no lines the subject prints as today.

Setting the BAT format also prints BAT's old bills in the BAT layout. Their saved values do not change.

## 5. Phases

### Phase 1: the three charge settings

- [ ] 1.1 Migration: add `charge_basis`, `free_containers` and `vat_rate` to `chevron_customer_head_amounts`
- [ ] 1.2 `ChevronCustomerHeadAmount` fillable and casts, `ChevronCustomer::syncHeadAmounts`
- [ ] 1.3 Validation and messages in `ValidatesBillingRules`
- [ ] 1.4 Customer form: Per, Free containers and VAT % in each charge row (visible column label, placeholder, error under the field). Free containers is disabled for Consignment
- [ ] 1.5 Customer view and activity log line show the three settings
- [ ] 1.6 Tests: save, edit, validation, old rows keep the defaults

### Phase 2: calculation on the bill

- [ ] 2.1 `ChevronJob` method for the container count (4.2)
- [ ] 2.2 `CustomerBillingRules::heads` returns rate, quantity, amount, note and VAT %
- [ ] 2.3 `BillController` `billingSuggestion` and `customerRules` pass the count and the new fields
- [ ] 2.4 Bill form: the button fills amount and note, ticks VAT, fills a blank VAT %, shows the message of D8. The rules card says "per container after 1"
- [ ] 2.5 Tests: 1, 3 and 5 containers, LCL job, no container lines, other customers unchanged

### Phase 3: BAT print

- [ ] 3.1 Part A rate, VAT % and amount per line
- [ ] 3.2 Subject with size and count
- [ ] 3.3 Tests in `BillPrintFormatTest`: line values, part A total equals the saved bill, subject with and without lines

### Phase 4: BAT data, by migration

The migration finds the customer and heads by name, does nothing when they are missing, and is safe to run again.

- [ ] 4.1 Add the two new heads in the category of the old "after container" head
- [ ] 4.2 Set BAT's bill format to British American Tobacco and remove the `LCL` commission rule
- [ ] 4.3 Replace BAT's fixed charges with 4.3, keeping the two Manik rows (D4)
- [ ] 4.4 Remove the two "per additional container" notes (D12)
- [ ] 4.5 `down()` puts the old charges, rule and notes back
- [ ] 4.6 Test: run, run again, roll back

### Phase 5: verify

- [ ] 5.1 Pint and the affected tests pass
- [ ] 5.2 Browser check, after a yes to run the migrations locally: 5 x 40 ft FCL C & F bill totals 49,117.01 before receiptable lines
- [ ] 5.3 Browser check: 1 x 20 ft Gazipur Transport bill totals 45,800.00

## 6. Not in this plan

- Container pricing for other customers (they can use the same settings later).
- Qty and Rate inputs on the bill form.
- Changes to saved bills or old job container data.
- Extra sea service charges without a rate in the sheet (they stay as notes).
