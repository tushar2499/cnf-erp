@extends('chevron.layouts.app')

@section('title', $refund ? 'Edit Money Refund' : 'New Money Refund')

@push('styles')
<style>
    /* A picked account name must not squeeze the holder's name out of sight. */
    #itemsTable .row-holder { min-width: 150px; }
</style>
@endpush

@section('content')
<div class="page-header">
    <h4>
        <i class="fa fa-rotate-left me-2 text-primary"></i>
        {{ $refund ? 'Edit Money Refund — ' . $refund->refund_no : 'New Money Refund' }}
    </h4>
    <a href="{{ route('chevron.cnf.money-refunds.index') }}" class="btn btn-sm btn-outline-secondary">
        <i class="fa fa-arrow-left me-1"></i> Back
    </a>
</div>

<form method="POST"
      action="{{ $refund ? route('chevron.cnf.money-refunds.update', $refund->id) : route('chevron.cnf.money-refunds.store') }}"
      id="refundForm" novalidate>
    @csrf
    @if ($refund) @method('PUT') @endif

    <div class="card mb-3">
        <div class="card-header fw-bold"><i class="fa fa-info-circle me-2"></i>Refund Information</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="refundDate">Money Refund Date <span class="text-danger">*</span></label>
                    <input type="date" name="refund_date" id="refundDate" class="form-control form-control-sm @error('refund_date') is-invalid @enderror"
                           value="{{ old('refund_date', $refund?->refund_date->format('Y-m-d') ?? date('Y-m-d')) }}" required>
                </div>

                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="customerSelect">Party Name <span class="text-danger">*</span></label>
                    <select name="customer_id" id="customerSelect" class="form-select form-select-sm @error('customer_id') is-invalid @enderror" style="width:100%" required>
                        @if ($customerId)
                            <option value="{{ $customerId }}" selected>{{ $customerName }}</option>
                        @endif
                    </select>
                    <div class="small mt-1 d-none" id="advanceChip" aria-live="polite">
                        <i class="fa fa-wallet text-primary me-1"></i>Advance balance
                        <strong class="ms-1" id="advanceBalanceText">0.00</strong>
                        <a href="#" id="advanceStatementLink" target="_blank" rel="noopener" class="ms-2 d-none">Statement</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Payment --}}
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center fw-bold">
            <span><i class="fa fa-list me-2"></i>Payment Details</span>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddRow">
                <i class="fa fa-plus me-1"></i> Add Payment
            </button>
        </div>
        <div class="card-body border-bottom">
            <div class="row">
                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="payType">Payment Method <span class="text-danger">*</span></label>
                    <select name="pay_type" id="payType" class="form-select form-select-sm @error('pay_type') is-invalid @enderror" required>
                        <option value="">--Select Payment Method--</option>
                        @foreach ($payTypes as $payType)
                            <option value="{{ $payType }}" @selected(old('pay_type', $refund?->pay_type) === $payType)>{{ $payType }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0" id="itemsTable" tabindex="-1">
                    <thead class="table-light">
                        <tr>
                            <th style="width:200px">Type</th>
                            <th style="width:190px">Acc No</th>
                            <th>Cheque/Card Holder</th>
                            <th style="width:160px">Cheque/Card No</th>
                            <th style="width:130px" class="text-end">Amount</th>
                            <th style="width:150px">Cheque Date</th>
                            <th style="width:40px"></th>
                        </tr>
                    </thead>
                    <tbody id="itemsBody"></tbody>
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="4" class="text-end">Total Refunded</th>
                            <th class="text-end" id="totalAmountDisplay">0.00</th>
                            <th colspan="2"></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        <div class="card-footer d-none fw-semibold" id="balanceAfter" aria-live="polite"></div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <label class="form-label" for="note">Description</label>
            <textarea name="note" id="note" class="form-control form-control-sm @error('note') is-invalid @enderror" rows="2" maxlength="500" placeholder="Optional remarks...">{{ old('note', $refund?->note) }}</textarea>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm px-4" id="btnSave">
            <i class="fa fa-save me-1"></i> {{ $refund ? 'Update' : 'Save' }}
        </button>
        <a href="{{ route('chevron.cnf.money-refunds.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
$(function () {
    const refundId = @json($refund?->id);
    const accounts = @json($accounts);
    const rowPayTypes = @json($rowPayTypes);
    const existing = @json($existingItems);
    const serverErrors = @json($errors->getMessages());
    const accountTypesByPayment = @json(\App\Models\Chevron\ChevronMoneyReceipt::PAYMENT_ACCOUNT_TYPES);

    const $customer = $('#customerSelect');
    const $save = $('#btnSave');
    const saveHtml = $save.html();

    // null until the party's advance is known.
    let available = null;
    let latestRequest = 0;
    let rowSeq = 0;

    function select2Box($select, options) {
        $select.select2($.extend({
            theme: 'bootstrap-5',
            width: '100%',
            selectionCssClass: 'select2--small',
            dropdownCssClass: 'select2--small',
        }, options));
    }

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function numberFmt(value) {
        return Number(value || 0).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // The refund is posted to the ledger of its account, so only accounts that fit the payment type are offered.
    function accountOptions(selected, paymentType) {
        const allowed = accountTypesByPayment[paymentType];

        return '<option value="">--Select Acc No--</option>' + accounts
            .filter(account => !allowed || allowed.indexOf(account.fund_type) !== -1)
            .map(account => '<option value="' + account.id + '"' + (String(selected) === String(account.id) ? ' selected' : '') + '>' +
                esc(account.account_no) + (account.account_name ? ' — ' + esc(account.account_name) : '') + '</option>')
            .join('');
    }

    function typeOptions(selected) {
        return '<option value="">--Select Payment--</option>' + rowPayTypes
            .map(type => '<option value="' + esc(type) + '"' + (type === selected ? ' selected' : '') + '>' + esc(type) + '</option>')
            .join('');
    }

    function addRow(data) {
        data = data || {};
        const seq = ++rowSeq;

        $('#itemsBody').append('<tr>' +
            '<td><select id="pay-type-' + seq + '" name="items[0][payment_type]" class="form-select form-select-sm row-type" aria-label="Payment type" required>' + typeOptions(data.payment_type) + '</select></td>' +
            '<td><select id="pay-account-' + seq + '" name="items[0][fund_id]" class="form-select form-select-sm row-account" aria-label="Account number" required>' + accountOptions(data.fund_id, data.payment_type) + '</select></td>' +
            '<td><input type="text" name="items[0][cheque_card_holder]" class="form-control form-control-sm row-holder" aria-label="Cheque or card holder" maxlength="255" value="' + esc(data.cheque_card_holder) + '" placeholder="Holder name..."></td>' +
            '<td><input type="text" name="items[0][cheque_card_no]" class="form-control form-control-sm" aria-label="Cheque or card number" maxlength="100" value="' + esc(data.cheque_card_no) + '" placeholder="No..."></td>' +
            '<td><input type="number" id="pay-amount-' + seq + '" name="items[0][amount]" class="form-control form-control-sm text-end row-amount" aria-label="Amount" value="' + esc(data.amount) + '" min="0.01" step="0.01" inputmode="decimal" required placeholder="0.00"></td>' +
            '<td><input type="date" name="items[0][cheque_date]" class="form-control form-control-sm" aria-label="Cheque date" value="' + esc(data.cheque_date) + '"></td>' +
            '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger btn-remove-row" aria-label="Remove payment row"><i class="fa fa-times"></i></button></td>' +
            '</tr>');

        reIndexRows();
        select2Box($('#itemsBody tr').last().find('select'));
    }

    function reIndexRows() {
        $('#itemsBody tr').each(function (i) {
            $(this).find('[name]').each(function () {
                $(this).attr('name', $(this).attr('name').replace(/items\[\d+\]/, 'items[' + i + ']'));
            });
        });
    }

    function refundTotal() {
        let total = 0;
        $('#itemsBody .row-amount').each(function () { total += parseFloat($(this).val()) || 0; });

        return Math.round(total * 100) / 100;
    }

    // The balance line is information only: a refund has no limit, and the balance may go below zero.
    function showTotals() {
        const total = refundTotal();
        const show = available !== null && total > 0;
        // `|| 0` keeps a rounding remainder from printing as -0.00.
        const after = show ? Math.round((available - total) * 100) / 100 || 0 : 0;

        $('#totalAmountDisplay').text(numberFmt(total));
        $('#balanceAfter').toggleClass('d-none', !show)
            .toggleClass('text-danger', after < 0)
            .text(show ? 'Balance after refund: BDT ' + numberFmt(after) : '');
    }

    function loadAdvance() {
        const customerId = $customer.val();
        const request = ++latestRequest;

        available = null;
        $('#advanceChip').addClass('d-none');
        showTotals();

        if (!customerId) {
            return;
        }

        $.get('{{ route('chevron.cnf.money-refunds.party-advance') }}', { customer_id: customerId, refund_id: refundId || '' })
            .done(function (data) {
                if (request !== latestRequest) {
                    return;
                }
                available = Number(data.balance);

                $('#advanceBalanceText').toggleClass('text-danger', available < 0).text('BDT ' + numberFmt(available));
                $('#advanceStatementLink').toggleClass('d-none', !data.statement_url).attr('href', data.statement_url || '#');
                $('#advanceChip').removeClass('d-none');
                showTotals();
            });
    }

    function toastErrors(messages) {
        const list = [].concat(messages).filter((message, i, all) => message && all.indexOf(message) === i);
        if (!list.length || typeof Swal === 'undefined') {
            return;
        }

        const options = {
            toast: true,
            position: 'top-end',
            icon: 'error',
            showConfirmButton: false,
            showCloseButton: true,
            timer: 4500 + (list.length - 1) * 1500,
            timerProgressBar: true,
        };

        if (list.length === 1) {
            options.title = list[0];
        } else {
            options.title = 'Please fix the following:';
            options.html = '<ul class="text-start mb-0 ps-3">' + list.map(message => '<li>' + esc(message) + '</li>').join('') + '</ul>';
        }

        Swal.fire(options);
    }

    function focusField(id) {
        let element = id ? document.getElementById(id) : null;
        if (!element) {
            return;
        }
        if ($(element).hasClass('select2-hidden-accessible')) {
            element = $(element).next('.select2').find('.select2-selection')[0];
        }
        element.scrollIntoView({ behavior: 'smooth', block: 'center' });
        element.focus({ preventScroll: true });
    }

    select2Box($customer, {
        ajax: {
            url: '{{ route('chevron.cnf.money-refunds.search-parties') }}',
            dataType: 'json',
            delay: 300,
            data: params => ({ q: params.term }),
            processResults: data => ({ results: data.results }),
        },
        minimumInputLength: 2,
        placeholder: 'Enter minimum 2 characters',
        allowClear: true,
    });
    select2Box($('#payType'));

    $customer.on('select2:select select2:clear', loadAdvance);

    $('#btnAddRow').on('click', function () { addRow(); });

    $(document).on('click', '.btn-remove-row', function () {
        $(this).closest('tr').remove();
        reIndexRows();
        showTotals();
    });

    $(document).on('change', '.row-type', function () {
        const $account = $(this).closest('tr').find('.row-account');
        // A selection that no longer fits the payment type is dropped.
        $account.html(accountOptions($account.val(), $(this).val())).trigger('change.select2');
    });

    $(document).on('input', '.row-amount', showTotals);

    $('#refundForm').on('submit', function (e) {
        const errors = [];

        if (!$('#refundDate').val()) { errors.push({ id: 'refundDate', msg: 'Select the refund date.' }); }
        if (!$customer.val()) { errors.push({ id: 'customerSelect', msg: 'Select a party.' }); }
        if (!$('#payType').val()) { errors.push({ id: 'payType', msg: 'Select the payment method.' }); }

        const $rows = $('#itemsBody tr');
        if (!$rows.length) { errors.push({ id: 'itemsTable', msg: 'Add at least one payment row.' }); }

        $rows.each(function (i) {
            const $type = $(this).find('.row-type');
            const $account = $(this).find('.row-account');
            const $amount = $(this).find('.row-amount');
            const label = 'Payment row ' + (i + 1) + ': ';

            if (!$type.val()) { errors.push({ id: $type.attr('id'), msg: label + 'select a type.' }); }
            if (!$account.val()) { errors.push({ id: $account.attr('id'), msg: label + 'select the account the money is paid from.' }); }
            if (!(parseFloat($amount.val()) > 0)) { errors.push({ id: $amount.attr('id'), msg: label + 'enter an amount greater than 0.' }); }
        });

        if (errors.length) {
            e.preventDefault();
            toastErrors(errors.map(error => error.msg));
            focusField(errors[0].id);
            return;
        }

        $save.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Saving…');
    });

    // A page restored by the Back button must be usable again.
    $(window).on('pageshow', function (e) {
        if (e.originalEvent.persisted) {
            $save.prop('disabled', false).html(saveHtml);
        }
    });

    if (existing.length) {
        existing.forEach(item => addRow(item));
    } else {
        addRow();
    }
    showTotals();
    loadAdvance();

    toastErrors(Object.values(serverErrors).flat());
});
</script>
@endpush
