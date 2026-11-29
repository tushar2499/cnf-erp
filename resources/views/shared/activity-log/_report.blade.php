{{-- Summary, filters, table and detail dialog. Needs $filters, $options and $showUsers. --}}
<style>
#activityTable th, #activityTable td { font-size: .8rem; padding: .4rem .55rem; vertical-align: middle; }
#activityTable thead th { background: #e9ecef; font-weight: 600; white-space: nowrap; }
.al-description { max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.al-filters .form-label { font-size: .72rem; font-weight: 600; color: #64748b; margin-bottom: .15rem; }
.al-filters select[multiple]:not(.select2-hidden-accessible) { height: calc(1.5em + .5rem + 2px); overflow: hidden; }
#activityModal td, #activityModal th { font-size: .8rem; word-break: break-word; }
</style>

<div class="row g-2 mb-3" aria-live="polite">
    <div class="col-sm">
        <div class="card"><div class="card-body py-2">
            <div class="text-muted small">Total Activities</div>
            <div class="fs-4 fw-bold" id="alTotal">0</div>
        </div></div>
    </div>
    @if($showUsers)
    <div class="col-sm">
        <div class="card"><div class="card-body py-2">
            <div class="text-muted small">Unique Users</div>
            <div class="fs-4 fw-bold text-primary" id="alUsersCount">0</div>
        </div></div>
    </div>
    @endif
    <div class="col-sm">
        <div class="card"><div class="card-body py-2">
            <div class="text-muted small">Top Action</div>
            <div class="fs-4 fw-bold text-success" id="alTopAction">—</div>
        </div></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div class="row g-2 align-items-end al-filters">
            <div class="col-6 col-md-2">
                <label for="alFrom" class="form-label">From Date</label>
                <input type="date" id="alFrom" class="form-control form-control-sm" value="{{ $filters['from_date'] }}" data-default="{{ now()->toDateString() }}">
            </div>
            <div class="col-6 col-md-2">
                <label for="alTo" class="form-label">To Date</label>
                <input type="date" id="alTo" class="form-control form-control-sm" value="{{ $filters['to_date'] }}" data-default="{{ now()->toDateString() }}">
            </div>
            @if($showUsers)
            <div class="col-md-4">
                <label for="alUserIds" class="form-label">User</label>
                <select id="alUserIds" class="form-select form-select-sm al-multi" data-placeholder="All users" multiple>
                    @foreach($options['users'] as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="col-md-4">
                <label for="alEvents" class="form-label">Action</label>
                <select id="alEvents" class="form-select form-select-sm al-multi" data-placeholder="All actions" multiple>
                    @foreach($options['events'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="alModules" class="form-label">Module</label>
                <select id="alModules" class="form-select form-select-sm al-multi" data-placeholder="All modules" multiple>
                    @foreach($options['modules'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="alCompanies" class="form-label">Company</label>
                <select id="alCompanies" class="form-select form-select-sm al-multi" data-placeholder="All companies" multiple>
                    @foreach($options['companies'] as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md d-flex gap-2 justify-content-end">
                <button type="button" id="alReset" class="btn btn-sm btn-outline-secondary"><i class="fa fa-rotate-left me-1"></i> Reset</button>
                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fa fa-download me-1"></i> Download
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><button type="button" class="dropdown-item al-download" data-format="pdf">PDF</button></li>
                        <li><button type="button" class="dropdown-item al-download" data-format="xlsx">Excel</button></li>
                        <li><button type="button" class="dropdown-item al-download" data-format="csv">CSV</button></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <div class="card-body p-2">
        {{-- position-relative keeps the hidden "Details" heading inside the scroll area; without it the whole page scrolls sideways on a phone. --}}
        <div class="table-responsive position-relative">
            <table id="activityTable" class="table table-hover table-striped table-bordered mb-0 w-100">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date &amp; Time</th>
                        <th>User</th>
                        <th>Company</th>
                        <th>Action</th>
                        <th>Module</th>
                        <th>Description</th>
                        <th>IP Address</th>
                        <th>Browser</th>
                        <th><span class="visually-hidden">Details</span></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="activityModal" tabindex="-1" aria-labelledby="activityModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h6 class="modal-title" id="activityModalTitle"></h6>
                    <div class="text-muted small" id="activityModalMeta"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="table-light"><tr><th style="width:26%">Field</th><th style="width:37%">Old</th><th style="width:37%">New</th></tr></thead>
                    <tbody id="activityModalRows"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
