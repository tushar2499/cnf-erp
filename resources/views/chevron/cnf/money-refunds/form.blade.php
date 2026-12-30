@extends('chevron.layouts.app')

@section('title', $refund ? 'Edit Money Refund' : 'New Money Refund')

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

    <div class="card" style="max-width: 640px">
        <div class="card-body">
            <div class="row mb-3">
                <label class="col-sm-3 col-form-label col-form-label-sm" for="refundDate">Date <span class="text-danger">*</span></label>
                <div class="col-sm-9">
                    <input type="date" name="refund_date" id="refundDate" class="form-control form-control-sm @error('refund_date') is-invalid @enderror"
                           value="{{ old('refund_date', $refund?->refund_date->format('Y-m-d') ?? date('Y-m-d')) }}" required>
                    @error('refund_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="row mb-3">
                <label class="col-sm-3 col-form-label col-form-label-sm" for="customerSelect">Customer <span class="text-danger">*</span></label>
                <div class="col-sm-9">
                    <select name="customer_id" id="customerSelect" class="form-select form-select-sm @error('customer_id') is-invalid @enderror" style="width:100%" required>
                        <option value=""></option>
                        @if ($customerId)
                            <option value="{{ $customerId }}" selected>{{ $customerName }}</option>
                        @endif
                    </select>
                    @error('customer_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    <div class="small mt-1 d-none" id="advanceLine" aria-live="polite">
                        <span id="advanceText"></span>
                        <a href="#" id="advanceStatement" class="ms-2 d-none" target="_blank" rel="noopener">Statement</a>
                    </div>
                </div>
            </div>

            <div class="row mb-3">
                <label class="col-sm-3 col-form-label col-form-label-sm" for="fundSelect">Account <span class="text-danger">*</span></label>
                <div class="col-sm-9">
                    <select name="fund_id" id="fundSelect" class="form-select form-select-sm @error('fund_id') is-invalid @enderror" style="width:100%" required>
                        <option value=""></option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" @selected((string) old('fund_id', $refund?->fund_id) === (string) $account->id)>
                                {{ $account->account_no }}{{ $account->account_name ? ' — ' . $account->account_name : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('fund_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="row mb-3">
                <label class="col-sm-3 col-form-label col-form-label-sm" for="amount">Amount <span class="text-danger">*</span></label>
                <div class="col-sm-9">
                    <input type="number" name="amount" id="amount" step="0.01" min="0.01" inputmode="decimal" placeholder="e.g. 5000.00"
                           class="form-control form-control-sm text-end @error('amount') is-invalid @enderror"
                           value="{{ old('amount', $refund?->amount) }}" aria-describedby="amountError balanceAfter" required>
                    <div class="invalid-feedback" id="amountError" role="alert">@error('amount') {{ $message }} @enderror</div>
                    <div class="small text-muted mt-1 d-none" id="balanceAfter" aria-live="polite"></div>
                </div>
            </div>

            <div class="row">
                <label class="col-sm-3 col-form-label col-form-label-sm" for="note">Note</label>
                <div class="col-sm-9">
                    <input type="text" name="note" id="note" maxlength="500" placeholder="e.g. Cheque no. 001234"
                           class="form-control form-control-sm @error('note') is-invalid @enderror" value="{{ old('note', $refund?->note) }}">
                    @error('note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('chevron.cnf.money-refunds.index') }}" class="btn btn-outline-secondary btn-sm">Cancel</a>
            <button type="submit" class="btn btn-primary btn-sm px-4" id="btnSave">
                <i class="fa fa-save me-1"></i> {{ $refund ? 'Update' : 'Save' }}
            </button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
$(function () {
    const refundId = @json($refund?->id);
    const money = value => Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const $customer = $('#customerSelect');
    const $amount = $('#amount');
    const $save = $('#btnSave');
    const saveHtml = $save.html();
    const boxed = { theme: 'bootstrap-5', width: '100%', selectionCssClass: 'select2--small', dropdownCssClass: 'select2--small' };

    // null until the customer's advance is known.
    let available = null;
    let latestRequest = 0;

    $customer.select2($.extend({
        ajax: {
            url: '{{ route('chevron.cnf.money-refunds.search-parties') }}',
            dataType: 'json',
            delay: 300,
            data: params => ({ q: params.term }),
            processResults: data => ({ results: data.results }),
        },
        minimumInputLength: 2,
        placeholder: 'Search customer, e.g. SMC',
        allowClear: true,
    }, boxed));

    $('#fundSelect').select2($.extend({ placeholder: 'Select the account the money is paid from' }, boxed));

    // Information only: a refund has no limit, and the balance may go below zero.
    function showBalanceAfter() {
        const value = parseFloat($amount.val());
        const show = available !== null && value > 0;
        // `|| 0` keeps a rounding remainder from printing as -0.00.
        const after = show ? Math.round((available - value) * 100) / 100 || 0 : 0;

        $('#balanceAfter').toggleClass('d-none', !show)
            .toggleClass('text-danger', after < 0)
            .toggleClass('text-muted', after >= 0)
            .text(show ? 'Balance after refund: ' + money(after) : '');
    }

    function loadAdvance() {
        const customerId = $customer.val();
        const request = ++latestRequest;

        available = null;
        $('#advanceLine').addClass('d-none');
        showBalanceAfter();

        if (!customerId) {
            return;
        }

        $.get('{{ route('chevron.cnf.money-refunds.party-advance') }}', { customer_id: customerId, refund_id: refundId || '' })
            .done(function (data) {
                if (request !== latestRequest) {
                    return;
                }
                available = Number(data.balance);

                $('#advanceText').toggleClass('text-danger', available < 0).text('Available advance: ' + money(available));
                $('#advanceStatement').toggleClass('d-none', !data.statement_url).attr('href', data.statement_url || '#');
                $('#advanceLine').removeClass('d-none');
                showBalanceAfter();
            });
    }

    $customer.on('select2:select select2:clear', loadAdvance);
    $amount.on('input', function () {
        $amount.removeClass('is-invalid');
        showBalanceAfter();
    });

    $('#refundForm').on('submit', function () {
        $save.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Saving…');
    });

    // A page restored by the Back button must be usable again.
    $(window).on('pageshow', function (e) {
        if (e.originalEvent.persisted) {
            $save.prop('disabled', false).html(saveHtml);
        }
    });

    const $firstError = $('#refundForm .is-invalid').first();
    if ($firstError.length) {
        ($firstError.hasClass('select2-hidden-accessible') ? $firstError.next('.select2').find('.select2-selection') : $firstError).trigger('focus');
    }

    loadAdvance();
});
</script>
@endpush
