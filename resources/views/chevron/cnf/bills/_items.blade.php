{{-- Right side: the charge rows of the bill, in blocks by category (context/plans/140) --}}
<div class="section-card">
    <div class="form-header d-flex justify-content-between align-items-center">
        <span><i class="fa fa-list me-1" aria-hidden="true"></i> Bill Items</span>
        {{-- The customer's fixed charges are added by this button, never by themselves. Hidden until the customer has some. --}}
        <button type="button" class="btn btn-sm btn-light py-0 px-2 d-none" id="addCustomerCharges">
            <i class="fa fa-plus me-1" aria-hidden="true"></i><span id="addCustomerChargesLabel">Add customer charges</span>
        </button>
    </div>
    <div class="section-body p-0">
        <div class="expense-add-message d-none" id="chargesMessage" role="status" aria-live="polite"></div>
        {{-- Above the table, so it stays in view with the category field --}}
        <div class="rows-error {{ $errors->has('rows') ? '' : 'd-none' }}" id="rowsError" role="alert">
            <i class="fa fa-exclamation-circle me-1" aria-hidden="true"></i>
            <span id="rowsErrorText">{{ $errors->first('rows') ?: 'Add at least one bill item before saving.' }}</span>
        </div>
        {{-- Not submitted: it only opens a block. A category already on the bill is taken off the list. --}}
        <div class="add-category">
            <label class="bill-form-label mb-0" for="addCategory">Add category</label>
            <div class="add-category-field">
                <select id="addCategory" class="form-select form-select-sm">
                    <option value=""></option>
                    @foreach ($expenseCategories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        {{-- The column widths and the scrolling are in _styles. Each category is a tbody, added by the script. --}}
        <div class="table-responsive bill-items-wrap">
            <table class="table table-bordered mb-0" id="rowsTable">
                <thead>
                    <tr>
                        <th scope="col">SL</th>
                        <th scope="col"><span class="visually-hidden">Remove or move</span></th>
                        <th scope="col">Particular Info (Head)</th>
                        <th scope="col">Amount</th>
                        <th scope="col">Receipt</th>
                        <th scope="col" class="text-center">VAT</th>
                        <th scope="col">Note</th>
                    </tr>
                </thead>
            </table>
        </div>
        <div class="rows-empty d-none" id="rowsEmpty">No bill items. Add a category, add from Job Expenses, or type the Sub Total in Summary.</div>
    </div>
</div>

{{-- One category: its heading, its rows and the head search that adds to it --}}
<template id="blockTemplate">
    <tbody class="bill-block">
        <tr class="block-head">
            <th colspan="3" scope="rowgroup">
                <span class="block-title"></span>
                <span class="block-count"></span>
            </th>
            <th class="block-total text-end"></th>
            <th colspan="3">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-block d-none"
                    title="Remove category" aria-label="Remove category">
                    <i class="fa fa-times" aria-hidden="true"></i>
                </button>
            </th>
        </tr>
        <tr class="block-add">
            <td colspan="2" class="text-center text-success"><i class="fa fa-plus" aria-hidden="true"></i></td>
            <td>
                <select class="form-select form-select-sm head-adder">
                    <option value=""></option>
                </select>
            </td>
            <td colspan="4"></td>
        </tr>
    </tbody>
</template>

{{-- Beximco: the Less E-Payment row is worked out, not typed. It has no field names, so it is not submitted: the
    save builds it again. --}}
@if ($lessEPaymentHead)
    <template id="ePaymentRowTemplate">
        <tr class="epayment-row table-light" data-category="{{ $lessEPaymentCategory }}">
            <td class="sl-no text-center fw-bold" style="font-size:.72rem;"></td>
            <td></td>
            <td style="font-size:.72rem;">
                <span class="badge bg-info text-dark me-1">Less E-Payment</span>{{ $lessEPaymentHead->name }}
                <span class="head-from d-none ms-1"></span>
            </td>
            <td>
                <input type="text" class="form-control form-control-sm epayment-amount text-end"
                    aria-label="Less E-Payment amount" placeholder="0.00" readonly tabindex="-1"
                    style="font-size:.72rem;">
            </td>
            <td></td>
            <td></td>
            <td></td>
        </tr>
    </template>
@endif

{{-- Row template. The category is the block the row sits in, so it is a hidden field. --}}
<template id="rowTemplate">
    <tr class="bill-row">
        <td class="sl-no text-center fw-bold" style="font-size:.72rem;"></td>
        <td class="row-actions">
            <input type="hidden" name="rows[0][expense_category_id]" class="row-category">
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-row"
                title="Remove row" aria-label="Remove row"><i class="fa fa-times" aria-hidden="true"></i></button>
            <span class="move-box">
                <select class="move-row" aria-label="Move to another category">
                    <option value=""></option>
                </select>
            </span>
        </td>
        <td>
            <div class="head-cell">
                <div class="head-box">
                    <select name="rows[0][expense_head_id]" class="form-select form-select-sm head-select"
                        aria-label="Expense head" style="font-size:.72rem;">
                        <option value=""></option>
                    </select>
                </div>
                <span class="head-from d-none"></span>
            </div>
        </td>
        <td>
            <input type="number" name="rows[0][amount]" class="form-control form-control-sm row-amount text-end"
                aria-label="Amount" step="0.01" value="0" placeholder="e.g. 500.00" style="font-size:.72rem;">
        </td>
        <td>
            <select name="rows[0][receiptable]" class="form-select form-select-sm row-receiptable"
                aria-label="Receiptable or non-receiptable" style="font-size:.72rem;">
                <option value="Yes">Receiptable</option>
                <option value="No" selected>Non-receiptable</option>
            </select>
        </td>
        <td class="text-center">
            <label class="vat-check">
                <input type="checkbox" name="rows[0][apply_vat]" value="1" class="form-check-input row-vat"
                    aria-label="Apply VAT">
            </label>
        </td>
        <td>
            <input type="text" name="rows[0][note]" class="form-control form-control-sm row-note"
                aria-label="Note" placeholder="e.g. 01 x 2000" maxlength="255" style="font-size:.72rem;">
        </td>
    </tr>
</template>
