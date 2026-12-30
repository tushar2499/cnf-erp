@php
    use App\Models\Accounting\AccPartyControlHead;
    use Illuminate\Support\Str;

    // $parts: party type => ['overview' => array, 'suggestions' => Collection], all shown in one section.
@endphp

@if($parts)
    @php
        $sectionType = array_key_first($parts);
        $isFundSection = AccPartyControlHead::isFundType($sectionType);
        $isBranch = $sectionType === AccPartyControlHead::TYPE_BRANCH;
        $noun = $isFundSection ? 'cash and bank account' : ($isBranch ? 'branch' : 'customer');
        [$icon, $title, $subtitle] = match ($sectionType) {
            AccPartyControlHead::TYPE_FUND => ['fa-building-columns', 'Fund ledger heads', 'Used by all companies'],
            AccPartyControlHead::TYPE_BRANCH => ['fa-code-branch', 'Branch parking ledger head', 'For branches: job expense parked per branch'],
            default => ['fa-users', 'Customer ledger heads', 'For customers: amounts receivable and advances'],
        };
        $overview = $parts[$sectionType]['overview'];
        $allRoles = collect($parts)->flatMap(fn (array $part) => array_values($part['overview']['roles']));
        $missingTotal = $allRoles->filter(fn (array $r) => $r['head'])->sum('missing');
        $mainHeadsSet = collect($overview['roles'])->every(fn (array $r) => $r['head']);
        $allLocked = $allRoles->every(fn (array $r) => $r['locked']);
        $columns = $allRoles->count() > 2 ? 'col-xl-4 col-lg-6' : 'col-lg-6';
    @endphp
    <div class="card party-card map-section map-section--{{ $sectionType }}" data-company="{{ $setup['company'] }}" data-business="{{ $setup['business'] }}" data-usage="{{ $groupUsage->toJson() }}">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            @include('admin.accounting.mappings.partials.section-title', ['icon' => $icon, 'title' => $title, 'subtitle' => $subtitle])
            <span class="small party-summary">
                {{ number_format($overview['total']) }} {{ Str::plural($noun, $overview['total']) }}
                @if($mainHeadsSet) &middot; {{ number_format($missingTotal) }} {{ Str::plural('ledger', $missingTotal) }} missing @endif
            </span>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                @if($isFundSection)
                    Each Cash and Bank account of every company gets its own ledger under the Cash or Bank group, and a second one under
                    the contra group. Mobile Banking and Others are not posted. An Advance money receipt posted from the receipt list
                    debits the account's ledger directly. In a posting rule, use <b>Per fund (auto)</b> as the Debit head.
                @elseif($isBranch)
                    Each branch gets its own parking ledger under this group.
                    @if($setup['posts_from_lists'])
                        A job expense posted from the expense list credits the ledger of its branch{{ $hasRules ? ' and needs no posting rule' : '' }}.
                    @endif
                    @if($setup['posts_from_lists'] && $hasRules)
                        To record the cash given for job costs, use <b>Per branch (auto)</b> as the Debit head in a Job Expense rule.
                    @endif
                @else
                    Each customer gets their own ledger under these groups. A new customer gets both ledgers automatically.
                    @if($setup['posts_from_lists'])
                        An Advance money receipt posted from the receipt list credits the customer's advance ledger, and a bill posted
                        from the bill list debits the receivable ledger and the advance it uses.
                    @endif
                    @if($setup['posts_from_lists'] && $hasRules)
                        Neither needs a posting rule. In a rule, use <b>Per customer (auto)</b> as the Debit or Credit head.
                    @endif
                @endif
                A group can be changed until its ledgers have voucher entries; the ledgers move with it.
            </p>

            <div class="row g-3">
                @foreach($parts as $partyType => $part)
                @foreach(AccPartyControlHead::rolesFor($partyType) as $role => $meta)
                    @php
                        $isContra = $partyType === AccPartyControlHead::TYPE_FUND_CONTRA;
                        $isFundLedger = AccPartyControlHead::isFundType($partyType);
                        $info = $part['overview']['roles'][$role];
                        $head = $info['head'];
                        $suggested = ! $head ? ($part['suggestions'][$role] ?? null) : null;
                        $group = $head?->group ?? $suggested;
                        $groupId = "party-group-{$partyType}-{$setup['key']}-{$role}";
                        $alsoHolds = $group ? ($groupUsage->get($group->id)?->except($partyType)->values() ?? collect()) : collect();
                        // Branch parking only: its group can be created. Ledgers under another group move on save.
                        $creatable = $isBranch && ! $info['locked'] ? ($newParkingGroup ?? null) : null;
                        $preselectNew = $creatable && ! $group;
                        $ledgerGroup = $info['ledger_group'];
                        $moves = $ledgerGroup && ($group || $preselectNew) && $ledgerGroup->id !== $group?->id;
                    @endphp
                    <div class="{{ $columns }}">
                        <div class="border rounded p-3 h-100 party-role" data-party-type="{{ $partyType }}" data-role="{{ $role }}" data-locked="{{ (int) $info['locked'] }}"
                            data-linked="{{ $moves ? 0 : $info['linked'] }}" data-ledger-group="{{ $ledgerGroup?->id }}"
                            data-prefix="{{ $group?->code ?? ($preselectNew ? $creatable['code'] : '') }}" data-serial="{{ $head ? (int) substr($info['next_code'], strlen($head->group->code)) : 1 }}"
                            data-suggested-group="{{ $suggested?->id }}">
<div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div class="fw-semibold">
                                    @if($isFundLedger || $isBranch)
                                        {{ $meta['for'] }} <span aria-hidden="true">→</span><span class="visually-hidden">post to</span> {{ $meta['label'] }}
                                    @else
                                        {{ $meta['label'] }}
                                    @endif
                                    @if($meta['side'])
                                        <span class="badge bg-light text-dark border ms-1">{{ $meta['side'] }}</span>
                                    @endif
                                    @if($suggested)
                                        <span class="badge bg-warning-subtle text-warning-emphasis border ms-1"><i class="fa fa-lightbulb me-1" aria-hidden="true"></i>Suggested, not saved yet</span>
                                    @elseif($preselectNew)
                                        <span class="badge bg-warning-subtle text-warning-emphasis border ms-1"><i class="fa fa-plus me-1" aria-hidden="true"></i>New group, not saved yet</span>
                                    @endif
                                </div>
                                @if($info['locked'])
                                    <span class="small text-muted text-nowrap" data-party-lock
                                        title="These ledgers have voucher entries, so the group cannot be changed.">
                                        <i class="fa fa-lock me-1" aria-hidden="true"></i>Locked
                                    </span>
                                @endif
                            </div>

                            @if($isContra)
                                <p class="small text-muted mb-2">Contra asset ledger head: a second ledger per account. Nothing is posted to it automatically.</p>
                            @elseif($role === AccPartyControlHead::ROLE_ADVANCE && $setup['posts_from_lists'])
                                <p class="small text-muted mb-2">Credited by an Advance money receipt. Debited when a posted bill uses the advance.</p>
                            @endif

                            <label class="form-label small mb-1" for="{{ $groupId }}">Group <span class="text-danger">*</span></label>
                            <select id="{{ $groupId }}" class="form-select form-select-sm party-group" data-type="{{ $meta['type'] }}" data-saved="{{ $head?->group_account_id }}" style="width:100%"
                                @if($creatable) data-new-code="{{ $creatable['code'] }}" data-new-text="New group: {{ $creatable['code'] }} – {{ $meta['label'] }}" @endif
                                @disabled($info['locked'] || ! $canEdit)>
                                @if($group)
                                    <option value="{{ $group->id }}" selected>{{ $group->code }} – {{ $group->name }}</option>
                                @elseif($preselectNew)
                                    <option value="new" selected>New group: {{ $creatable['code'] }} – {{ $meta['label'] }}</option>
                                @endif
                            </select>
                            @if($preselectNew)
                                <div class="form-text">Saving creates this group under {{ $creatable['parent']->code }} – {{ $creatable['parent']->name }}.</div>
                            @endif

                            @if($ledgerGroup && ! $info['locked'])
                                <div class="form-text text-warning-emphasis party-move {{ $moves ? '' : 'd-none' }}" data-count="{{ $info['linked'] }}" aria-live="polite">
                                    <i class="fa fa-triangle-exclamation me-1" aria-hidden="true"></i>{{ number_format($info['linked']) }} {{ Str::plural('ledger', $info['linked']) }} under {{ $ledgerGroup->code }} – {{ $ledgerGroup->name }}. Saving moves them to the selected group, with new codes.
                                </div>
                            @endif

                            {{-- Sharing a group is allowed; the note only tells the admin what else is kept there. --}}
                            <div class="form-text party-shared {{ $alsoHolds->isEmpty() ? 'd-none' : '' }}" aria-live="polite">
                                <i class="fa fa-circle-info me-1" aria-hidden="true"></i>This group also holds: <span class="party-shared-list">{{ $alsoHolds->implode(', ') }}</span>
                            </div>

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                                <span class="small party-preview" aria-live="polite"></span>
                                @if($head && $info['linked'] > 0 && ! $isBranch)
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route($isFundLedger ? 'admin.accounting.fund-ledgers.index' : 'admin.accounting.party-ledgers.index', ($isFundLedger ? [] : array_filter(['company' => $setup['company'], 'business' => $setup['business']])) + ['role' => $role]) }}"
                                        aria-label="View {{ number_format($info['linked']) }} {{ $meta['label'] }} ledgers">
                                        <i class="fa fa-list me-1" aria-hidden="true"></i> View ledgers
                                        <span class="badge text-bg-light border ms-1">{{ number_format($info['linked']) }}</span>
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
                @endforeach
            </div>

            @if($isBranch && $branchRows->isNotEmpty())
                <div class="table-responsive mt-3">
                    <table class="table table-sm table-bordered mapping-table mb-0">
                        <caption class="visually-hidden">Parking ledger of each branch</caption>
                        <thead>
                            <tr>
                                <th scope="col" style="width:30%">Branch</th>
                                <th scope="col">Parking ledger</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($branchRows as $row)
                                <tr>
                                    <td>{{ $row['branch']->name }}</td>
                                    <td>
                                        @if($row['ledger'])
                                            <code>{{ $row['ledger']->code }}</code> {{ $row['ledger']->name }}
                                        @else
                                            <span class="text-warning-emphasis"><i class="fa fa-triangle-exclamation me-1" aria-hidden="true"></i>No ledger</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- A saved branch group can lack a ledger, even when locked; saving again creates it. --}}
            @php
                $canSave = $canEdit && (! $allLocked || (($isBranch || $isFundSection) && $missingTotal > 0));
                // Funds and branches get their ledgers on save; existing customers get theirs from this button.
                $canApply = $canEdit && $sectionType === AccPartyControlHead::TYPE_CUSTOMER && $mainHeadsSet && $missingTotal > 0;
            @endphp
            @if($canSave || $canApply)
                <div class="mt-3 d-flex flex-wrap align-items-center gap-2">
                    @if($canSave)
                        <button type="button" class="btn btn-sm btn-success btn-party-save"><i class="fa fa-save me-1" aria-hidden="true"></i> {{ ($isBranch || ($isFundSection && $allLocked)) && $mainHeadsSet && $missingTotal > 0 ? 'Create missing ledgers' : 'Save heads' }}</button>
                    @endif
                    @if($canApply)
                        <button type="button" class="btn btn-sm btn-primary btn-party-apply" data-missing="{{ $missingTotal }}">
                            <i class="fa fa-users me-1" aria-hidden="true"></i> Apply to customers
                        </button>
                        <span class="small text-muted party-apply-status" role="status" aria-live="polite"></span>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endif
