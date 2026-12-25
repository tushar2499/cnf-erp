@extends('layouts.app')

@push('styles')
<style>
.sidebar-search-wrap { padding: 4px 8px 6px; }
.sidebar-search-input-wrap { position: relative; display: flex; align-items: center; }
.sidebar-search-icon { position: absolute; left: 10px; font-size: .68rem; color: #a8c8cc; pointer-events: none; z-index: 1; }
.sidebar-search-input {
    width: 100%; background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.30);
    border-radius: 6px; color: #e0f0f0; font-size: .77rem; padding: 7px 26px 7px 28px;
    outline: none; transition: border-color .15s, background .15s; min-height: 34px;
}
.sidebar-search-input::placeholder { color: #a8c8cc; }
.sidebar-search-input:focus { border-color: #14b8a6; background: rgba(20,184,166,.14); color: #fff; outline: 2px solid rgba(20,184,166,.35); outline-offset: 0; }
.sidebar-search-clear {
    position: absolute; right: 7px; background: none; border: none; color: #6b7a99;
    cursor: pointer; padding: 2px 4px; font-size: .62rem; line-height: 1;
}
.sidebar-search-clear:hover { color: #b2d8d8; }
.sidebar-search-results { overflow-y: auto; max-height: calc(100vh - 160px); }
.sidebar-search-result-item {
    display: flex; align-items: center; gap: 8px; padding: 7px 12px;
    color: #b2d8d8; font-size: .78rem; cursor: pointer; text-decoration: none;
    border-left: 3px solid transparent; transition: background .12s;
}
.sidebar-search-result-item:hover,
.sidebar-search-result-item.kb-focus { background: #1a3d3d; color: #fff; }
.sidebar-search-result-item i { width: 14px; text-align: center; font-size: .68rem; opacity: .8; flex-shrink: 0; }
.sidebar-search-result-label { flex: 1; min-width: 0; }
.sidebar-search-result-label mark { background: rgba(20,184,166,.28); color: #14b8a6; padding: 0 2px; border-radius: 2px; }
.sidebar-search-result-section { font-size: .6rem; color: #6b7a99; white-space: nowrap; }
.sidebar-search-empty { padding: 16px 12px; color: #6b7a99; font-size: .74rem; text-align: center; }
.sidebar-search-empty i { display: block; font-size: 1.1rem; opacity: .35; margin-bottom: 4px; }

.sidebar-search-collapsed-btn {
    display: none; width: 100%; border: none; background: none; color: #a8c8cc;
    font-size: .8rem; padding: 8px 0; cursor: pointer; text-align: center;
    border-radius: 6px; transition: background .12s, color .12s, outline-color .12s;
}
.sidebar-search-collapsed-btn:hover { background: rgba(255,255,255,.08); color: #e0f0f0; }
.sidebar-search-collapsed-btn:focus-visible {
    outline: 2px solid #14b8a6; outline-offset: -2px; color: #fff;
}

.sidebar-search-flyout {
    display: none; position: fixed; left: 46px; background: var(--sidebar-bg);
    min-width: 230px; z-index: 1045; border-radius: 0 6px 6px 6px;
    box-shadow: 4px 4px 16px rgba(0,0,0,.38); padding: 8px; animation: flyout-in .15s ease-out;
}
.sidebar-search-flyout .sidebar-search-input { min-height: 36px; background: rgba(255,255,255,.10); }
.sidebar-search-flyout .sidebar-search-results { max-height: calc(100vh - 190px); margin-top: 6px; }
.sidebar-search-flyout .sidebar-search-result-item { padding: 7px 10px; }

@media (min-width: 769px) {
    body.sidebar-collapsed .sidebar-search-wrap,
    body.sidebar-collapsed .sidebar .sidebar-search-results { display: none !important; }
    body.sidebar-collapsed .sidebar-search-collapsed-btn { display: block; }
}
</style>
@endpush

@section('sidebar')
    <div class="pt-2 pb-4">
        <div class="px-3 py-2 mb-1"
            style="font-size:.7rem; color:#6b7a99; font-weight:700; letter-spacing:.08em; text-transform:uppercase;">
            NAS Freights
        </div>

        {{-- Menu Search --}}
        <div class="sidebar-search-wrap">
            <div class="sidebar-search-input-wrap">
                <i class="fa fa-search sidebar-search-icon"></i>
                <input type="text" id="sidebarMenuSearch" class="sidebar-search-input"
                       placeholder="Search menu..." autocomplete="off" spellcheck="false" aria-label="Search menu">
                <button id="sidebarSearchClear" class="sidebar-search-clear" style="display:none" aria-label="Clear search">
                    <i class="fa fa-times"></i>
                </button>
            </div>
        </div>
        <div id="sidebarSearchResults" style="display:none">
            <div id="sidebarSearchResultsList" class="sidebar-search-results"></div>
            <div id="sidebarSearchEmpty" class="sidebar-search-empty" style="display:none">
                <i class="fa fa-search-minus"></i>No results
            </div>
        </div>

        <button id="sidebarSearchCollapsedBtn" class="sidebar-search-collapsed-btn"
                aria-label="Search menu" aria-expanded="false" title="Search menu">
            <i class="fa fa-search"></i>
        </button>

        @php
            $user = auth()->user();

            // Local Logistics
            $canSeeBooking      = $user->hasPermission('freight.booking.list');
            $canSeeCustomerBill = $user->hasPermission('freight.customer-bill.list');
            $canSeeSupplierBill = $user->hasPermission('freight.supplier-bill.list');
            $canSeeLocalOps     = $canSeeBooking || $canSeeCustomerBill || $canSeeSupplierBill;

            // Freight Import
            $canSeeRfq           = $user->hasPermission('freight.rfq.list');
            $canSeeImportBooking = $user->hasPermission('freight.import-booking.list');
            $canSeeImportBookingBill = $user->hasPermission('freight.import-booking-bill.list');
            $canSeeImportMoneyReceipt = $user->hasPermission('freight.import-money-receipt.list');
            $canSeeFreightImport = $canSeeRfq || $canSeeImportBooking || $canSeeImportBookingBill || $canSeeImportMoneyReceipt;

            // Freight Export
            $canSeeExportBooking     = $user->hasPermission('freight.export-booking.list');
            $canSeeExportBookingBill = $user->hasPermission('freight.export-booking-bill.list');
            $canSeeExportExpense     = $user->hasPermission('freight.export-booking.expense-manage');
            $canSeeExportMoneyReceipt = $user->hasPermission('freight.export-money-receipt.list');

            // Due Lists
            $canSeeDueList = $user->hasPermission('freight.due-list.view');

            // Collections
            $canSeeMoneyReceipt    = $user->hasPermission('freight.money-receipt.list');
            $canSeeSupplierPayment = $user->hasPermission('freight.supplier-payment.list');
            $canSeeCollections     = $canSeeMoneyReceipt || $canSeeSupplierPayment;

            // Reports
            $canSeeBookingReport     = $user->hasPermission('freight.report.booking');
            $canSeePartyBillSummary  = $user->hasPermission('freight.report.party-bill-summary');
            $canSeeBillDetails       = $user->hasPermission('freight.report.bill-details');
            $canSeeReports           = $canSeeBookingReport || $canSeePartyBillSummary || $canSeeBillDetails;

            // Fleet
            $canSeeVehicle = $user->hasPermission('freight.vehicle.list');

            // Stakeholders
            $canSeeSupplier     = $user->hasPermission('freight.supplier.list');
            $canSeeCustomer     = $user->hasPermission('freight.customer.list');
            $canSeeStakeholders = $canSeeSupplier || $canSeeCustomer;

            // Settings
            $canSeeBranch          = $user->hasPermission('freight.branch.list');
            $canSeeContainerType   = $user->hasPermission('freight.container-type.list');
            $canSeePackageType     = $user->hasPermission('freight.package-type.list');
            $canSeeBillItemDescription = $user->hasPermission('freight.bill-item-description.list');
            $canSeeOverseasAgent   = $user->hasPermission('freight.overseas-agent.list');
            $canSeeShippingCarrier   = $user->hasPermission('freight.shipping-carrier.list');
            $canSeeExpenseCategory   = $user->hasPermission('freight.expense-category.list');
            $canSeeExpenseHead       = $user->hasPermission('freight.expense-head.list');
            $canSeeBank              = $user->hasPermission('freight.bank.list');
            $canSeeSettings          = $canSeeBranch || $canSeeContainerType || $canSeePackageType || $canSeeBillItemDescription
                || $canSeeOverseasAgent || $canSeeShippingCarrier || $canSeeExpenseCategory || $canSeeExpenseHead || $canSeeBank;

            // (export expense var set above with the freight export section)

            // Active states
            $operationsActive    = request()->routeIs('nas-freights.bookings.*', 'nas-freights.customer-bills.*', 'nas-freights.supplier-bills.*');
            $freightImportActive = request()->routeIs('nas-freights.rfqs.*', 'nas-freights.freight-import-bookings.*', 'nas-freights.freight-import-booking-bills.*', 'nas-freights.import-money-receipts.*');
            $freightExportActive = request()->routeIs('nas-freights.freight-export-bookings.*', 'nas-freights.freight-export-booking-bills.*', 'nas-freights.export-money-receipts.*');
            $dueListsActive      = request()->routeIs('nas-freights.due-lists.*');
            $collectionsActive   = request()->routeIs('nas-freights.transport-money-receipts.*', 'nas-freights.supplier-payments.*');
            $reportsActive       = request()->routeIs('nas-freights.reports.*');
            $stakeholdersActive  = request()->routeIs('nas-freights.stakeholders.*');
            $settingsActive      = request()->routeIs('nas-freights.settings.*');
        @endphp

        <div class="nav-item-group">
            <div class="nav-section">Main</div>
            <a href="{{ route('nas-freights.dashboard') }}"
                class="nav-link {{ request()->routeIs('nas-freights.dashboard') ? 'active' : '' }}">
                <i class="fa fa-tachometer-alt"></i> Dashboard
            </a>
        </div>

        {{-- Local Logistics --}}
        @if($canSeeLocalOps)
        <div class="nav-item-group">
            <div class="nav-section">Local Logistics</div>
            <a href="#freightOperationsMenu" class="nav-link {{ $operationsActive ? 'active' : '' }}"
                data-bs-toggle="collapse" aria-expanded="{{ $operationsActive ? 'true' : 'false' }}"
                aria-controls="freightOperationsMenu">
                <i class="fa fa-truck"></i><span> Local Logistics</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $operationsActive ? 'show' : '' }}" id="freightOperationsMenu">
                @if($canSeeBooking)
                <a href="{{ route('nas-freights.bookings.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.bookings.*') ? 'active' : '' }}">
                    <i class="fa fa-truck"></i> Transport Bookings
                </a>
                @endif
                @if($canSeeCustomerBill)
                <a href="{{ route('nas-freights.customer-bills.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.customer-bills.*') ? 'active' : '' }}">
                    <i class="fa fa-file-invoice-dollar"></i> Customer Bills
                </a>
                @endif
                @if($canSeeSupplierBill)
                <a href="{{ route('nas-freights.supplier-bills.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.supplier-bills.*') ? 'active' : '' }}">
                    <i class="fa fa-file-invoice"></i> Supplier Bills
                </a>
                @endif
            </div>
        </div>
        @endif

        {{-- Freight Import --}}
        @if($canSeeFreightImport)
        <div class="nav-item-group">
            <div class="nav-section">Freight Import</div>
            <a href="#freightFreightOpsMenu" class="nav-link {{ $freightImportActive ? 'active' : '' }}"
                data-bs-toggle="collapse" aria-expanded="{{ $freightImportActive ? 'true' : 'false' }}"
                aria-controls="freightFreightOpsMenu">
                <i class="fa fa-ship"></i><span> Freight Import</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $freightImportActive ? 'show' : '' }}" id="freightFreightOpsMenu">
                @if($canSeeRfq)
                <a href="{{ route('nas-freights.rfqs.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.rfqs.*') ? 'active' : '' }}">
                    <i class="fa fa-file-signature"></i> RFQs
                </a>
                @endif
                @if($canSeeImportBooking)
                <a href="{{ route('nas-freights.freight-import-bookings.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.freight-import-bookings.*') ? 'active' : '' }}">
                    <i class="fa fa-ship"></i> Booking/Jobs
                </a>
                @endif
                @if($canSeeImportBookingBill)
                <a href="{{ route('nas-freights.freight-import-booking-bills.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.freight-import-booking-bills.*') ? 'active' : '' }}">
                    <i class="fa fa-file-invoice-dollar"></i> Booking/Job Bills
                </a>
                @endif
                @if($canSeeImportMoneyReceipt)
                <a href="{{ route('nas-freights.import-money-receipts.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.import-money-receipts.*') ? 'active' : '' }}">
                    <i class="fa fa-money-bill-wave"></i> Money Receipts
                </a>
                @endif
            </div>
        </div>
        @endif

        {{-- Freight Export --}}
        @if($canSeeExportBooking || $canSeeExportExpense || $canSeeExportBookingBill || $canSeeExportMoneyReceipt)
        <div class="nav-item-group">
            <div class="nav-section">Freight Export</div>
            <a href="#freightFreightExportMenu" class="nav-link {{ $freightExportActive ? 'active' : '' }}"
                data-bs-toggle="collapse" aria-expanded="{{ $freightExportActive ? 'true' : 'false' }}"
                aria-controls="freightFreightExportMenu">
                <i class="fa fa-plane-departure"></i><span> Freight Export</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $freightExportActive ? 'show' : '' }}" id="freightFreightExportMenu">
                @if($canSeeExportBooking)
                <a href="{{ route('nas-freights.freight-export-bookings.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.freight-export-bookings.*') ? 'active' : '' }}">
                    <i class="fa fa-ship"></i> Booking/Jobs
                </a>
                @endif
                @if($canSeeExportBookingBill)
                <a href="{{ route('nas-freights.freight-export-booking-bills.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.freight-export-booking-bills.*') ? 'active' : '' }}">
                    <i class="fa fa-file-invoice-dollar"></i> Booking/Job Bills
                </a>
                @endif
                @if($canSeeExportMoneyReceipt)
                <a href="{{ route('nas-freights.export-money-receipts.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.export-money-receipts.*') ? 'active' : '' }}">
                    <i class="fa fa-money-bill-wave"></i> Money Receipts
                </a>
                @endif
            </div>
        </div>
        @endif

        {{-- Due Lists --}}
        @if($canSeeDueList)
        <div class="nav-item-group">
            <div class="nav-section">Due Lists</div>
            <a href="#freightDueListMenu" class="nav-link {{ $dueListsActive ? 'active' : '' }}" data-bs-toggle="collapse"
                aria-expanded="{{ $dueListsActive ? 'true' : 'false' }}" aria-controls="freightDueListMenu">
                <i class="fa fa-user-clock"></i><span> Due Lists</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $dueListsActive ? 'show' : '' }}" id="freightDueListMenu">
                <a href="{{ route('nas-freights.due-lists.customer') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.due-lists.customer') ? 'active' : '' }}">
                    <i class="fa fa-user-clock"></i> Customer Due
                </a>
                <a href="{{ route('nas-freights.due-lists.supplier') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.due-lists.supplier') ? 'active' : '' }}">
                    <i class="fa fa-truck-loading"></i> Supplier Due
                </a>
            </div>
        </div>
        @endif

        {{-- Collections --}}
        @if($canSeeCollections)
        <div class="nav-item-group">
            <div class="nav-section">Collections</div>
            <a href="#freightCollectionsMenu" class="nav-link {{ $collectionsActive ? 'active' : '' }}"
                data-bs-toggle="collapse" aria-expanded="{{ $collectionsActive ? 'true' : 'false' }}"
                aria-controls="freightCollectionsMenu">
                <i class="fa fa-money-bill-wave"></i><span> Collections</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $collectionsActive ? 'show' : '' }}" id="freightCollectionsMenu">
                @if($canSeeMoneyReceipt)
                <a href="{{ route('nas-freights.transport-money-receipts.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.transport-money-receipts.*') ? 'active' : '' }}">
                    <i class="fa fa-money-bill-wave"></i> Transport Money Receipts
                </a>
                @endif
                @if($canSeeSupplierPayment)
                <a href="{{ route('nas-freights.supplier-payments.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.supplier-payments.*') ? 'active' : '' }}">
                    <i class="fa fa-hand-holding-usd"></i> Supplier Payments
                </a>
                @endif
            </div>
        </div>
        @endif

        {{-- Reports --}}
        @if($canSeeReports)
        <div class="nav-item-group">
            <div class="nav-section">Reports</div>
            <a href="#freightReportsMenu" class="nav-link {{ $reportsActive ? 'active' : '' }}" data-bs-toggle="collapse"
                aria-expanded="{{ $reportsActive ? 'true' : 'false' }}" aria-controls="freightReportsMenu">
                <i class="fa fa-chart-bar"></i><span> Reports</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $reportsActive ? 'show' : '' }}" id="freightReportsMenu">
                @if($canSeeBookingReport)
                <a href="{{ route('nas-freights.reports.booking') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.reports.booking*') ? 'active' : '' }}">
                    <i class="fa fa-chart-bar"></i> Booking Report
                </a>
                @endif
                @if($canSeePartyBillSummary)
                <a href="{{ route('nas-freights.reports.party-bill-summary') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.reports.party-bill-summary*') ? 'active' : '' }}">
                    <i class="fa fa-file-alt"></i> Bill Summary
                </a>
                @endif
                @if($canSeeBillDetails)
                <a href="{{ route('nas-freights.reports.bill-details') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.reports.bill-details*') ? 'active' : '' }}">
                    <i class="fa fa-list-alt"></i> Bill Details
                </a>
                @endif
            </div>
        </div>
        @endif

        {{-- Fleet --}}
        @if($canSeeVehicle)
        <div class="nav-item-group">
            <div class="nav-section">Fleet</div>
            <a href="{{ route('nas-freights.vehicles.index') }}"
                class="nav-link {{ request()->routeIs('nas-freights.vehicles.*') ? 'active' : '' }}">
                <i class="fa fa-truck"></i> Vehicles
            </a>
        </div>
        @endif

        {{-- Stakeholders --}}
        @if($canSeeStakeholders)
        <div class="nav-item-group">
            <div class="nav-section">Stakeholders</div>
            <a href="#freightStakeholdersMenu" class="nav-link {{ $stakeholdersActive ? 'active' : '' }}"
                data-bs-toggle="collapse" aria-expanded="{{ $stakeholdersActive ? 'true' : 'false' }}"
                aria-controls="freightStakeholdersMenu">
                <i class="fa fa-users"></i><span> Stakeholders</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $stakeholdersActive ? 'show' : '' }}" id="freightStakeholdersMenu">
                @if($canSeeSupplier)
                <a href="{{ route('nas-freights.stakeholders.suppliers.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.stakeholders.suppliers.*') ? 'active' : '' }}">
                    <i class="fa fa-truck-loading"></i> Suppliers
                </a>
                @endif
                @if($canSeeCustomer)
                <a href="{{ route('nas-freights.stakeholders.customers.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.stakeholders.customers.*') ? 'active' : '' }}">
                    <i class="fa fa-users"></i> Customers
                </a>
                @endif
            </div>
        </div>
        @endif

        {{-- Settings --}}
        @if($canSeeSettings)
        <div class="nav-item-group">
            <div class="nav-section">Settings</div>
            <a href="#freightSettingsMenu" class="nav-link {{ $settingsActive ? 'active' : '' }}"
                data-bs-toggle="collapse" aria-expanded="{{ $settingsActive ? 'true' : 'false' }}"
                aria-controls="freightSettingsMenu">
                <i class="fa fa-cog"></i><span> Settings</span>
                <i class="fa fa-chevron-down ms-auto"></i>
            </a>
            <div class="collapse {{ $settingsActive ? 'show' : '' }}" id="freightSettingsMenu">
                @if($canSeeBranch)
                <a href="{{ route('nas-freights.settings.branches.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.branches.*') ? 'active' : '' }}">
                    <i class="fa fa-code-branch"></i> Branches
                </a>
                @endif
                @if($canSeeContainerType)
                <a href="{{ route('nas-freights.settings.container-types.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.container-types.*') ? 'active' : '' }}">
                    <i class="fa fa-box"></i> Container Types
                </a>
                @endif
                @if($canSeePackageType)
                <a href="{{ route('nas-freights.settings.package-types.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.package-types.*') ? 'active' : '' }}">
                    <i class="fa fa-cube"></i> Package Types
                </a>
                @endif
                @if($canSeeBillItemDescription)
                <a href="{{ route('nas-freights.settings.bill-item-descriptions.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.bill-item-descriptions.*') ? 'active' : '' }}">
                    <i class="fa fa-list-ul"></i> Bill Item Descriptions
                </a>
                @endif
                @if($canSeeOverseasAgent)
                <a href="{{ route('nas-freights.settings.overseas-agents.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.overseas-agents.*') ? 'active' : '' }}">
                    <i class="fa fa-globe"></i> Overseas Agents
                </a>
                @endif
                @if($canSeeShippingCarrier)
                <a href="{{ route('nas-freights.settings.shipping-carriers.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.shipping-carriers.*') ? 'active' : '' }}">
                    <i class="fa fa-ship"></i> Shipping Carriers
                </a>
                @endif
                @if($canSeeExpenseCategory)
                <a href="{{ route('nas-freights.settings.expense-categories.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.expense-categories.*') ? 'active' : '' }}">
                    <i class="fa fa-tags"></i> Expense Categories
                </a>
                @endif
                @if($canSeeExpenseHead)
                <a href="{{ route('nas-freights.settings.expense-heads.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.expense-heads.*') ? 'active' : '' }}">
                    <i class="fa fa-list-ul"></i> Expense Heads
                </a>
                @endif
                @if($canSeeBank)
                <a href="{{ route('nas-freights.settings.banks.index') }}"
                    class="nav-link ps-4 {{ request()->routeIs('nas-freights.settings.banks.*') ? 'active' : '' }}">
                    <i class="fa fa-university"></i> Banks
                </a>
                @endif
            </div>
        </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var items = [
        { label: 'Dashboard',          section: 'Main',             url: '{{ route("nas-freights.dashboard") }}',                           icon: 'fa-tachometer-alt' },
        @if($canSeeBooking)
        { label: 'Transport Bookings',  section: 'Local Logistics',  url: '{{ route("nas-freights.bookings.index") }}',                      icon: 'fa-truck' },
        @endif
        @if($canSeeCustomerBill)
        { label: 'Customer Bills',      section: 'Local Logistics',  url: '{{ route("nas-freights.customer-bills.index") }}',                icon: 'fa-file-invoice-dollar' },
        @endif
        @if($canSeeSupplierBill)
        { label: 'Supplier Bills',      section: 'Local Logistics',  url: '{{ route("nas-freights.supplier-bills.index") }}',                icon: 'fa-file-invoice' },
        @endif
        @if($canSeeRfq)
        { label: 'RFQs',                section: 'Freight Import',   url: '{{ route("nas-freights.rfqs.index") }}',                          icon: 'fa-file-signature' },
        @endif
        @if($canSeeImportBooking)
        { label: 'Freight Import Booking/Jobs', section: 'Freight Import', url: '{{ route("nas-freights.freight-import-bookings.index") }}',     icon: 'fa-ship' },
        @endif
        @if($canSeeImportBookingBill)
        { label: 'Import Booking/Job Bills', section: 'Freight Import', url: '{{ route("nas-freights.freight-import-booking-bills.index") }}', icon: 'fa-file-invoice-dollar' },
        @endif
        @if($canSeeImportMoneyReceipt)
        { label: 'Import Money Receipts', section: 'Freight Import', url: '{{ route("nas-freights.import-money-receipts.index") }}', icon: 'fa-money-bill-wave' },
        @endif
        @if($canSeeExportBooking)
        { label: 'Export Booking/Jobs', section: 'Freight Export', url: '{{ route("nas-freights.freight-export-bookings.index") }}',    icon: 'fa-ship' },
        @endif
        @if($canSeeExportBookingBill)
        { label: 'Export Booking/Job Bills', section: 'Freight Export', url: '{{ route("nas-freights.freight-export-booking-bills.index") }}', icon: 'fa-file-invoice-dollar' },
        @endif
        @if($canSeeExportMoneyReceipt)
        { label: 'Export Money Receipts', section: 'Freight Export', url: '{{ route("nas-freights.export-money-receipts.index") }}', icon: 'fa-money-bill-wave' },
        @endif
        @if($canSeeDueList)
        { label: 'Customer Due',        section: 'Due Lists',        url: '{{ route("nas-freights.due-lists.customer") }}',                  icon: 'fa-user-clock' },
        { label: 'Supplier Due',        section: 'Due Lists',        url: '{{ route("nas-freights.due-lists.supplier") }}',                  icon: 'fa-truck-loading' },
        @endif
        @if($canSeeMoneyReceipt)
        { label: 'Transport Money Receipts', section: 'Collections',      url: '{{ route("nas-freights.transport-money-receipts.index") }}',                icon: 'fa-money-bill-wave' },
        @endif
        @if($canSeeSupplierPayment)
        { label: 'Supplier Payments',   section: 'Collections',      url: '{{ route("nas-freights.supplier-payments.index") }}',             icon: 'fa-hand-holding-usd' },
        @endif
        @if($canSeeBookingReport)
        { label: 'Booking Report',      section: 'Reports',          url: '{{ route("nas-freights.reports.booking") }}',                      icon: 'fa-chart-bar' },
        @endif
        @if($canSeePartyBillSummary)
        { label: 'Bill Summary',        section: 'Reports',          url: '{{ route("nas-freights.reports.party-bill-summary") }}',          icon: 'fa-file-alt' },
        @endif
        @if($canSeeBillDetails)
        { label: 'Bill Details',        section: 'Reports',          url: '{{ route("nas-freights.reports.bill-details") }}',                icon: 'fa-list-alt' },
        @endif
        @if($canSeeVehicle)
        { label: 'Vehicles',            section: 'Fleet',            url: '{{ route("nas-freights.vehicles.index") }}',                      icon: 'fa-truck' },
        @endif
        @if($canSeeSupplier)
        { label: 'Suppliers',           section: 'Stakeholders',     url: '{{ route("nas-freights.stakeholders.suppliers.index") }}',        icon: 'fa-truck-loading' },
        @endif
        @if($canSeeCustomer)
        { label: 'Customers',           section: 'Stakeholders',     url: '{{ route("nas-freights.stakeholders.customers.index") }}',        icon: 'fa-users' },
        @endif
        @if($canSeeBranch)
        { label: 'Branches',            section: 'Settings',         url: '{{ route("nas-freights.settings.branches.index") }}',             icon: 'fa-code-branch' },
        @endif
        @if($canSeeContainerType)
        { label: 'Container Types',     section: 'Settings',         url: '{{ route("nas-freights.settings.container-types.index") }}',     icon: 'fa-box' },
        @endif
        @if($canSeePackageType)
        { label: 'Package Types',       section: 'Settings',         url: '{{ route("nas-freights.settings.package-types.index") }}',       icon: 'fa-cube' },
        @endif
        @if($canSeeBillItemDescription)
        { label: 'Bill Item Descriptions', section: 'Settings',      url: '{{ route("nas-freights.settings.bill-item-descriptions.index") }}', icon: 'fa-list-ul' },
        @endif
        @if($canSeeOverseasAgent)
        { label: 'Overseas Agents',     section: 'Settings',         url: '{{ route("nas-freights.settings.overseas-agents.index") }}',     icon: 'fa-globe' },
        @endif
        @if($canSeeShippingCarrier)
        { label: 'Shipping Carriers',   section: 'Settings',         url: '{{ route("nas-freights.settings.shipping-carriers.index") }}',       icon: 'fa-ship' },
        @endif
        @if($canSeeExportBooking)
        { label: 'Export Expenses',     section: 'Freight Export',   url: '{{ route("nas-freights.freight-export-bookings.index") }}',  icon: 'fa-money-bill-wave' },
        @endif
        @if($canSeeExpenseCategory)
        { label: 'Expense Categories',  section: 'Settings',         url: '{{ route("nas-freights.settings.expense-categories.index") }}',     icon: 'fa-tags' },
        @endif
        @if($canSeeExpenseHead)
        { label: 'Expense Heads',       section: 'Settings',         url: '{{ route("nas-freights.settings.expense-heads.index") }}',           icon: 'fa-list-ul' },
        @endif
        @if($canSeeBank)
        { label: 'Banks',               section: 'Settings',         url: '{{ route("nas-freights.settings.banks.index") }}',                   icon: 'fa-university' },
        @endif
    ];

    var navGroups = document.querySelectorAll('.sidebar .nav-item-group');
    var collapsedBtn = document.getElementById('sidebarSearchCollapsedBtn');

    function esc(str) { return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

    function highlight(text, q) {
        if (!q) { return esc(text); }
        var re = new RegExp(q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');
        return esc(text).replace(re, function (m) { return '<mark>' + m + '</mark>'; });
    }

    function renderResults(q) {
        var raw = q.trim();
        if (!raw) { return null; }
        var lower    = raw.toLowerCase();
        var filtered = items.filter(function (item) {
            return item.label.toLowerCase().includes(lower) || item.section.toLowerCase().includes(lower);
        });
        var html;
        if (filtered.length) {
            html = filtered.map(function (item) {
                return '<a href="' + item.url + '" class="sidebar-search-result-item">' +
                    '<i class="fa ' + item.icon + '"></i>' +
                    '<span class="sidebar-search-result-label">' + highlight(item.label, raw) + '</span>' +
                    '<span class="sidebar-search-result-section">' + esc(item.section) + '</span>' +
                    '</a>';
            }).join('');
        }
        return { html: html || '', empty: html === undefined };
    }

    function showNormal(s, list, empty, wrap, hideNav, clearBtn) {
        if (hideNav) { navGroups.forEach(function (g) { g.style.display = ''; }); }
        if (wrap) { wrap.style.display = 'none'; }
        list.innerHTML = '';
        empty.style.display = 'none';
        if (clearBtn) { clearBtn.style.display = 'none'; }
    }

    function initSearch(opts) {
        var input       = opts.input;
        var clearBtn    = opts.clearBtn;
        var resultsList = opts.resultsList;
        var emptyEl     = opts.emptyEl;
        var resultsWrap = opts.resultsWrap;   // inline wrapper (may be null for flyout)
        var hideNav     = !!opts.hideNav;     // only inline search hides nav groups
        var focusIdx    = -1;

        clearBtn.addEventListener('click', function () {
            input.value = '';
            input.focus();
            showNormal(input, resultsList, emptyEl, resultsWrap, hideNav, clearBtn);
        });

        input.addEventListener('input', function () {
            clearBtn.style.display = this.value ? '' : 'none';
            var res = renderResults(this.value);
            if (!res) { showNormal(this, resultsList, emptyEl, resultsWrap, hideNav, clearBtn); return; }
            if (hideNav) { navGroups.forEach(function (g) { g.style.display = 'none'; }); }
            if (resultsWrap) { resultsWrap.style.display = 'block'; }
            resultsList.innerHTML = res.html;
            emptyEl.style.display = res.empty ? '' : 'none';
            focusIdx = -1;
        });

        input.addEventListener('keydown', function (e) {
            var els = resultsList.querySelectorAll('.sidebar-search-result-item');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                focusIdx = Math.min(focusIdx + 1, els.length - 1);
                applyFocus(els);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                focusIdx = Math.max(focusIdx - 1, -1);
                applyFocus(els);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (focusIdx >= 0 && els[focusIdx]) { els[focusIdx].click(); }
            } else if (e.key === 'Escape') {
                if (resultsWrap) { showNormal(this, resultsList, emptyEl, resultsWrap, hideNav, clearBtn); }
                else {
                    input.value = '';
                    clearBtn.style.display = 'none';
                    resultsList.innerHTML = '';
                    emptyEl.style.display = 'none';
                    closeFlyout();
                }
                input.blur();
            }
        });

        function applyFocus(els) {
            els.forEach(function (el, i) { el.classList.toggle('kb-focus', i === focusIdx); });
            if (els[focusIdx]) { els[focusIdx].scrollIntoView({ block: 'nearest' }); }
        }
    }

    initSearch({
        input:       document.getElementById('sidebarMenuSearch'),
        clearBtn:    document.getElementById('sidebarSearchClear'),
        resultsWrap: document.getElementById('sidebarSearchResults'),
        resultsList: document.getElementById('sidebarSearchResultsList'),
        emptyEl:     document.getElementById('sidebarSearchEmpty'),
        hideNav:     true,
    });

    // Build flyout append to BODY so it escapes the clipped sidebar (overflow-x:hidden)
    var flyout     = document.createElement('div');
    flyout.className = 'sidebar-search-flyout';
    flyout.setAttribute('role', 'dialog');
    flyout.setAttribute('aria-label', 'Search menu');
    flyout.innerHTML =
        '<div class="sidebar-search-input-wrap">' +
            '<i class="fa fa-search sidebar-search-icon"></i>' +
            '<input type="text" id="sidebarFlyoutSearchInput" class="sidebar-search-input" ' +
                'placeholder="Search menu..." autocomplete="off" spellcheck="false" aria-label="Search menu">' +
            '<button id="sidebarFlyoutSearchClear" class="sidebar-search-clear" style="display:none" aria-label="Clear search">' +
                '<i class="fa fa-times"></i>' +
            '</button>' +
        '</div>' +
        '<div id="sidebarFlyoutSearchResultsList" class="sidebar-search-results"></div>' +
        '<div id="sidebarFlyoutSearchEmpty" class="sidebar-search-empty" style="display:none">' +
            '<i class="fa fa-search-minus"></i>No results' +
        '</div>';
    document.body.appendChild(flyout);

    initSearch({
        input:       document.getElementById('sidebarFlyoutSearchInput'),
        clearBtn:    document.getElementById('sidebarFlyoutSearchClear'),
        resultsWrap: null,
        resultsList: document.getElementById('sidebarFlyoutSearchResultsList'),
        emptyEl:     document.getElementById('sidebarFlyoutSearchEmpty'),
        hideNav:     false,
    });

    function openFlyout() {
        flyout.style.display = 'block';
        collapsedBtn.setAttribute('aria-expanded', 'true');
        var rect = collapsedBtn.getBoundingClientRect();
        flyout.style.top = (rect.top + rect.height / 2 - 20) + 'px';
        document.getElementById('sidebarFlyoutSearchInput').focus();
    }

    function closeFlyout() {
        flyout.style.display = 'none';
        collapsedBtn.setAttribute('aria-expanded', 'false');
        var fi = document.getElementById('sidebarFlyoutSearchInput');
        fi.value = '';
        document.getElementById('sidebarFlyoutSearchClear').style.display = 'none';
        document.getElementById('sidebarFlyoutSearchResultsList').innerHTML = '';
        document.getElementById('sidebarFlyoutSearchEmpty').style.display = 'none';
    }

    collapsedBtn.addEventListener('click', function () {
        var open = flyout.style.display === 'block';
        if (open) { closeFlyout(); } else { openFlyout(); }
    });

    document.addEventListener('click', function (e) {
        if (flyout.style.display === 'block' &&
            !flyout.contains(e.target) && !collapsedBtn.contains(e.target)) {
            closeFlyout();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && flyout.style.display === 'block') { closeFlyout(); }
    });
})();
</script>
@endpush
