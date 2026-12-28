{{-- The Commission and Fixed charges panes of the Bill Rules tab (context/plans/026 and 025). The Notes pane is in index.blade.php.
     Needs $billHeads: the active bill expense heads (id, name, expense_category_id) and $billCategories: their categories (id, name).
     The category box is only a filter for the head box. The form posts the head, and the category follows from it.
     The rows are built by _billing-rules-script.
     The table classes (bill-rules-table, rule-error, rule-col-actions) are in index.blade.php. --}}

@push('styles')
    <style>
        .cus-rule-pills .nav-link {
            font-size: .8rem;
            padding: .35rem .85rem;
            color: #0f766e;
            border: 1px solid #99d8cf;
            margin-right: .35rem;
        }

        .cus-rule-pills .nav-link.active {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }

        .rule-pill-count {
            margin-left: .4rem;
            min-width: 1.2rem;
            display: inline-block;
            font-size: .7rem;
            font-weight: 700;
            line-height: 1.2rem;
            text-align: center;
            border-radius: 999px;
            background: rgba(15, 118, 110, .14);
        }

        .cus-rule-pills .nav-link.active .rule-pill-count {
            background: rgba(255, 255, 255, .25);
        }

        .rule-pill-count:empty {
            display: none;
        }

        /* The hidden header text is positioned. Without a positioned parent it sits past the scroll area and widens the page. */
        #paneCommission .table-responsive,
        #paneCharges .table-responsive {
            position: relative;
        }

        #commissionTable {
            min-width: 840px;
        }

        #commissionTable .cm-type {
            flex: 0 0 6.5rem;
            width: 6.5rem;
        }

        /* Fixed columns: a long head name is cut with "…" and does not squeeze the boxes beside it (plan 093) */
        #headAmountsTable {
            table-layout: fixed;
            min-width: 1245px;
        }

        #headAmountsTable .ha-col-case {
            width: 130px;
        }

        #headAmountsTable .ha-col-note {
            width: 165px;
        }

        /* The rows scroll under a header that stays. A field that takes the focus is not left under it. */
        #paneCharges .table-responsive {
            max-height: 60vh;
            overflow: auto;
            scroll-padding-top: 3.5rem;
        }

        #headAmountsTable thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            white-space: normal;
            background: #fff;
            box-shadow: inset 0 -1px 0 #dee2e6;
        }

        /* The × sits over the end of a chosen name */
        #headAmountsTable .select2-selection__rendered {
            padding-right: 0.625rem;
        }

        /* The arrows of a number box would take the room of the number */
        #headAmountsTable input[type="number"] {
            -moz-appearance: textfield;
            appearance: textfield;
        }

        #headAmountsTable input[type="number"]::-webkit-inner-spin-button,
        #headAmountsTable input[type="number"]::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        /* The select2 box stands in for the hidden select, so the error colour must reach it. */
        #headAmountsTable select.is-invalid + .select2-container .select2-selection {
            border-color: #dc3545;
        }
    </style>
@endpush

{{-- ══ Commission ══ --}}
<div class="tab-pane fade show active" id="paneCommission" role="tabpanel" aria-labelledby="pillCommission" tabindex="0">
    <div id="commissionRulesNote" class="small mb-2" role="status" aria-live="polite"></div>

    <div class="table-responsive">
        <table class="table table-sm align-middle bill-rules-table mb-2" id="commissionTable">
            <thead>
                <tr>
                    <th scope="col" style="width:19%">Condition</th>
                    <th scope="col" style="width:16%">Based on</th>
                    <th scope="col" style="width:14%">Up to</th>
                    <th scope="col" style="width:28%">Commission</th>
                    <th scope="col" style="width:15%">Minimum amount</th>
                    <th scope="col" class="rule-col-actions" style="width:3.5rem"><span class="visually-hidden">Remove</span></th>
                </tr>
            </thead>
        </table>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-3">
        <button type="button" class="btn btn-sm btn-outline-success" id="btnAddCommissionRow">
            <i class="fa fa-plus me-1" aria-hidden="true"></i> Add row
        </button>
        <div class="form-check mb-0 d-none" id="commissionSliceBox">
            <input class="form-check-input" type="checkbox" id="commissionSliced">
            <label class="form-check-label small" for="commissionSliced">Each band has its own rate
                <span class="text-muted">(the rate applies only to the part of the value inside the band)</span></label>
        </div>
    </div>
</div>

{{-- ══ Fixed charges ══ --}}
<div class="tab-pane fade" id="paneCharges" role="tabpanel" aria-labelledby="pillCharges" tabindex="0">
    <div id="headAmountsNote" class="small mb-2" role="status" aria-live="polite"></div>

    <div class="table-responsive">
        <table class="table table-sm align-middle bill-rules-table mb-2" id="headAmountsTable">
            <thead>
                <tr>
                    <th scope="col" style="width:200px">Expense category</th>
                    <th scope="col">Expense head</th>
                    <th scope="col" class="ha-col-case">Case</th>
                    <th scope="col" style="width:110px">Amount</th>
                    <th scope="col" style="width:140px">Per</th>
                    <th scope="col" style="width:80px">Free containers</th>
                    <th scope="col" style="width:70px">VAT %</th>
                    <th scope="col" class="ha-col-note">Note</th>
                    <th scope="col" class="rule-col-actions"><span class="visually-hidden">Move or remove</span></th>
                </tr>
            </thead>
            <tbody id="headAmountsBody"></tbody>
        </table>
    </div>

    <button type="button" class="btn btn-sm btn-outline-success" id="btnAddHeadAmount">
        <i class="fa fa-plus me-1" aria-hidden="true"></i> Add charge
    </button>
</div>

{{-- The conditions and cases this customer uses, rebuilt from the fields so one name is typed the same way every time --}}
<datalist id="billingCaseList"></datalist>

{{-- One commission row. It is a table body of its own so the error line can sit right under the row. --}}
<template id="commissionRowTemplate">
    <tbody class="commission-row">
        <tr>
            <td><input type="text" class="form-control form-control-sm cm-case" list="billingCaseList" maxlength="100" autocomplete="off" placeholder="All bills"></td>
            <td>
                <select class="form-select form-select-sm cm-base">
                    <option value="INVOICE VALUE">Invoice value</option>
                    <option value="ASSESSABLE">Assessable value</option>
                </select>
            </td>
            <td><input type="number" class="form-control form-control-sm cm-upto" step="any" inputmode="decimal" placeholder="No limit"></td>
            <td>
                <div class="input-group input-group-sm">
                    <select class="form-select cm-type">
                        <option value="rate">Rate %</option>
                        <option value="fixed">Fixed</option>
                    </select>
                    <input type="number" class="form-control cm-value" step="any" inputmode="decimal" placeholder="e.g. 0.25">
                </div>
            </td>
            <td><input type="number" class="form-control form-control-sm cm-min" step="any" inputmode="decimal" placeholder="e.g. 3000"></td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger cm-remove"><i class="fa fa-times" aria-hidden="true"></i></button>
            </td>
        </tr>
        <tr class="commission-error-row d-none">
            <td colspan="7" class="border-0 pt-0"><div class="rule-error" role="alert"></div></td>
        </tr>
    </tbody>
</template>

{{-- One fixed charge --}}
<template id="headAmountRowTemplate">
    <tr class="head-amount-row">
        <td>
            <select class="form-select form-select-sm ha-category">
                <option value=""></option>
                @foreach ($billCategories as $billCategory)
                    <option value="{{ $billCategory->id }}">{{ $billCategory->name }}</option>
                @endforeach
            </select>
        </td>
        <td>
            <select class="form-select form-select-sm ha-head">
                <option value=""></option>
                @foreach ($billHeads as $billHead)
                    <option value="{{ $billHead->id }}" data-category="{{ $billHead->expense_category_id }}">{{ $billHead->name }}</option>
                @endforeach
            </select>
        </td>
        <td><input type="text" class="form-control form-control-sm ha-case" list="billingCaseList" maxlength="100" autocomplete="off" placeholder="All bills"></td>
        <td><input type="number" class="form-control form-control-sm ha-amount text-end" step="any" inputmode="decimal" placeholder="e.g. 1500.00"></td>
        <td>
            <select class="form-select form-select-sm ha-basis">
                <option value="consignment">Consignment</option>
                <option value="container">Container</option>
            </select>
        </td>
        <td><input type="number" class="form-control form-control-sm ha-free text-end" step="any" inputmode="numeric" placeholder="e.g. 1" disabled></td>
        <td><input type="number" class="form-control form-control-sm ha-vat text-end" step="any" inputmode="decimal" placeholder="e.g. 15"></td>
        <td>
            <input type="text" class="form-control form-control-sm ha-note" maxlength="255" autocomplete="off" placeholder="e.g. Per consignment">
            <div class="rule-error d-none" role="alert"></div>
        </td>
        <td class="text-nowrap">
            <button type="button" class="btn btn-sm btn-outline-secondary ha-up"><i class="fa fa-arrow-up" aria-hidden="true"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary ha-down"><i class="fa fa-arrow-down" aria-hidden="true"></i></button>
            <button type="button" class="btn btn-sm btn-outline-danger ha-remove"><i class="fa fa-times" aria-hidden="true"></i></button>
        </td>
    </tr>
</template>

@push('scripts')
    @include('chevron.stakeholders.customers._billing-rules-script')
@endpush
