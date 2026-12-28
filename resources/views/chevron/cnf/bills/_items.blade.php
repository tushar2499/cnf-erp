{{-- Right side: the charge rows of the bill --}}
<div class="section-card">
    <div class="form-header d-flex justify-content-between align-items-center">
        <span><i class="fa fa-list me-1" aria-hidden="true"></i> Bill Items</span>
        <span class="d-flex gap-1">
            {{-- The customer's fixed charges are added by this button, never by themselves. Hidden until the customer has some. --}}
            <button type="button" class="btn btn-sm btn-light py-0 px-2 d-none" id="addCustomerCharges">
                <i class="fa fa-plus me-1" aria-hidden="true"></i><span id="addCustomerChargesLabel">Add customer charges</span>
            </button>
            <button type="button" class="btn btn-sm btn-light py-0 px-2" id="addRow">
                <i class="fa fa-plus me-1" aria-hidden="true"></i> Add Row
            </button>
        </span>
    </div>
    <div class="section-body p-0">
        <div class="expense-add-message d-none" id="chargesMessage" role="status" aria-live="polite"></div>
        {{-- Above the table, so it stays in view with the Add Row button --}}
        <div class="rows-error {{ $errors->has('rows') ? '' : 'd-none' }}" id="rowsError" role="alert">
            <i class="fa fa-exclamation-circle me-1" aria-hidden="true"></i>
            <span id="rowsErrorText">{{ $errors->first('rows') ?: 'Add at least one bill item before saving.' }}</span>
        </div>
        {{-- The column widths and the scrolling are in _styles --}}
        <div class="table-responsive bill-items-wrap">
            <table class="table table-bordered mb-0" id="rowsTable">
                <thead>
                    <tr>
                        <th scope="col">SL</th>
                        <th scope="col"><span class="visually-hidden">Remove</span></th>
                        <th scope="col">Expense Category</th>
                        <th scope="col">Particular Info (Head)</th>
                        <th scope="col">Amount</th>
                        <th scope="col">Receipt</th>
                        <th scope="col" class="text-center">VAT</th>
                        <th scope="col">Note</th>
                    </tr>
                </thead>
                <tbody id="rowsBody"></tbody>
            </table>
        </div>
        <div class="rows-empty d-none" id="rowsEmpty">No bill items. Use Add Row, add from Job Expenses, or type the Sub Total in Summary.</div>
    </div>
</div>

{{-- Beximco: the Less E-Payment row is worked out, not typed. It has no field names, so it is not submitted: the
    save builds it again. --}}
@if ($lessEPaymentHead)
    <template id="ePaymentRowTemplate">
        <tr class="epayment-row table-light">
            <td class="sl-no text-center fw-bold" style="font-size:.72rem;"></td>
            <td></td>
            <td style="font-size:.72rem;">{{ $lessEPaymentCategory }}</td>
            <td style="font-size:.72rem;">
                <span class="badge bg-info text-dark me-1">Less E-Payment</span>{{ $lessEPaymentHead->name }}
            </td>
            <td>
                <input type="text" class="form-control form-control-sm epayment-amount text-end"
                    aria-label="Less E-Payment amount" readonly tabindex="-1" style="font-size:.72rem;">
            </td>
            <td></td>
            <td></td>
            <td></td>
        </tr>
    </template>
@endif

{{-- Row template --}}
<template id="rowTemplate">
    <tr>
        <td class="sl-no text-center fw-bold" style="font-size:.72rem;"></td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-row" title="Remove row"
                aria-label="Remove row"><i class="fa fa-times" aria-hidden="true"></i></button>
        </td>
        <td>
            <select name="rows[0][expense_category_id]" class="form-select form-select-sm cat-select"
                aria-label="Expense category" style="font-size:.72rem;">
                <option value="">-- Category --</option>
                @foreach ($expenseCategories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
        </td>
        <td>
            <select name="rows[0][expense_head_id]" class="form-select form-select-sm head-select"
                aria-label="Expense head" style="font-size:.72rem;">
                <option value="">-- Head --</option>
                @foreach ($expenseHeads as $h)
                    <option value="{{ $h->id }}" data-cat="{{ $h->expense_category_id }}">
                        {{ $h->name }}</option>
                @endforeach
            </select>
        </td>
        <td>
            <input type="number" name="rows[0][amount]" class="form-control form-control-sm row-amount text-end"
                aria-label="Amount" step="0.01" value="0" style="font-size:.72rem;">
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
            <input type="text" name="rows[0][note]" class="form-control form-control-sm row-note" aria-label="Note"
                placeholder="e.g. 01 x 2000" maxlength="255" style="font-size:.72rem;">
        </td>
    </tr>
</template>
