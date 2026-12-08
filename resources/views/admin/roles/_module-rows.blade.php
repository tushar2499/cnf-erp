{{-- The module rows of one tab. $paneKey is "system" or a company id. --}}
@if($permissionGroups['groups']->isEmpty())
    <p class="text-muted text-center py-4">
        <i class="fa fa-inbox fa-2x d-block mb-2 opacity-50"></i>
        {{ $emptyText }}
    </p>
@else
    @if($permissionGroups['businesses'])
        <div class="business-tabs" role="group" aria-label="Business">
            @foreach($permissionGroups['businesses'] + ['all' => 'All'] as $businessKey => $businessLabel)
                <button type="button"
                        @class(['co-tab-btn', 'business-tab', 'active' => $businessKey === $permissionGroups['active']])
                        data-business="{{ $businessKey }}"
                        aria-pressed="{{ $businessKey === $permissionGroups['active'] ? 'true' : 'false' }}">
                    {{ $businessLabel }}
                    <span class="co-type-pill business-count" hidden></span>
                </button>
            @endforeach
        </div>
    @endif

    <div class="perm-toolbar">
        <div class="form-check mb-0">
            <input type="checkbox" class="form-check-input pane-check" id="selectAll-{{ $paneKey }}">
            <label class="form-check-label fw-semibold" for="selectAll-{{ $paneKey }}">Select all</label>
        </div>
        <span class="pane-count"></span>
        <input type="search" class="form-control form-control-sm perm-search ms-auto"
               placeholder="Search permissions..." aria-label="Search permissions" autocomplete="off">
    </div>

    <div class="perm-rows">
        @foreach($permissionGroups['groups'] as $group)
            <div class="perm-group"
                 @unless($group['always_shown']) data-businesses="{{ implode(' ', $group['businesses']) }}" @endunless
                 @if(! $group['always_shown'] && ! in_array($permissionGroups['active'], $group['businesses'], true)) hidden @endif>

                @if($group['label'])
                    <div class="perm-group-head">
                        <div class="form-check mb-0">
                            <input type="checkbox" class="form-check-input group-check" id="group-{{ $paneKey }}-{{ $group['key'] }}">
                            <label class="form-check-label perm-group-name" for="group-{{ $paneKey }}-{{ $group['key'] }}">{{ $group['label'] }}</label>
                        </div>
                        <span class="group-count"></span>
                    </div>
                @endif

                @foreach($group['modules'] as $moduleName => $permissions)
                    @php $moduleId = 'mod-'.$paneKey.'-'.Str::slug($moduleName); @endphp
                    <div class="module-row">
                        <div class="module-cell">
                            <div class="form-check mb-0">
                                <input type="checkbox" class="form-check-input module-check" id="{{ $moduleId }}">
                                <label class="form-check-label module-name" for="{{ $moduleId }}">{{ $moduleName }}</label>
                            </div>
                            <div class="module-count"></div>
                        </div>
                        <div class="action-cell">
                            @foreach($permissions as $permission)
                                <div class="form-check mb-0 perm-action">
                                    <input type="checkbox" class="form-check-input perm-checkbox" name="permission_ids[]"
                                           id="perm-{{ $permission->id }}" value="{{ $permission->id }}"
                                           @checked(in_array($permission->id, $selectedPermissions))>
                                    <label class="form-check-label" for="perm-{{ $permission->id }}">{{ Str::headline(Str::afterLast($permission->name, '.')) }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    <p class="search-empty" role="status" hidden></p>
@endif
