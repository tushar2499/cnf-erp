# Beximco bill print: Supplier/Export Name

- **Status:** In progress. Built and tested 2026-12-29 (456 bill print tests pass); print of a real local bill open
- **Date:** 2026-12-29
- **Module:** Chevron
- **Related:** `112-chevron-job-supplier.md` (the job's supplier), `106-chevron-beximco-print-container-sizes.md`

## Request

In the Beximco bill print, the empty lower part of the consignee address box shows, when the job has a supplier:

```
Supplier/Export Name:
<supplier>
```

## Behaviour

- The name is the job's supplier. Nothing is typed or saved on the bill.
- With a supplier: the address box splits into two cells of 4 rows each, with no line between them. The supplier starts beside `Invoice No`.
- Without a supplier: the box is one cell of 8 rows, as before.
- `Supplier/Export Name:` is underlined and the name is bold, like the consignee block above it.
- A long name or address wraps and the rows grow. Nothing is cut.
- A partial job's bill with no supplier of its own shows the parent job's, like other job values.
- The Bill Format Guide sample shows a sample supplier and lists it as `Job form`, `Supplier`.
- No other bill format changes. Nevian keeps its empty Supplier box.

## Phases

### Phase 1: print
- [x] `formats/beximco.blade.php`: supplier cell
- [x] `BillController::print()`: load the job's supplier for Beximco
- [x] `BillHeaderFields::JOB_FROM_PARENT`: `supplier_id`

### Phase 2: guide
- [x] `BillSample`: sample supplier and its guide row

### Phase 3: verify
- [x] Tests in `BillPrintFormatTest` and `BillFormatGuideTest`; run the bill print tests; Pint
- [x] Headless browser check of the Beximco print, short and long name
- [ ] Print a real local bill (needs the migrations of plan 112)
