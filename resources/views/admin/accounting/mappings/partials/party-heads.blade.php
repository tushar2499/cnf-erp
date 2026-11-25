@php
    use App\Models\Accounting\AccPartyControlHead;
    use Illuminate\Support\Str;

    $partyType = $partyType ?? AccPartyControlHead::TYPE_CUSTOMER;
    $isFund = $partyType === AccPartyControlHead::TYPE_FUND;
    $isContra = $partyType === AccPartyControlHead::TYPE_FUND_CONTRA;
    $isFundLedger = AccPartyControlHead::isFundType($partyType);
    $roles = AccPartyControlHead::rolesFor($partyType);
    $noun = $isFundLedger ? 'cash and bank accounts' : 'customers';
@endphp

@if($overview)
    @php
        $missingTotal = collect($overview['roles'])->sum('missing');
        $allHeadsSet = collect($overview['roles'])->every(fn ($r) => $r['head']);
        $allLocked = collect($overview['roles'])->every(fn ($r) => $r['locked']);
    @endphp
    <div class="card party-card mb-3" data-company="{{ $company->slug }}" data-party-type="{{ $partyType }}">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            @if($isContra)
                <span><i class="fa fa-right-left me-1" aria-hidden="true"></i> Contra asset ledger head</span>
            @elseif($isFund)
                <span><i class="fa fa-building-columns me-1" aria-hidden="true"></i> Fund ledger heads</span>
            @else
                <span><i class="fa fa-users me-1"></i> Customer ledger heads</span>
            @endif
            <span class="small text-muted party-summary">
                {{ number_format($overview['total']) }} {{ $noun }}
                @if($allHeadsSet) &middot; {{ number_format($missingTotal) }} {{ Str::plural('ledger', $missingTotal) }} missing @endif
            </span>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                @if($isContra)
                    Each Cash and Bank account also gets a ledger under Contra Assets, besides its own. Nothing is posted to it automatically.
                @elseif($isFund)
                    Each Cash and Bank account gets its own ledger under these groups. Mobile Banking and Others are not posted.
                    Use <b>Per fund (auto)</b> as the Debit head in a Money Receipt rule.
                @else
                    Each customer gets their own ledger under these groups.
                    Use <b>Per customer (auto)</b> as the Debit or Credit head in a rule.
                @endif
            </p>

            <div class="row g-3">
                @foreach($roles as $role => $meta)
                    @php
                        $info = $overview['roles'][$role];
                        $head = $info['head'];
                        $suggested = ! $head ? ($suggestions[$role] ?? null) : null;
                        $group = $head?->group ?? $suggested;
                        $groupId = "party-group-{$partyType}-{$company->slug}-{$role}";
                    @endphp
                    <div class="col-lg-6">
                        <div class="border rounded p-3 h-100 party-role" data-role="{{ $role }}" data-locked="{{ (int) $info['locked'] }}"
                            data-prefix="{{ $group?->code }}" data-serial="{{ $head?->next_serial ?? 1 }}">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div class="fw-semibold">
                                    @if($isFundLedger)
                                        {{ $meta['for'] }} <span aria-hidden="true">→</span><span class="visually-hidden">post to</span> {{ $meta['label'] }}
                                    @else
                                        {{ $meta['label'] }}
                                    @endif
                                    @if($meta['side'])
                                        <span class="badge bg-light text-dark border ms-1">{{ $meta['side'] }}</span>
                                    @endif
                                    @if($suggested)
                                        <span class="badge bg-warning-subtle text-warning-emphasis border ms-1"><i class="fa fa-lightbulb me-1" aria-hidden="true"></i>Suggested, not saved yet</span>
                                    @endif
                                </div>
                                @if($info['locked'])
                                    <span class="small text-muted text-nowrap" data-party-lock
                                        title="{{ $isFundLedger ? 'A saved group cannot be changed.' : 'Locked because ledgers already exist under this group.' }}">
                                        <i class="fa fa-lock me-1" aria-hidden="true"></i>Locked
                                    </span>
                                @endif
                            </div>

                            <label class="form-label small mb-1" for="{{ $groupId }}">Group <span class="text-danger">*</span></label>
                            <select id="{{ $groupId }}" class="form-select form-select-sm party-group" data-type="{{ $meta['type'] }}" style="width:100%"
                                @disabled($info['locked'] || ! $canEdit)>
                                @if($group)
                                    <option value="{{ $group->id }}" selected>{{ $group->code }} – {{ $group->name }}</option>
                                @endif
                            </select>

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                                <span class="small party-preview" aria-live="polite"></span>
                                @if($info['linked'] > 0)
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route($isFundLedger ? 'admin.accounting.fund-ledgers.index' : 'admin.accounting.party-ledgers.index', ['company' => $company->slug, 'role' => $role]) }}"
                                        aria-label="View {{ number_format($info['linked']) }} {{ $meta['label'] }} ledgers">
                                        <i class="fa fa-list me-1" aria-hidden="true"></i> View ledgers
                                        <span class="badge text-bg-light border ms-1">{{ number_format($info['linked']) }}</span>
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($canEdit && ! $allLocked)
                <div class="mt-3">
                    <button type="button" class="btn btn-sm btn-success btn-party-save"><i class="fa fa-save me-1"></i> Save heads</button>
                </div>
            @endif
        </div>
    </div>
@endif
