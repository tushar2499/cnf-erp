@extends('chevron.layouts.app')

@section('title', 'Customers')

@push('styles')
    <style>
        .cus-section {
            border: 1px solid #e9ecef;
            border-radius: .4rem;
            overflow: hidden;
        }

        .cus-section-header {
            padding: .4rem .75rem;
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
            display: flex;
            align-items: center;
        }

        .cus-section-header span {
            color: #374151;
        }

        .cus-section .row {
            padding: 0 .75rem .75rem;
        }

        .cus-tabs .cus-tab {
            font-size: .82rem;
            font-weight: 500;
            color: #6b7280;
            border: none;
            padding: .5rem 1rem;
            border-bottom: 3px solid transparent;
        }

        .cus-tabs .cus-tab.active {
            color: #14b8a6;
            border-bottom-color: #14b8a6;
            background: transparent;
            font-weight: 600;
        }

        .cus-tabs .cus-tab:hover:not(.active) {
            color: #0d9488;
            background: rgba(20, 184, 166, .06);
        }

        .text-teal {
            color: #14b8a6 !important;
        }

        #customersTable th,
        #customersTable td {
            white-space: nowrap;
            font-size: .73rem;
            padding: .3rem .5rem;
        }

        #customersTable thead th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            z-index: 2;
            top: 0;
        }

        #customersTable thead tr:last-child th {
            background: #f8f9fa;
        }

        #customersTable thead tr:last-child th input.form-control {
            min-width: 72px;
            width: 100%;
            box-sizing: border-box;
        }

        .customers-table-wrapper {
            max-height: 65vh;
            overflow: auto;
        }

        .customers-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .customers-table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .customers-table-wrapper::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #customersTable_wrapper>.row:last-child {
            position: sticky;
            bottom: 0;
            background: #fff;
            z-index: 3;
            border-top: 1px solid #dee2e6;
            margin: 0;
            padding: 6px 12px;
        }

        /* The number of bill rules in the list: the same amber as the Bill Rules card on the bill page */
        .cus-rules-badge {
            min-width: 1.75rem;
            background: #fde68a;
            color: #78350f;
            font-size: .73rem;
            font-weight: 700;
        }

        .bill-rules-table {
            min-width: 640px;
        }

        .bill-rules-table thead th {
            font-size: .75rem;
            font-weight: 600;
            color: #374151;
            background: #f8f9fa;
            white-space: nowrap;
        }

        .bill-rules-table td {
            padding: .3rem .25rem;
            vertical-align: top;
        }

        .bill-rules-table .rule-col-charge {
            width: 24%;
        }

        .bill-rules-table .rule-col-when {
            width: 26%;
        }

        .bill-rules-table .rule-col-actions {
            width: 7.5rem;
        }

        /* The dropdown lists hang on the dialog, not the scrolling modal, or select2 draws them too high.
           Bootstrap lets no click through the dialog itself, so the lists take clicks again. */
        #customerModal .modal-dialog > .select2-container {
            pointer-events: auto;
        }

        .bill-rules-table textarea {
            resize: vertical;
            min-height: 2.1rem;
        }

        .bill-rules-table .rule-error {
            font-size: .75rem;
            color: #dc3545;
            margin-top: .15rem;
        }
    </style>
@endpush

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-users me-2 text-success"></i> Customers</h4>
        @if (auth()->user()->hasPermission('cnf.customer.create'))
            <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#customerModal" id="btnAdd">
                <i class="fa fa-plus me-1"></i> Add Customer
            </button>
        @endif
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa fa-list me-2"></i> All Customers</span>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                    aria-expanded="false">
                    <i class="fa fa-download me-1"></i> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button class="dropdown-item"
                            onclick="$('#customersTable').DataTable().button('.buttons-csv').trigger()"><i
                                class="fa fa-file-csv me-2 text-secondary"></i>CSV</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#customersTable').DataTable().button('.buttons-excel').trigger()"><i
                                class="fa fa-file-excel me-2 text-success"></i>Excel</button></li>
                    <li><button class="dropdown-item"
                            onclick="$('#customersTable').DataTable().button('.buttons-pdf').trigger()"><i
                                class="fa fa-file-pdf me-2 text-danger"></i>PDF</button></li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                    <li><button class="dropdown-item"
                            onclick="$('#customersTable').DataTable().button('.buttons-print').trigger()"><i
                                class="fa fa-print me-2"></i>Print</button></li>
                </ul>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="customers-table-wrapper">
                <table id="customersTable" class="table table-hover table-striped table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Customer ID</th>
                            <th>Prefix</th>
                            <th>Name</th>
                            <th>Mobile</th>
                            <th>Branch</th>
                            <th>Pay Type</th>
                            <th>Bill Format</th>
                            <th class="text-end">Advance Balance</th>
                            <th class="text-center">Bill Rules</th>
                            <th>Status</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                            <th></th>
                            <th></th>
                            <th><input type="text" class="form-control form-control-sm" placeholder="Search..."></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Modal --}}
    <div class="modal fade" id="customerModal" tabindex="-1" data-no-audit>
        <div class="modal-dialog modal-xl">
            <div class="modal-content" style="border:none; border-radius:.75rem; overflow:hidden;">
                <div class="modal-header text-white border-0"
                    style="background:linear-gradient(135deg,#0d2626 0%,#1a3d3d 60%,#14b8a6 100%); padding:1rem 1.25rem;">
                    <div>
                        <h6 class="modal-title fw-700 mb-0" id="modalTitle"><i class="fa fa-plus me-2"></i>Add Customer</h6>
                        <small class="opacity-75" id="modalSubtitle">Fill in customer details below</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="customerForm">
                    @csrf
                    <input type="hidden" id="cusId">
                    <div class="modal-body p-0">

                        {{-- Tab Nav --}}
                        <ul class="nav cus-tabs border-bottom px-3 pt-2" id="customerTabs" style="background:#f8fffe;">
                            <li class="nav-item">
                                <a class="nav-link cus-tab active" data-bs-toggle="tab" href="#tabBasic">
                                    <i class="fa fa-user me-1"></i> Basic Info
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link cus-tab" data-bs-toggle="tab" href="#tabLocation">
                                    <i class="fa fa-map-marker-alt me-1"></i> Location
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link cus-tab" data-bs-toggle="tab" href="#tabFinancial">
                                    <i class="fa fa-dollar-sign me-1"></i> Financial
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link cus-tab" data-bs-toggle="tab" href="#tabBillRules">
                                    <i class="fa fa-clipboard-list me-1"></i> Bill Rules<span id="billRulesCount"
                                        class="ms-1"></span>
                                </a>
                            </li>
                        </ul>

                        <div class="tab-content p-3">

                            {{-- ══ Basic Info ══ --}}
                            <div class="tab-pane fade show active" id="tabBasic">

                                {{-- ID Section --}}
                                <div class="cus-section mb-3">
                                    <div class="cus-section-header"
                                        style="background:#e0f7f4; border-left:4px solid #14b8a6;">
                                        <i class="fa fa-id-card me-2 text-teal"></i><span>Identity</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-3">
                                            <label class="form-label">ID Prefix <span class="text-danger">*</span></label>
                                            <select id="cusPrefix" class="form-select form-select-sm">
                                                <option value="CUS-">CUS-</option>
                                                <option value="CLI-">CLI-</option>
                                                <option value="CT-">CT-</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Customer ID</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" id="cusCustomerId"
                                                    class="form-control bg-light fw-600" readonly>
                                                <button type="button" class="btn btn-sm" id="btnGenCusId"
                                                    style="background:#14b8a6;color:#fff;" title="Regenerate"><i
                                                        class="fa fa-sync-alt"></i></button>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Status</label>
                                            <select id="cusStatus" class="form-select form-select-sm">
                                                <option value="Active">Active</option>
                                                <option value="Inactive">Inactive</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Branch</label>
                                            <select id="cusBranch" class="form-select select2-branch">
                                                <option value="">-- Select --</option>
                                                @foreach ($branches as $b)
                                                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                {{-- General Section --}}
                                <div class="cus-section mb-3">
                                    <div class="cus-section-header"
                                        style="background:#e8f4fd; border-left:4px solid #1565c0;">
                                        <i class="fa fa-building me-2" style="color:#1565c0;"></i><span>General</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-9">
                                            <label class="form-label" for="cusName">Customer / Company Name <span
                                                    class="text-danger">*</span></label>
                                            <input type="text" id="cusName" class="form-control form-control-sm"
                                                placeholder="Full name or company name">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label" for="cusBillPrefix">Prefix <span
                                                    class="text-danger">*</span></label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" id="cusBillPrefix" class="form-control fw-600"
                                                    maxlength="20" placeholder="e.g. EPL" autocomplete="off"
                                                    aria-required="true">
                                                <button type="button" class="btn btn-sm" id="btnGenCusBillPrefix"
                                                    style="background:#14b8a6;color:#fff;" title="Make prefix from name"
                                                    aria-label="Make prefix from name"><i class="fa fa-sync-alt"
                                                        aria-hidden="true"></i></button>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Owner Name</label>
                                            <input type="text" id="cusOwnerName" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Sales Person</label>
                                            <input type="text" id="cusSalesPerson"
                                                class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Customer Account</label>
                                            <input type="text" id="cusAccount" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Contact Person Details</label>
                                            <input type="text" id="cusContactPerson"
                                                class="form-control form-control-sm">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Address</label>
                                            <textarea id="cusAddress" class="form-control form-control-sm" rows="2"></textarea>
                                        </div>
                                    </div>
                                </div>

                                {{-- Contact Section --}}
                                <div class="cus-section mb-3">
                                    <div class="cus-section-header"
                                        style="background:#fef3e2; border-left:4px solid #f59e0b;">
                                        <i class="fa fa-phone me-2" style="color:#f59e0b;"></i><span>Contact</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-4">
                                            <label class="form-label">Phone</label>
                                            <input type="text" id="cusPhone" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Fax</label>
                                            <input type="text" id="cusFax" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Mobile</label>
                                            <input type="text" id="cusMobile" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Email</label>
                                            <input type="email" id="cusEmail" class="form-control form-control-sm">
                                        </div>
                                    </div>
                                </div>

                                {{-- Tax / Identity Section --}}
                                <div class="cus-section">
                                    <div class="cus-section-header"
                                        style="background:#f3e8ff; border-left:4px solid #7c3aed;">
                                        <i class="fa fa-file-invoice me-2" style="color:#7c3aed;"></i><span>Tax &amp;
                                            Identity</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-4">
                                            <label class="form-label">VAT ID</label>
                                            <input type="text" id="cusVatId" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Identity Type</label>
                                            <select id="cusIdentityType" class="form-select form-select-sm">
                                                <option value="">-- None --</option>
                                                <option value="BIN">BIN</option>
                                                <option value="TIN">TIN</option>
                                                <option value="NID">NID</option>
                                                <option value="Other">Other</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">TIN / BIN / NID</label>
                                            <input type="text" id="cusTinBinNid" class="form-control form-control-sm">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ══ Location ══ --}}
                            <div class="tab-pane fade" id="tabLocation">
                                <div class="cus-section">
                                    <div class="cus-section-header"
                                        style="background:#e0f7f4; border-left:4px solid #14b8a6;">
                                        <i class="fa fa-globe me-2 text-teal"></i><span>Location Details</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-6">
                                            <label class="form-label">Country</label>
                                            <input type="text" id="cusCountry" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Division</label>
                                            <input type="text" id="cusDivision" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">District</label>
                                            <input type="text" id="cusDistrict" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">City</label>
                                            <input type="text" id="cusCity" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Region</label>
                                            <input type="text" id="cusRegion" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Postal Code</label>
                                            <input type="text" id="cusPostalCode"
                                                class="form-control form-control-sm">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Customer ID Reference</label>
                                            <input type="text" id="cusCusIdRef" class="form-control form-control-sm">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ══ Financial ══ --}}
                            <div class="tab-pane fade" id="tabFinancial">

                                {{-- Payment & Tax --}}
                                <div class="cus-section mb-3">
                                    <div class="cus-section-header"
                                        style="background:#e8f4fd; border-left:4px solid #1565c0;">
                                        <i class="fa fa-credit-card me-2" style="color:#1565c0;"></i><span>Payment &amp;
                                            Tax</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-4">
                                            <label class="form-label">Pay Type</label>
                                            <select id="cusPayType" class="form-select form-select-sm">
                                                <option value="Cash">Cash</option>
                                                <option value="Credit">Credit</option>
                                                <option value="Cheque">Cheque</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Taxscope</label>
                                            <select id="cusTaxscope" class="form-select form-select-sm">
                                                <option value="Exempted">Exempted</option>
                                                <option value="Taxable">Taxable</option>
                                                <option value="Zero-Rated">Zero-Rated</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Discount (%)</label>
                                            <input type="number" id="cusDiscount" class="form-control form-control-sm"
                                                value="0" min="0" step="0.01">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Commission (%)</label>
                                            <input type="number" id="cusCommission" class="form-control form-control-sm"
                                                value="0" min="0" step="0.01">
                                        </div>
                                    </div>
                                </div>

                                {{-- Credit --}}
                                <div class="cus-section mb-3">
                                    <div class="cus-section-header"
                                        style="background:#fef3e2; border-left:4px solid #f59e0b;">
                                        <i class="fa fa-hand-holding-usd me-2" style="color:#f59e0b;"></i><span>Credit
                                            &amp; Limits</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-3">
                                            <label class="form-label">Credit Limit</label>
                                            <input type="number" id="cusCreditLimit"
                                                class="form-control form-control-sm" value="0" min="0"
                                                step="0.01">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Limit Days</label>
                                            <input type="number" id="cusLimitDays" class="form-control form-control-sm"
                                                value="0" min="0">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Security Deposit</label>
                                            <input type="number" id="cusSecurityDeposit"
                                                class="form-control form-control-sm" value="0" min="0"
                                                step="0.01">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label">Maturity Days</label>
                                            <input type="number" id="cusMaturityDays"
                                                class="form-control form-control-sm" value="0" min="0">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label" for="cusAdvanceBalance">Total Advance</label>
                                            <input type="text" id="cusAdvanceBalance"
                                                class="form-control form-control-sm text-end bg-light fw-semibold"
                                                value="0.00" readonly tabindex="-1">
                                            @if (auth()->user()->hasPermission('cnf.money-receipt.list'))
                                                <a href="#" id="cusAdvanceLink" class="small d-none" target="_blank"
                                                    rel="noopener">View statement</a>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                {{-- Portal Access --}}
                                <div class="cus-section">
                                    <div class="cus-section-header"
                                        style="background:#f3e8ff; border-left:4px solid #7c3aed;">
                                        <i class="fa fa-lock me-2" style="color:#7c3aed;"></i><span>Portal Access</span>
                                    </div>
                                    <div class="row g-2 pt-2">
                                        <div class="col-md-6">
                                            <label class="form-label">Password <small class="text-muted">(leave blank to
                                                    keep)</small></label>
                                            <input type="password" id="cusPassword" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Confirm Password</label>
                                            <input type="password" id="cusPasswordConfirm"
                                                class="form-control form-control-sm">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ══ Bill Rules ══ --}}
                            <div class="tab-pane fade" id="tabBillRules">
                                <div class="cus-section">
                                    <div class="cus-section-header"
                                        style="background:#e6faf7; border-left:4px solid #14b8a6;">
                                        <i class="fa fa-clipboard-list me-2 text-teal"></i><span>Bill Rules</span>
                                    </div>
                                    <div class="px-3 pb-3 pt-2">
                                        <div class="row g-2 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="cusBillFormat">Bill print format</label>
                                                <select id="cusBillFormat" class="form-select form-select-sm">
                                                    <option value="">General (default)</option>
                                                    @foreach ($billFormats as $formatCode => $formatName)
                                                        <option value="{{ $formatCode }}">{{ $formatName }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <fieldset>
                                                    <legend class="form-label float-none fs-6 mb-1">Round bill amount for</legend>
                                                    <div class="form-check form-check-inline">
                                                        <input class="form-check-input" type="checkbox" id="cusRoundAll">
                                                        <label class="form-check-label" for="cusRoundAll">All</label>
                                                    </div>
                                                    <div class="form-check form-check-inline">
                                                        <input class="form-check-input cus-round-type" type="checkbox" id="cusRoundCnf" value="C&amp;F">
                                                        <label class="form-check-label" for="cusRoundCnf">C&amp;F</label>
                                                    </div>
                                                    <div class="form-check form-check-inline">
                                                        <input class="form-check-input cus-round-type" type="checkbox" id="cusRoundTransport" value="Transport">
                                                        <label class="form-check-label" for="cusRoundTransport">Transport</label>
                                                    </div>
                                                    <div class="form-check form-check-inline">
                                                        <input class="form-check-input cus-round-type" type="checkbox" id="cusRoundAdvance" value="Advance">
                                                        <label class="form-check-label" for="cusRoundAdvance">Advance</label>
                                                    </div>
                                                    <div class="form-check form-check-inline">
                                                        <input class="form-check-input cus-round-type" type="checkbox" id="cusRoundOthers" value="Others">
                                                        <label class="form-check-label" for="cusRoundOthers">Others</label>
                                                    </div>
                                                </fieldset>
                                            </div>
                                        </div>
                                        <div class="row g-2 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="billRulesCopyFrom">Copy rules from another
                                                    customer</label>
                                                <select id="billRulesCopyFrom" class="form-select form-select-sm">
                                                    <option></option>
                                                </select>
                                                <div id="billRulesNote" class="small mt-1" role="status"
                                                    aria-live="polite"></div>
                                            </div>
                                        </div>

                                        <ul class="nav nav-pills cus-rule-pills mb-3" id="billRulePills" role="tablist"
                                            aria-label="Kinds of bill rule">
                                            <li class="nav-item" role="presentation">
                                                <button type="button" class="nav-link active" id="pillCommission"
                                                    data-bs-toggle="pill" data-bs-target="#paneCommission" role="tab"
                                                    aria-controls="paneCommission" aria-selected="true">Commission<span
                                                        class="rule-pill-count" id="commissionCount"></span></button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button type="button" class="nav-link" id="pillCharges"
                                                    data-bs-toggle="pill" data-bs-target="#paneCharges" role="tab"
                                                    aria-controls="paneCharges" aria-selected="false">Fixed charges<span
                                                        class="rule-pill-count" id="chargesCount"></span></button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button type="button" class="nav-link" id="pillNotes"
                                                    data-bs-toggle="pill" data-bs-target="#paneNotes" role="tab"
                                                    aria-controls="paneNotes" aria-selected="false">Notes<span
                                                        class="rule-pill-count" id="notesCount"></span></button>
                                            </li>
                                        </ul>

                                        <div class="tab-content">
                                            @include('chevron.stakeholders.customers._billing-rules')

                                            {{-- ══ Notes (plan 024) ══ --}}
                                            <div class="tab-pane fade" id="paneNotes" role="tabpanel"
                                                aria-labelledby="pillNotes" tabindex="0">
                                        <div class="table-responsive">
                                            <table class="table table-sm align-middle bill-rules-table mb-2"
                                                id="billRulesTable">
                                                <thead>
                                                    <tr>
                                                        <th scope="col" class="rule-col-charge">Charge</th>
                                                        <th scope="col" class="rule-col-when">When</th>
                                                        <th scope="col">Then</th>
                                                        <th scope="col" class="rule-col-actions"><span
                                                                class="visually-hidden">Move or remove</span></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="billRulesBody"></tbody>
                                            </table>
                                        </div>

                                        <button type="button" class="btn btn-sm btn-outline-success" id="btnAddRule">
                                            <i class="fa fa-plus me-1" aria-hidden="true"></i> Add rule
                                        </button>

                                        <datalist id="billRuleCharges">
                                            @foreach ($chargeSuggestions as $chargeName)
                                                <option value="{{ $chargeName }}"></option>
                                            @endforeach
                                        </datalist>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-top" style="background:#f8fffe;">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-4" data-bs-dismiss="modal">
                            <i class="fa fa-times me-1"></i> Cancel
                        </button>
                        <button type="submit" class="btn btn-sm px-4 text-white" id="btnSave"
                            style="background:#14b8a6; border-color:#14b8a6;">
                            <i class="fa fa-save me-1"></i> Save
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        var table;

        $(function() {
            function initSelect2() {
                $('#cusBranch').select2('destroy');
                $('#cusBranch').select2({
                    theme: 'bootstrap-5',
                    placeholder: '-- Select Branch --',
                    allowClear: true,
                    width: '100%',
                    dropdownParent: $('#customerModal .modal-dialog'),
                });
            }

            let ruleRowCounter = 0;
            let ruleRowsSent = [];

            function ruleNote(text, isError) {
                $('#billRulesNote').toggleClass('text-danger', !!isError).toggleClass('text-muted', !isError).text(text || '');
            }

            function reindexRules() {
                const $rows = $('#billRulesBody .bill-rule-row');

                $rows.each(function(i) {
                    const n = i + 1;
                    const $row = $(this);

                    $row.find('.rule-charge').attr('aria-label', 'Charge, rule ' + n);
                    $row.find('.rule-when').attr('aria-label', 'When, rule ' + n);
                    $row.find('.rule-then').attr('aria-label', 'Then, rule ' + n);
                    $row.find('.rule-up').attr({
                        'aria-label': 'Move rule ' + n + ' up',
                        title: 'Move up'
                    }).prop('disabled', i === 0);
                    $row.find('.rule-down').attr({
                        'aria-label': 'Move rule ' + n + ' down',
                        title: 'Move down'
                    }).prop('disabled', i === $rows.length - 1);
                    $row.find('.rule-remove').attr({
                        'aria-label': 'Remove rule ' + n,
                        title: 'Remove'
                    });
                });

                window.billingRulesForm.setNotesCount($rows.length);
            }

            function addRuleRow(rule) {
                rule = rule || {};
                const errorId = 'billRuleError' + (++ruleRowCounter);
                const $row = $(
                    '<tr class="bill-rule-row">' +
                    '<td><input type="text" class="form-control form-control-sm rule-charge" list="billRuleCharges" maxlength="150" autocomplete="off" placeholder="e.g. Labour charge"></td>' +
                    '<td><input type="text" class="form-control form-control-sm rule-when" maxlength="255" autocomplete="off" placeholder="All bills"></td>' +
                    '<td><textarea class="form-control form-control-sm rule-then" rows="2" maxlength="500" placeholder="e.g. 300 per consignment"></textarea>' +
                    '<div class="rule-error d-none" role="alert" id="' + errorId + '"></div></td>' +
                    '<td class="text-end text-nowrap">' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary rule-up"><i class="fa fa-arrow-up" aria-hidden="true"></i></button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary rule-down"><i class="fa fa-arrow-down" aria-hidden="true"></i></button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-danger rule-remove"><i class="fa fa-times" aria-hidden="true"></i></button>' +
                    '</td></tr>'
                );

                $row.attr('data-rule-id', rule.id || '');
                $row.find('.rule-charge').val(rule.charge || '');
                $row.find('.rule-when').val(rule.applies_when || '');
                $row.find('.rule-then').val(rule.instruction || '');
                $row.data('error-id', errorId);
                $('#billRulesBody').append($row);

                return $row;
            }

            function setRules(rules) {
                $('#billRulesBody').empty();
                (rules || []).forEach(addRuleRow);
                reindexRules();
                ruleNote('');
            }

            function ruleRowHasText($row) {
                return ['.rule-charge', '.rule-when', '.rule-then'].some(function(selector) {
                    return $row.find(selector).val().trim() !== '';
                });
            }

            function collectRules() {
                ruleRowsSent = [];

                return $('#billRulesBody .bill-rule-row').toArray().filter(function(row) {
                    return ruleRowHasText($(row));
                }).map(function(row) {
                    const $row = $(row);
                    const rule = {
                        charge: $row.find('.rule-charge').val(),
                        applies_when: $row.find('.rule-when').val(),
                        instruction: $row.find('.rule-then').val(),
                    };

                    if ($row.attr('data-rule-id')) {
                        rule.id = $row.attr('data-rule-id');
                    }

                    ruleRowsSent.push($row);

                    return rule;
                });
            }

            function clearRuleErrors() {
                window.billingRulesForm.clearErrors();
                $('#billRulesBody .rule-error').addClass('d-none').text('');
                $('#billRulesBody [aria-invalid]').removeAttr('aria-invalid').removeAttr('aria-describedby');
                ruleNote('');
            }

            function showRuleError($row, fieldClass, message) {
                const errorId = $row.data('error-id');
                const $field = $row.find(fieldClass);

                $field.addClass('is-invalid').attr({
                    'aria-invalid': 'true',
                    'aria-describedby': errorId
                });
                $row.find('.rule-error').removeClass('d-none').text(message);
            }

            function appendRules(rules) {
                rules.forEach(addRuleRow);
                reindexRules();
            }

            $('#btnAddRule').on('click', function() {
                const $row = addRuleRow({});
                reindexRules();
                $row.find('.rule-charge').trigger('focus');
            });

            $('#billRulesBody').on('click', '.rule-remove', function() {
                const $row = $(this).closest('.bill-rule-row');
                const $next = $row.next('.bill-rule-row').length ? $row.next('.bill-rule-row') : $row.prev('.bill-rule-row');

                $row.remove();
                reindexRules();

                if ($next.length) {
                    $next.find('.rule-charge').trigger('focus');
                } else {
                    $('#btnAddRule').trigger('focus');
                }
            });

            $('#billRulesBody').on('click', '.rule-up, .rule-down', function() {
                const $button = $(this);
                const $row = $button.closest('.bill-rule-row');
                const movesUp = $button.hasClass('rule-up');

                if (movesUp) {
                    $row.insertBefore($row.prev('.bill-rule-row'));
                } else {
                    $row.insertAfter($row.next('.bill-rule-row'));
                }

                reindexRules();
                const $same = $row.find(movesUp ? '.rule-up' : '.rule-down');
                ($same.prop('disabled') ? $row.find(movesUp ? '.rule-down' : '.rule-up') : $same).trigger('focus');
            });

            $('#billRulesBody').on('keydown', '.rule-charge, .rule-when', function(e) {
                if (e.key !== 'Enter') {
                    return;
                }

                e.preventDefault();
                $(this).closest('td').next('td').find('input, textarea').first().trigger('focus');
            });

            function initRuleSources() {
                const $source = $('#billRulesCopyFrom');

                if ($source.hasClass('select2-hidden-accessible')) {
                    $source.select2('destroy');
                }

                $source.empty().append('<option></option>').select2({
                    theme: 'bootstrap-5',
                    placeholder: 'Search a customer that has rules',
                    allowClear: true,
                    width: '100%',
                    dropdownParent: $('#customerModal .modal-dialog'),
                    ajax: {
                        url: '{{ route('chevron.stakeholders.customers.bill-rules.search') }}',
                        dataType: 'json',
                        delay: 250,
                        data: function(params) {
                            return {
                                q: params.term || '',
                                exclude: $('#cusId').val() || ''
                            };
                        },
                        processResults: function(data) {
                            return {
                                results: data.results
                            };
                        },
                    },
                    language: {
                        noResults: function() {
                            return 'No customer with bill rules found';
                        },
                    },
                });
            }

            function initBillFormat() {
                const $format = $('#cusBillFormat');

                if ($format.hasClass('select2-hidden-accessible')) {
                    $format.select2('destroy');
                }

                $format.select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    dropdownParent: $('#customerModal .modal-dialog'),
                    language: {
                        noResults: function() {
                            return 'No bill format found';
                        },
                    },
                });
            }

            $('#billRulesCopyFrom').on('select2:select', function(e) {
                const sourceId = e.params.data.id;
                const sourceName = e.params.data.text.replace(/\s*\(\d+\)$/, '').replace(/\.$/, '');

                $(this).val(null).trigger('change');
                ruleNote('Loading rules...');

                $.getJSON('{{ route('chevron.stakeholders.customers.bill-rules', '__ID__') }}'.replace('__ID__', sourceId))
                    .done(function(r) {
                        // Notes, commission rows and fixed charges all come over
                        const rules = r.rules || [];
                        const total = rules.length + (r.commission_rules || []).length + (r.head_amounts || []).length;
                        const hasText = $('#billRulesBody .bill-rule-row').toArray().some(function(row) {
                            return ruleRowHasText($(row));
                        }) || window.billingRulesForm.hasRows();
                        const finish = function(replace) {
                            if (replace) {
                                $('#billRulesBody').empty();
                            }
                            appendRules(rules);
                            window.billingRulesForm.copyFrom(r, replace);
                            ruleNote('Copied ' + total + (total === 1 ? ' rule' : ' rules') +
                                ' from ' + sourceName + '. Review them, then save.');
                        };

                        if (total === 0) {
                            ruleNote(sourceName + ' has no rules to copy.', true);
                            return;
                        }

                        if (!hasText) {
                            finish(true);
                            return;
                        }

                        Swal.fire({
                            title: 'This customer already has rules',
                            text: 'Add the ' + total + ' copied ' + (total === 1 ? 'rule' : 'rules') +
                                ' below the current ones, or replace the current ones?',
                            icon: 'question',
                            showCancelButton: true,
                            showDenyButton: true,
                            confirmButtonText: 'Add below',
                            denyButtonText: 'Replace all',
                            confirmButtonColor: '#14b8a6',
                        }).then(function(res) {
                            if (res.isConfirmed) {
                                finish(false);
                            } else if (res.isDenied) {
                                finish(true);
                            } else {
                                ruleNote('');
                            }
                        });
                    })
                    .fail(function() {
                        ruleNote('Could not load the rules of ' + sourceName + '. Try again.', true);
                    });
            });

            // Its own handler: the branch box setup below must not decide whether this one runs.
            $('#customerModal').on('shown.bs.modal', initRuleSources);
            $('#customerModal').on('shown.bs.modal', initBillFormat);

            $('#customerModal').on('shown.bs.modal', function() {
                initSelect2();
                const pendingBranch = $('#customerModal').data('pending-branch');
                if (pendingBranch !== undefined) {
                    $('#cusBranch').val(pendingBranch).trigger('change');
                    $('#customerModal').removeData('pending-branch');
                }
            });

            table = $('#customersTable').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                pageLength: 15,
                order: [],
                orderCellsTop: true,
                lengthMenu: [
                    [15, 25, 50, 100, 200, 500, 1000],
                    [15, 25, 50, 100, 200, 500, 1000]
                ],
                ajax: '{{ route('chevron.stakeholders.customers.index') }}',
                columns: [{
                        data: 'DT_RowIndex',
                        name: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '50px',
                        className: 'text-center'
                    },
                    {
                        data: 'action',
                        name: 'action',
                        orderable: false,
                        searchable: false,
                        width: '90px',
                        className: 'text-center'
                    },
                    {
                        data: 'customer_id',
                        name: 'customer_id'
                    },
                    {
                        data: 'prefix',
                        name: 'prefix'
                    },
                    {
                        data: 'name',
                        name: 'name'
                    },
                    {
                        data: 'mobile',
                        name: 'mobile'
                    },
                    {
                        data: 'branch_name',
                        name: 'branch.name'
                    },
                    {
                        data: 'pay_type',
                        name: 'pay_type'
                    },
                    {
                        data: 'bill_format_name',
                        name: 'bill_format_name'
                    },
                    {
                        data: 'advance_balance',
                        name: 'advance_balance',
                        searchable: false,
                        className: 'text-end'
                    },
                    {
                        data: 'bill_rules',
                        name: 'bill_rules',
                        searchable: false,
                        className: 'text-center'
                    },
                    {
                        data: 'status_badge',
                        name: 'status',
                        searchable: false
                    },
                ],
                dom: "<'row mb-1'<'col-sm-6'l><'col-sm-6'f>>" +
                    "<'row'<'col-12'tr>>" +
                    "<'row mt-2'<'col-sm-5'i><'col-sm-7'p>>",
                buttons: [{
                    extend: 'csv'
                }, {
                    extend: 'excel'
                }, {
                    extend: 'pdf'
                }, {
                    extend: 'print'
                }],
                initComplete: function() {
                    const firstRowH = $('#customersTable thead tr:first-child').outerHeight();
                    $('#customersTable thead tr:last-child th').css('top', firstRowH + 'px');

                    var self = this.api();
                    self.columns().every(function(i) {
                        var col = this;
                        var $in = $('thead tr:eq(1) th:eq(' + i + ') input', self.table()
                            .container());
                        if ($in.length) {
                            $in.on('click mousedown keydown', function(e) {
                                e.stopPropagation();
                            });
                            var timer;
                            $in.on('input', function() {
                                clearTimeout(timer);
                                timer = setTimeout(function() {
                                    col.search($in.val()).draw();
                                }, 400);
                            });
                        }
                    });
                },
                language: {
                    emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No customers yet.</div>'
                },
            });

            function generateCusId() {
                $.getJSON('{{ route('chevron.stakeholders.customers.next-id') }}', {
                    prefix: $('#cusPrefix').val()
                }, function(r) {
                    $('#cusCustomerId').val(r.customer_id);
                });
            }

            $('#cusPrefix').on('change', function() {
                if (!$('#cusId').val()) generateCusId();
            });
            $('#btnGenCusId').on('click', generateCusId);

            // A new customer's prefix follows the name until someone types in the prefix box.
            let prefixTyped = false;

            function clearPrefixError() {
                $('#cusBillPrefix').removeClass('is-invalid').removeAttr('aria-describedby')
                    .closest('.input-group').removeClass('has-validation').find('.invalid-feedback').remove();
            }

            function showPrefixError(message) {
                clearPrefixError();
                $('#cusBillPrefix').addClass('is-invalid').attr('aria-describedby', 'cusBillPrefixError')
                    .closest('.input-group').addClass('has-validation')
                    .append($('<div class="invalid-feedback" id="cusBillPrefixError"></div>').text(message));
                $('#customerTabs a[href="#tabBasic"]').tab('show');
            }

            // `wanted` is asked again when the answer arrives: the prefix box may have been typed in by then
            function makePrefix(wanted) {
                const name = $('#cusName').val().trim();
                const id = $('#cusId').val();

                if (!name) return;

                $.getJSON('{{ route('chevron.stakeholders.customers.suggest-prefix') }}', {
                    name: name,
                    except: id
                }, function(r) {
                    if ($('#cusId').val() !== id || $('#cusName').val().trim() !== name || !wanted()) return;

                    clearPrefixError();
                    $('#cusBillPrefix').val(r.prefix);
                });
            }

            $('#cusName').on('change', function() {
                if (!$('#cusId').val() && !prefixTyped) makePrefix(() => !prefixTyped);
            });

            $('#btnGenCusBillPrefix').on('click', function() {
                if (!$('#cusName').val().trim()) {
                    $('#cusName').trigger('focus');
                    return;
                }

                prefixTyped = false;
                makePrefix(() => !prefixTyped);
            });

            $('#cusBillPrefix').on('input', function() {
                const start = this.selectionStart;
                const end = this.selectionEnd;

                this.value = this.value.toUpperCase();
                this.setSelectionRange(start, end);
                prefixTyped = this.value !== '';
                clearPrefixError();
            });

            // Round bill amount for: the ticked bill types. "All" only ticks or clears them.
            function roundTypes() {
                return $('.cus-round-type:checked').map(function() {
                    return this.value;
                }).get();
            }

            function syncRoundAll() {
                const ticked = roundTypes().length;
                const all = $('.cus-round-type').length;
                $('#cusRoundAll').prop({
                    checked: ticked === all,
                    indeterminate: ticked > 0 && ticked < all
                });
            }

            function setRoundTypes(types) {
                $('.cus-round-type').each(function() {
                    this.checked = types.includes(this.value);
                });
                syncRoundAll();
            }

            $('#cusRoundAll').on('change', function() {
                $('.cus-round-type').prop('checked', this.checked);
                syncRoundAll();
            });
            $('.cus-round-type').on('change', syncRoundAll);

            function resetForm() {
                $('#cusId').val('');
                $('#cusPrefix').val('CUS-').trigger('change');
                $('#customerModal').data('pending-branch', '');
                $('#cusName, #cusOwnerName, #cusSalesPerson, #cusAddress, #cusPhone, #cusFax, #cusMobile').val('');
                $('#cusEmail, #cusAccount, #cusVatId, #cusTinBinNid, #cusContactPerson').val('');
                $('#cusCountry, #cusDivision, #cusDistrict, #cusCity, #cusRegion, #cusPostalCode, #cusCusIdRef')
                    .val('');
                $('#cusPassword, #cusPasswordConfirm').val('');
                $('#cusIdentityType').val('');
                $('#cusStatus').val('Active');
                $('#cusPayType').val('Cash');
                $('#cusBillFormat').val('').trigger('change');
                setRoundTypes([]);
                $('#cusTaxscope').val('Exempted');
                $('#cusDiscount, #cusCommission').val('0');
                $('#cusCreditLimit, #cusLimitDays, #cusSecurityDeposit, #cusMaturityDays').val('0');
                $('#cusAdvanceBalance').val('0.00');
                $('#cusAdvanceLink').addClass('d-none').attr('href', '#');
                prefixTyped = false;
                $('#cusBillPrefix').val('');
                clearPrefixError();
                $('.is-invalid').removeClass('is-invalid');
                $('.invalid-feedback').remove();
                clearRuleErrors();
                setRules([]);
                window.billingRulesForm.reset();
                window.billingRulesForm.showPane('commission');
                $('#customerTabs a:first').tab('show');
                generateCusId();
            }

            $('#btnAdd').on('click', function() {
                $('#modalTitle').html('<i class="fa fa-plus me-2"></i>Add Customer');
                resetForm();
            });

            $(document).on('click', '.btn-edit', function() {
                const id = $(this).data('id');
                $('#modalTitle').html('<i class="fa fa-edit me-2"></i>Edit Customer');
                $.getJSON('{{ url('chevron/stakeholders/customers') }}/' + id, function(r) {
                    $('#cusId').val(r.id);
                    $('#cusPrefix').val(r.id_prefix);
                    $('#cusCustomerId').val(r.customer_id);
                    $('#customerModal').data('pending-branch', r.branch_id || '');
                    $('#cusName').val(r.name);
                    $('#cusBillPrefix').val(r.prefix);
                    clearPrefixError();
                    $('#cusOwnerName').val(r.owner_name);
                    $('#cusSalesPerson').val(r.sales_person);
                    $('#cusAddress').val(r.address);
                    $('#cusPhone').val(r.phone);
                    $('#cusFax').val(r.fax);
                    $('#cusMobile').val(r.mobile);
                    $('#cusEmail').val(r.email);
                    $('#cusAccount').val(r.customer_account);
                    $('#cusVatId').val(r.vat_id);
                    $('#cusIdentityType').val(r.identity_type || '');
                    $('#cusTinBinNid').val(r.tin_bin_nid);
                    $('#cusContactPerson').val(r.contact_person_details);
                    $('#cusStatus').val(r.status);
                    $('#cusCountry').val(r.country);
                    $('#cusDivision').val(r.division);
                    $('#cusDistrict').val(r.district);
                    $('#cusCity').val(r.city);
                    $('#cusRegion').val(r.region);
                    $('#cusPostalCode').val(r.postal_code);
                    $('#cusCusIdRef').val(r.customer_id_reference);
                    $('#cusPayType').val(r.pay_type);
                    $('#cusBillFormat').val(r.bill_format || '').trigger('change');
                    setRoundTypes(r.round_bill_types || []);
                    $('#cusTaxscope').val(r.taxscope);
                    $('#cusDiscount').val(r.discount);
                    $('#cusCommission').val(r.commission);
                    $('#cusCreditLimit').val(r.credit_limit);
                    $('#cusLimitDays').val(r.limit_days);
                    $('#cusSecurityDeposit').val(r.security_deposit);
                    $('#cusMaturityDays').val(r.maturity_days);
                    $('#cusAdvanceBalance').val(parseFloat(r.advance_balance || 0).toLocaleString('en-BD', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    }));
                    $('#cusAdvanceLink').attr('href', '{{ route('chevron.cnf.advance-balances.show', '__ID__') }}'.replace('__ID__', r.id)).removeClass('d-none');
                    $('#cusPassword, #cusPasswordConfirm').val('');
                    $('.is-invalid').removeClass('is-invalid');
                    $('.invalid-feedback').remove();
                    clearRuleErrors();
                    setRules(r.bill_rules);
                    window.billingRulesForm.fill(r);
                    window.billingRulesForm.showPane('commission');
                    $('#customerTabs a:first').tab('show');
                    $('#customerModal').modal('show');
                });
            });

            $(document).on('click', '.btn-delete', function() {
                const url = $(this).data('url'),
                    name = $(this).data('name');
                Swal.fire({
                        title: 'Delete "' + name + '"?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#dc3545',
                        confirmButtonText: 'Yes, delete'
                    })
                    .then(res => {
                        if (res.isConfirmed) {
                            $.ajax({
                                    url,
                                    method: 'DELETE',
                                    data: {
                                        _token: $('meta[name="csrf-token"]').attr('content')
                                    }
                                })
                                .done(r => {
                                    Swal.fire({
                                        icon: 'success',
                                        title: r.message,
                                        timer: 1500,
                                        showConfirmButton: false
                                    });
                                    table.ajax.reload();
                                })
                                .fail(() => Swal.fire({
                                    icon: 'error',
                                    title: 'Delete failed.'
                                }));
                        }
                    });
            });

            $('#customerForm').on('submit', function(e) {
                e.preventDefault();
                clearPrefixError();
                $('.is-invalid').removeClass('is-invalid');
                $('.invalid-feedback').remove();
                clearRuleErrors();

                let valid = true;
                if (!$('#cusName').val().trim()) {
                    $('#cusName').addClass('is-invalid').after(
                        '<div class="invalid-feedback">Name is required.</div>');
                    $('#customerTabs a[href="#tabBasic"]').tab('show');
                    valid = false;
                }
                if (!$('#cusBillPrefix').val().trim()) {
                    showPrefixError('Prefix is required.');
                    valid = false;
                }
                if (!valid) {
                    // Focus once the tab has finished fading in
                    setTimeout(function() {
                        $('#tabBasic .is-invalid').first().trigger('focus');
                    }, 250);
                }
                if ($('#cusPassword').val() && $('#cusPassword').val() !== $('#cusPasswordConfirm').val()) {
                    $('#cusPasswordConfirm').addClass('is-invalid').after(
                        '<div class="invalid-feedback">Passwords do not match.</div>');
                    $('#customerTabs a[href="#tabFinancial"]').tab('show');
                    valid = false;
                }
                if (!valid) return;

                const id = $('#cusId').val();
                const url = id ? '{{ url('chevron/stakeholders/customers') }}/' + id :
                    '{{ route('chevron.stakeholders.customers.store') }}';

                $('#btnSave').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                $.ajax({
                        url,
                        method: id ? 'PUT' : 'POST',
                        data: $.extend({
                            _token: $('meta[name="csrf-token"]').attr('content'),
                            id_prefix: $('#cusPrefix').val(),
                            name: $('#cusName').val(),
                            prefix: $('#cusBillPrefix').val(),
                            branch_id: $('#cusBranch').val(),
                            owner_name: $('#cusOwnerName').val(),
                            address: $('#cusAddress').val(),
                            phone: $('#cusPhone').val(),
                            fax: $('#cusFax').val(),
                            mobile: $('#cusMobile').val(),
                            email: $('#cusEmail').val(),
                            sales_person: $('#cusSalesPerson').val(),
                            customer_account: $('#cusAccount').val(),
                            vat_id: $('#cusVatId').val(),
                            identity_type: $('#cusIdentityType').val(),
                            tin_bin_nid: $('#cusTinBinNid').val(),
                            contact_person_details: $('#cusContactPerson').val(),
                            status: $('#cusStatus').val(),
                            country: $('#cusCountry').val(),
                            division: $('#cusDivision').val(),
                            district: $('#cusDistrict').val(),
                            city: $('#cusCity').val(),
                            region: $('#cusRegion').val(),
                            postal_code: $('#cusPostalCode').val(),
                            customer_id_reference: $('#cusCusIdRef').val(),
                            pay_type: $('#cusPayType').val(),
                            bill_format: $('#cusBillFormat').val(),
                            round_bill_types: roundTypes().length ? roundTypes() : '', // an empty list would not be sent
                            taxscope: $('#cusTaxscope').val(),
                            discount: $('#cusDiscount').val(),
                            commission: $('#cusCommission').val(),
                            credit_limit: $('#cusCreditLimit').val(),
                            limit_days: $('#cusLimitDays').val(),
                            security_deposit: $('#cusSecurityDeposit').val(),
                            maturity_days: $('#cusMaturityDays').val(),
                            portal_password: $('#cusPassword').val(),
                            portal_password_confirm: $('#cusPasswordConfirm').val(),
                            bill_rules: collectRules(),
                            bill_rules_present: 1,
                        }, window.billingRulesForm.collect()),
                    })
                    .done(function(r) {
                        $('#customerModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: r.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        table.ajax.reload();
                    })
                    .fail(function(xhr) {
                        if (xhr.status === 422) {
                            const errors = xhr.responseJSON.errors || {};
                            const fieldClasses = {
                                charge: '.rule-charge',
                                applies_when: '.rule-when',
                                instruction: '.rule-then'
                            };
                            let shownInline = false;
                            let ruleErrorShown = false;
                            let otherMessage = null;
                            // The commission and fixed charge errors are shown next to their fields by that form
                            const billingErrors = window.billingRulesForm.showErrors(errors);

                            Object.keys(errors).forEach(function(key) {
                                const rowError = key.match(/^bill_rules\.(\d+)\.(\w+)$/);

                                if (billingErrors.keys.indexOf(key) !== -1) {
                                    return;
                                }

                                if (key === 'name') {
                                    $('#cusName').addClass('is-invalid').after(
                                        $('<div class="invalid-feedback"></div>').text(errors.name[0]));
                                    $('#customerTabs a[href="#tabBasic"]').tab('show');
                                    shownInline = true;
                                } else if (key === 'prefix') {
                                    showPrefixError(errors.prefix[0]);
                                    shownInline = true;
                                } else if (rowError && ruleRowsSent[rowError[1]] && fieldClasses[rowError[2]]) {
                                    showRuleError(ruleRowsSent[rowError[1]], fieldClasses[rowError[2]], errors[key][0]);
                                    ruleErrorShown = true;
                                } else if (key === 'bill_rules') {
                                    ruleNote(errors[key][0], true);
                                    ruleErrorShown = true;
                                } else if (otherMessage === null) {
                                    otherMessage = errors[key][0];
                                }
                            });

                            if ((ruleErrorShown || billingErrors.keys.length) && !shownInline) {
                                $('#customerTabs a[href="#tabBillRules"]').tab('show');
                                window.billingRulesForm.showPane(billingErrors.pane || 'notes');
                                // Focus once the tab has finished fading in
                                setTimeout(function() {
                                    $('#tabBillRules .is-invalid:visible').first().trigger('focus');
                                }, 250);
                            }

                            if (otherMessage !== null) {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Could not save',
                                    text: otherMessage
                                });
                            }
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: xhr.responseJSON?.message || 'Something went wrong.'
                            });
                        }
                    })
                    .always(function() {
                        $('#btnSave').prop('disabled', false).html(
                            '<i class="fa fa-save me-1"></i> Save');
                    });
            });
        });
    </script>
@endpush
