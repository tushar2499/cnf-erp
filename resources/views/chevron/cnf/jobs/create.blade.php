@extends('chevron.layouts.app')

@section('title', $job ? 'Edit Job — ' . $job->job_no : 'New C&F Job')

@push('styles')
    <style>
        :root {
            --c-border: #e2e8f0;
            --c-hdr-bg: #f8fafc;
            --c-hdr-txt: #1e293b;
            --c-shadow: 0 1px 3px rgba(0, 0, 0, .06);
            --c-radius: .45rem;
            --c-label: #4b5563;
            --c-req: #dc2626;
            --c-ro-bg: #f1f5f9;
            --c-ro-txt: #64748b;
        }

        .job-card {
            border: 1px solid var(--c-border);
            border-radius: var(--c-radius);
            overflow: hidden;
            margin-bottom: .85rem;
            box-shadow: var(--c-shadow);
            background: #fff;
        }

        .job-card-hdr {
            padding: .5rem 1rem;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .07em;
            text-transform: uppercase;
            background: var(--c-hdr-bg);
            border-bottom: 1px solid var(--c-border);
            display: flex;
            align-items: center;
            gap: .45rem;
            color: var(--c-hdr-txt);
        }

        .job-card-body {
            padding: .8rem 1rem .65rem;
        }

        .form-label {
            font-size: .775rem;
            font-weight: 600;
            color: var(--c-label);
            margin-bottom: .2rem;
            min-height: 2rem;
            display: flex;
            align-items: flex-end;
            flex-wrap: wrap;
        }

        .req {
            color: var(--c-req);
        }

        .ro-field {
            background: var(--c-ro-bg) !important;
            color: var(--c-ro-txt);
            cursor: default;
        }

        /* Accent left-borders */
        .ac-blue {
            border-left: 4px solid #2563eb;
        }

        .ac-green {
            border-left: 4px solid #16a34a;
        }

        .ac-violet {
            border-left: 4px solid #7c3aed;
        }

        .ac-pink {
            border-left: 4px solid #db2777;
        }

        .ac-sky {
            border-left: 4px solid #0284c7;
        }

        .ac-teal {
            border-left: 4px solid #0d9488;
        }

        .ac-red {
            border-left: 4px solid #dc2626;
        }

        .ac-slate {
            border-left: 4px solid #475569;
        }

        .ac-amber {
            border-left: 4px solid #d97706;
        }

        .ac-indigo {
            border-left: 4px solid #4f46e5;
        }

        /* Section group dividers */
        .form-grp-lbl {
            font-size: .65rem;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: #94a3b8;
            margin: .9rem 0 .5rem;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .form-grp-lbl::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e2e8f0;
        }

        /* Charge / Tax tables */
        .charge-tbl {
            width: 100%;
            border-collapse: collapse;
        }

        .charge-tbl td,
        .charge-tbl th {
            padding: .22rem .3rem;
            vertical-align: middle;
            font-size: .775rem;
        }

        .charge-tbl thead th {
            background: #f1f5f9;
            font-weight: 700;
            color: #64748b;
            border-bottom: 2px solid #e2e8f0;
            font-size: .68rem;
            letter-spacing: .05em;
            text-transform: uppercase;
        }

        .charge-tbl td:first-child {
            white-space: nowrap;
            font-weight: 500;
            color: #374151;
        }

        .charge-tbl tbody tr:hover td {
            background: #f8fafc;
        }

        .charge-tbl input.form-control-sm {
            font-size: .775rem;
            padding: .2rem .35rem;
            height: auto;
        }

        .charge-sub-hdr {
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .09em;
            text-transform: uppercase;
            color: #64748b;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: .3rem;
            margin: .3rem 0 .5rem;
            display: flex;
            align-items: center;
            gap: .35rem;
        }

        /* Totals panel */
        .totals-panel {
            border-top: 2px solid #1e293b;
            background: #f8fafc;
            padding: .5rem .3rem .3rem;
            margin-top: .5rem;
        }

        .net-lbl {
            color: #1d4ed8;
        }

        .net-inp {
            color: #1d4ed8 !important;
        }

        /* Page header bar */
        .page-hdr {
            background: #fff;
            border: 1px solid var(--c-border);
            border-radius: var(--c-radius);
            padding: .6rem 1rem;
            margin-bottom: 1rem;
            box-shadow: var(--c-shadow);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: .5rem;
        }

        /* Submit bar */
        .submit-bar {
            background: #fff;
            border: 1px solid var(--c-border);
            border-radius: var(--c-radius);
            padding: .6rem .75rem;
            box-shadow: var(--c-shadow);
            display: flex;
            justify-content: flex-end;
            gap: .5rem;
            margin-bottom: 1rem;
        }

        .btn-save {
            background: #1565c0;
            border-color: #1565c0;
            color: #fff;
        }

        .btn-save:hover {
            background: #1251a3;
            border-color: #1251a3;
            color: #fff;
        }

        /* Remove browser native number spinner arrows (they cause extra right-side padding) */
        input[type=number]::-webkit-inner-spin-button,
        input[type=number]::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        input[type=number] {
            -moz-appearance: textfield;
            appearance: textfield;
        }

        /* As tall as the search boxes beside it, and taller when the address needs a second line */
        textarea.form-control-sm.party-address {
            min-height: 31px;
            field-sizing: content;
        }

        .supplier-label {
            min-height: 1.5rem;
        }

        /* Packing lines */
        .job-lines {
            min-width: 34rem;
        }

        .job-lines th {
            font-size: .775rem;
            font-weight: 600;
            color: var(--c-label);
        }

        .job-lines th,
        .job-lines td {
            padding: .15rem .5rem .15rem 0;
        }

        .job-lines-totals td {
            border-bottom: 1px solid var(--c-border);
            padding-bottom: .5rem;
        }

        /* Holds Add Line and the remove buttons; only as wide as its button */
        .job-lines .job-lines-action {
            width: 1%;
            white-space: nowrap;
        }

        .job-unit {
            max-width: 90px;
        }

        .cargo-lines td:first-child {
            width: 8rem;
        }

        .cargo-lines td:nth-child(2) {
            min-width: 13rem;
        }

        .cargo-lines td:nth-child(3) {
            width: 6rem;
        }

        .cargo-lines td:nth-child(4) {
            min-width: 15rem;
        }

        /* Grows so that every container number stays readable */
        textarea.form-control-sm.cargo-numbers {
            min-height: 31px;
            field-sizing: content;
        }
    </style>
@endpush

@section('content')

    <div class="page-hdr">
        <div class="d-flex align-items-center gap-2">
            <i class="fa fa-file-alt text-primary"></i>
            <h6 class="mb-0 fw-bold">
                @if ($job)
                    Edit Job &mdash; <span class="text-primary">{{ $job->job_no }}</span>
                @else
                    New C&amp;F Job
                @endif
            </h6>
            @if ($job)
                <span class="badge bg-primary ms-1">{{ $job->job_no }}</span>
                @php
                    $isOwnJob = $job->belongsToBranch((int) session('active_branch_id'));
                @endphp
                @unless ($isOwnJob)
                    <span class="badge bg-warning text-dark text-nowrap">
                        <i class="fa fa-building me-1" aria-hidden="true"></i>{{ $job->branch?->name }} branch job
                    </span>
                @endunless
                @unless ($job->followsParentNumber())
                    <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-bs-toggle="modal" data-bs-target="#changeNumberModal">
                        <i class="fa fa-pencil-alt me-1" aria-hidden="true"></i>Change No
                    </button>
                @endunless
                @if ($job->isPartial())
                    <span class="badge bg-warning text-dark text-nowrap">PJ</span>
                    <a href="{{ route('chevron.cnf.jobs.show', $job->parent_job_id) }}" class="small text-nowrap">
                        <i class="fa fa-level-up-alt me-1" aria-hidden="true"></i>Parent {{ $job->parent?->job_no }}
                    </a>
                @endif
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if ($job && $job->isOpenToBranch((int) session('active_branch_id')))
                @include('chevron.cnf.jobs._partial-job-button', ['job' => $job, 'isEditPage' => true])
            @endif
            <a href="{{ route('chevron.cnf.jobs.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1"></i> Back to List
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show py-2 mb-3">
            <ul class="mb-0 small">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form method="POST" action="{{ $job ? route('chevron.cnf.jobs.update', $job->id) : route('chevron.cnf.jobs.store') }}">
        @csrf
        @if ($job)
            @method('PUT')
        @endif
        <input type="hidden" name="customer_id" id="customerId" value="{{ old('customer_id', $job?->customer_id) }}">
        <input type="hidden" name="item_id" id="itemId" value="{{ old('item_id', $job?->item_id) }}">
        <input type="hidden" name="party_name" id="partyNameHidden" value="{{ old('party_name', $job?->party_name) }}">
        <input type="hidden" name="goods_name" id="goodsNameHidden" value="{{ old('goods_name', $job?->goods_name) }}">

        <div class="row g-3 align-items-start">
            <div class="col-md-8">

                {{-- ── GROUP A: Job Information ─────────────────────────────────────── --}}
                <div class="form-grp-lbl"><i class="fa fa-info-circle"></i> Job Information</div>

                {{-- 1. Job Header --}}
                <div class="job-card ac-blue">
                    <div class="job-card-hdr">
                        <i class="fa fa-briefcase" style="color:#2563eb;"></i>
                        <span>Job Header</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            @php
                                $chosenCategory = old('job_category', $job?->job_category ?? \App\Models\Chevron\ChevronJob::CATEGORY_REGULAR);
                            @endphp
                            <div class="col-md-4">
                                <label class="form-label" for="jobCategorySelect">Job Category <span
                                        class="req">*</span></label>
                                <select name="job_category" id="jobCategorySelect" class="form-select form-select-sm"
                                    required @disabled((bool) $job)>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category }}"
                                            {{ $chosenCategory === $category ? 'selected' : '' }}>
                                            {{ ucfirst($category) }}</option>
                                    @endforeach
                                </select>
                                @if ($job)
                                    <input type="hidden" name="job_category" value="{{ $job->job_category }}">
                                @endif
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Job Type <span class="req">*</span></label>
                                <select name="job_type_id" class="form-select form-select-sm" required>
                                    <option value="">-- Select Job Type --</option>
                                    @foreach ($jobTypes as $jt)
                                        <option value="{{ $jt->id }}"
                                            {{ old('job_type_id', $job?->job_type_id) == $jt->id ? 'selected' : '' }}>
                                            {{ $jt->name }}</option>
                                    @endforeach
                                </select>
                                <small class="text-danger d-none" id="job_type_id_err">The job type field is
                                    required.</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Port <span class="req">*</span></label>
                                <select name="port_id" class="form-select form-select-sm" required>
                                    <option value="">-- Select Port --</option>
                                    @foreach ($ports as $p)
                                        <option value="{{ $p->id }}"
                                            {{ old('port_id', $job?->port_id) == $p->id ? 'selected' : '' }}>
                                            {{ $p->name }}</option>
                                    @endforeach
                                </select>
                                <small class="text-danger d-none" id="port_id_err">The port field is required.</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Country of Origin</label>
                                <select name="country_of_origin" class="form-select form-select-sm">
                                    <option value="">-- Select Country --</option>
                                    @foreach ($countries as $c)
                                        <option value="{{ $c }}"
                                            {{ old('country_of_origin', $job?->country_of_origin) === $c ? 'selected' : '' }}>
                                            {{ $c }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Job Date <span class="req">*</span></label>
                                <input type="date" name="job_date" class="form-control form-control-sm"
                                    value="{{ old('job_date', $job?->job_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select form-select-sm">
                                    <option value="Active"
                                        {{ old('status', $job?->status ?? 'Active') === 'Active' ? 'selected' : '' }}>
                                        Active</option>
                                    <option value="Pending"
                                        {{ old('status', $job?->status) === 'Pending' ? 'selected' : '' }}>
                                        Pending</option>
                                    {{-- <option value="Closed"  {{ old('status', $job?->status)              === 'Closed'  ? 'selected' : '' }}>Closed</option> --}}
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Remark</label>
                                <textarea name="remarks" class="form-control form-control-sm" rows="1" placeholder="Remarks">{{ old('remarks', $job?->remarks) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                @if ($job)
                    @include('chevron.cnf.jobs._partial-job-panel', ['job' => $job])
                @endif

                {{-- 2. Party & Goods --}}
                <div class="job-card ac-green">
                    <div class="job-card-hdr">
                        <i class="fa fa-user-tie" style="color:#16a34a;"></i>
                        <span>Party &amp; Goods</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Party Name <span class="req">*</span></label>
                                <select id="partyNameSelect" class="form-select form-select-sm w-100">
                                    @if ($job?->party_name)
                                        <option value="{{ $job->customer_id ?? $job->party_name }}" selected>
                                            {{ $job->party_name }}</option>
                                    @endif
                                </select>
                                <small class="text-danger d-none" id="party_name_err">The party name field is
                                    required.</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Party Address</label>
                                <textarea name="party_address" class="form-control form-control-sm party-address" rows="1" placeholder="Party address">{{ old('party_address', $job?->party_address) }}</textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-flex justify-content-between align-items-end">
                                    <span>Goods Name <span class="req transport-optional">*</span></span>
                                    <button type="button" class="btn btn-success btn-sm py-0 px-2 ms-1"
                                        id="btnQuickItem" title="Create new item">
                                        <i class="fa fa-plus"></i> New
                                    </button>
                                </label>
                                <select id="goodsNameSelect" class="form-select form-select-sm w-100">
                                    @if ($job?->goods_name)
                                        <option value="{{ $job->item_id ?? $job->goods_name }}" selected>
                                            {{ $job->goods_name }}</option>
                                    @endif
                                </select>
                                <small class="text-danger d-none" id="goods_name_err">The goods name field is
                                    required.</small>
                            </div>
                            <div class="col-md-4">
                                <div class="form-label supplier-label d-flex justify-content-between align-items-end">
                                    <label for="supplierSelect">Supplier</label>
                                    @if (auth()->user()->hasPermission('cnf.supplier.create'))
                                        <button type="button" class="btn btn-success btn-sm py-0 px-2 ms-1"
                                            id="btnQuickSupplier" title="Create new supplier">
                                            <i class="fa fa-plus" aria-hidden="true"></i> New
                                        </button>
                                    @endif
                                </div>
                                <select name="supplier_id" id="supplierSelect" class="form-select form-select-sm w-100">
                                    {{-- Without this empty option a cleared box posts nothing and the old supplier stays --}}
                                    <option value=""></option>
                                    @if ($supplier)
                                        <option value="{{ $supplier->id }}" selected>{{ $supplier->name }}</option>
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label supplier-label d-flex align-items-end"
                                    for="supplierAddress">Supplier Address</label>
                                {{-- Shown only: the address is the supplier's own, so the job does not post or store it --}}
                                <textarea id="supplierAddress" class="form-control form-control-sm party-address ro-field" rows="1"
                                    readonly tabindex="-1" placeholder="Comes from the supplier">{{ $supplier?->address }}</textarea>
                            </div>
                            <div class="col-12">
                                <div class="table-responsive">
                                    <table class="table table-sm table-borderless align-middle mb-1 job-lines">
                                        <thead>
                                            <tr class="job-lines-totals">
                                                <td>
                                                    <label class="form-label" for="totalPackQuantity">Total Pack
                                                        Quantity</label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" id="totalPackQuantity"
                                                            class="form-control form-control-sm text-end fw-semibold ro-field"
                                                            readonly tabindex="-1" placeholder="0.000">
                                                        <input type="text" name="pack_unit"
                                                            class="form-control form-control-sm job-unit"
                                                            value="{{ old('pack_unit', $job?->pack_unit) }}"
                                                            placeholder="e.g. PCS" aria-label="Pack unit">
                                                    </div>
                                                </td>
                                                <td>
                                                    <label class="form-label" for="totalGrossWeight">Total Gross
                                                        Weight</label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" id="totalGrossWeight"
                                                            class="form-control form-control-sm text-end fw-semibold ro-field"
                                                            readonly tabindex="-1" placeholder="0.000">
                                                        <input type="text" name="gross_weight_unit"
                                                            class="form-control form-control-sm job-unit"
                                                            value="{{ old('gross_weight_unit', $job?->gross_weight_unit ?? 'KGS') }}"
                                                            placeholder="Unit" aria-label="Gross weight unit">
                                                    </div>
                                                </td>
                                                <td>
                                                    <label class="form-label" for="totalNetWeight">Total Net
                                                        Weight</label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" id="totalNetWeight"
                                                            class="form-control form-control-sm text-end fw-semibold ro-field"
                                                            readonly tabindex="-1" placeholder="0.000">
                                                        <input type="text" name="net_weight_unit"
                                                            class="form-control form-control-sm job-unit"
                                                            value="{{ old('net_weight_unit', $job?->net_weight_unit ?? 'KGS') }}"
                                                            placeholder="Unit" aria-label="Net weight unit">
                                                    </div>
                                                </td>
                                                <td>
                                                    <label class="form-label" for="totalChargeableWeight">Total
                                                        Chargeable Weight</label>
                                                    <input type="number" id="totalChargeableWeight"
                                                        class="form-control form-control-sm text-end fw-semibold ro-field"
                                                        readonly tabindex="-1" placeholder="0.000">
                                                </td>
                                                <td class="job-lines-action align-bottom">
                                                    <button type="button" class="btn btn-sm btn-outline-success"
                                                        data-add-line="packing">
                                                        <i class="fa fa-plus" aria-hidden="true"></i> Add Line
                                                    </button>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="col">Pack Quantity</th>
                                                <th scope="col">Gross Weight</th>
                                                <th scope="col">Net Weight</th>
                                                <th scope="col">Chargeable Weight</th>
                                                <th scope="col" class="job-lines-action"><span
                                                        class="visually-hidden">Remove</span></th>
                                            </tr>
                                        </thead>
                                        <tbody id="packingLines">
                                            @foreach (collect(old('packings', $packingLines))->values() as $i => $line)
                                                @include('chevron.cnf.jobs._packing-line', ['i' => $i, 'line' => $line])
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ── GROUP B: Documents ───────────────────────────────────────────── --}}
                <div class="form-grp-lbl"><i class="fa fa-folder-open"></i> Documents</div>

                {{-- 3. Custom Document & Detail --}}
                <div class="job-card ac-violet">
                    <div class="job-card-hdr">
                        <i class="fa fa-file-alt" style="color:#7c3aed;"></i>
                        <span>Custom Document &amp; Detail</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Copy Doc. Received Date</label>
                                <input type="date" name="copy_doc_received_date" class="form-control form-control-sm"
                                    value="{{ old('copy_doc_received_date', $job?->copy_doc_received_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Original Doc. Received Date</label>
                                <input type="date" name="original_doc_received_date"
                                    class="form-control form-control-sm"
                                    value="{{ old('original_doc_received_date', $job?->original_doc_received_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">ETA Date</label>
                                <input type="date" name="eta_date" class="form-control form-control-sm"
                                    value="{{ old('eta_date', $job?->eta_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">HBL/HAWB No <span class="req transport-optional">*</span></label>
                                <input type="text" name="hbi_hawb_no" class="form-control form-control-sm"
                                    value="{{ old('hbi_hawb_no', $job?->hbi_hawb_no) }}" placeholder="HBI/HAWB No"
                                    required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">HBL/HAWB Date</label>
                                <input type="date" name="hbi_hawb_date" class="form-control form-control-sm"
                                    value="{{ old('hbi_hawb_date', $job?->hbi_hawb_date?->format('Y-m-d')) }}">
                            </div>
                            {{-- MBL/MAWB No is hidden, not removed: the saved value stays --}}
                            <div class="col-md-3 d-none">
                                <label class="form-label">MBL/MAWB No</label>
                                <input type="text" name="mbl_mawb_no" class="form-control form-control-sm"
                                    value="{{ old('mbl_mawb_no', $job?->mbl_mawb_no) }}" placeholder="MBL/MAWB No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">MBL/MAWB Date</label>
                                <input type="date" name="mbl_mawb_date" class="form-control form-control-sm"
                                    value="{{ old('mbl_mawb_date', $job?->mbl_mawb_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="jobBlNo">B/L No</label>
                                <input type="text" name="bl_no" id="jobBlNo" class="form-control form-control-sm"
                                    value="{{ old('bl_no', $job?->bl_no) }}" maxlength="255"
                                    placeholder="e.g. MAEU123456789">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Invoice No</label>
                                <input type="text" name="invoice_no" class="form-control form-control-sm"
                                    value="{{ old('invoice_no', $job?->invoice_no) }}" placeholder="Invoice No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Invoice Date</label>
                                <input type="date" name="invoice_date" class="form-control form-control-sm"
                                    value="{{ old('invoice_date', $job?->invoice_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">B/E No</label>
                                <input type="text" name="be_no" class="form-control form-control-sm"
                                    value="{{ old('be_no', $job ? $job->be_no : 'C-') }}" placeholder="B/E No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">B/E Date</label>
                                <input type="date" name="be_date" class="form-control form-control-sm"
                                    value="{{ old('be_date', $job?->be_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">LC No</label>
                                <input type="text" name="lc_no" class="form-control form-control-sm"
                                    value="{{ old('lc_no', $job?->lc_no) }}" placeholder="LC No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">LC Date</label>
                                <input type="date" name="lc_date" class="form-control form-control-sm"
                                    value="{{ old('lc_date', $job?->lc_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">LCA No</label>
                                <input type="text" name="lca_no" class="form-control form-control-sm"
                                    value="{{ old('lca_no', $job?->lca_no) }}" placeholder="LCA No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">LCA Date</label>
                                <input type="date" name="lca_date" class="form-control form-control-sm"
                                    value="{{ old('lca_date', $job?->lca_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">PO No</label>
                                <input type="text" name="po_no" class="form-control form-control-sm"
                                    value="{{ old('po_no', $job?->po_no) }}" placeholder="PO No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Mate Code</label>
                                <input type="text" name="mate_code" class="form-control form-control-sm"
                                    value="{{ old('mate_code', $job?->mate_code) }}" placeholder="Mate Code">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ── GROUP C: Logistics ───────────────────────────────────────────── --}}
                <div class="form-grp-lbl"><i class="fa fa-ship"></i> Logistics</div>

                {{-- 6. Vessel & Transport --}}
                <div class="job-card ac-sky">
                    <div class="job-card-hdr">
                        <i class="fa fa-ship" style="color:#0284c7;"></i>
                        <span>Vessel &amp; Transport</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Lading No</label>
                                <input type="text" name="lading_no" class="form-control form-control-sm"
                                    value="{{ old('lading_no', $job?->lading_no) }}" placeholder="Lading No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Lading Date</label>
                                <input type="date" name="lading_date" class="form-control form-control-sm"
                                    value="{{ old('lading_date', $job?->lading_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Flight No</label>
                                <input type="text" name="flight_no" class="form-control form-control-sm"
                                    value="{{ old('flight_no', $job?->flight_no) }}" placeholder="Flight No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Flight Date</label>
                                <input type="date" name="flight_date" class="form-control form-control-sm"
                                    value="{{ old('flight_date', $job?->flight_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Vessel's Name</label>
                                <input type="text" name="vessel_name" class="form-control form-control-sm"
                                    value="{{ old('vessel_name', $job?->vessel_name) }}" placeholder="Vessel's Name">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Boyge No</label>
                                <input type="text" name="boyge_no" class="form-control form-control-sm"
                                    value="{{ old('boyge_no', $job?->boyge_no) }}" placeholder="Boyge No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Vessel's ETB Agent</label>
                                <input type="text" name="vessel_etb_agent" class="form-control form-control-sm"
                                    value="{{ old('vessel_etb_agent', $job?->vessel_etb_agent) }}"
                                    placeholder="Vessel's ETB Agent">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">AL No</label>
                                <input type="text" name="al_no" class="form-control form-control-sm"
                                    value="{{ old('al_no', $job?->al_no) }}" placeholder="AL No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Sailed No</label>
                                <input type="text" name="sailed_no" class="form-control form-control-sm"
                                    value="{{ old('sailed_no', $job?->sailed_no) }}" placeholder="Sailed No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Arrived Date</label>
                                <input type="date" name="arrived_date" class="form-control form-control-sm"
                                    value="{{ old('arrived_date', $job?->arrived_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Common Lading Date</label>
                                <input type="date" name="common_lading_date" class="form-control form-control-sm"
                                    value="{{ old('common_lading_date', $job?->common_lading_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">W/Rent Due Date</label>
                                <input type="date" name="w_rent_due_date" class="form-control form-control-sm"
                                    value="{{ old('w_rent_due_date', $job?->w_rent_due_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Berthing</label>
                                <input type="text" name="berthing" class="form-control form-control-sm"
                                    value="{{ old('berthing', $job?->berthing) }}" placeholder="Berthing">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Berthing Date</label>
                                <input type="date" name="berthing_date" class="form-control form-control-sm"
                                    value="{{ old('berthing_date', $job?->berthing_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Shed No</label>
                                <input type="text" name="shed_no" class="form-control form-control-sm"
                                    value="{{ old('shed_no', $job?->shed_no) }}" placeholder="Shed No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Yard No</label>
                                <input type="text" name="yard_no" class="form-control form-control-sm"
                                    value="{{ old('yard_no', $job?->yard_no) }}" placeholder="Yard No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Transport Name</label>
                                <input type="text" name="transport_name" class="form-control form-control-sm"
                                    value="{{ old('transport_name', $job?->transport_name) }}"
                                    placeholder="Transport Name">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Transport No</label>
                                <input type="text" name="transport_no" class="form-control form-control-sm"
                                    value="{{ old('transport_no', $job?->transport_no) }}" placeholder="Transport No">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 7. Port Operations --}}
                <div class="job-card ac-teal">
                    <div class="job-card-hdr">
                        <i class="fa fa-warehouse" style="color:#0d9488;"></i>
                        <span>Port Operations</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Rot No</label>
                                <input type="text" name="rot_no" class="form-control form-control-sm"
                                    value="{{ old('rot_no', $job?->rot_no) }}" placeholder="Rot No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">B/L Weight Measurement</label>
                                <input type="text" name="bl_weight_measurement" class="form-control form-control-sm"
                                    value="{{ old('bl_weight_measurement', $job?->bl_weight_measurement) }}"
                                    placeholder="B/L Weight Measurement">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Jetty Sarker Name</label>
                                <input type="text" name="jetty_sarker_name" class="form-control form-control-sm"
                                    value="{{ old('jetty_sarker_name', $job?->jetty_sarker_name) }}"
                                    placeholder="Jetty Sarker Name">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Contact No</label>
                                <input type="text" name="contact_no" class="form-control form-control-sm"
                                    value="{{ old('contact_no', $job?->contact_no) }}" placeholder="Contact No">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Unit No</label>
                                <input type="text" name="unit_no" class="form-control form-control-sm"
                                    value="{{ old('unit_no', $job?->unit_no) }}" placeholder="Unit No">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ── GROUP D: Operations & Delivery ──────────────────────────────── --}}
                <div class="form-grp-lbl"><i class="fa fa-truck"></i> Operations &amp; Delivery</div>

                {{-- 8. Bills & Delivery --}}
                <div class="job-card ac-red">
                    <div class="job-card-hdr">
                        <i class="fa fa-receipt" style="color:#dc2626;"></i>
                        <span>Bills &amp; Delivery</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">ETB Date</label>
                                <input type="date" name="etb_date" class="form-control form-control-sm"
                                    value="{{ old('etb_date', $job?->etb_date?->format('Y-m-d')) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Delivery Date</label>
                                <input type="date" name="delivery_date" class="form-control form-control-sm"
                                    value="{{ old('delivery_date', $job?->delivery_date?->format('Y-m-d')) }}">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 9. Consignee & Agent --}}
                <div class="job-card ac-slate">
                    <div class="job-card-hdr">
                        <i class="fa fa-handshake" style="color:#475569;"></i>
                        <span>Consignee &amp; Agent</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Consignee Name</label>
                                <input type="text" name="consignee_name" class="form-control form-control-sm"
                                    value="{{ old('consignee_name', $job?->consignee_name) }}"
                                    placeholder="Name of consignee">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Consignee Address</label>
                                <input type="text" name="consignee_address" class="form-control form-control-sm"
                                    value="{{ old('consignee_address', $job?->consignee_address) }}"
                                    placeholder="Consignee address">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Agent Name</label>
                                <input type="text" name="agent_name" class="form-control form-control-sm"
                                    value="{{ old('agent_name', $job?->agent_name) }}" placeholder="Name of agent">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Agent Address</label>
                                <input type="text" name="agent_address" class="form-control form-control-sm"
                                    value="{{ old('agent_address', $job?->agent_address) }}" placeholder="Agent address">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 10. Container & Freight --}}
                <div class="job-card ac-slate">
                    <div class="job-card-hdr">
                        <i class="fa fa-boxes" style="color:#475569;"></i>
                        <span>Container &amp; Freight</span>
                    </div>
                    <div class="job-card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="table-responsive">
                                    <table class="table table-sm table-borderless align-top job-lines cargo-lines mb-0">
                                        <thead>
                                            <tr>
                                                <th scope="col">Load Type</th>
                                                <th scope="col">Container / Package Type</th>
                                                <th scope="col">Qty</th>
                                                <th scope="col">Container No</th>
                                                <th scope="col" class="job-lines-action">
                                                    <button type="button" class="btn btn-sm btn-outline-success"
                                                        data-add-line="cargo">
                                                        <i class="fa fa-plus" aria-hidden="true"></i> Add Line
                                                    </button>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody id="cargoLines">
                                            @foreach (collect(old('cargo_lines', $cargoLines))->values() as $i => $line)
                                                @include('chevron.cnf.jobs._cargo-line', ['i' => $i, 'line' => $line])
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="totalContainers">No of Container</label>
                                <input type="text" id="totalContainers" data-saved="{{ $job?->textContainerCount() }}"
                                    class="form-control form-control-sm fw-semibold ro-field" readonly tabindex="-1"
                                    placeholder="0">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Commodity</label>
                                <input type="text" name="commodity" class="form-control form-control-sm"
                                    value="{{ old('commodity', $job?->commodity) }}" placeholder="Commodity">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">POL</label>
                                <input type="text" name="pol" class="form-control form-control-sm"
                                    value="{{ old('pol', $job?->pol) }}" placeholder="POL">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Destination</label>
                                <input type="text" name="destination" class="form-control form-control-sm"
                                    value="{{ old('destination', $job?->destination) }}" placeholder="Destination">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">ETD Date</label>
                                <input type="date" name="etd_date" class="form-control form-control-sm"
                                    value="{{ old('etd_date', $job?->etd_date?->format('Y-m-d')) }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            {{-- end col-md-8 --}}

            <div class="col-md-4"
                style="position:sticky;top:70px;align-self:start;max-height:calc(100vh - 80px);display:flex;flex-direction:column;">
                <div style="flex:1;overflow-y:auto;min-height:0;">

                    {{-- 11. Financial --}}
                    <div class="job-card ac-amber">
                        <div class="job-card-body">
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label">Currency</label>
                                    <select name="currency_type" id="currencyType" class="form-select form-select-sm">
                                        <option value=""> Select Currency</option>
                                        @foreach ($currencies as $cur)
                                            <option value="{{ $cur }}"
                                                {{ old('currency_type', $job?->currency_type) === $cur ? 'selected' : '' }}>
                                                {{ $cur }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Exchange Rate <small
                                            class="text-muted fw-normal">(BDT)</small></label>
                                    <input type="number" name="currency_rate" id="currencyRate"
                                        class="form-control form-control-sm text-end" step="0.000000001"
                                        value="{{ old('currency_rate', $job?->currency_rate) }}" placeholder="0.00">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Invoice Value <small id="invoiceCurLabel"
                                            class="text-muted fw-normal">(Orig. Cur.)</small></label>
                                    <input type="number" name="invoice_value_1"
                                        class="form-control form-control-sm charge-c1 text-end" step="0.01"
                                        value="{{ old('invoice_value_1', $job?->invoice_value_1) }}"
                                        data-key="invoice_value" placeholder="0.00">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Invoice Value <small
                                            class="text-muted fw-normal">(BDT)</small></label>
                                    <input type="number" name="invoice_value_2" id="c2_invoice_value"
                                        class="form-control form-control-sm ro-field text-end" readonly step="0.000000001"
                                        value="{{ old('invoice_value_2', $job?->invoice_value_2) }}" placeholder="0.00">
                                </div>
                                <div class="col-12">
                                    <div class="border-bottom pb-2">
                                        <label class="form-label" for="assessableValue">Total Assessable Value</label>
                                        <div class="d-flex gap-2">
                                            <input type="number" id="assessableValue"
                                                class="form-control form-control-sm text-end fw-semibold ro-field" readonly
                                                tabindex="-1" placeholder="0.00">
                                            <button type="button" class="btn btn-sm btn-outline-success text-nowrap"
                                                data-add-line="assessable" aria-label="Add assessable value">
                                                <i class="fa fa-plus" aria-hidden="true"></i> Add
                                            </button>
                                        </div>
                                    </div>
                                    <span class="form-label">Assessable Value <span class="req">&nbsp;*</span></span>
                                    <div id="assessableLines">
                                        @foreach (collect(old('assessable_values', $assessableLines))->values() as $i => $line)
                                            @include('chevron.cnf.jobs._assessable-line', ['i' => $i, 'line' => $line])
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 12. Charges & Taxes --}}
                    <div class="job-card ac-indigo">
                        <div class="job-card-hdr">
                            <i class="fa fa-percent" style="color:#4f46e5;"></i>
                            <span>Duty</span>
                        </div>
                        <div class="job-card-body">
                            <div>
                                <table class="charge-tbl">
                                    <thead>
                                        <tr>
                                            <th>Description</th>
                                            <th class="text-end" style="width:120px;">Amount <small
                                                    class="text-muted fw-normal">(BDT)</small></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php
                                            $taxRows = [
                                                ['Duty/CD @', 'duty'],
                                                ['R/D @', 'rd'],
                                                ['SD @', 'sup_tax'],
                                                ['VAT @', 'vat'],
                                                ['AIT @', 'ait'],
                                                ['AT @', 'atv'],
                                                ['DF VAT @', 'df_vat'],
                                                ['Other @', 'other'],
                                            ];
                                        @endphp
                                        @foreach ($taxRows as [$label, $key])
                                            <tr>
                                                <td>{{ $label }}</td>
                                                <td><input type="number" name="{{ $key }}_amount"
                                                        id="tax_{{ $key }}"
                                                        class="form-control form-control-sm tax-amount text-end"
                                                        step="0.000000001"
                                                        value="{{ old($key . '_amount', $job?->{$key . '_amount'}) }}"
                                                        placeholder="0.00"></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>

                                <div class="totals-panel">
                                    <table class="charge-tbl">
                                        <tr>
                                            <td class="fw-semibold" style="color:#374151;">Total Duty</td>
                                            <td style="width:120px;"><input type="number" id="totalDutyAmount"
                                                    class="form-control form-control-sm ro-field text-end fw-semibold"
                                                    readonly placeholder="0.00"></td>
                                            <td style="width:120px;"><input type="number" id="totalDutyAmountBdt"
                                                    class="form-control form-control-sm ro-field text-end fw-semibold"
                                                    readonly placeholder="0.00"></td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="comm_discount_1" id="commDiscount1">
                        <input type="hidden" name="total_payable_1_hidden" id="totalPayable1h">
                    </div>

                </div>{{-- end inner scroll --}}

                {{-- Submit bar --}}
                <div class="submit-bar" style="flex-shrink:0;margin-bottom:0;">
                    <a href="{{ route('chevron.cnf.jobs.index') }}" class="btn btn-outline-secondary btn-sm px-4">
                        <i class="fa fa-times me-1"></i> Cancel
                    </a>
                    <button type="submit" class="btn btn-sm btn-save px-5 fw-semibold">
                        <i class="fa fa-save me-1"></i> {{ $job ? 'Update Job' : 'Save Job' }}
                    </button>
                </div>

            </div>{{-- end col-md-4 --}}
        </div>{{-- end row --}}
    </form>

    <template id="packingLineTemplate">
        @include('chevron.cnf.jobs._packing-line', ['i' => '__i__', 'line' => null])
    </template>
    <template id="cargoLineTemplate">
        @include('chevron.cnf.jobs._cargo-line', ['i' => '__i__', 'line' => null])
    </template>
    <template id="assessableLineTemplate">
        @include('chevron.cnf.jobs._assessable-line', ['i' => '__i__', 'line' => null])
    </template>

    {{-- Quick-Create Item Modal --}}
    <div class="modal fade" id="quickItemModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header py-2" style="background:#1e293b;">
                    <h6 class="modal-title text-white mb-0"><i class="fa fa-box me-1"></i> New Item / Goods</h6>
                    <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body py-3">
                    <div class="mb-2">
                        <label class="form-label">Item Name <span class="req">*</span></label>
                        <input type="text" id="qi_name" class="form-control form-control-sm"
                            placeholder="e.g. Rice (IRRI)">
                        <div class="invalid-feedback" id="qi_name_err"></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Unit</label>
                        <select id="qi_unit" class="form-select form-select-sm">
                            <option value="">-- Select Unit --</option>
                            @foreach ($units as $group => $opts)
                                <optgroup label="{{ $group }}">
                                    @foreach ($opts as $val => $label)
                                        <option value="{{ $val }}">{{ $label }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" id="qi_unit_err"></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Price (BDT)</label>
                        <input type="number" id="qi_price" class="form-control form-control-sm text-end"
                            step="0.01" min="0" placeholder="0.00" value="0">
                        <div class="invalid-feedback" id="qi_price_err"></div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                        data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-success" id="btnSaveQuickItem">
                        <i class="fa fa-save me-1"></i> Save &amp; Select
                    </button>
                </div>
            </div>
        </div>
    </div>
    @if (auth()->user()->hasPermission('cnf.supplier.create'))
        @include('chevron.cnf.jobs._quick-supplier')
    @endif

    @if ($job && ! $job->followsParentNumber())
        @include('chevron.cnf.jobs._change-number')
    @endif
@endsection

@push('scripts')
    @include('chevron.cnf.jobs._cargo-lines-script')
    <script>
        var SEARCH_CUSTOMERS = '{{ route('chevron.cnf.jobs.search-customers') }}';
        var SEARCH_ITEMS = '{{ route('chevron.cnf.jobs.search-items') }}';
        var SEARCH_SUPPLIERS = '{{ route('chevron.cnf.jobs.search-suppliers') }}';
        var QUICK_ITEM_STORE = '{{ route('chevron.settings.items.quick-store') }}';

        $(function() {
            // ── Party Name Select2 AJAX ──
            $('#partyNameSelect').select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'Search customer by name or ID...',
                allowClear: true,
                minimumInputLength: 1,
                ajax: {
                    url: SEARCH_CUSTOMERS,
                    dataType: 'json',
                    delay: 250,
                    data: p => ({
                        q: p.term
                    }),
                    processResults: d => ({
                        results: d
                    }),
                },
            }).on('select2:select', function(e) {
                var d = e.params.data;
                $('#partyNameHidden').val(d.name || d.text);
                $('#customerId').val(d.id);
                $('[name="party_address"]').val(d.address || '');
            }).on('select2:clear', function() {
                $('#partyNameHidden').val('');
                $('#customerId').val('');
                $('[name="party_address"]').val('');
            });

            // ── Supplier Select2 AJAX ──
            $('#supplierSelect').select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'Search supplier by name...',
                allowClear: true,
                ajax: {
                    url: SEARCH_SUPPLIERS,
                    dataType: 'json',
                    delay: 250,
                    data: p => ({
                        q: p.term
                    }),
                    processResults: d => ({
                        results: d
                    }),
                },
            }).on('select2:select', function(e) {
                $('#supplierAddress').val(e.params.data.address || '');
            }).on('select2:clear', function() {
                $('#supplierAddress').val('');
            });

            // ── Goods Name Select2 AJAX ──
            $('#goodsNameSelect').select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'Search item by code or name...',
                allowClear: true,
                minimumInputLength: 1,
                ajax: {
                    url: SEARCH_ITEMS,
                    dataType: 'json',
                    delay: 250,
                    data: p => ({
                        q: p.term
                    }),
                    processResults: d => ({
                        results: d
                    }),
                },
            }).on('select2:select', function(e) {
                var d = e.params.data;
                $('#goodsNameHidden').val(d.name || d.text);
                $('#itemId').val(d.id);
                if (d.purchase_unit) $('[name="pack_unit"]').val(d.purchase_unit);
            }).on('select2:clear', function() {
                $('#goodsNameHidden').val('');
                $('#itemId').val('');
                $('[name="pack_unit"]').val('');
            });

            $('#jobCategorySelect').select2({
                theme: 'bootstrap-5',
                width: '100%',
                minimumResultsForSearch: Infinity,
            });

            // ── Static Selects → Select2 ──
            $('select[name="job_type_id"], select[name="port_id"], select[name="country_of_origin"], select[name="status"]')
                .each(function() {
                    var $el = $(this);
                    $el.select2({
                        theme: 'bootstrap-5',
                        width: '100%',
                        allowClear: true,
                        placeholder: $el.find('option:first').text(),
                    });
                });

            $('select[name="currency_type"]').select2({
                theme: 'bootstrap-5',
                width: '100%',
                allowClear: true,
                placeholder: 'Select Currency',
            });

            $('#quickItemModal').on('shown.bs.modal', function() {
                $('#qi_unit').select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    placeholder: 'Select Unit',
                    allowClear: true,
                    dropdownParent: $('#quickItemModal'),
                });
            });

            // ── Calculations ──

            var DECIMALS = 2; // change here to adjust all calculated-field precision globally

            /** Round n to DECIMALS places, strip trailing zeros, return string or '' for zero. */
            function fmt(n) {
                n = parseFloat(n) || 0;
                return n ? String(parseFloat(n.toFixed(DECIMALS))) : '';
            }

            function getCurrencyRate() {
                return parseFloat($('#currencyRate').val()) || 0;
            }

            // BDT = invoice_value col2 (auto-filled by col1 × rate)
            function getInvoiceBdt() {
                return parseFloat($('#c2_invoice_value').val()) || 0;
            }

            // When currency rate changes: recalc assessable BDT + ALL charge col2 values
            function onRateChange() {
                var av = parseFloat($('#assessableValue').val()) || 0;
                var rate = getCurrencyRate();
                $('#assessableBdt').val(fmt(av * rate));

                // Recalc every charge col2 = col1 × rate
                $('.charge-c1').each(function() {
                    var key = $(this).data('key');
                    var c1 = parseFloat($(this).val()) || 0;
                    $('#c2_' + key).val(fmt(c1 * rate));
                });

                recalcTaxes();
                recalcTotals();
            }

            // When a charge col1 changes: update its col2, then refresh taxes/totals
            $(document).on('input', '.charge-c1', function() {
                var key = $(this).data('key');
                var c1 = parseFloat($(this).val()) || 0;
                var rate = getCurrencyRate();
                $('#c2_' + key).val(fmt(c1 * rate));

                if (key === 'invoice_value') recalcTaxes();
                recalcTotals();
            });

            // When invoice_value col2 is manually edited: recalc taxes + totals
            $(document).on('input', '#c2_invoice_value', function() {
                recalcTaxes();
                recalcTotals();
            });

            // Tax amount = invoice_value (BDT) × rate%
            function recalcTaxes() {
                var base = getInvoiceBdt();
                $('.tax-rate').each(function() {
                    var key = $(this).data('key');
                    var pct = parseFloat($(this).val()) || 0;
                    $('#tax_' + key).val(fmt(base * pct / 100));
                });
                recalcDutyTotal();
            }

            function recalcDutyTotal() {
                var taxSum = 0;
                $('.tax-amount').each(function() {
                    taxSum += parseFloat($(this).val()) || 0;
                });
                var rate = getCurrencyRate();
                $('#totalDutyAmount').val(fmt(rate ? taxSum / rate : 0));
                $('#totalDutyAmountBdt').val(fmt(taxSum));
            }

            // When tax rate typed: recalc that tax, then totals
            $(document).on('input', '.tax-rate', function() {
                var key = $(this).data('key');
                var pct = parseFloat($(this).val()) || 0;
                var base = getInvoiceBdt();
                $('#tax_' + key).val(fmt(base * pct / 100));
                recalcDutyTotal();
                recalcTotals();
            });

            // When a tax amount is manually edited: recalc duty total
            $(document).on('input', '.tax-amount', function() {
                recalcDutyTotal();
            });

            // Totals: sum all charge col2 + all tax amounts
            function recalcTotals() {
                var sum2 = 0;
                $('.charge-c2').each(function() {
                    sum2 += parseFloat($(this).val()) || 0;
                });
                $('.tax-amount').each(function() {
                    sum2 += parseFloat($(this).val()) || 0;
                });

                $('#totalPayable2').val(fmt(sum2));

                var pct = parseFloat($('#commPct').val()) || 0;
                var cd2 = fmt(sum2 * pct / 100);
                $('#commDiscount2').val(cd2);
                $('#netPayable2').val(fmt(sum2 - (parseFloat(cd2) || 0)));
            }

            $(document).on('input', '.charge-c2, .tax-amount', recalcTotals);
            $(document).on('input', '#commPct', recalcTotals);

            function updateCurLabel() {
                var cur = $('#currencyType').val();
                $('#invoiceCurLabel').text(cur ? '(' + cur + ')' : '(Orig. Cur.)');
            }

            $('#currencyRate').on('input', onRateChange);
            $('#currencyType').on('change', function() {
                onRateChange();
                updateCurLabel();
            });

            onRateChange(); // init on edit
            updateCurLabel(); // init on edit

            // ── Packing lines and assessable values: add, remove, live totals ──
            var LINE_BLOCKS = {
                packing: { $list: $('#packingLines'), template: '#packingLineTemplate' },
                assessable: { $list: $('#assessableLines'), template: '#assessableLineTemplate' },
                cargo: { $list: $('#cargoLines'), template: '#cargoLineTemplate', onAdd: initCargoChoices },
            };
            var nextLineIndex = 1000; // above every index the server renders

            function totalOfLines(selector, places) {
                var filled = $(selector).map(function() {
                    return this.value;
                }).get().filter(v => v !== '');

                return filled.length ? filled.reduce((sum, v) => sum + (parseFloat(v) || 0), 0).toFixed(places) : '';
            }

            function recalcLineTotals() {
                $('#totalPackQuantity').val(totalOfLines('#packingLines .line-pack-quantity', 3));
                $('#totalGrossWeight').val(totalOfLines('#packingLines .line-gross-weight', 3));
                $('#totalNetWeight').val(totalOfLines('#packingLines .line-net-weight', 3));
                $('#totalChargeableWeight').val(totalOfLines('#packingLines .line-chargeable-weight', 3));
                $('#assessableValue').val(totalOfLines('#assessableLines .line-assessable-value', 2));

                var $containerQuantities = $('#cargoLines [data-line]').filter(function() {
                    return $(this).find('.line-load-type').val() === 'container';
                }).find('.line-quantity');
                // A count typed as text before cargo lines existed stays until a quantity replaces it
                $('#totalContainers').val(totalOfLines($containerQuantities, 0) || $('#totalContainers').attr('data-saved'));
            }

            // A Select2 box takes the focus in place of the select it covers
            function focusLine($line) {
                $line.find('.select2-selection, input').first().trigger('focus');
            }

            // The only line of a block cannot be removed, so the form always sends the block
            function lockOnlyLine($list) {
                var $lines = $list.children('[data-line]');
                $lines.find('.job-line-remove').prop('disabled', $lines.length === 1);
            }

            $('[data-add-line]').on('click', function() {
                var block = LINE_BLOCKS[$(this).data('add-line')];
                var $line = $($(block.template).html().replace(/__i__/g, nextLineIndex++).trim());

                block.$list.append($line);
                if (block.onAdd) {
                    block.onAdd($line);
                }
                lockOnlyLine(block.$list);
                focusLine($line);
            });

            $(document).on('click', '.job-line-remove', function() {
                var $line = $(this).closest('[data-line]');
                var $list = $line.parent();
                var $neighbour = $line.prev().length ? $line.prev() : $line.next();

                $line.remove();
                lockOnlyLine($list);
                recalcLineTotals();
                focusLine($neighbour);
            });

            $.each(LINE_BLOCKS, function(name, block) {
                block.$list.on('input', 'input', recalcLineTotals);
                lockOnlyLine(block.$list);
            });
            recalcLineTotals();

            // A container line picks a container type and number, an LCL line a package type
            $('#cargoLines').on('change', '.line-load-type', function() {
                var isLcl = this.value === 'lcl';
                var $line = $(this).closest('[data-line]');

                $line.find('.line-container-only').toggleClass('d-none', isLcl)
                    .find('select').addBack('textarea').prop('disabled', isLcl);
                $line.find('.line-lcl-only').toggleClass('d-none', !isLcl).find('select').prop('disabled', !isLcl);
                recalcLineTotals();
            });

            // ── Quick Create Item ──────────────────────────────────────────────────
            $('#btnQuickItem').on('click', function() {
                $('#qi_name').val('').removeClass('is-invalid');
                $('#qi_unit').val('').removeClass('is-invalid');
                $('#qi_price').val('0').removeClass('is-invalid');
                $('#quickItemModal').modal('show');
            });

            $('#btnSaveQuickItem').on('click', function() {
                var name = $('#qi_name').val().trim();
                var unit = $('#qi_unit').val();
                var price = $('#qi_price').val();
                var ok = true;

                if (!name) {
                    $('#qi_name').addClass('is-invalid');
                    $('#qi_name_err').text('Required.');
                    ok = false;
                } else {
                    $('#qi_name').removeClass('is-invalid');
                }
                $('#qi_unit').removeClass('is-invalid');
                $('#qi_price').removeClass('is-invalid');

                if (!ok) return;

                $('#btnSaveQuickItem').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                $.ajax({
                        url: QUICK_ITEM_STORE,
                        method: 'POST',
                        data: {
                            _token: $('meta[name="csrf-token"]').attr('content'),
                            item_name: name,
                            purchase_unit: unit,
                            item_price: price
                        },
                    })
                    .done(function(r) {
                        var opt = new Option(r.text, r.id, true, true);
                        $('#goodsNameSelect').append(opt).trigger('change');
                        $('#goodsNameHidden').val(r.name);
                        $('#itemId').val(r.id);
                        $('[name="pack_unit"]').val(r.purchase_unit);
                        $('#quickItemModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: r.message,
                            timer: 1800,
                            showConfirmButton: false
                        });
                    })
                    .fail(function(xhr) {
                        var errs = xhr.responseJSON?.errors;
                        if (errs) {
                            if (errs.item_name) {
                                $('#qi_name').addClass('is-invalid');
                                $('#qi_name_err').text(errs.item_name[0]);
                            }
                            if (errs.purchase_unit) {
                                $('#qi_unit').addClass('is-invalid');
                                $('#qi_unit_err').text(errs.purchase_unit[0]);
                            }
                            if (errs.item_price) {
                                $('#qi_price').addClass('is-invalid');
                                $('#qi_price_err').text(errs.item_price[0]);
                            }
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: xhr.responseJSON?.message || 'Save failed.'
                            });
                        }
                    })
                    .always(function() {
                        $('#btnSaveQuickItem').prop('disabled', false).html(
                            '<i class="fa fa-save me-1"></i> Save & Select');
                    });
            });

            // ── Client-side required validation for Select2 / hidden fields ──
            function validateSelect2Field(selectEl, hiddenVal, errId) {
                var empty = !hiddenVal && !$(selectEl).val();
                $(selectEl).next('.select2-container').find('.select2-selection')
                    .toggleClass('border-danger', empty);
                $('#' + errId).toggleClass('d-none', !empty);
                return !empty;
            }

            // ── Transport job: Goods Name and HBL/HAWB No stop being required ──
            function isTransportJob() {
                return $('#jobCategorySelect').val() === 'transport';
            }

            function applyJobCategory() {
                var transport = isTransportJob();

                $('.transport-optional').toggleClass('d-none', transport);
                $('input[name="hbi_hawb_no"]').prop('required', !transport);

                if (transport) {
                    $('#goods_name_err').addClass('d-none');
                    $('#goodsNameSelect').next('.select2-container').find('.select2-selection')
                        .removeClass('border-danger');
                }
            }

            $('#jobCategorySelect').on('change', applyJobCategory);
            applyJobCategory();

            // The popup forms save themselves; the job's required fields are not theirs
            $('form').not('#changeNumberForm, #quickSupplierForm').on('submit', function(e) {
                var valid = true;

                if (!$('select[name="job_type_id"]').val()) {
                    $('select[name="job_type_id"]').next('.select2-container').find('.select2-selection')
                        .addClass('border-danger');
                    $('#job_type_id_err').removeClass('d-none');
                    valid = false;
                }

                if (!$('select[name="port_id"]').val()) {
                    $('select[name="port_id"]').next('.select2-container').find('.select2-selection')
                        .addClass('border-danger');
                    $('#port_id_err').removeClass('d-none');
                    valid = false;
                }

                if (!$('#partyNameHidden').val()) {
                    $('#partyNameSelect').next('.select2-container').find('.select2-selection').addClass(
                        'border-danger');
                    $('#party_name_err').removeClass('d-none');
                    valid = false;
                }

                if (!isTransportJob() && !$('#goodsNameHidden').val()) {
                    $('#goodsNameSelect').next('.select2-container').find('.select2-selection').addClass(
                        'border-danger');
                    $('#goods_name_err').removeClass('d-none');
                    valid = false;
                }

                if (!valid) {
                    e.preventDefault();
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                }
            });

            // Clear errors on selection
            $('select[name="job_type_id"]').on('change', function() {
                $(this).next('.select2-container').find('.select2-selection').removeClass('border-danger');
                $('#job_type_id_err').addClass('d-none');
            });
            $('select[name="port_id"]').on('change', function() {
                $(this).next('.select2-container').find('.select2-selection').removeClass('border-danger');
                $('#port_id_err').addClass('d-none');
            });
            $('#partyNameSelect').on('select2:select select2:clear', function() {
                $(this).next('.select2-container').find('.select2-selection').removeClass('border-danger');
                $('#party_name_err').addClass('d-none');
            });
            $('#goodsNameSelect').on('select2:select select2:clear', function() {
                $(this).next('.select2-container').find('.select2-selection').removeClass('border-danger');
                $('#goods_name_err').addClass('d-none');
            });
        });
    </script>
@endpush
