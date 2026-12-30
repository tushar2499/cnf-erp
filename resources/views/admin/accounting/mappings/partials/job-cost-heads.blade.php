@php
    use App\Models\Accounting\AccPartyControlHead;
@endphp

@if($rows)
    @php
        $allLocked = collect($rows)->every(fn ($row) => $row['locked']);
        $sections = ['cost' => 'Job cost', 'billing' => 'Billing'];
    @endphp
    <div class="card job-cost-card map-section map-section--job_cost" data-company="{{ $setup['company'] }}" data-business="{{ $setup['business'] }}" data-can-edit="{{ (int) $canEdit }}">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            @include('admin.accounting.mappings.partials.section-title', ['icon' => 'fa-boxes-stacked', 'title' => 'Company ledger heads', 'subtitle' => 'For the company: job cost and billing'])
            <span class="small">One of each for {{ $setup['business'] === '' ? 'the whole company' : "the {$setup['label']} business" }}</span>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Saving attaches the ledger when the chart of accounts has it, and creates it when it does not.
                @if($setup['posts_from_lists'])
                    @if($hasRules)
                        The saved ledgers appear at the top of the Debit and Credit lists in a rule.
                    @endif
                    A job expense posted from the expense list debits Work in Process. A bill posted from the bill list credits Sales,
                    puts its VAT in VAT Payable and moves the job's cost from Work in Process to Cost of Service.
                    @if($hasRules)
                        Neither needs a posting rule.
                    @endif
                @endif
            </p>

            @foreach($sections as $section => $heading)
                <h6 class="small fw-bold text-uppercase text-secondary {{ $loop->first ? 'mb-2' : 'mt-4 mb-2' }}">{{ $heading }}</h6>
                <div class="row g-3">
                    @foreach(AccPartyControlHead::JOB_COST_ROLES as $role => $meta)
                        @continue($meta['section'] !== $section)
                        @php
                            $row = $rows[$role];
                            $ledger = $row['ledger'];
                            $selected = in_array($row['state'], ['saved', 'match'], true) ? $ledger : null;
                            // A ledger the chart does not have is offered as the one that saving creates.
                            $newCode = $row['new_code'];
                            $group = $row['group'];
                            $ledgerId = "job-cost-ledger-{$setup['key']}-{$role}";
                            $groupId = "job-cost-group-{$setup['key']}-{$role}";
                        @endphp
                        <div class="col-lg-4">
                            <div class="border rounded p-3 h-100 job-cost-role" data-role="{{ $role }}" data-state="{{ $row['state'] }}"
                                data-locked="{{ (int) $row['locked'] }}" data-ledger="{{ $selected?->id }}" data-code="{{ $ledger?->code }}"
                                data-inactive-ledger="{{ (int) ($selected && ! $selected->is_active) }}" data-matches="{{ $row['matches'] }}"
                                data-group="{{ $group?->id }}" data-prefix="{{ $group?->code }}" data-serial="{{ $row['serial'] }}"
                                data-new-name="{{ $newCode ? $row['new_name'] : '' }}">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="fw-semibold">
                                        {{ $meta['label'] }}
                                        @if($meta['side'])
                                            <span class="badge bg-light text-dark border ms-1">{{ $meta['side'] }}</span>
                                        @endif
                                        @if($row['state'] === 'match' || $newCode)
                                            <span class="badge bg-warning-subtle text-warning-emphasis border ms-1"><i class="fa fa-lightbulb me-1" aria-hidden="true"></i>Suggested, not saved yet</span>
                                        @endif
                                    </div>
                                    @if($row['locked'])
                                        <span class="small text-muted text-nowrap" title="{{ $row['lock_reason'] }}">
                                            <i class="fa fa-lock me-1" aria-hidden="true"></i>Locked<span class="visually-hidden">: {{ $row['lock_reason'] }}</span>
                                        </span>
                                    @endif
                                </div>

                                <label class="form-label small mb-1" for="{{ $ledgerId }}">Ledger</label>
                                <select id="{{ $ledgerId }}" class="form-select form-select-sm job-cost-ledger" data-type="{{ $meta['type'] }}" style="width:100%"
                                    @disabled($row['locked'] || ! $canEdit)>
                                    <option value=""></option>
                                    @if($selected)
                                        <option value="{{ $selected->id }}" selected>{{ $selected->code }} – {{ $selected->name }}</option>
                                    @elseif($newCode)
                                        <option value="new" selected>{{ $newCode }} – {{ $row['new_name'] }}</option>
                                    @endif
                                </select>

                                {{-- Asked only when the chart does not have the head's standard group. --}}
                                @unless($group)
                                    <div class="job-cost-new mt-2 d-none">
                                        <label class="form-label small mb-1" for="{{ $groupId }}">Group for the new ledger <span class="text-danger">*</span></label>
                                        <select id="{{ $groupId }}" class="form-select form-select-sm job-cost-group" data-type="{{ $meta['type'] }}" style="width:100%"
                                            @disabled(! $canEdit)></select>
                                    </div>
                                @endunless

                                <div class="small mt-2 job-cost-status" aria-live="polite"></div>
                                <div class="form-text">{{ $meta['help'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach

            @if($canEdit && ! $allLocked)
                <div class="mt-3">
                    <button type="button" class="btn btn-sm btn-success btn-job-cost-save"><i class="fa fa-save me-1" aria-hidden="true"></i> Save heads</button>
                </div>
            @endif
        </div>
    </div>
@endif
