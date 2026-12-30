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
    <div class="px-3 py-2 mb-1" style="font-size:.7rem; color:#6b7a99; font-weight:700; letter-spacing:.08em; text-transform:uppercase;">
        Chevron Lines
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
        $user               = auth()->user();
        $cnfOpsActive       = request()->routeIs('chevron.cnf.jobs.*', 'chevron.cnf.job-expenses.*', 'chevron.cnf.bills.*', 'chevron.cnf.money-receipts.*', 'chevron.cnf.money-refunds.*', 'chevron.cnf.advance-balances.*');
        $stakeholdersActive = request()->routeIs('chevron.stakeholders.*');
        $settingsActive     = request()->routeIs('chevron.settings.*');

        $canSeeJob         = $user->hasPermission('cnf.job.list');
        $canSeeJobExpense  = $user->hasPermission('cnf.job-expense.list');
        $canSeeBill        = $user->hasPermission('cnf.bill.list');
        $canSeeReceipt     = $user->hasPermission('cnf.money-receipt.list');
        $canSeeRefund      = $user->hasPermission('cnf.money-refund.list');
        $canSeeCnfOps      = $canSeeJob || $canSeeJobExpense || $canSeeBill || $canSeeReceipt || $canSeeRefund;

        $canSeeCustomer = $user->hasPermission('cnf.customer.list');

        $canSeeService          = $user->hasPermission('cnf.service.list');
        $canSeeJobType          = $user->hasPermission('cnf.job-type.list');
        $canSeePort             = $user->hasPermission('cnf.port.list');
        $canSeeCargoType        = $user->hasPermission('cnf.cargo-type.list');
        $canSeeSupplier         = $user->hasPermission('cnf.supplier.list');
        $canSeeExpenseCategory  = $user->hasPermission('cnf.expense-category.list');
        $canSeeExpenseHead      = $user->hasPermission('cnf.expense-head.list');
        $canSeeBranch           = $user->hasPermission('cnf.branch.list');
        $canSeeItem             = $user->hasPermission('cnf.item.list');
        $canSeeAccount          = $user->hasPermission('cnf.account.list');
        $canSeeSettings = $canSeeService || $canSeeJobType || $canSeePort || $canSeeExpenseCategory
            || $canSeeExpenseHead || $canSeeBranch || $canSeeItem || $canSeeAccount
            || $canSeeCargoType || $canSeeSupplier;

        $canSeeJobExpenseSummary = $user->hasPermission('cnf.report.job-expense-summary');
        $canSeeJobExpenseReport  = $user->hasPermission('cnf.report.job-expense');
        $canSeeJobBillReport     = $user->hasPermission('cnf.report.job-bill');
        $canSeeReports           = $canSeeJobExpenseSummary || $canSeeJobExpenseReport || $canSeeJobBillReport;
    @endphp

    <div class="nav-item-group">
        <div class="nav-section">Main</div>
        <a href="{{ route('chevron.dashboard') }}"
           class="nav-link {{ request()->routeIs('chevron.dashboard') ? 'active' : '' }}">
            <i class="fa fa-tachometer-alt"></i> Dashboard
        </a>
    </div>

    {{-- C&F Operations --}}
    @if($canSeeCnfOps)
    <div class="nav-item-group">
        <div class="nav-section">C&amp;F Operations</div>
        <a href="#chevronCnfOpsMenu"
           class="nav-link {{ $cnfOpsActive ? 'active' : '' }}"
           data-bs-toggle="collapse" aria-expanded="{{ $cnfOpsActive ? 'true' : 'false' }}" aria-controls="chevronCnfOpsMenu">
            <i class="fa fa-file-alt"></i><span> C&amp;F Operations</span>
            <i class="fa fa-chevron-down ms-auto"></i>
        </a>
        <div class="collapse {{ $cnfOpsActive ? 'show' : '' }}" id="chevronCnfOpsMenu">
            @if($canSeeJob)
            <a href="{{ route('chevron.cnf.jobs.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.cnf.jobs.*') ? 'active' : '' }}">
                <i class="fa fa-file-alt"></i> C&amp;F Jobs
            </a>
            @endif
            @if($canSeeJobExpense)
            <a href="{{ route('chevron.cnf.job-expenses.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.cnf.job-expenses.*') ? 'active' : '' }}">
                <i class="fa fa-money-check-alt"></i> Job Expenses
            </a>
            @endif
            @if($canSeeBill)
            <a href="{{ route('chevron.cnf.bills.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.cnf.bills.*') ? 'active' : '' }}">
                <i class="fa fa-file-invoice"></i> Bills
            </a>
            @endif
            @if($canSeeReceipt)
            <a href="{{ route('chevron.cnf.money-receipts.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.cnf.money-receipts.*') ? 'active' : '' }}">
                <i class="fa fa-money-bill-wave"></i> Money Receipts
            </a>
            @endif
            @if($canSeeRefund)
            <a href="{{ route('chevron.cnf.money-refunds.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.cnf.money-refunds.*') ? 'active' : '' }}">
                <i class="fa fa-rotate-left"></i> Money Refunds
            </a>
            @endif
            @if($canSeeReceipt)
            <a href="{{ route('chevron.cnf.advance-balances.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.cnf.advance-balances.*') ? 'active' : '' }}">
                <i class="fa fa-wallet"></i> Advance Balances
            </a>
            @endif
        </div>
    </div>
    @endif

    {{-- Reports (flat) --}}
    @if($canSeeReports)
    <div class="nav-item-group">
        <div class="nav-section">Reports</div>
        @if($canSeeJobExpenseSummary)
        <a href="{{ route('chevron.reports.job-expense-summary') }}"
           class="nav-link {{ request()->routeIs('chevron.reports.job-expense-summary*') ? 'active' : '' }}">
            <i class="fa fa-chart-line"></i> Expense Summary
        </a>
        @endif
        @if($canSeeJobExpenseReport)
        <a href="{{ route('chevron.reports.job-expense') }}"
           class="nav-link {{ request()->routeIs('chevron.reports.job-expense', 'chevron.reports.job-expense.*') ? 'active' : '' }}">
            <i class="fa fa-money-check-alt"></i> Job Expense
        </a>
        @endif
        @if($canSeeJobBillReport)
        <a href="{{ route('chevron.reports.job-bill') }}"
           class="nav-link {{ request()->routeIs('chevron.reports.job-bill', 'chevron.reports.job-bill.*') ? 'active' : '' }}">
            <i class="fa fa-file-invoice"></i> Job Bill
        </a>
        @endif
    </div>
    @endif

    {{-- Stakeholders --}}
    @if($canSeeCustomer)
    <div class="nav-item-group">
        <div class="nav-section">Stakeholders</div>
        <a href="#stakeholdersMenu"
           class="nav-link {{ $stakeholdersActive ? 'active' : '' }}"
           data-bs-toggle="collapse" aria-expanded="{{ $stakeholdersActive ? 'true' : 'false' }}" aria-controls="stakeholdersMenu">
            <i class="fa fa-users"></i><span> Stakeholders</span>
            <i class="fa fa-chevron-down ms-auto"></i>
        </a>
        <div class="collapse {{ $stakeholdersActive ? 'show' : '' }}" id="stakeholdersMenu">
            <a href="{{ route('chevron.stakeholders.customers.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.stakeholders.customers.*') ? 'active' : '' }}">
                <i class="fa fa-users"></i> Customers
            </a>
        </div>
    </div>
    @endif

    {{-- Settings --}}
    @if($canSeeSettings)
    <div class="nav-item-group">
        <div class="nav-section">Settings</div>
        <a href="#settingsMenu"
           class="nav-link {{ $settingsActive ? 'active' : '' }}"
           data-bs-toggle="collapse" aria-expanded="{{ $settingsActive ? 'true' : 'false' }}" aria-controls="settingsMenu">
            <i class="fa fa-cog"></i><span> Settings</span>
            <i class="fa fa-chevron-down ms-auto"></i>
        </a>
        <div class="collapse {{ $settingsActive ? 'show' : '' }}" id="settingsMenu">
            @if($canSeeService)
            <a href="{{ route('chevron.settings.services.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.services.*') ? 'active' : '' }}">
                <i class="fa fa-concierge-bell"></i> Services
            </a>
            @endif
            @if($canSeeJobType)
            <a href="{{ route('chevron.settings.job-types.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.job-types.*') ? 'active' : '' }}">
                <i class="fa fa-tags"></i> Job Types
            </a>
            @endif
            @if($canSeePort)
            <a href="{{ route('chevron.settings.ports.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.ports.*') ? 'active' : '' }}">
                <i class="fa fa-anchor"></i> Ports
            </a>
            @endif
            @if($canSeeCargoType)
            <a href="{{ route('chevron.settings.cargo-types.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.cargo-types.*') ? 'active' : '' }}">
                <i class="fa fa-boxes"></i> Cargo Types
            </a>
            @endif
            @if($canSeeSupplier)
            <a href="{{ route('chevron.settings.suppliers.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.suppliers.*') ? 'active' : '' }}">
                <i class="fa fa-truck-loading"></i> Suppliers
            </a>
            @endif
            @if($canSeeExpenseCategory)
            <a href="{{ route('chevron.settings.expense-categories.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.expense-categories.*') ? 'active' : '' }}">
                <i class="fa fa-receipt"></i> Expense Categories
            </a>
            @endif
            @if($canSeeExpenseHead)
            <a href="{{ route('chevron.settings.expense-heads.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.expense-heads.*') ? 'active' : '' }}">
                <i class="fa fa-money-bill"></i> Expense Heads
            </a>
            @endif
            @if($canSeeBranch)
            <a href="{{ route('chevron.settings.branches.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.branches.*') ? 'active' : '' }}">
                <i class="fa fa-code-branch"></i> Branches
            </a>
            @endif
            @if($canSeeItem)
            <a href="{{ route('chevron.settings.items.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.items.*') ? 'active' : '' }}">
                <i class="fa fa-boxes"></i> Items
            </a>
            @endif
            @if($canSeeAccount)
            <a href="{{ route('chevron.settings.accounts.index') }}"
               class="nav-link ps-4 {{ request()->routeIs('chevron.settings.accounts.*') ? 'active' : '' }}">
                <i class="fa fa-university"></i> Account No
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
        { label: 'Dashboard',          section: 'Main',             url: '{{ route("chevron.dashboard") }}',                             icon: 'fa-tachometer-alt' },
        @if($canSeeJob)
        { label: 'C&F Jobs',           section: 'C&F Operations',   url: '{{ route("chevron.cnf.jobs.index") }}',                        icon: 'fa-file-alt' },
        @endif
        @if($canSeeJobExpense)
        { label: 'Job Expenses',       section: 'C&F Operations',   url: '{{ route("chevron.cnf.job-expenses.index") }}',                icon: 'fa-money-check-alt' },
        @endif
        @if($canSeeBill)
        { label: 'Bills',              section: 'C&F Operations',   url: '{{ route("chevron.cnf.bills.index") }}',                       icon: 'fa-file-invoice' },
        @endif
        @if($canSeeReceipt)
        { label: 'Money Receipts',     section: 'C&F Operations',   url: '{{ route("chevron.cnf.money-receipts.index") }}',              icon: 'fa-money-bill-wave' },
        { label: 'Advance Balances',   section: 'C&F Operations',   url: '{{ route("chevron.cnf.advance-balances.index") }}',            icon: 'fa-wallet' },
        @endif
        @if($canSeeRefund)
        { label: 'Money Refunds',      section: 'C&F Operations',   url: '{{ route("chevron.cnf.money-refunds.index") }}',               icon: 'fa-rotate-left' },
        @endif
        @if($canSeeJobExpenseSummary)
        { label: 'Expense Summary',    section: 'Reports',          url: '{{ route("chevron.reports.job-expense-summary") }}',           icon: 'fa-chart-line' },
        @endif
        @if($canSeeJobExpenseReport)
        { label: 'Job Expense',        section: 'Reports',          url: '{{ route("chevron.reports.job-expense") }}',                   icon: 'fa-money-check-alt' },
        @endif
        @if($canSeeJobBillReport)
        { label: 'Job Bill',           section: 'Reports',          url: '{{ route("chevron.reports.job-bill") }}',                      icon: 'fa-file-invoice' },
        @endif
        @if($canSeeCustomer)
        { label: 'Customers',          section: 'Stakeholders',     url: '{{ route("chevron.stakeholders.customers.index") }}',          icon: 'fa-users' },
        @endif
        @if($canSeeService)
        { label: 'Services',           section: 'Settings',         url: '{{ route("chevron.settings.services.index") }}',              icon: 'fa-concierge-bell' },
        @endif
        @if($canSeeJobType)
        { label: 'Job Types',          section: 'Settings',         url: '{{ route("chevron.settings.job-types.index") }}',             icon: 'fa-tags' },
        @endif
        @if($canSeePort)
        { label: 'Ports',              section: 'Settings',         url: '{{ route("chevron.settings.ports.index") }}',                 icon: 'fa-anchor' },
        @endif
        @if($canSeeCargoType)
        { label: 'Cargo Types',        section: 'Settings',         url: '{{ route("chevron.settings.cargo-types.index") }}',           icon: 'fa-boxes' },
        @endif
        @if($canSeeSupplier)
        { label: 'Suppliers',          section: 'Settings',         url: '{{ route("chevron.settings.suppliers.index") }}',             icon: 'fa-truck-loading' },
        @endif
        @if($canSeeExpenseCategory)
        { label: 'Expense Categories', section: 'Settings',         url: '{{ route("chevron.settings.expense-categories.index") }}',   icon: 'fa-receipt' },
        @endif
        @if($canSeeExpenseHead)
        { label: 'Expense Heads',      section: 'Settings',         url: '{{ route("chevron.settings.expense-heads.index") }}',        icon: 'fa-money-bill' },
        @endif
        @if($canSeeBranch)
        { label: 'Branches',           section: 'Settings',         url: '{{ route("chevron.settings.branches.index") }}',             icon: 'fa-code-branch' },
        @endif
        @if($canSeeItem)
        { label: 'Items',              section: 'Settings',         url: '{{ route("chevron.settings.items.index") }}',                icon: 'fa-boxes' },
        @endif
        @if($canSeeAccount)
        { label: 'Account No',         section: 'Settings',         url: '{{ route("chevron.settings.accounts.index") }}',             icon: 'fa-university' },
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
        if (collapsedBtn) collapsedBtn.setAttribute('aria-expanded', 'true');
        var rect = collapsedBtn ? collapsedBtn.getBoundingClientRect() : { top: 40, height: 20 };
        flyout.style.top = (rect.top + rect.height / 2 - 20) + 'px';
        document.getElementById('sidebarFlyoutSearchInput').focus();
    }

    function closeFlyout() {
        flyout.style.display = 'none';
        if (collapsedBtn) collapsedBtn.setAttribute('aria-expanded', 'false');
        var fi = document.getElementById('sidebarFlyoutSearchInput');
        fi.value = '';
        document.getElementById('sidebarFlyoutSearchClear').style.display = 'none';
        document.getElementById('sidebarFlyoutSearchResultsList').innerHTML = '';
        document.getElementById('sidebarFlyoutSearchEmpty').style.display = 'none';
    }

    if (collapsedBtn) {
        collapsedBtn.addEventListener('click', function () {
            var open = flyout.style.display === 'block';
            if (open) { closeFlyout(); } else { openFlyout(); }
        });
    }

    document.addEventListener('click', function (e) {
        if (flyout.style.display === 'block' &&
            !flyout.contains(e.target) && (!collapsedBtn || !collapsedBtn.contains(e.target))) {
            closeFlyout();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && flyout.style.display === 'block') { closeFlyout(); }
    });
})();
</script>
@endpush
