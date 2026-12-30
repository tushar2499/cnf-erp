@extends('chevron.layouts.app')

@section('title', $bill ? 'Edit Bill' : 'New Bill')

@section('content')
    @include('chevron.cnf.bills._styles')

    @include('chevron.cnf._page-hdr-styles')

    <div class="page-hdr">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <i class="fa fa-file-alt text-primary" aria-hidden="true"></i>
            <h6 class="mb-0 fw-bold">
                @if ($bill)
                    Edit Bill &mdash; <span class="text-primary">{{ $bill->bill_no }}</span>
                @else
                    Bill Entry
                @endif
            </h6>
            @if ($bill)
                <span class="badge bg-primary ms-1">{{ $bill->bill_no }}</span>
                <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-bs-toggle="modal" data-bs-target="#changeNumberModal">
                    <i class="fa fa-pencil-alt me-1" aria-hidden="true"></i>Change No
                </button>
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            {{-- A new bill is not saved yet, so it has nothing to print or view (context/plans/143). --}}
            @if ($bill && ($canPrint ?? false))
                <a href="{{ route('chevron.cnf.bills.print', $bill->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark js-bill-print">
                    <i class="fa fa-print me-1" aria-hidden="true"></i> Print
                </a>
            @endif
            @if ($bill && ($canView ?? false))
                <a href="{{ route('chevron.cnf.bills.show', $bill->id) }}" class="btn btn-sm btn-outline-primary">
                    <i class="fa fa-eye me-1" aria-hidden="true"></i> View
                </a>
            @endif
            <a href="{{ route('chevron.cnf.bills.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back to List
            </a>
        </div>
    </div>

    @if ($otherBranch ?? null)
        <div class="alert alert-info d-flex align-items-start gap-2 py-2 mb-2" role="note">
            <i class="fa fa-code-branch mt-1" aria-hidden="true"></i>
            <div>Editing a {{ $otherBranch }} branch bill. It stays in that branch.</div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show py-2 mb-2" role="alert">
            <ul class="mb-0 small">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <form method="POST" id="billForm"
        action="{{ $bill ? route('chevron.cnf.bills.update', $bill->id) : route('chevron.cnf.bills.store') }}">
        @csrf
        @if ($bill)
            @method('PUT')
        @endif

        <div class="row g-3 mb-3">
            {{-- Left: job information and job expenses --}}
            <div class="col-12 col-xl-5">
                @include('chevron.cnf.bills._job-panel')
            </div>

            {{-- Right: what the bill needs --}}
            <div class="col-12 col-xl-7">
                <div class="section-card">
                    <div class="form-header"><i class="fa fa-file-invoice me-1" aria-hidden="true"></i> Bill
                        Information</div>
                    <div class="section-body">
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="bill-form-label" for="billType">Bill Type <code>*</code> </label>
                                <select name="bill_type" id="billType" class="form-select bill-input @error('bill_type') is-invalid @enderror" required
                                    aria-describedby="billTypeNote" @error('bill_type') aria-invalid="true" aria-errormessage="billTypeError" autofocus @enderror>
                                    <option value="">-- Select --</option>
                                    @foreach ($billTypes as $t)
                                        <option value="{{ $t }}"
                                            {{ old('bill_type', $bill?->bill_type) === $t ? 'selected' : '' }}>
                                            {{ $t }}</option>
                                    @endforeach
                                </select>
                                @error('bill_type')
                                    <div class="invalid-feedback" id="billTypeError">{{ $message }}</div>
                                @enderror
                                {{-- The bill types the selected job already has (the script fills it). --}}
                                <div class="form-text" id="billTypeNote" aria-live="polite"></div>
                            </div>
                            <div class="col-md-3">
                                <label class="bill-form-label" for="billDate">Bill Date <span
                                        class="text-danger">*</span></label>
                                <input type="date" name="bill_date" id="billDate" class="form-control bill-input"
                                    value="{{ old('bill_date', $bill?->bill_date?->format('Y-m-d') ?? $today) }}"
                                    required>
                            </div>
                            <div class="col-md-3">
                                {{-- The customer's cases come with the job (the script fills the list). A saved case stays chosen until then. --}}
                                @php $savedCase = old('billing_case', $bill?->billing_case); @endphp
                                <label class="bill-form-label" for="billingCase">Billing Case</label>
                                <select name="billing_case" id="billingCase" class="form-select bill-input"
                                    {{ filled($savedCase) ? '' : 'disabled' }}>
                                    @if (filled($savedCase))
                                        <option value="{{ $savedCase }}" selected>{{ $savedCase }}</option>
                                    @else
                                        <option value="">—</option>
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="bill-form-label" for="quantityRemark">Quantity Remark</label>
                                <input type="text" name="quantity_remark" id="quantityRemark"
                                    class="form-control bill-input"
                                    placeholder="Quantity Remark"
                                    value="{{ old('quantity_remark', $bill?->quantity_remark) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="bill-form-label" for="opcIvBcIc">OPC/IV/BC/IC</label>
                                <input type="text" name="opc_iv_bc_ic" id="opcIvBcIc" class="form-control bill-input"
                                    maxlength="255" placeholder="e.g. OPC, IV, BC or IC number"
                                    value="{{ old('opc_iv_bc_ic', $bill?->opc_iv_bc_ic) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="bill-form-label" for="hsCode">HS Code</label>
                                <input type="text" name="hs_code" id="hsCode" class="form-control bill-input"
                                    maxlength="255" placeholder="e.g. 3004.90.99"
                                    value="{{ old('hs_code', $bill?->hs_code) }}">
                            </div>
                            <div class="col-md-6">
                                <label class="bill-form-label" for="remarks">Remarks</label>
                                <input type="text" name="remarks" id="remarks" class="form-control bill-input"
                                    placeholder="Remark"
                                    value="{{ old('remarks', $bill?->remarks) }}">
                            </div>
                            <div class="col-md-6">
                                {{-- Optional: printed for payment on the formats that show it (context/plans/142). --}}
                                <label class="bill-form-label" for="bankFundId">Bank Account</label>
                                <select name="bank_fund_id" id="bankFundId" class="form-select bill-input @error('bank_fund_id') is-invalid @enderror"
                                    @error('bank_fund_id') aria-invalid="true" aria-errormessage="bankFundIdError" @enderror>
                                    <option value="">Select bank account</option>
                                    @foreach ($bankAccounts as $account)
                                        <option value="{{ $account->id }}" @selected((int) old('bank_fund_id', $bill?->bank_fund_id) === $account->id)>{{ $account->optionLabel() }}</option>
                                    @endforeach
                                </select>
                                @error('bank_fund_id')
                                    <div class="invalid-feedback d-block" id="bankFundIdError">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>

                @include('chevron.cnf.bills._summary')
                @include('chevron.cnf.bills._container-charges')
                @include('chevron.cnf.bills._items')
            </div>
        </div>

        {{-- Stays at the bottom of the screen --}}
        <div class="bill-action-bar mb-3">
            <dl class="bill-bar-totals">
                <div>
                    <dt>Sub Total</dt>
                    <dd id="barSubTotal">0.00</dd>
                </div>
                <div class="is-due">
                    <dt>Due</dt>
                    <dd id="barDue">0.00</dd>
                </div>
            </dl>
            <div class="bill-bar-actions">
                <a href="{{ route('chevron.cnf.bills.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="fa fa-times me-1" aria-hidden="true"></i> Cancel
                </a>
                <button type="submit" class="btn btn-sm btn-success px-4">
                    <i class="fa fa-save me-1" aria-hidden="true"></i> {{ $bill ? 'Update Bill' : 'Save Bill' }}
                </button>
            </div>
        </div>
    </form>

    @include('chevron.cnf._quick-expense-head', [
        'categories' => $expenseCategories,
        'storeUrl'   => route('chevron.cnf.bills.expense-head.quick-store'),
    ])
    @include('chevron.cnf.bills._scripts')
    @if ($bill)
        @include('chevron.cnf.bills._change-number')
    @endif
@endsection
