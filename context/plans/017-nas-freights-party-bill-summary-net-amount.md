# NAS Freights: Net Amount and VAT in customer bill reports

Status: In progress
Date: 2026-11-30
Module: NAS Freights

Related: none.

## Problem

Party Bill Summary shows the VAT-inclusive amount as **Net Amount**. The bill form and the stored data are correct. Only the report reads them wrongly.

| Bill | Net shown | Net expected | VAT | Total |
|---|---|---|---|---|
| NAS-L-DK-IM-2026-0000425 | 11,730.00 | 10,200.00 | 1,530.00 | 11,730.00 |
| NAS-L-DK-LC-2026-0000426 | 12,903.00 | 11,220.00 | 1,683.00 | 12,903.00 |
| NAS-L-DK-IM-2026-0000427 | 35,190.00 | 30,600.00 | 4,590.00 | 35,190.00 |

These bills are on the server. The local database does not have them, but it has 7 bills of the same shape with the same fault.

## Root cause

Commit `f764e90` (2026-11-09) changed what `sub_total` means. The reports were not updated.

| | Before `f764e90`, and imported bills | After `f764e90` |
|---|---|---|
| `line_amount` | before VAT | price + AIT + **VAT** |
| `sub_total` | before VAT | **includes VAT** |
| `total_amount` | sub + demurrage + TDS + VAT | sub + demurrage + TDS |
| item `vat_amount` | 0 | row VAT |

## Review findings

- `party-bill-summary.blade.php:L131`, `L64`: 🔴 bug: `sub_total` printed as Net Amount, so VAT is inside Net. Use the bill's net amount.
- `party-bill-summary-print.blade.php:L151`, `L53`: 🔴 bug: same.
- `party-bill-summary-pdf.blade.php:L100`, `L43`: 🔴 bug: same.
- `ReportController.php:L229`, `L225` (Excel): 🔴 bug: same.
- `bill-details.blade.php:L126`, `bill-details-print.blade.php:L95`, `bill-details-pdf.blade.php:L95`, `ReportController.php:L356`: 🔴 bug: VAT is calculated again on `line_amount`, which already includes it. Net, VAT and Total are all too high.
- `customer-bills/mushak.blade.php:L227`: 🔴 bug: sums `line_amount`, then adds `vat_amount` again. Mushak-6.3 is a VAT document. Sum `net_amount`.
- `party-bill-summary.blade.php:L108` and the three exports: 🟡 risk: no demurrage column, so Net + TDS + VAT does not equal Total when a bill has demurrage.
- `party-bill-summary-print.blade.php:L78`: 🟡 risk: float sum can produce "100 Paisa" in the amount in words. Round `$totalAmt` to 2 decimals.
- `ReportController.php:L229`, `L363`: 🔵 nit: `fromArray` leaves zero cells blank. Pass strict null comparison.
- `party-bill-summary-pdf.blade.php:L82`: 🔵 nit: PDF has no Remarks column; screen, print and Excel do.

## Fix

No migration and no data change.

### 1. One definition of net amount

Add to `NasFreightsCustomerBill`:

```php
/**
 * Bill amount before VAT (price base + AIT), demurrage excluded.
 */
public function getNetAmountAttribute(): float
{
    return round((float) $this->sub_total - (float) $this->items->sum('vat_amount'), 2);
}

public function getDemurrageTotalAttribute(): float
{
    return round((float) $this->items->sum('demurrage_amount'), 2);
}
```

Items are already eager loaded in `getBills()`, so this adds no query.

**Do not use `sub_total - vat_amount` from the bill row.** Older and imported bills already store `sub_total` before VAT (258 bills locally), and VAT would be subtracted twice. Item `vat_amount` is 0 on those bills, so the formula above leaves them unchanged.

### 2. Party Bill Summary (screen, print, PDF, Excel)

- Net Amount and its total use `net_amount`.
- Add a **Dem. Amt** column after Net Amount, so that Net + Dem + TDS + VAT = Total.
- Keep numbers right aligned, with the same two-decimal format. Keep the `table-responsive` wrapper.
- Print column widths (A4 portrait): SL 2.5, Job 7.5, Bill No 8.5, Date 6.5, LC 9.5, Invoice 8.5, Net 9, Dem 7.5, TDS % 3.8, TDS 7.5, VAT % 4.2, VAT 9, Total 9.5, Remarks 6.5.
- The print view clipped long amounts with an ellipsis (`1,784,898.…`). Number cells no longer clip, and the table font is 7pt.
- PDF column widths (A4 landscape): SL 3, Job 9, Bill No 11, Date 7, LC 11, Invoice 13, Net 8, Dem 7, TDS % 4, TDS 6, VAT % 4, VAT 8, Total 9.
- Excel grows from `A:M` to `A:N`. Update merges, number formats, totals and widths.

### 3. Bill Details (screen, print, PDF, Excel)

Add `vatAmountAt()` to `NasFreightsCustomerBillItem` and use it in all four outputs:

- Net = `net_amount` (`line_amount - vat_amount`).
- VAT = the stored item `vat_amount` when it is above 0. Otherwise `line_amount × vat_percent`, which keeps older bills as they are today.
- Total = Net + Demurrage + VAT.

This report has no TDS column, so on a bill with TDS its total stays lower than the bill total. That is unchanged by this plan.

### 4. Mushak-6.3

`customer-bills/mushak.blade.php:L227`: sum `net_amount` instead of `line_amount`.

## Decisions (recommended defaults apply unless changed)

1. Net Amount **includes AIT**, as the printed bill does (`net_amount`). The alternative is price only, plus a separate AIT column.
2. **Add** the Dem. Amt column to Party Bill Summary.
3. **Fix Bill Details and Mushak-6.3 too.** They have the same root cause.

## Tests

`tests/Feature/NasFreights/CustomerBillReportAmountTest.php` (9 tests, passing):

- [x] Bill made by the form with 15% VAT: Net 10,200.00, VAT 1,530.00, Total 11,730.00.
- [x] Older or imported bill: Net stays equal to `sub_total`.
- [x] Bill with AIT, TDS and demurrage: Net + Dem + TDS + VAT = Total.
- [x] Print, PDF and Excel give the same figures as the screen.
- [x] Bill Details counts VAT once, for both kinds of bill.
- [x] Mushak-6.3 counts VAT once.

The other NAS Freights tests have 22 failures that happen with and without this change: `BillItemDescriptionTest` 19, `FreightExportBookingTest` 2, `CustomerBillPrintFormatTest` 1.

Not done: the PDF still has no Remarks column.

## Check on the server (read only)

Lists bills that will still not add up after the fix. Locally this gives 17 old imported bills whose stored figures do not match either formula.

```sql
SELECT b.bill_no, b.sub_total, b.tds_amount, b.vat_amount, b.total_amount,
       COALESCE(SUM(i.vat_amount), 0) AS item_vat,
       COALESCE(SUM(i.demurrage_amount), 0) AS demurrage
FROM nas_freights_customer_bills b
LEFT JOIN nas_freights_customer_bill_items i ON i.bill_id = b.id
GROUP BY b.id, b.bill_no, b.sub_total, b.tds_amount, b.vat_amount, b.total_amount
HAVING ABS(b.total_amount - (b.sub_total - item_vat) - demurrage - b.tds_amount - b.vat_amount) > 1;
```

## Deploy

Code only. Run `php artisan view:clear` on the server afterwards.

## Progress checklist

- [x] Audit and root cause
- [x] Model methods
- [x] Party Bill Summary: screen, print, PDF, Excel
- [x] Bill Details: screen, print, PDF, Excel
- [x] Mushak-6.3
- [x] Tests and Pint
- [ ] Server check and deploy
