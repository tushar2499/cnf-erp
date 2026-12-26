@extends('admin.layouts.app')

@section('title', 'Transaction Mapping')

@push('styles')
<style>
.mapping-table th, .mapping-table td { font-size: .8rem; padding: .4rem .55rem; vertical-align: middle; }
.mapping-table thead th { background: #e9ecef; font-weight: 600; }
.mapping-table .dr { color: #0b5cad; }
.mapping-table .cr { color: #a33b8f; }

/* Two groups on each tab (ledger heads, posting rules), then one clearly bounded card per section.
   A section is told apart by its icon and title first; the colour only helps. */
.map-group { margin: 0 0 1rem; padding-bottom: .5rem; border-bottom: 2px solid #343a40; }
.map-group h5 { font-size: 1rem; font-weight: 700; margin: 0; color: #212529; }
.map-group p { font-size: .8rem; margin: 0; color: #495057; }
.map-section { --accent: #343a40; --tint: #eceef1; margin-bottom: 1.75rem; border: 1px solid #ced4da; border-left: 6px solid var(--accent); box-shadow: 0 2px 6px rgba(0, 0, 0, .07); }
.map-section > .card-header { background: var(--tint); border-bottom: 1px solid #ced4da; color: #343a40; }
.map-section .map-icon { width: 2.25rem; height: 2.25rem; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: .5rem; background: var(--accent); color: #fff; }
.map-section .map-title { font-size: .95rem; font-weight: 700; margin: 0; color: #212529; }
.map-section .map-subtitle { font-size: .75rem; font-weight: 400; color: #495057; }
.map-section--customer { --accent: #0b5cad; --tint: #e8f1fb; }
.map-section--fund { --accent: #146c43; --tint: #e7f4ed; }
.map-section--branch { --accent: #a34a00; --tint: #fdf0e4; }
.map-section--job_cost { --accent: #087990; --tint: #e3f4f8; }
</style>
@endpush

@section('content')
@php
    use App\Services\Accounting\Sources\MatchOptions;
    $canCreate = auth()->user()->hasPermission('admin.accounting.mapping.create');
    $canEdit = auth()->user()->hasPermission('admin.accounting.mapping.edit');
    $canDelete = auth()->user()->hasPermission('admin.accounting.mapping.delete');
    // A rule stores the kind of head it means; an older rule without one takes the group's only head.
    $groupKind = fn ($account, $type) => $type ?: ($partyGroups->get($account->id)?->keys()->first() ?? 'customer');
    $groupLabel = fn ($account, $type) => $partyGroups->get($account->id)?->get($groupKind($account, $type)) ?? $account->name;
    $groupIcon = fn ($account, $type) => ['fund' => 'fa-building-columns', 'branch' => 'fa-code-branch'][$groupKind($account, $type)] ?? 'fa-users';
    $headText = fn ($account, $type) => $account->is_group
        ? 'Per '.$groupKind($account, $type).' (auto) – '.$groupLabel($account, $type).' ('.$account->code.')'
        : $account->code.' – '.$account->name;
    $headValue = fn ($account, $type) => $account->is_group ? $account->id.':'.$groupKind($account, $type) : $account->id;
@endphp

<div class="page-header">
    <h4><i class="fa fa-shuffle me-2 text-success"></i> Transaction Mapping</h4>
</div>

<ul class="nav nav-tabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-common" type="button" role="tab">
            <i class="fa fa-layer-group me-1" aria-hidden="true"></i> Common Setup
        </button>
    </li>
    @foreach($companies as $i => $company)
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-{{ $company->slug }}" type="button" role="tab">
                {{ $company->name }}
            </button>
        </li>
    @endforeach
</ul>

<div class="tab-content border border-top-0 rounded-bottom bg-white p-3">
    <div class="tab-pane fade show active" id="tab-common" role="tabpanel">
        {{-- Own and contra ledgers both belong to the Cash and Bank accounts, so they share one section. --}}
        @include('admin.accounting.mappings.partials.party-heads', ['company' => (object) ['slug' => 'common', 'name' => 'Common Setup'], 'hasRules' => false, 'parts' => [
            'fund' => ['overview' => $fundOverview, 'suggestions' => $groupSuggestions['fund']],
            'fund_contra' => ['overview' => $contraOverview, 'suggestions' => $groupSuggestions['fund_contra']],
        ]])
    </div>
    @foreach($companies as $i => $company)
        <div class="tab-pane fade" id="tab-{{ $company->slug }}" role="tabpanel">
            @php
                // A tab without a posting rule section has no second step, and its cards say nothing about rules.
                $companyRuleSources = $ruleSources->where('company', $company->slug);
                $hasRules = $companyRuleSources->isNotEmpty();
            @endphp
            @if(isset($partyOverview[$company->slug]))
                <div class="map-group">
                    <h5><i class="fa fa-sitemap me-1" aria-hidden="true"></i> {{ $hasRules ? 'Step 1: Ledger heads' : 'Ledger heads' }}</h5>
                    <p>Where each kind of ledger lives in the chart of accounts.{{ $hasRules ? ' Set these first.' : '' }}</p>
                </div>
            @endif
            @include('admin.accounting.mappings.partials.party-heads', ['parts' => [
                'customer' => ['overview' => $partyOverview[$company->slug] ?? null, 'suggestions' => $groupSuggestions['customer']],
            ]])
            @include('admin.accounting.mappings.partials.party-heads', ['parts' => [
                'branch' => ['overview' => $branchOverview[$company->slug] ?? null, 'suggestions' => $groupSuggestions['branch']],
            ], 'branchRows' => $branchRows[$company->slug] ?? collect()])
            @include('admin.accounting.mappings.partials.job-cost-heads', ['company' => $company, 'rows' => $jobCostRows[$company->slug] ?? null, 'canEdit' => $canEdit])

            @if($hasRules)
                <div class="map-group {{ isset($partyOverview[$company->slug]) ? 'mt-4' : '' }}">
                    <h5><i class="fa fa-shuffle me-1" aria-hidden="true"></i> {{ isset($partyOverview[$company->slug]) ? 'Step 2: Posting rules' : 'Posting rules' }}</h5>
                    <p>The Debit and Credit head of every amount, one section for each document.</p>
                </div>
                <div class="alert alert-light border small">
                    Set the <b>Debit</b> and <b>Credit</b> head for each amount part of every document. A rule with a specific value
                    (expense head, payment mode, bank account…) overrides the part's <b>Any (default)</b> rule. Parts without a rule
                    show as <span class="badge bg-danger">Unmapped</span> on the posting screen.
                </div>
            @endif
            @foreach($companyRuleSources as $source)
                @php $rules = $mappings[$source['key']] ?? collect(); @endphp
                <div class="card map-section map-section--rules">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        @include('admin.accounting.mappings.partials.section-title', ['icon' => 'fa-file-invoice', 'title' => $source['label'], 'subtitle' => 'Posting rules for this document'])
                        @if($canCreate)
                            <button class="btn btn-sm btn-success btn-add" data-source="{{ $source['key'] }}"><i class="fa fa-plus me-1"></i> Add rule</button>
                        @endif
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-bordered table-hover mapping-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width:24%">Amount part</th>
                                    <th style="width:20%">Matched by</th>
                                    <th>Debit head</th>
                                    <th>Credit head</th>
                                    <th style="width:70px" class="text-center">Status</th>
                                    <th style="width:90px" class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($source['components'] as $component => $meta)
                                    @php $componentRules = $rules->where('component', $component); @endphp
                                    @forelse($componentRules as $rule)
                                        <tr>
                                            <td>{{ $meta['label'] }}</td>
                                            <td>
                                                @if(isset($meta['match']))
                                                    <small class="text-muted">{{ MatchOptions::LABELS[$meta['match']] ?? '' }}:</small>
                                                    {{ $matchOptions[$meta['match']]['options'][$rule->match_key] ?? ($rule->match_key === '' ? 'Any (default)' : '#'.$rule->match_key) }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="dr">
                                                @if($rule->debitAccount->is_group)
                                                    <span class="badge bg-info-subtle text-info-emphasis border me-1"><i class="fa {{ $groupIcon($rule->debitAccount, $rule->debit_head_type) }} me-1" aria-hidden="true"></i>Per {{ $groupKind($rule->debitAccount, $rule->debit_head_type) }}</span>{{ $groupLabel($rule->debitAccount, $rule->debit_head_type) }}
                                                @else
                                                    {{ $rule->debitAccount->code }} – {{ $rule->debitAccount->name }}
                                                @endif
                                            </td>
                                            <td class="cr">
                                                @if($rule->creditAccount->is_group)
                                                    <span class="badge bg-info-subtle text-info-emphasis border me-1"><i class="fa {{ $groupIcon($rule->creditAccount, $rule->credit_head_type) }} me-1" aria-hidden="true"></i>Per {{ $groupKind($rule->creditAccount, $rule->credit_head_type) }}</span>{{ $groupLabel($rule->creditAccount, $rule->credit_head_type) }}
                                                @else
                                                    {{ $rule->creditAccount->code }} – {{ $rule->creditAccount->name }}
                                                @endif
                                            </td>
                                            <td class="text-center">{!! $rule->is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Off</span>' !!}</td>
                                            <td class="text-center text-nowrap">
                                                @if($canEdit)
                                                    <button class="btn btn-sm btn-outline-secondary btn-edit" title="Edit"
                                                        data-id="{{ $rule->id }}" data-source="{{ $rule->source_type }}" data-component="{{ $rule->component }}"
                                                        data-match="{{ $rule->match_key }}" data-active="{{ (int) $rule->is_active }}"
                                                        data-debit-id="{{ $headValue($rule->debitAccount, $rule->debit_head_type) }}" data-debit-text="{{ $headText($rule->debitAccount, $rule->debit_head_type) }}"
                                                        data-credit-id="{{ $headValue($rule->creditAccount, $rule->credit_head_type) }}" data-credit-text="{{ $headText($rule->creditAccount, $rule->credit_head_type) }}"
                                                        data-audit-info="{{ json_encode($rule->auditInfo()) }}">
                                                        <i class="fa fa-edit"></i>
                                                    </button>
                                                @endif
                                                @if($canDelete)
                                                    <button class="btn btn-sm btn-outline-danger btn-delete" title="Delete" data-url="{{ route('admin.accounting.mappings.destroy', $rule) }}">
                                                        <i class="fa fa-trash"></i>
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr class="table-warning">
                                            <td>{{ $meta['label'] }}</td>
                                            <td colspan="3" class="text-danger"><i class="fa fa-triangle-exclamation me-1"></i> No rule yet</td>
                                            <td class="text-center"><span class="badge bg-danger">Unmapped</span></td>
                                            <td class="text-center">
                                                @if($canCreate)
                                                    <button class="btn btn-sm btn-outline-success btn-add" data-source="{{ $source['key'] }}" data-component="{{ $component }}" title="Add rule"><i class="fa fa-plus"></i></button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforelse
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</div>

@includeWhen($partyOverview->isNotEmpty(), 'admin.accounting.mappings.partials.party-heads-script')

{{-- Rule modal --}}
<div class="modal fade" id="mappingModal" tabindex="-1" aria-labelledby="mappingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-600" id="mappingModalLabel">Mapping rule</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="mappingForm" novalidate>
                <input type="hidden" id="mappingId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Document</label>
                            <input type="text" id="sourceLabel" class="form-control" readonly>
                            <input type="hidden" id="sourceKey">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="component">Amount part <span class="text-danger">*</span></label>
                            <select id="component" class="form-select"></select>
                        </div>
                        <div class="col-md-6" id="matchWrap">
                            <label class="form-label" for="matchKey" id="matchLabel">Matched by</label>
                            <select id="matchKey" class="form-select"></select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="debitAccount">Debit head <span class="text-danger">*</span></label>
                            <select id="debitAccount" class="form-select account-select" style="width:100%"></select>
                            <div class="form-text d-none" id="debitNote"><i class="fa me-1" aria-hidden="true"></i><span class="note-text"></span></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="creditAccount">Credit head <span class="text-danger">*</span></label>
                            <select id="creditAccount" class="form-select account-select" style="width:100%"></select>
                            <div class="form-text d-none" id="creditNote"><i class="fa me-1" aria-hidden="true"></i><span class="note-text"></span></div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="mappingActive" checked>
                                <label class="form-check-label" for="mappingActive">Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm" id="btnSave"><i class="fa fa-save me-1"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const csrf = $('meta[name="csrf-token"]').attr('content');
const sources = @json($sources->keyBy('key'));
const matchOptions = @json($matchOptions);

$(function () {
    $('.account-select').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#mappingModal'),
        placeholder: 'Search code or name…',
        ajax: {
            url: '{{ route('admin.accounting.accounts.ledgers') }}',
            delay: 300,
            data: function (params) {
                const source = sources[$('#sourceKey').val()];
                const component = source ? source.components[$('#component').val()] : null;
                return { q: params.term, company: source ? source.company : '', with_party_heads: 1, match: component && component.match ? component.match : '' };
            },
            processResults: function (data) { return data; },
        },
    });

    const partyNotes = [
        { prefix: 'Per customer (auto)', icon: 'fa-users', text: "Posts to each customer's own ledger." },
        { prefix: 'Per fund (auto)', icon: 'fa-building-columns', text: "Posts to the ledger of the account the money was received in." },
        { prefix: 'Per branch (auto)', icon: 'fa-code-branch', text: "Posts to the parking ledger of the document's branch." },
    ];

    function togglePartyNotes() {
        ['debit', 'credit'].forEach(function (side) {
            const label = $('#' + side + 'Account option:selected').text();
            const note = partyNotes.find(function (n) { return label.indexOf(n.prefix) === 0; });
            const $note = $('#' + side + 'Note');
            $note.toggleClass('d-none', !note);
            if (note) {
                $note.find('i').attr('class', 'fa ' + note.icon + ' me-1');
                $note.find('.note-text').text(note.text);
            }
        });
    }

    $('#debitAccount, #creditAccount').on('change', togglePartyNotes);

    function setSelect($el, id, text) {
        $el.empty();
        if (id) { $el.append(new Option(text, id, true, true)); }
        $el.trigger('change');
    }

    function fillComponents(sourceKey, selected) {
        const comps = sources[sourceKey].components;
        $('#component').html(Object.keys(comps).map(function (k) {
            return '<option value="' + k + '">' + $('<div>').text(comps[k].label).html() + '</option>';
        }).join('')).val(selected || Object.keys(comps)[0]);
    }

    function fillMatch(selected) {
        const comp = sources[$('#sourceKey').val()].components[$('#component').val()];
        if (!comp.match) {
            $('#matchWrap').addClass('d-none');
            $('#matchKey').html('<option value="">Any (default)</option>').val('');
            return;
        }
        const list = matchOptions[comp.match];
        $('#matchWrap').removeClass('d-none');
        $('#matchLabel').text(list.label);
        let html = '<option value="">Any (default)</option>';
        $.each(list.options, function (key, label) {
            html += '<option value="' + key + '">' + $('<div>').text(label).html() + '</option>';
        });
        $('#matchKey').html(html).val(selected || '');
    }

    $('#component').on('change', function () { fillMatch(''); });

    function openModal(d) {
        $('#mappingForm .is-invalid').removeClass('is-invalid');
        $('#mappingForm .invalid-feedback').remove();
        $('#mappingId').val(d.id || '');
        $('#sourceKey').val(d.source);
        $('#sourceLabel').val(sources[d.source].label);
        fillComponents(d.source, d.component);
        fillMatch(d.match);
        $('#component').prop('disabled', !!d.id);
        setSelect($('#debitAccount'), d.debitId, d.debitText);
        setSelect($('#creditAccount'), d.creditId, d.creditText);
        $('#mappingActive').prop('checked', d.active === undefined ? true : d.active == 1);
        $('#mappingModalLabel').text(d.id ? 'Edit mapping rule' : 'Add mapping rule');
        $('#mappingModal').modal('show');
    }

    $('.btn-add').on('click', function () {
        openModal({ source: $(this).data('source'), component: $(this).data('component') });
    });

    $('.btn-edit').on('click', function () {
        const d = $(this).data();
        openModal({ id: d.id, source: d.source, component: d.component, match: String(d.match ?? ''), active: d.active,
            debitId: d.debitId, debitText: d.debitText, creditId: d.creditId, creditText: d.creditText });
    });

    $('.btn-delete').on('click', function () {
        const url = $(this).data('url');
        Swal.fire({ title: 'Delete this rule?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Yes, delete' })
            .then(function (res) {
                if (!res.isConfirmed) { return; }
                $.ajax({ url: url, method: 'DELETE', data: { _token: csrf } })
                    .done(function () { location.reload(); })
                    .fail(function (xhr) { Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Delete failed.' }); });
            });
    });

    const fieldMap = { component: '#component', match_key: '#matchKey', debit_account_id: '#debitAccount', credit_account_id: '#creditAccount', source_type: '#sourceLabel' };

    $('#mappingForm').on('submit', function (e) {
        e.preventDefault();
        $('#mappingForm .is-invalid').removeClass('is-invalid');
        $('#mappingForm .invalid-feedback').remove();

        const id = $('#mappingId').val();
        $('#btnSave').prop('disabled', true);

        // A "Per ... (auto)" option value is "<group id>:<kind of head>"; a ledger value is just its id.
        const [debitId, debitType] = String($('#debitAccount').val() || '').split(':');
        const [creditId, creditType] = String($('#creditAccount').val() || '').split(':');

        $.ajax({
            url: id ? '{{ url('admin/accounting/mappings') }}/' + id : '{{ route('admin.accounting.mappings.store') }}',
            method: id ? 'PUT' : 'POST',
            data: {
                _token: csrf,
                source_type: $('#sourceKey').val(),
                component: $('#component').val(),
                match_key: $('#matchKey').val(),
                debit_account_id: debitId,
                debit_head_type: debitType || '',
                credit_account_id: creditId,
                credit_head_type: creditType || '',
                is_active: $('#mappingActive').is(':checked') ? 1 : 0,
            },
        })
        .done(function () { location.reload(); })
        .fail(function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON.errors) {
                $.each(xhr.responseJSON.errors, function (field, messages) {
                    const $el = $(fieldMap[field] || '#component');
                    const $anchor = $el.hasClass('select2-hidden-accessible') ? $el.next('.select2') : $el;
                    $el.addClass('is-invalid');
                    $anchor.after('<div class="invalid-feedback d-block">' + messages[0] + '</div>');
                });
            } else {
                Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Something went wrong.' });
            }
        })
        .always(function () { $('#btnSave').prop('disabled', false); });
    });
});
</script>
@endpush
