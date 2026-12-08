@extends('admin.layouts.app')

@section('title', $role ? 'Edit Role' : 'Create Role')

@push('styles')
<style>
/* ── Page shell ── */
.role-page { display: flex; flex-direction: column; gap: 1rem; }

/* ── Sticky action bar ── */
.role-topbar {
    position: sticky; top: 42px; z-index: 100;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: .5rem;
    padding: .65rem 1.1rem;
    display: flex; align-items: center; gap: .75rem;
    box-shadow: 0 2px 8px rgba(0,0,0,.06);
}
.role-topbar .role-title { font-size: .9rem; font-weight: 700; color: #1e293b; }
.role-topbar .role-subtitle { font-size: .72rem; color: #64748b; }
.role-topbar .actions { margin-left: auto; display: flex; gap: .5rem; }

/* ── Two-col layout ── */
.role-body { display: grid; grid-template-columns: 280px 1fr; gap: 1rem; align-items: start; }

/* ── Left panel ── */
.left-panel { display: flex; flex-direction: column; gap: .75rem; }
.panel-card {
    background: #fff; border: 1px solid #e2e8f0;
    border-radius: .5rem; overflow: hidden;
    box-shadow: 0 1px 4px rgba(0,0,0,.04);
}
.panel-card-header {
    padding: .6rem .9rem;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    font-size: .72rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .07em; color: #64748b;
    display: flex; align-items: center; gap: .45rem;
}
.panel-card-body { padding: .85rem .9rem; }
.panel-card-body .form-label { font-size: .78rem; font-weight: 600; color: #374151; margin-bottom: .3rem; }
.panel-card-body .form-control {
    font-size: .82rem; border-color: #d1d5db;
    border-radius: .375rem; padding: .45rem .65rem;
}
.panel-card-body .form-control:focus {
    border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.12);
}
.panel-card-footer {
    padding: .75rem .9rem;
    border-top: 1px solid #e2e8f0;
    background: #f8fafc;
}

/* ── Permissions card ── */
.perms-card {
    background: #fff; border: 1px solid #e2e8f0;
    border-radius: .5rem; overflow: clip;
    box-shadow: 0 1px 4px rgba(0,0,0,.04);
    min-width: 0;
}
.perms-card-header {
    padding: .65rem 1.1rem;
    background: #f8fafc; border-bottom: 1px solid #e2e8f0;
    display: flex; align-items: center; gap: .6rem;
}
.perms-card-header .ph-title { font-size: .8rem; font-weight: 700; color: #1e293b; }
.perms-card-header .ph-count {
    margin-left: auto; font-size: .73rem; font-weight: 600;
    color: #6366f1; background: #eef2ff;
    padding: .15rem .55rem; border-radius: 999px;
}

/* ── Company tabs wrapper ── */
.co-tabs-wrapper {
    position: relative;
    border-bottom: 2px solid #e2e8f0;
    background: #fafafa;
}
.co-tab-scroll-btn {
    position: absolute; top: 0; bottom: 2px; z-index: 2;
    width: 2rem; border: none; background: linear-gradient(to right, #fafafa 60%, transparent);
    display: none; align-items: center; justify-content: center;
    cursor: pointer; color: #64748b; font-size: .75rem; padding: 0;
}
.co-tab-scroll-btn.right {
    right: 0;
    background: linear-gradient(to left, #fafafa 60%, transparent);
}
.co-tab-scroll-btn.left  { left: 0; }
.co-tab-scroll-btn.visible { display: flex; }
/* ── Company tabs ── */
.co-tabs {
    display: flex; gap: 0; flex-wrap: nowrap;
    overflow-x: auto; scroll-behavior: smooth;
    padding: 0 1.1rem;
    scrollbar-width: none;
}
.co-tabs::-webkit-scrollbar { display: none; }
.co-tab-btn {
    display: flex; align-items: center; gap: .45rem;
    padding: .5rem .9rem;
    border: 1.5px solid #d1d5db;
    border-radius: .4rem;
    background: #fff;
    margin: .45rem .3rem;
    font-size: .78rem; font-weight: 600; color: #64748b;
    cursor: pointer; white-space: nowrap;
    transition: color .15s, border-color .15s, background .15s;
}
.co-tab-btn:hover { color: #334155; border-color: #94a3b8; background: #f1f5f9; }
.co-tab-btn.active { color: #1d4ed8; border-color: #1d4ed8; background: #eff6ff; }

.co-type-pill {
    font-size: .62rem; font-weight: 800; letter-spacing: .05em;
    padding: .12rem .4rem; border-radius: 4px; line-height: 1.2;
}
.pill-cnf     { background: #dcfce7; color: #15803d; }
.pill-freight { background: #cffafe; color: #0e7490; }
.pill-trading { background: #fef9c3; color: #a16207; }


/* ── Tab content area ── */
.co-tab-pane { display: none; padding: 1rem 1.1rem; }
.co-tab-pane.active { display: block; }

/* ── Business tabs: the company tab buttons, one strip per tab pane ── */
.business-tabs {
    display: flex; flex-wrap: wrap;
    margin: -1rem -1.1rem 1rem; padding: 0 1.1rem;
    background: #fafafa; border-bottom: 2px solid #e2e8f0;
}
.business-count { background: #e2e8f0; color: #334155; }
.co-tab-btn.active .business-count { background: #1d4ed8; color: #fff; }

/* ── Select all and search ── */
.perm-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin-bottom: .75rem; font-size: .78rem; }
.perm-toolbar .perm-search { width: 15rem; max-width: 100%; }
.pane-count, .group-count { font-size: .72rem; color: #64748b; }

/* ── Groups and module rows ── */
.perm-rows { border: 1px solid #e2e8f0; border-bottom: 0; border-radius: .45rem .45rem 0 0; overflow: hidden; }
.perm-group-head {
    display: flex; align-items: center; justify-content: space-between; gap: .6rem;
    padding: .5rem .85rem; background: #f1f5f9; border-bottom: 1px solid #e2e8f0;
}
.perm-group-name { font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #334155; }
.module-row { display: flex; flex-wrap: wrap; border-bottom: 1px solid #e2e8f0; }
.module-cell { flex: 0 0 14rem; padding: .65rem .85rem; border-right: 1px solid #f1f5f9; }
.module-name { font-size: .78rem; font-weight: 700; color: #1e293b; }
.module-count { font-size: .68rem; font-weight: 600; color: #1d4ed8; padding-left: 1.5em; }
.action-cell {
    flex: 1 1 16rem; padding: .65rem .85rem;
    display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: .4rem 1rem; align-content: start;
}
.action-cell label { font-size: .78rem; color: #374151; }
.co-tab-pane .form-check-label { cursor: pointer; }
.search-miss { display: none !important; }
.search-empty { text-align: center; color: #64748b; font-size: .78rem; padding: 2rem 0; margin: 0; }

/* ── Summary panel ── */
.summary-section { display: flex; flex-direction: column; gap: .35rem; }
.co-summary-item {
    display: flex; align-items: center; justify-content: space-between;
    padding: .35rem .6rem; border-radius: .35rem;
    background: #f8fafc; border: 1px solid #e2e8f0;
    font-size: .75rem;
}
.co-summary-item .co-label { font-weight: 600; color: #374151; }
.co-summary-item .co-val   { font-weight: 700; color: #1d4ed8; }
.co-summary-item .co-val.zero { color: #94a3b8; }
</style>
@endpush

@section('content')

<form method="POST"
      action="{{ $role ? route('admin.roles.update', $role) : route('admin.roles.store') }}"
      id="roleForm">
    @csrf
    @if($role) @method('PUT') @endif

    <div class="role-page">

        {{-- Sticky top bar --}}
        <div class="role-topbar">
            <div>
                <div class="role-title">
                    <i class="fa fa-user-shield me-2 text-primary"></i>
                    {{ $role ? 'Edit Role' : 'Create Role' }}
                </div>
                <div class="role-subtitle">Define a role and assign company-wise permissions</div>
            </div>
            <div class="actions">
                <a href="{{ route('admin.roles.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="fa fa-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show mb-0 py-2" role="alert">
            <i class="fa fa-exclamation-circle me-2"></i>{{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        @endif

        {{-- Two-col body --}}
        <div class="role-body">

            {{-- Left: Role info + summary --}}
            <div class="left-panel">

                {{-- Role info --}}
                <div class="panel-card">
                    <div class="panel-card-header">
                        <i class="fa fa-circle-info text-primary"></i> Role Information
                    </div>
                    <div class="panel-card-body">
                        <label class="form-label">
                            Role Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="name" id="fldName"
                               class="form-control form-control-sm @error('name') is-invalid @enderror"
                               value="{{ old('name', $role?->name) }}"
                               placeholder="e.g. Accounts Manager"
                               autocomplete="off" required>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                {{-- Permission summary --}}
                <div class="panel-card">
                    <div class="panel-card-header">
                        <i class="fa fa-chart-bar text-indigo-500"></i> Permission Summary
                    </div>
                    <div class="panel-card-body">
                        <div class="summary-section">
                            <div class="co-summary-item">
                                <span class="co-label">
                                    <span class="co-type-pill me-1" style="background:#f1f5f9;color:#475569">SYS</span>
                                    System
                                </span>
                                <span class="co-val zero" id="summary-system">0</span>
                            </div>
                            @foreach($companies as $co)
                            @php
                                $pilClass = match($co->type) {
                                    'cnf'     => 'pill-cnf',
                                    'freight' => 'pill-freight',
                                    'trading' => 'pill-trading',
                                    default   => '',
                                };
                            @endphp
                            <div class="co-summary-item">
                                <span class="co-label">
                                    <span class="co-type-pill {{ $pilClass }} me-1">{{ strtoupper($co->type) }}</span>
                                    {{ $co->name }}
                                </span>
                                <span class="co-val zero" id="summary-{{ $co->id }}">0</span>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="panel-card-footer">
                        <button type="submit" class="btn btn-sm btn-primary w-100" id="btnSave">
                            <i class="fa fa-save me-1"></i>
                            {{ $role ? 'Update Role' : 'Create Role' }}
                        </button>
                    </div>
                </div>

            </div>

            {{-- Right: Permissions --}}
            <div class="perms-card">
                <div class="perms-card-header">
                    <i class="fa fa-key text-primary"></i>
                    <span class="ph-title">Permissions</span>
                    <span class="ph-count" id="totalCount">0 selected</span>
                </div>

                {{-- Company tabs --}}
                <div class="co-tabs-wrapper">
                    <button type="button" class="co-tab-scroll-btn left" id="tabScrollLeft">
                        <i class="fa fa-chevron-left"></i>
                    </button>
                    <div class="co-tabs" id="coTabs">
                        {{-- System tab --}}
                        <button type="button"
                                class="co-tab-btn active"
                                data-target="pane-co-system"
                                data-company="system">
                            <span class="co-type-pill" style="background:#f1f5f9;color:#475569">SYS</span>
                            System
                        </button>
                        @foreach($companies as $co)
                        @php
                            $pilClass = match($co->type) {
                                'cnf'     => 'pill-cnf',
                                'freight' => 'pill-freight',
                                'trading' => 'pill-trading',
                                default   => '',
                            };
                        @endphp
                        <button type="button"
                                class="co-tab-btn"
                                data-target="pane-co-{{ $co->id }}"
                                data-company="{{ $co->id }}">
                            <span class="co-type-pill {{ $pilClass }}">{{ strtoupper($co->type) }}</span>
                            {{ $co->name }}
                        </button>
                        @endforeach
                    </div>
                    <button type="button" class="co-tab-scroll-btn right" id="tabScrollRight">
                        <i class="fa fa-chevron-right"></i>
                    </button>
                </div>

                {{-- Tab panes --}}
                <div class="co-tab-pane active" id="pane-co-system" data-company="system">
                    @include('admin.roles._module-rows', [
                        'paneKey'          => 'system',
                        'permissionGroups' => $systemGroups,
                        'emptyText'        => 'No system permissions defined.',
                    ])
                </div>

                @foreach($companies as $co)
                <div class="co-tab-pane" id="pane-co-{{ $co->id }}" data-company="{{ $co->id }}">
                    @include('admin.roles._module-rows', [
                        'paneKey'          => $co->id,
                        'permissionGroups' => $companyGroups[$co->id],
                        'emptyText'        => 'No permissions defined for this company.',
                    ])
                </div>
                @endforeach

            </div>{{-- .perms-card --}}

        </div>{{-- .role-body --}}

    </div>{{-- .role-page --}}

</form>
@endsection

@push('scripts')
<script>
$(function () {

    /* ── Tab switching ── */
    $(document).on('click', '#coTabs .co-tab-btn', function () {
        var target = $(this).data('target');
        $('#coTabs .co-tab-btn').removeClass('active');
        $(this).addClass('active');
        $('.co-tab-pane').removeClass('active');
        $('#' + target).addClass('active');
    });

    var $panes = $('.co-tab-pane');

    /* What the user can see: not hidden by the business tab or by the search. */
    function onScreen($boxes) {
        return $boxes.filter(function () {
            return !$(this).closest('[hidden], .search-miss').length;
        });
    }

    function countText($boxes) {
        return $boxes.filter(':checked').length + ' / ' + $boxes.length;
    }

    /* A "tick all" box shows the state of what it would tick. */
    function setState($master, $boxes) {
        var checked = $boxes.filter(':checked').length;
        $master.prop({
            checked: checked > 0 && checked === $boxes.length,
            indeterminate: checked > 0 && checked < $boxes.length,
            disabled: $boxes.length === 0
        });
    }

    /* ── Update all counters ── */
    function updateCounts() {
        $panes.each(function () {
            var $pane     = $(this);
            var selected  = $pane.find('.perm-checkbox:checked').length;
            var $shown = $pane.find('.perm-group:not([hidden]) .perm-checkbox');

            $('#summary-' + $pane.data('company')).text(selected).toggleClass('zero', selected === 0);

            /* Common permissions show on every tab, so a business tab does not count them. */
            $pane.find('.business-tab').each(function () {
                var key   = $(this).data('business');
                var count = key === 'all'
                    ? selected
                    : $pane.find('.perm-group[data-businesses~="' + key + '"] .perm-checkbox:checked').length;
                $(this).find('.business-count').text(count).prop('hidden', count === 0);
            });
            $pane.find('.pane-count').text(countText($shown));
            setState($pane.find('.pane-check'), onScreen($shown));

            $pane.find('.perm-group').each(function () {
                var $boxes = $(this).find('.perm-checkbox');
                $(this).find('.group-count').text(countText($boxes));
                setState($(this).find('.group-check'), onScreen($boxes));
            });

            $pane.find('.module-row').each(function () {
                var $boxes = $(this).find('.perm-checkbox');
                var checked = $boxes.filter(':checked').length;
                $(this).find('.module-count').text(checked ? checked + ' / ' + $boxes.length + ' selected' : '');
                setState($(this).find('.module-check'), onScreen($boxes));
            });
        });

        $('#totalCount').text($('.perm-checkbox:checked').length + ' selected');
    }

    /* ── Search ── */
    function filterPane($pane) {
        var typed = $.trim($pane.find('.perm-search').val());
        var term  = typed.toLowerCase();
        var matches = function ($element) { return $element.text().toLowerCase().indexOf(term) !== -1; };

        $pane.find('.module-row').each(function () {
            var wholeRow = matches($(this).find('.module-name'));
            var $actions = $(this).find('.perm-action');
            $actions.each(function () {
                $(this).toggleClass('search-miss', !wholeRow && !matches($(this)));
            });
            $(this).toggleClass('search-miss', $actions.not('.search-miss').length === 0);
        });

        $pane.find('.perm-group').each(function () {
            $(this).toggleClass('search-miss', $(this).find('.module-row:not(.search-miss)').length === 0);
        });

        $pane.find('.search-empty')
            .text('No permissions match "' + typed + '"')
            .prop('hidden', !typed || $pane.find('.perm-group:not([hidden], .search-miss)').length > 0);
    }

    /* ── Business tabs ── */
    function showBusiness($pane) {
        var key = $pane.find('.business-tab.active').data('business');

        $pane.find('.perm-group[data-businesses]').each(function () {
            var used = String($(this).data('businesses')).split(' ');
            $(this).prop('hidden', key !== 'all' && used.indexOf(key) === -1);
        });
        filterPane($pane);
    }

    $(document).on('click', '.business-tab', function () {
        var $pane = $(this).closest('.co-tab-pane');
        $pane.find('.business-tab').removeClass('active').attr('aria-pressed', 'false');
        $(this).addClass('active').attr('aria-pressed', 'true');
        showBusiness($pane);
        updateCounts();
    });

    $(document).on('input', '.perm-search', function () {
        filterPane($(this).closest('.co-tab-pane'));
        updateCounts();
    });

    /* Enter in the search box must not save the role. */
    $(document).on('keydown', '.perm-search', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); }
    });

    /* ── Ticking ── */
    $(document).on('change', '.perm-checkbox', updateCounts);

    $(document).on('change', '.pane-check, .group-check, .module-check', function () {
        var $scope = $(this).closest('.module-row, .perm-group, .co-tab-pane');
        onScreen($scope.find('.perm-checkbox')).prop('checked', this.checked);
        updateCounts();
    });

    /* ── Submit ── */
    $('#roleForm').on('submit', function () {
        $('#btnSave').prop('disabled', true)
            .html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');
    });

    /* ── Tab scroll arrows (click only) ── */
    var $tabs = $('#coTabs');

    function updateTabArrows() {
        var el = $tabs[0];
        $('#tabScrollLeft').toggleClass('visible', el.scrollLeft > 0);
        $('#tabScrollRight').toggleClass('visible', el.scrollLeft + el.clientWidth < el.scrollWidth - 1);
    }

    $('#tabScrollLeft').on('click', function () { $tabs[0].scrollBy({ left: -150, behavior: 'smooth' }); });
    $('#tabScrollRight').on('click', function () { $tabs[0].scrollBy({ left: 150, behavior: 'smooth' }); });

    $tabs.on('scroll', updateTabArrows);
    $(window).on('resize', updateTabArrows);

    /* ── Tab bar drag to scroll ── */
    var _drag = { active: false, startX: 0, scrollLeft: 0 };
    $tabs.on('mousedown', function (e) {
        if ($(e.target).closest('.co-tab-btn').length) { return; }
        _drag.active    = true;
        _drag.startX    = e.pageX - $tabs[0].offsetLeft;
        _drag.scrollLeft = $tabs[0].scrollLeft;
        $tabs.css('cursor', 'grabbing');
    });
    $(document).on('mousemove', function (e) {
        if (!_drag.active) { return; }
        e.preventDefault();
        var x    = e.pageX - $tabs[0].offsetLeft;
        var walk = x - _drag.startX;
        $tabs[0].scrollLeft = _drag.scrollLeft - walk;
    }).on('mouseup mouseleave', function () {
        if (_drag.active) { _drag.active = false; $tabs.css('cursor', ''); }
    });

    /* ── Init ── */
    $panes.each(function () { showBusiness($(this)); });
    updateCounts();
    updateTabArrows();
});
</script>
@endpush
