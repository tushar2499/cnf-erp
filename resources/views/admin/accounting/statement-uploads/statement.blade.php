@extends('admin.layouts.app')

@section('title', $statement->number())

@php
    $user = auth()->user();
    $canEdit = $user->hasPermission('admin.accounting.statement.upload');
    $canUndo = $user->hasPermission('admin.accounting.statement.undo');
    $canList = $user->hasPermission('admin.accounting.statement.list');
    $canLedger = $user->hasPermission('admin.accounting.report.ledger');
    $canVoucher = $user->hasPermission('admin.accounting.voucher.view');
    $isOpen = $statement->isOpen();
    $isSettled = $statement->isSettled();
    $isDiscarded = $statement->isDiscarded();
    $hasChecked = $counts['checked'] > 0;
    $stageLook = match ($stage) {
        \App\Models\Accounting\AccStatement::STAGE_DRAFT => ['fa-pen', 'bg-secondary-subtle text-secondary-emphasis'],
        \App\Models\Accounting\AccStatement::STAGE_CHECKED => ['fa-clipboard-check', 'bg-info-subtle text-info-emphasis'],
        \App\Models\Accounting\AccStatement::STAGE_PART_SETTLED => ['fa-circle-half-stroke', 'bg-warning-subtle text-warning-emphasis'],
        \App\Models\Accounting\AccStatement::STATUS_SETTLED => ['fa-circle-check', 'bg-success-subtle text-success-emphasis'],
        default => ['fa-trash', 'bg-danger-subtle text-danger-emphasis'],
    };
    $postedSettlements = $settlements->where('status', \App\Models\Accounting\AccStatementUpload::STATUS_POSTED);
    $lastSettlement = $postedSettlements->last();
    $showDemo = $isOpen && $hasChecked;
    $pageConfig = [

        'statementId' => $statement->id,
        'number'      => $statement->number(),
        'fund'        => $fundLabel,
        'books'       => $statement->company->name,
        'file'        => $statement->file_name,
        'ownLedgerId' => $statement->account_id,
        'canEdit'     => $canEdit,
        'canVoucher'  => $canVoucher,
        'isOpen'      => $isOpen,
        'isDiscarded' => $isDiscarded,
        'hasChecked'  => $hasChecked,
        'contraHead'  => \App\Services\Accounting\BankStatementImporter::CONTRA_GROUP_CODE,
        'urls'        => [
            'lines'      => route('admin.accounting.statement-uploads.lines', $statement),
            'options'    => route('admin.accounting.statement-uploads.options', $statement),
            'batch'      => route('admin.accounting.statement-uploads.batch', $statement),
            'demo'       => route('admin.accounting.statement-uploads.demo', $statement),
            'demoLedger' => route('admin.accounting.statement-uploads.demo-ledger', $statement),
            'history'    => route('admin.accounting.statement-uploads.history', $statement),
            'check'      => route('admin.accounting.statement-uploads.check', $statement),
            'reopen'     => route('admin.accounting.statement-uploads.reopen', $statement),
            'settle'     => route('admin.accounting.statement-uploads.settle', $statement),
            'rematch'    => route('admin.accounting.statement-uploads.rematch', $statement),
            'bulk'       => route('admin.accounting.statement-uploads.bulk', $statement),
            'discard'    => route('admin.accounting.statement-uploads.discard', $statement),
            'index'      => route('admin.accounting.statement-uploads.index'),
            'pick'       => route('admin.accounting.statement-uploads.pick', [$statement, '__LINE__']),
            'trail'      => route('admin.accounting.statement-uploads.trail', [$statement, '__LINE__']),
            'voucher'    => route('admin.accounting.vouchers.show', '__ID__'),
            'voucherOf'  => route('admin.accounting.statement-uploads.voucher', [$statement, '__LINE__']),
            'settlement' => route('admin.accounting.statement-uploads.settlements.show', '__ID__'),
        ],
    ];
@endphp

@include('admin.accounting.partials.entry-side-styles')

@push('styles')
<style>
.statement-table { width: 100%; }
.statement-table th, .statement-table td { font-size: .8rem; padding: .35rem .5rem; vertical-align: top; }
.statement-table thead th { background: #e9ecef; font-weight: 600; white-space: nowrap; }
.statement-table .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.statement-table .details { min-width: 16rem; }
.statement-table .pick-cell { min-width: 14rem; }
.statement-table .side-cell { min-width: 17rem; max-width: 26rem; }
.statement-table td.state { min-width: 13rem; }
.statement-total { border: 1px solid #dee2e6; border-radius: .375rem; padding: .4rem .65rem; height: 100%; }
.statement-total dt { color: #6c757d; font-size: .75rem; font-weight: 600; }
.statement-total dd { margin: 0; font-size: 1rem; font-weight: 700; font-variant-numeric: tabular-nums; }
.statement-facts dt { color: #6c757d; font-weight: 600; font-size: .8rem; }
.statement-facts dd { margin-bottom: .35rem; }
.chip.active { box-shadow: inset 0 0 0 2px #0d6efd; }
#savedStatus { min-height: 1.5rem; }
.demo-note { border-left: 4px solid #fd7e14; }
</style>
@endpush

@section('content')
<div class="page-header">
    <h4>
        <i class="fa fa-file-arrow-up me-2 text-success" aria-hidden="true"></i>
        @if($canList)
            <a href="{{ route('admin.accounting.statement-uploads.index') }}" class="text-decoration-none">Statement Upload</a> ›
        @else
            Statement Upload ›
        @endif
        {{ $statement->number() }}
    </h4>
    <div class="d-flex flex-wrap align-items-center gap-2">
        @if($locked && ! $isDiscarded)
            <span class="small text-muted"><i class="fa fa-lock me-1" aria-hidden="true"></i>Cannot be deleted: {{ $statement->lines_settled }} lines settled</span>
        @elseif($canEdit && $isOpen)
            <button type="button" class="btn btn-sm btn-outline-danger" id="discardButton">
                <i class="fa fa-trash me-1" aria-hidden="true"></i> Discard
            </button>
        @endif
        @if($canList)
            <a href="{{ route('admin.accounting.statement-uploads.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back to list
            </a>
        @endif
    </div>
</div>

@if($isSettled)
    <div class="card border-success mb-3">
        <div class="card-body">
            <h5 class="text-success mb-3"><i class="fa fa-circle-check me-1" aria-hidden="true"></i> ✓ Statement {{ $statement->number() }} is settled</h5>
            <dl class="row small mb-3 statement-facts">
                <dt class="col-sm-2">Chevron fund</dt><dd class="col-sm-10">{{ $fundLabel }}</dd>
                <dt class="col-sm-2">Books</dt><dd class="col-sm-10">{{ $statement->company->name }}</dd>
                <dt class="col-sm-2">File</dt><dd class="col-sm-10">{{ $statement->file_name }}</dd>
                <dt class="col-sm-2">Period</dt><dd class="col-sm-10">From {{ $statement->from_date->format('d-m-Y') }} To {{ $statement->to_date->format('d-m-Y') }}</dd>
                <dt class="col-sm-2">Lines</dt><dd class="col-sm-10">{{ $statement->lines_total }} · Settled {{ $statement->lines_settled }} · Skipped {{ $statement->lines_skipped }}</dd>
                <dt class="col-sm-2">Settlements</dt>
                <dd class="col-sm-10">{{ $postedSettlements->count() }} · {{ $postedSettlements->map(fn ($s) => 'Settlement '.$s->settlement_no.' on '.$s->created_at->format('d-m-Y'))->implode(', ') }}</dd>
                <dt class="col-sm-2">Settled on</dt><dd class="col-sm-10">{{ $statement->settled_at?->format('d-m-Y') }} by {{ $lastSettlement?->createdBy?->name ?? 'Not recorded' }}</dd>
                <dt class="col-sm-2">Closing</dt><dd class="col-sm-10">{{ number_format((float) $statement->closing_balance, 2) }}{{ $lastSettlement && abs((float) $lastSettlement->closing_balance - (float) $statement->closing_balance) < 0.005 ? ', the same as the statement' : '' }}</dd>
            </dl>
            <div class="d-flex flex-wrap gap-2">
                @if($canLedger)
                    <a class="btn btn-sm btn-primary" href="{{ route('admin.accounting.reports.ledger', ['company_id' => $statement->company_id, 'account_id' => $statement->account_id, 'from' => $statement->from_date->toDateString(), 'to' => $statement->to_date->toDateString()]) }}">
                        <i class="fa fa-book me-1" aria-hidden="true"></i> Open ledger
                    </a>
                @endif
                @if($canList)
                    <a class="btn btn-sm btn-outline-success" href="{{ route('admin.accounting.statement-uploads.index') }}">
                        <i class="fa fa-file-arrow-up me-1" aria-hidden="true"></i> Upload another file
                    </a>
                @endif
            </div>
        </div>
    </div>
@endif

@if($isDiscarded)
    <div class="alert alert-secondary" role="status">
        <i class="fa fa-trash me-1" aria-hidden="true"></i>
        {{ $statement->number() }} was discarded. Reason: {{ $statement->discard_reason }}. Its lines are deleted; its history stays below.
    </div>
@endif

<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <span class="fs-5 fw-bold">{{ $statement->number() }}</span>
            <span class="badge border {{ $stageLook[1] }}"><i class="fa {{ $stageLook[0] }} me-1" aria-hidden="true"></i>{{ $isSettled ? '✓ ' : '' }}{{ \App\Models\Accounting\AccStatement::STAGE_LABELS[$stage] }}</span>
            @if($isOpen)
                <span class="small text-muted">{{ $statement->lines_settled }} of {{ $statement->lines_total - $statement->lines_skipped }} lines settled</span>
            @endif
        </div>
        <dl class="row small mb-3 statement-facts">
            <dt class="col-sm-2">Chevron fund</dt><dd class="col-sm-4">{{ $fundLabel }}</dd>
            <dt class="col-sm-2">Books</dt><dd class="col-sm-4">{{ $statement->company->name }}</dd>
            <dt class="col-sm-2">File</dt><dd class="col-sm-4">{{ $statement->file_name }}</dd>
            <dt class="col-sm-2">Uploaded</dt><dd class="col-sm-4">{{ $statement->createdBy?->name ?? 'Not recorded' }}, {{ $statement->created_at->format('d-m-Y H:i') }}</dd>
            <dt class="col-sm-2">Period</dt><dd class="col-sm-4">From {{ $statement->from_date->format('d-m-Y') }} To {{ $statement->to_date->format('d-m-Y') }}</dd>
            <dt class="col-sm-2">Ledger</dt><dd class="col-sm-4">{{ $statement->ledger->code }} {{ $statement->ledger->name }}@if($statement->contraLedger) · Contra {{ $statement->contraLedger->code }}@endif</dd>
            <dt class="col-sm-2">Lines</dt>
            <dd class="col-sm-10">{{ $counts['total'] }} · Settled {{ $counts['settled'] }} · Checked {{ $counts['checked'] }} · Pending {{ $counts['pending'] }} · Skipped {{ $counts['skipped'] }}</dd>
        </dl>
        <dl class="row row-cols-2 row-cols-md-4 g-2 mb-0">
            <div class="col"><div class="statement-total"><dt>Opening</dt><dd>{{ number_format((float) $statement->opening_balance, 2) }}</dd></div></div>
            <div class="col"><div class="statement-total"><dt>Closing</dt><dd>{{ number_format((float) $statement->closing_balance, 2) }}</dd></div></div>
            <div class="col"><div class="statement-total"><dt>Lines</dt><dd>{{ $statement->lines_total }}</dd></div></div>
            <div class="col"><div class="statement-total"><dt>Already posted</dt><dd>{{ $statement->lines_skipped }}</dd></div></div>
        </dl>
    </div>
</div>

<div id="gateBanner" class="alert alert-danger {{ $problems ? '' : 'd-none' }}" role="alert">
    <i class="fa fa-triangle-exclamation me-1" aria-hidden="true"></i>
    <span id="gateText">{{ $problems[0] ?? '' }}</span>
</div>

@unless($isDiscarded)
    @include('admin.accounting.statement-uploads._steps', ['current' => $isSettled ? 4 : ($hasChecked ? 3 : 2)])
@endunless

<ul class="nav nav-tabs mb-2" role="tablist">
    @unless($isDiscarded)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $showDemo ? '' : 'active' }}" id="linesTab" data-bs-toggle="tab" data-bs-target="#linesPane" type="button" role="tab" aria-controls="linesPane" aria-selected="{{ $showDemo ? 'false' : 'true' }}">Lines <span class="badge bg-secondary">{{ $counts['total'] }}</span></button>
        </li>
    @endunless
    @if($showDemo)
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="demoTab" data-bs-toggle="tab" data-bs-target="#demoPane" type="button" role="tab" aria-controls="demoPane" aria-selected="true">Demo <span class="badge bg-warning text-dark">{{ $counts['checked'] }}</span></button>
        </li>
    @endif
    <li class="nav-item" role="presentation">
        <button class="nav-link {{ $isDiscarded ? 'active' : '' }}" id="settlementsTab" data-bs-toggle="tab" data-bs-target="#settlementsPane" type="button" role="tab" aria-controls="settlementsPane" aria-selected="{{ $isDiscarded ? 'true' : 'false' }}">Settlements <span class="badge bg-secondary">{{ $settlements->count() }}</span></button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="historyTab" data-bs-toggle="tab" data-bs-target="#historyPane" type="button" role="tab" aria-controls="historyPane" aria-selected="false">History <span class="badge bg-secondary">{{ $eventCount }}</span></button>
    </li>
    @unless($isDiscarded)
        <li class="nav-item ms-auto">
            <a class="btn btn-sm btn-outline-success" href="{{ route('admin.accounting.statement-uploads.references', $statement) }}">
                <i class="fa fa-file-excel me-1" aria-hidden="true"></i> Reference list in Excel
            </a>
        </li>
    @endunless
</ul>

<div class="tab-content">
    @unless($isDiscarded)
    <div class="tab-pane fade {{ $showDemo ? '' : 'show active' }}" id="linesPane" role="tabpanel" aria-labelledby="linesTab">
        <div class="card">
            <div class="card-body">
                @if($isOpen && $canEdit)
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="fw-semibold" id="chosenSummary" aria-live="polite"></div>
                        <div class="small" id="savedStatus" role="status" aria-live="polite"></div>
                    </div>
                @endif

                <div class="d-flex flex-wrap align-items-center gap-2 mb-2" role="group" aria-label="Show lines">
                    <button type="button" class="btn btn-sm btn-outline-secondary chip active" data-chip="all">All <span class="badge bg-secondary" id="chipAll">0</span></button>
                    <button type="button" class="btn btn-sm btn-outline-danger chip" data-chip="needs">Needs ledger <span class="badge bg-danger" id="chipNeeds">0</span></button>
                    <button type="button" class="btn btn-sm btn-outline-success chip" data-chip="matched">Matched from file <span class="badge bg-success" id="chipMatched">0</span></button>
                    <button type="button" class="btn btn-sm btn-outline-primary chip" data-chip="picked">Picked by you <span class="badge bg-primary" id="chipPicked">0</span></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary chip" data-chip="settled">Settled <span class="badge bg-secondary" id="chipSettled">0</span></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary chip" data-chip="skipped">Skipped <span class="badge bg-secondary" id="chipSkipped">0</span></button>
                    @if($isOpen && $canEdit)
                        <button type="button" class="btn btn-sm btn-outline-dark ms-auto" id="rematchButton">
                            <i class="fa fa-rotate me-1" aria-hidden="true"></i> Re-match
                        </button>
                    @endif
                </div>

                @if($isOpen && $canEdit && ! $hasChecked)
                    <div class="border rounded p-2 mb-2 bg-light" id="bulkBar">
                        <div class="row g-2 align-items-end">
                            <div class="col-lg-4">
                                <label class="form-label small mb-1" for="bulkHead">Set the same ledger on the ticked lines: chart head</label>
                                <select id="bulkHead" class="form-select form-select-sm" style="width:100%"><option value=""></option></select>
                            </div>
                            <div class="col-lg-4">
                                <label class="form-label small mb-1" for="bulkLedger">Ledger</label>
                                <select id="bulkLedger" class="form-select form-select-sm" style="width:100%"><option value=""></option></select>
                            </div>
                            <div class="col-lg-4 d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="bulkApply" disabled>Set ticked lines</button>
                                <span class="small text-muted" id="bulkReason">Tick lines, choose a head and a ledger.</span>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="table-responsive">
                    <table class="table table-bordered table-sm statement-table" id="linesTable">
                        <thead><tr>
                            @if($isOpen && $canEdit && ! $hasChecked)
                                <th class="text-center"><input type="checkbox" class="form-check-input" id="tickAll" aria-label="Tick every pending line shown"></th>
                            @endif
                            <th>Reference</th><th class="num">Row</th><th>Date</th><th class="details">Details</th>
                            <th>Chart of account head</th><th>Ledger head</th><th>Type</th><th class="num">Debit</th><th class="num">Credit</th><th>State</th>
                        </tr></thead>
                    </table>
                </div>

                @if($isOpen && $canEdit && ! $hasChecked)
                    <div class="border-top pt-3 mt-2 d-flex flex-wrap align-items-center gap-3" id="batchBar">
                        <div class="d-flex align-items-center gap-2">
                            <label class="small fw-semibold mb-0" for="through">Settle through</label>
                            <select id="through" class="form-select form-select-sm" style="width:auto" aria-describedby="batchInfo readyInfo"></select>
                            <button type="button" class="btn btn-sm btn-outline-success d-none" id="completeDays">
                                <i class="fa fa-calendar-check me-1" aria-hidden="true"></i> <span id="completeDaysText">Through last complete day</span>
                            </button>
                        </div>
                        <div class="small flex-grow-1" aria-live="polite">
                            <div class="text-muted" id="batchInfo"></div>
                            <div class="text-success" id="readyInfo"></div>
                        </div>
                        <span class="small text-danger" id="checkReason"></span>
                        <button type="button" class="btn btn-primary" id="checkButton" disabled>
                            <i class="fa fa-clipboard-check me-1" aria-hidden="true"></i> Check batch
                        </button>
                    </div>
                @endif
            </div>
        </div>
    </div>
    @endunless

    @if($showDemo)
    <div class="tab-pane fade show active" id="demoPane" role="tabpanel" aria-labelledby="demoTab">
        <div class="alert alert-warning demo-note d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
            <span id="demoBanner"><i class="fa fa-flask me-1" aria-hidden="true"></i> {{ $counts['checked'] }} lines checked. The vouchers below are a demo. Nothing is posted yet.</span>
            @if($canEdit)
                <button type="button" class="btn btn-sm btn-outline-dark" id="reopenButton"><i class="fa fa-pen me-1" aria-hidden="true"></i> Edit ledgers</button>
            @endif
        </div>

        <ul class="nav nav-pills mb-2" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active" id="demoVouchersTab" data-bs-toggle="pill" data-bs-target="#demoVouchersPane" type="button" role="tab" aria-controls="demoVouchersPane" aria-selected="true">Demo vouchers <span class="badge bg-warning text-dark">{{ $counts['checked'] }}</span></button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="demoLedgerTab" data-bs-toggle="pill" data-bs-target="#demoLedgerPane" type="button" role="tab" aria-controls="demoLedgerPane" aria-selected="false">Demo ledger</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link" id="demoEffectTab" data-bs-toggle="pill" data-bs-target="#demoEffectPane" type="button" role="tab" aria-controls="demoEffectPane" aria-selected="false">Ledger effect</button></li>
        </ul>

        <div class="card mb-3">
            <div class="card-body tab-content">
                <div class="tab-pane fade show active" id="demoVouchersPane" role="tabpanel" aria-labelledby="demoVouchersTab">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm statement-table" id="demoVouchersTable">
                            <thead><tr>
                                <th>Reference</th><th class="num">Row</th><th>Date</th><th>Type</th><th>Debit (Dr)</th><th>Credit (Cr)</th>
                                <th class="num">Amount</th><th>Party</th><th>Voucher</th>
                            </tr></thead>
                            <tbody id="demoVouchersBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="demoLedgerPane" role="tabpanel" aria-labelledby="demoLedgerTab">
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-lg-5">
                            <label class="form-label small mb-1" for="demoLedgerPick">Ledger</label>
                            <select id="demoLedgerPick" class="form-select form-select-sm" style="width:100%"><option value=""></option></select>
                        </div>
                        <div class="col-lg-7 small text-muted" id="demoLedgerBefore"></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm statement-table">
                            <thead><tr>
                                <th>Reference</th><th>Date</th><th>Type</th><th>Particulars</th><th class="num">Debit</th><th class="num">Credit</th>
                                <th class="num">Balance</th><th class="num" id="demoLedgerFileHead">Statement balance</th>
                            </tr></thead>
                            <tbody id="demoLedgerBody"></tbody>
                            <tfoot id="demoLedgerFoot"></tfoot>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="demoEffectPane" role="tabpanel" aria-labelledby="demoEffectTab">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm statement-table">
                            <thead><tr><th>Ledger</th><th class="num">Balance now</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance after</th></tr></thead>
                            <tbody id="demoEffectBody"></tbody>
                            <tfoot><tr class="fw-bold"><td colspan="2">Total</td><td class="num" id="demoEffectDebit"></td><td class="num" id="demoEffectCredit"></td><td></td></tr></tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        @if($canEdit)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 border rounded p-3 bg-light">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="confirmed">
                    <label class="form-check-label" for="confirmed">I have checked the demo vouchers and ledgers</label>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted" id="settleReason">Tick the box to settle.</span>
                    <button type="button" class="btn btn-success" id="settleButton" disabled>Settle {{ $counts['checked'] }} lines</button>
                </div>
            </div>
        @endif
    </div>
    @endif

    <div class="tab-pane fade {{ $isDiscarded ? 'show active' : '' }}" id="settlementsPane" role="tabpanel" aria-labelledby="settlementsTab">
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm statement-table">
                        <thead><tr>
                            <th>No</th><th>From</th><th>To</th><th class="num">Lines</th><th class="num">Money in</th><th class="num">Money out</th>
                            <th class="num">Closing</th><th>Settled by</th><th>Status</th><th>Action</th>
                        </tr></thead>
                        <tbody>
                            @forelse($settlements as $settlement)
                                <tr>
                                    <td>{{ $settlement->settlement_no }}</td>
                                    <td class="text-nowrap">{{ $settlement->from_date->format('d-m-Y') }}</td>
                                    <td class="text-nowrap">{{ $settlement->to_date->format('d-m-Y') }}</td>
                                    <td class="num">{{ $settlement->lines_posted }}</td>
                                    <td class="num">{{ number_format((float) $settlement->money_in, 2) }}</td>
                                    <td class="num">{{ number_format((float) $settlement->money_out, 2) }}</td>
                                    <td class="num">{{ number_format((float) $settlement->closing_balance, 2) }}</td>
                                    <td>{{ $settlement->createdBy?->name ?? 'Not recorded' }}<div class="small text-muted">{{ $settlement->created_at->format('d-m-Y H:i') }}</div></td>
                                    <td>
                                        @if($settlement->isPosted())
                                            <span class="badge border bg-success-subtle text-success-emphasis"><i class="fa fa-circle-check me-1" aria-hidden="true"></i>Posted</span>
                                        @else
                                            <span class="badge border bg-secondary-subtle text-secondary-emphasis"><i class="fa fa-rotate-left me-1" aria-hidden="true"></i>Undone</span>
                                        @endif
                                    </td>
                                    <td class="text-nowrap">
                                        <a href="{{ route('admin.accounting.statement-uploads.settlements.show', $settlement) }}" class="btn btn-sm btn-outline-primary me-1"><i class="fa fa-eye me-1" aria-hidden="true"></i>View</a>
                                        @if($canUndo && $settlement->isNewestPosted())
                                            <button type="button" class="btn btn-sm btn-outline-danger btn-undo" data-url="{{ route('admin.accounting.statement-uploads.settlements.undo', $settlement) }}" data-count="{{ $settlement->lines_posted }}">
                                                <i class="fa fa-rotate-left me-1" aria-hidden="true"></i>Undo
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="text-center text-muted">Nothing is settled yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="historyPane" role="tabpanel" aria-labelledby="historyTab">
        <div class="card">
            <div class="card-header">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="hEvent">Event</label>
                        <select id="hEvent" class="form-select form-select-sm">
                            <option value="">All events</option>
                            @foreach($events as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1" for="hReference">Reference</label>
                        <input type="search" id="hReference" class="form-control form-control-sm" placeholder="{{ $statement->number() }}-R0010" autocomplete="off">
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm statement-table" id="historyTable">
                        <thead><tr><th>When</th><th>Who</th><th>Event</th><th>Reference</th><th>Detail</th></tr></thead>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="trailModal" tabindex="-1" aria-labelledby="trailTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="trailTitle">Where this line comes from</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="trailBody"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="voucherModal" tabindex="-1" aria-labelledby="voucherTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="voucherTitle">Voucher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="voucherBody" aria-live="polite"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const cfg = @json($pageConfig);

    const csrf = $('meta[name="csrf-token"]').attr('content');
    const esc = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const balance = value => Math.abs(value) < 0.005 ? '0.00' : money(Math.abs(value)) + (value > 0 ? ' Dr' : ' Cr');
    const day = value => value ? value.split('-').reverse().join('-') : '';
    const typeLabels = { receipt: 'Receipt', payment: 'Payment', contra: 'Contra' };
    const editable = cfg.canEdit && cfg.isOpen && !cfg.hasChecked;

    let lines = [];
    let heads = [];
    let ledgers = [];
    let headById = {};
    let ledgersByHead = {};
    let byId = {};
    let table = null;
    let chip = 'all';
    let batch = null;

    // ------------------------------------------------------------ small helpers

    function setSaved(text, kind) {
        $('#savedStatus').attr('class', 'small ' + (kind === 'error' ? 'text-danger' : kind === 'busy' ? 'text-muted' : 'text-success')).text(text);
    }

    function failure(xhr, fallback) {
        const errors = xhr.responseJSON?.errors;
        const first = errors ? Object.values(errors)[0]?.[0] : null;
        return first || xhr.responseJSON?.message || fallback;
    }

    function post(url, data, method) {
        return $.ajax({ url: url, method: 'POST', data: Object.assign({ _token: csrf, _method: method || 'POST' }, data || {}) });
    }

    function typeOf(line) {
        if (line.type) { return typeLabels[line.type]; }
        if (!line.ledger_id) { return '—'; }
        return headById[line.head_id]?.code === cfg.contraHead ? 'Contra' : (line.money === 'in' ? 'Receipt' : 'Payment');
    }

    function stats() {
        const pending = lines.filter(l => l.status === 'pending');
        return {
            all: lines.length,
            needs: pending.filter(l => !l.ledger_id).length,
            matched: pending.filter(l => l.match === 'matched').length,
            picked: pending.filter(l => l.match === 'picked').length,
            settled: lines.filter(l => l.status === 'settled').length,
            skipped: lines.filter(l => l.status === 'skipped').length,
            pending: pending.length,
            chosen: pending.filter(l => l.ledger_id).length,
        };
    }

    function chipMatch(line) {
        switch (chip) {
            case 'needs': return line.status === 'pending' && !line.ledger_id;
            case 'matched': return line.status === 'pending' && line.match === 'matched';
            case 'picked': return line.status === 'pending' && line.match === 'picked';
            case 'settled': return line.status === 'settled';
            case 'skipped': return line.status === 'skipped';
            default: return true;
        }
    }

    function refreshStats() {
        const s = stats();
        $('#chipAll').text(s.all);
        $('#chipNeeds').text(s.needs);
        $('#chipMatched').text(s.matched);
        $('#chipPicked').text(s.picked);
        $('#chipSettled').text(s.settled);
        $('#chipSkipped').text(s.skipped);
        $('#chosenSummary').text(s.pending ? 'Ledger chosen ' + s.chosen + ' of ' + s.pending + ' pending lines · ' + (s.pending - s.chosen) + ' left' : 'No pending line is left.');
        refreshBatchButton();
    }

    // ------------------------------------------------------------ cells

    function voucherLink(lineId, voucherId, voucherNo) {
        return '<a href="' + cfg.urls.voucher.replace('__ID__', voucherId) + '" class="voucher-open" data-line="' + lineId + '" title="Show the voucher">' + esc(voucherNo) + '</a>';
    }

    function stateHtml(line) {
        const mark = (icon, colour, text) => '<div class="small text-' + colour + '"><i class="fa fa-' + icon + ' me-1" aria-hidden="true"></i>' + esc(text) + '</div>';
        if (line.status === 'settled') {
            const voucher = line.voucher_no
                ? (cfg.canVoucher ? voucherLink(line.id, line.voucher_id, line.voucher_no) : esc(line.voucher_no))
                : '';
            return mark('circle-check', 'success', 'Settled · Settlement ' + line.settlement_no) + '<div class="small">' + voucher + '</div>';
        }
        if (line.status === 'skipped') { return mark('ban', 'secondary', 'Already posted. Skipped.'); }
        if (line.status === 'checked') { return mark('clipboard-check', 'info', 'Checked · demo voucher'); }
        if (line.match === 'picked') { return mark('pen', 'primary', 'Picked by you'); }
        if (line.match === 'matched') { return mark('check', 'success', 'Matched from file'); }
        if (line.match === 'head_only') { return mark('circle-exclamation', 'danger', 'Choose a ledger.') + (line.note ? '<div class="small text-muted">' + esc(line.note) + '</div>' : ''); }
        return mark('circle-xmark', 'danger', 'Choose a chart head and a ledger.') + (line.note ? '<div class="small text-muted">' + esc(line.note) + '</div>' : '');
    }

    function pickable(line) {
        return editable && line.status === 'pending';
    }

    function headHtml(line) {
        if (!pickable(line)) {
            return line.head_id ? esc(line.head_text) : '<span class="text-muted">—</span>';
        }
        const head = line.head_id ? '<option value="' + line.head_id + '" selected>' + esc(line.head_text) + '</option>' : '';
        return '<select class="pick-head pick-select form-select form-select-sm" style="width:100%" aria-label="Chart of account head, row ' + line.row + '" data-placeholder="Select chart of account head"><option value=""></option>' + head + '</select>';
    }

    function ledgerHtml(line) {
        if (!pickable(line)) {
            return line.ledger_id ? esc(line.ledger_text) : '<span class="text-muted">—</span>';
        }
        const ledger = line.ledger_id ? '<option value="' + line.ledger_id + '" selected>' + esc(line.ledger_text) + '</option>' : '';
        return '<select class="pick-ledger pick-select form-select form-select-sm" style="width:100%" aria-label="Ledger head, row ' + line.row + '" data-placeholder="Select ledger head under the chart head"><option value=""></option>' + ledger + '</select>'
            + '<div class="pick-error small text-danger" role="alert"></div>';
    }

    // ------------------------------------------------------------ the lines table

    function buildTable() {
        const columns = [];

        if (editable) {
            columns.push({ data: null, orderable: false, searchable: false, className: 'text-center',
                render: (d, t, l) => t === 'display' && l.status === 'pending' ? '<input type="checkbox" class="form-check-input line-tick" data-id="' + l.id + '" aria-label="Tick row ' + l.row + '">' : '' });
        }

        columns.push(
            { data: 'ref', className: 'text-nowrap', render: (v, t, l) => t === 'display' ? '<a href="#" class="line-trail" data-line="' + l.id + '">' + esc(v) + '</a>' : v },
            { data: 'row', className: 'num' },
            { data: 'date_iso', className: 'text-nowrap', render: (v, t, l) => t === 'display' ? l.date : v },
            { data: 'details', className: 'details', render: (v, t) => t === 'display' ? esc(v) : (v || '') },
            { data: 'head_text', className: 'pick-cell', render: (v, t, l) => t === 'display' ? headHtml(l) : (v || '') },
            { data: 'ledger_text', className: 'pick-cell', render: (v, t, l) => t === 'display' ? ledgerHtml(l) : (v || '') },
            { data: null, className: 'type-cell', render: (d, t, l) => typeOf(l) },
            { data: 'debit', className: 'num', render: (v, t) => t === 'display' ? (v ? money(v) : '') : v },
            { data: 'credit', className: 'num', render: (v, t) => t === 'display' ? (v ? money(v) : '') : v },
            { data: null, className: 'state', orderable: false, render: (d, t, l) => t === 'display' ? stateHtml(l) : (l.match + ' ' + l.status + ' ' + (l.note || '')) },
        );

        $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
            return settings.nTable.id !== 'linesTable' || chipMatch(lines[dataIndex]);
        });

        table = $('#linesTable').DataTable({
            data: lines,
            columns: columns,
            autoWidth: false,
            deferRender: true,
            order: [],
            pageLength: 50,
            lengthMenu: [[25, 50, 100, -1], [25, 50, 100, 'All']],
            language: { lengthMenu: 'Show _MENU_ lines per page', search: 'Search', searchPlaceholder: 'Reference, details or ledger', emptyTable: 'This statement has no lines.', zeroRecords: 'No line matches.' },
            createdRow: function (row, line) {
                $(row).attr('data-line', line.id);
                $(row).toggleClass('table-warning', line.status === 'pending' && !line.ledger_id);
            },
        });
    }

    // ------------------------------------------------------------ pick selects, started on first use

    function fillLedgers($ledger, headId, selectedId) {
        $ledger.empty().append(new Option('', ''));
        (ledgersByHead[headId] || []).forEach(l => $ledger.append(new Option(l.text, l.id, false, l.id === selectedId)));
    }

    function startSelect($select) {
        const $row = $select.closest('tr');
        const line = byId[$row.data('line')];
        if ($select.hasClass('pick-head')) {
            $select.empty().append(new Option('', ''));
            heads.forEach(h => $select.append(new Option(h.text, h.id, false, h.id === line.head_id)));
        } else {
            fillLedgers($select, Number($row.find('.pick-head').val()) || null, line.ledger_id);
        }
        $select.select2({ theme: 'bootstrap-5', width: '100%', placeholder: $select.data('placeholder'), allowClear: true });
    }

    $(document).on('mousedown focusin', '.pick-select:not(.select2-hidden-accessible)', function (event) {
        startSelect($(this));
        if (event.type === 'mousedown') {
            event.preventDefault();
            $(this).select2('open');
        }
    });

    $(document).on('select2:select select2:clear', '.pick-head', function () {
        const $row = $(this).closest('tr');
        const headId = Number($(this).val()) || null;
        fillLedgers($row.find('.pick-ledger'), headId, null);
        $row.find('.pick-ledger').trigger('change.select2');
        savePick($row, headId, null);
    });

    $(document).on('select2:select select2:clear', '.pick-ledger', function () {
        const $row = $(this).closest('tr');
        savePick($row, Number($row.find('.pick-head').val()) || null, Number($(this).val()) || null);
    });

    function restorePick($row, line) {
        const $head = $row.find('.pick-head');
        const $ledger = $row.find('.pick-ledger');
        $head.empty().append(new Option('', ''));
        if (line.head_id) { $head.append(new Option(line.head_text, line.head_id, true, true)); }
        fillLedgers($ledger, line.head_id, line.ledger_id);
        if (line.ledger_id && !$ledger.find('option[value="' + line.ledger_id + '"]').length) {
            $ledger.append(new Option(line.ledger_text, line.ledger_id, true, true));
        }
        $head.trigger('change.select2');
        $ledger.trigger('change.select2');
    }

    function savePick($row, headId, ledgerId) {
        const line = byId[$row.data('line')];
        $row.find('.pick-error').text('');
        setSaved('Saving…', 'busy');

        post(cfg.urls.pick.replace('__LINE__', line.id), { head_id: headId || '', ledger_id: ledgerId || '' }, 'PATCH')
            .done(function (response) {
                Object.assign(line, response.line);
                $row.find('td.state').html(stateHtml(line));
                $row.toggleClass('table-warning', !line.ledger_id);
                $row.find('td.type-cell').text(typeOf(line));
                refreshStats();
                scheduleBatchRefresh();
                setSaved('✓ All changes saved', 'ok');
                if (response.warning) {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'warning', title: response.warning, showConfirmButton: false, timer: 6000 });
                }
                if (chip === 'needs') { table.draw(false); }
            })
            .fail(function (xhr) {
                const message = failure(xhr, 'Not saved. Try again.');
                restorePick($row, line);
                $row.find('.pick-error').text(message);
                setSaved('✗ Row ' + line.row + ' not saved: ' + message, 'error');
            });
    }

    // ------------------------------------------------------------ chips, tick, bulk, re-match

    $(document).on('click', '.chip', function () {
        chip = $(this).data('chip');
        $('.chip').removeClass('active');
        $(this).addClass('active');
        table.draw();
    });

    function ticked() {
        return $('.line-tick:checked').map(function () { return Number($(this).data('id')); }).get();
    }

    function refreshBulk() {
        const count = ticked().length;
        const ready = count > 0 && $('#bulkHead').val() && $('#bulkLedger').val();
        $('#bulkApply').prop('disabled', !ready).text(count ? 'Set ' + count + ' ticked lines' : 'Set ticked lines');
        $('#bulkReason').text(ready ? '' : (count === 0 ? 'Tick lines, choose a head and a ledger.' : 'Choose a head and a ledger.'));
    }

    $(document).on('change', '.line-tick', refreshBulk);
    $(document).on('change', '#tickAll', function () {
        const on = $(this).is(':checked');
        $('#linesTable tbody .line-tick').prop('checked', on);
        refreshBulk();
    });

    function startBulk() {
        if (!$('#bulkHead').length) { return; }
        heads.forEach(h => $('#bulkHead').append(new Option(h.text, h.id)));
        $('#bulkHead').select2({ theme: 'bootstrap-5', width: '100%', placeholder: 'Select chart head', allowClear: true });
        $('#bulkLedger').select2({ theme: 'bootstrap-5', width: '100%', placeholder: 'Select ledger under the head', allowClear: true });
        $('#bulkHead').on('change', function () {
            fillLedgers($('#bulkLedger'), Number($(this).val()) || null, null);
            $('#bulkLedger').trigger('change.select2');
            refreshBulk();
        });
        $('#bulkLedger').on('change', refreshBulk);
        $('#bulkApply').on('click', function () {
            const ids = ticked();
            const button = $(this).prop('disabled', true);
            setSaved('Saving…', 'busy');
            post(cfg.urls.bulk, { line_ids: ids, head_id: $('#bulkHead').val(), ledger_id: $('#bulkLedger').val() })
                .done(function (response) {
                    setSaved('✓ ' + response.message, 'ok');
                    window.location.reload();
                })
                .fail(function (xhr) {
                    setSaved('✗ ' + failure(xhr, 'Not saved. Try again.'), 'error');
                    button.prop('disabled', false);
                });
        });
    }

    $('#rematchButton').on('click', function () {
        const button = $(this).prop('disabled', true);
        post(cfg.urls.rematch).done(function (response) {
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: response.message, showConfirmButton: false, timer: 2000 })
                .then(() => window.location.reload());
        }).fail(function (xhr) {
            button.prop('disabled', false);
            Swal.fire({ icon: 'error', title: 'Not matched', text: failure(xhr, 'Try again.') });
        });
    });

    // ------------------------------------------------------------ the batch and Check

    let followReady = true;
    let refreshTimer = null;

    function throughLabel(d) {
        const text = day(d.date) + ' · ' + d.lines + (d.lines === 1 ? ' line' : ' lines');
        if (d.missing) { return '✗ ' + text + ' · ' + d.missing + ' without a ledger'; }
        return d.ready ? '✓ ' + text + ' · complete' : text + ' · waits for an earlier day';
    }

    function readyText(response) {
        const ready = response.days.filter(d => d.ready);
        const open = response.days.find(d => d.missing);
        const parts = [];
        if (ready.length) {
            parts.push('Complete days: ' + day(ready[0].date) + ' to ' + day(response.ready_through) + ' · ' + ready.reduce((sum, d) => sum + d.lines, 0) + ' lines.');
        } else if (open) {
            parts.push('No day is complete yet.');
        }
        if (open) {
            parts.push(day(open.date) + ' has ' + open.missing + ' of ' + open.lines + ' lines without a ledger.');
        }
        return parts.join(' ');
    }

    function refreshBatch(through) {
        if (!$('#through').length) { return; }
        $.getJSON(cfg.urls.batch, through ? { through: through } : {}).done(function (response) {
            batch = response;
            const $through = $('#through');
            $through.empty();
            response.days.forEach(d => $through.append(new Option(throughLabel(d), d.date)));
            $through.val(response.through);
            $('#batchInfo').text(response.lines
                ? 'Batch: rows ' + response.first_row + ' to ' + response.last_row + ' · ' + response.lines + ' lines · ' + day(response.from) + ' to ' + day(response.to)
                    + ' · in ' + money(response.money_in) + ' · out ' + money(response.money_out) + ' · ' + response.pending_after + ' lines stay pending'
                : 'No pending line.');
            $('#readyInfo').text(readyText(response));
            $('#completeDaysText').text(response.ready_through ? 'Through last complete day (' + day(response.ready_through) + ')' : '');
            $('#completeDays').toggleClass('d-none', !response.ready_through || response.ready_through === response.through);
            $('#gateBanner').toggleClass('d-none', !response.problems.length);
            $('#gateText').text(response.problems[0] || '');
            refreshBatchButton();
        });
    }

    function scheduleBatchRefresh() {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(() => refreshBatch(followReady ? undefined : $('#through').val()), 400);
    }

    function refreshBatchButton() {
        if (!batch || !$('#checkButton').length) { return; }
        const missing = lines.filter(l => l.status === 'pending' && !l.ledger_id && l.date_iso <= batch.through).length;
        const reason = !batch.lines ? 'No pending line through that date.'
            : missing ? missing + (missing === 1 ? ' line still needs' : ' lines still need') + ' a ledger.'
            : (batch.problems[0] || '');
        $('#checkButton').prop('disabled', reason !== '');
        $('#checkReason').text(reason);
    }

    $('#through').on('change', function () {
        followReady = $(this).val() === batch.ready_through;
        refreshBatch($(this).val());
    });

    $('#completeDays').on('click', function () {
        followReady = true;
        refreshBatch(batch.ready_through);
    });

    $('#checkButton').on('click', function () {
        const button = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Checking…');
        post(cfg.urls.check, { through: $('#through').val() })
            .done(() => window.location.reload())
            .fail(function (xhr) {
                button.html('<i class="fa fa-clipboard-check me-1" aria-hidden="true"></i> Check batch').prop('disabled', false);
                Swal.fire({ icon: 'error', title: 'The batch was not checked', text: failure(xhr, 'Try again.') }).then(() => window.location.reload());
            });
    });

    $('#reopenButton').on('click', function () {
        const button = $(this).prop('disabled', true);
        post(cfg.urls.reopen).done(() => window.location.reload()).fail(function (xhr) {
            button.prop('disabled', false);
            Swal.fire({ icon: 'error', title: 'Not opened', text: failure(xhr, 'Try again.') });
        });
    });

    // ------------------------------------------------------------ demo

    let demo = null;

    /**
     * One side of an entry as the voucher shows it: the chart head, ">>", then the ledger. With a mark (Dr or Cr)
     * the side says whether it is debited or credited, as the Ledger report does for the other sides of a voucher.
     */
    function sideHtml(side, mark) {
        const tag = mark ? '<span class="side-mark" title="' + (mark === 'Dr' ? 'Debit' : 'Credit') + '">' + mark + '</span>' : '';
        const ledger = '<div class="side-ledger">' + (side.head ? '' : tag) + esc(side.code + ' – ' + side.name) + '</div>';
        if (!side.head) { return ledger; }

        return '<div class="side-head">' + tag + esc((side.head_code ? side.head_code + ' – ' : '') + side.head) + '</div>'
            + '<div class="side-arrow" aria-hidden="true">&gt;&gt;</div>'
            + ledger;
    }

    function renderDemo(data) {
        demo = data;
        const batchInfo = data.batch;
        $('#demoBanner').html('<i class="fa fa-flask me-1" aria-hidden="true"></i> ' + batchInfo.lines + ' lines checked (rows ' + batchInfo.first_row + ' to ' + batchInfo.last_row
            + ', through ' + esc(day(batchInfo.to)) + '). The vouchers below are a demo. Nothing is posted yet.');

        $('#demoVouchersBody').html(data.vouchers.map(function (v, index) {
            return '<tr><td class="text-nowrap"><a href="#" class="line-trail" data-line="' + v.line_id + '">' + esc(v.ref) + '</a></td><td class="num">' + v.row + '</td><td class="text-nowrap">' + esc(v.date) + '</td>'
                + '<td>' + esc(v.type) + '</td><td class="side-cell">' + sideHtml(v.debit) + '</td><td class="side-cell">' + sideHtml(v.credit) + '</td><td class="num">' + money(v.amount) + '</td>'
                + '<td>' + esc(v.party || '') + '</td>'
                + '<td><button type="button" class="btn btn-sm btn-outline-primary demo-view" data-index="' + index + '">View</button></td></tr>';
        }).join(''));

        $('#demoEffectBody').html(data.effect.map(e => '<tr><td>' + esc(e.code + ' – ' + e.name) + '</td><td class="num">' + balance(e.now) + '</td><td class="num">' + money(e.debit)
            + '</td><td class="num">' + money(e.credit) + '</td><td class="num">' + balance(e.after) + '</td></tr>').join(''));
        $('#demoEffectDebit').text(money(data.totals.debit));
        $('#demoEffectCredit').text(money(data.totals.credit));

        const $pick = $('#demoLedgerPick');
        data.ledgers.forEach(l => $pick.append(new Option(l.text, l.id)));
        $pick.select2({ theme: 'bootstrap-5', width: '100%', placeholder: 'Select ledger', allowClear: false });
        if (data.ledgers.length) {
            $pick.val(data.ledgers[0].id).trigger('change');
        }
    }

    $('#demoLedgerPick').on('change', function () {
        if (!$(this).val()) { return; }
        $.getJSON(cfg.urls.demoLedger, { account_id: $(this).val() }).done(function (ledger) {
            $('#demoLedgerBefore').text('Balance before ' + day(ledger.from) + ': ' + balance(ledger.before));
            $('#demoLedgerFileHead').toggle(ledger.is_fund);
            $('#demoLedgerBody').html(ledger.rows.map(function (r) {
                const file = ledger.is_fund
                    ? '<td class="num">' + (r.file_balance === null ? '' : money(r.file_balance) + (r.agrees ? ' <span class="text-success" title="Agrees with the ledger">✓</span>' : ' <span class="text-danger" title="Differs from the ledger">✗</span>')) + '</td>'
                    : '';
                return '<tr><td class="text-nowrap"><a href="#" class="line-trail" data-line="' + r.line_id + '">' + esc(r.ref) + '</a></td><td class="text-nowrap">' + esc(r.date) + '</td><td>' + esc(r.type) + '</td><td class="side-cell">' + sideHtml(r.other, r.other.side)
                    + '</td><td class="num">' + (r.debit ? money(r.debit) : '') + '</td><td class="num">' + (r.credit ? money(r.credit) : '') + '</td><td class="num">' + balance(r.balance) + '</td>' + file + '</tr>';
            }).join(''));
            $('#demoLedgerFoot').html('<tr class="fw-bold"><td colspan="4">Total</td><td class="num">' + money(ledger.debit) + '</td><td class="num">' + money(ledger.credit) + '</td><td class="num">' + balance(ledger.after)
                + '</td>' + (ledger.is_fund ? '<td></td>' : '') + '</tr><tr><td colspan="' + (ledger.is_fund ? 8 : 7) + '" class="small text-muted">Balance after: ' + balance(ledger.after) + '</td></tr>');
        });
    });

    function headText(code, name) { return name ? (code ? code + ' – ' : '') + name : ''; }

    /**
     * One modal for the demo voucher and the posted voucher. The rows are laid out as the Voucher screen lays them out.
     */
    function showVoucher(view) {
        const meta = view.meta.map(m => '<dt class="col-sm-3">' + m[0] + '</dt><dd class="col-sm-9">' + m[1] + '</dd>').join('');
        const rows = view.rows.map(r => '<tr><td>' + esc(r.parent) + '</td><td>' + esc(r.code) + '</td><td>' + esc(r.name)
            + (r.narration ? '<br><small class="text-muted">' + esc(r.narration) + '</small>' : '') + '</td><td>' + esc(r.party || '') + '</td>'
            + '<td class="num">' + (r.debit ? money(r.debit) : '') + '</td><td class="num">' + (r.credit ? money(r.credit) : '') + '</td></tr>').join('');

        $('#voucherTitle').text(view.title);
        $('#voucherBody').html(view.banner + '<dl class="row small mb-3">' + meta + '</dl>'
            + '<table class="table table-bordered table-sm statement-table"><thead><tr><th>Parent Code / Description</th><th>Code</th><th>Account</th><th>Party</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead><tbody>'
            + rows + '</tbody><tfoot><tr class="fw-bold"><td colspan="4">Total</td><td class="num">' + money(view.totalDebit) + '</td><td class="num">' + money(view.totalCredit) + '</td></tr></tfoot></table>'
            + (view.footer || ''));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('voucherModal')).show();
    }

    $(document).on('click', '.demo-view', function () {
        const v = demo.vouchers[$(this).data('index')];
        const row = side => ({ parent: headText(side.head_code, side.head), code: side.code, name: side.name, party: side.id === cfg.ownLedgerId ? '' : v.party });

        showVoucher({
            title: 'Demo voucher · ' + v.ref,
            banner: '<div class="alert alert-warning py-2 small mb-3"><i class="fa fa-flask me-1" aria-hidden="true"></i> DEMO, not posted. The voucher number is given at posting.</div>',
            meta: [['Type', esc(v.type)], ['Date', esc(v.date)], ['Document', esc(v.document)], ['Narration', esc(v.narration || '—')]],
            rows: [Object.assign(row(v.debit), { debit: v.amount, credit: 0 }), Object.assign(row(v.credit), { debit: 0, credit: v.amount })],
            totalDebit: v.amount,
            totalCredit: v.amount,
        });
    });

    // ------------------------------------------------------------ the posted voucher, in the same modal

    let voucherRequest = 0;

    function openPostedVoucher(lineId) {
        const request = ++voucherRequest;
        $('#voucherTitle').text('Voucher');
        $('#voucherBody').html('<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span> Loading the voucher…</div>');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('voucherModal')).show();

        $.getJSON(cfg.urls.voucherOf.replace('__LINE__', lineId)).done(function (v) {
            if (request !== voucherRequest) { return; }
            const status = v.posted
                ? '<span class="badge bg-success-subtle text-success-emphasis"><i class="fa fa-circle-check me-1" aria-hidden="true"></i>Posted</span>'
                : '<span class="badge bg-danger-subtle text-danger-emphasis"><i class="fa fa-ban me-1" aria-hidden="true"></i>Cancelled</span>';

            showVoucher({
                title: 'Voucher ' + v.voucher_no,
                banner: v.posted ? '' : '<div class="alert alert-danger py-2 small mb-3">CANCELLED — ' + esc(v.cancel_reason || '') + '</div>',
                meta: [['Voucher No', esc(v.voucher_no) + ' ' + status], ['Type', esc(v.type)], ['Date', esc(v.date)], ['Reference', esc(v.reference)],
                    ['Document', esc(v.document || '—')], ['Narration', esc(v.narration || '—')], ['Prepared by', esc(v.prepared_by || '—')]],
                rows: v.lines.map(l => ({ parent: headText(l.head_code, l.head), code: l.code, name: l.name, party: l.party, narration: l.narration, debit: l.debit, credit: l.credit })),
                totalDebit: v.total_debit,
                totalCredit: v.total_credit,
            });
        }).fail(function (xhr) {
            if (request !== voucherRequest) { return; }
            $('#voucherBody').html('<div class="alert alert-danger mb-0">' + esc(failure(xhr, 'The voucher could not be loaded. Try again.')) + '</div>');
        });
    }

    $(document).on('click', 'a.voucher-open', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.which === 2) { return; }
        event.preventDefault();

        const lineId = $(this).data('line');
        const trail = document.getElementById('trailModal');

        if (trail.classList.contains('show')) {
            trail.addEventListener('hidden.bs.modal', () => openPostedVoucher(lineId), { once: true });
            bootstrap.Modal.getInstance(trail).hide();

            return;
        }

        openPostedVoucher(lineId);
    });

    $('#confirmed').on('change', function () {
        const on = $(this).is(':checked');
        $('#settleButton').prop('disabled', !on);
        $('#settleReason').text(on ? '' : 'Tick the box to settle.');
    });

    $('#settleButton').on('click', function () {
        if (!demo) { return; }
        const b = demo.batch;
        const left = {{ $counts['pending'] }};
        const html = '<dl class="row text-start small mb-0">'
            + '<dt class="col-sm-4">Statement</dt><dd class="col-sm-8">' + esc(cfg.number + ' · ' + cfg.file) + '</dd>'
            + '<dt class="col-sm-4">Fund</dt><dd class="col-sm-8">' + esc(cfg.fund) + '</dd>'
            + '<dt class="col-sm-4">Books</dt><dd class="col-sm-8">' + esc(cfg.books) + '</dd>'
            + '<dt class="col-sm-4">Batch</dt><dd class="col-sm-8">' + esc(day(b.from) + ' to ' + day(b.to)) + '</dd>'
            + '<dt class="col-sm-4">Money in</dt><dd class="col-sm-8">' + money(b.money_in) + '</dd>'
            + '<dt class="col-sm-4">Money out</dt><dd class="col-sm-8">' + money(b.money_out) + '</dd>'
            + '<dt class="col-sm-4">Closing</dt><dd class="col-sm-8">' + money(b.closing) + '</dd>'
            + '<dt class="col-sm-4">After this</dt><dd class="col-sm-8">' + left + ' lines stay pending.</dd></dl>'
            + '<p class="small mt-3 mb-0">This creates vouchers and ledger entries.</p>';

        Swal.fire({
            title: 'Settle ' + b.lines + ' lines?',
            html: html,
            icon: 'question',
            showCancelButton: true,
            reverseButtons: true,
            focusCancel: true,
            confirmButtonColor: '#198754',
            confirmButtonText: 'Yes, settle ' + b.lines + ' lines',
            showLoaderOnConfirm: true,
            allowOutsideClick: () => !Swal.isLoading(),
            preConfirm: () => post(cfg.urls.settle).then(response => response, xhr => {
                Swal.showValidationMessage($('<div>').text(failure(xhr, 'Settle failed. Try again.')).html());
                return false;
            }),
        }).then(function (result) {
            if (!result.isConfirmed) { return; }
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: result.value.message, showConfirmButton: false, timer: 2000 })
                .then(() => { window.location.href = result.value.redirect; });
        });
    });

    // ------------------------------------------------------------ the trail of a line

    $(document).on('click', '.line-trail', function (event) {
        event.preventDefault();
        const row = (label, value) => value ? '<dt class="col-sm-3">' + label + '</dt><dd class="col-sm-9">' + value + '</dd>' : '';
        const lineId = $(this).data('line');
        $.getJSON(cfg.urls.trail.replace('__LINE__', lineId)).done(function (t) {
            const who = x => x ? esc(x.by) + ' on ' + esc(x.at) : '';
            const events = t.events.map(e => '<tr><td class="text-nowrap">' + esc(e.at) + '</td><td>' + esc(e.by || 'Not recorded') + '</td><td>' + esc(e.event) + '</td><td>' + esc(e.detail) + '</td></tr>').join('');
            const voucher = t.voucher ? (cfg.canVoucher ? voucherLink(lineId, t.voucher.id, t.voucher.no) : esc(t.voucher.no)) : '';
            $('#trailTitle').text('Where ' + t.reference + ' comes from');
            $('#trailBody').html('<dl class="row small">'
                + row('Reference', esc(t.reference)) + row('Statement', esc(t.statement)) + row('Fund', esc(t.fund)) + row('Books', esc(t.books))
                + row('File said', 'Chart_of_Accounts ' + esc(t.file_chart || '—') + '<br>Ledger ' + esc(t.file_ledger || '—'))
                + row('Matched', esc(t.matched))
                + row('Picked', t.picked ? esc(t.picked.text) + '<br>by ' + who(t.picked) : '')
                + row('Ledger now', esc(t.ledger || ''))
                + row('Checked', who(t.checked))
                + row('Settled', t.settled ? 'Settlement ' + esc(t.settled.settlement) + ' by ' + who(t.settled) : '')
                + row('Voucher', voucher)
                + '</dl><h6>History of this line</h6><table class="table table-bordered table-sm statement-table"><thead><tr><th>When</th><th>Who</th><th>Event</th><th>Detail</th></tr></thead><tbody>'
                + (events || '<tr><td colspan="4" class="text-muted">Nothing yet.</td></tr>') + '</tbody></table>');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('trailModal')).show();
        }).fail(function () {
            Swal.fire({ toast: true, position: 'top-end', icon: 'info', title: 'This line no longer exists.', showConfirmButton: false, timer: 2500 });
        });
    });

    $('#linesTab').on('shown.bs.tab', function () {
        if (table) { table.columns.adjust(); }
    });

    // ------------------------------------------------------------ history

    let history = null;

    $('#historyTab').on('shown.bs.tab', function () {
        if (history) { return; }
        history = $('#historyTable').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            autoWidth: false,
            order: [],
            pageLength: 25,
            ajax: {
                url: cfg.urls.history,
                data: function (data) { data.event = $('#hEvent').val(); data.reference = $('#hReference').val(); },
            },
            columns: [
                { data: 'when', name: 'acc_statement_events.id', className: 'text-nowrap' },
                { data: 'who', orderable: false },
                { data: 'event_label', name: 'acc_statement_events.event' },
                { data: 'reference_no', name: 'acc_statement_events.reference_no', className: 'text-nowrap' },
                { data: 'detail', orderable: false },
            ],
            language: { emptyTable: 'No history yet.' },
        });
    });

    let typing;
    $('#hEvent').on('change', () => history && history.ajax.reload());
    $('#hReference').on('input', () => { clearTimeout(typing); typing = setTimeout(() => history && history.ajax.reload(), 350); });

    // ------------------------------------------------------------ discard

    $('#discardButton').on('click', function () {
        Swal.fire({
            title: 'Discard ' + cfg.number + '?',
            text: 'Its lines are deleted. Nothing was posted from it. The history stays.',
            icon: 'warning',
            input: 'text',
            inputLabel: 'Reason',
            inputPlaceholder: 'File of the wrong month',
            inputAttributes: { maxlength: 255 },
            inputValidator: value => !value.trim() && 'Give a reason.',
            showCancelButton: true,
            reverseButtons: true,
            focusCancel: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Discard ' + cfg.number,
            showLoaderOnConfirm: true,
            allowOutsideClick: () => !Swal.isLoading(),
            preConfirm: reason => post(cfg.urls.discard, { reason: reason }, 'DELETE').then(response => response, xhr => {
                Swal.showValidationMessage($('<div>').text(failure(xhr, 'Discard failed. Try again.')).html());
                return false;
            }),
        }).then(function (result) {
            if (!result.isConfirmed) { return; }
            window.location.href = cfg.urls.index;
        });
    });

    // ------------------------------------------------------------ start

    if (cfg.isDiscarded) { return; }

    const requests = [$.getJSON(cfg.urls.lines)];
    if (editable) { requests.push($.getJSON(cfg.urls.options)); }

    $.when.apply($, requests).done(function (linesResponse, optionsResponse) {
        lines = (editable ? linesResponse[0] : linesResponse).lines;
        lines.forEach(l => { byId[l.id] = l; });

        if (editable) {
            heads = optionsResponse[0].heads;
            ledgers = optionsResponse[0].ledgers;
            heads.forEach(h => { headById[h.id] = h; });
            ledgers.forEach(l => { (ledgersByHead[l.head_id] = ledgersByHead[l.head_id] || []).push(l); });
            startBulk();
        }

        buildTable();
        refreshStats();
        refreshBatch();
    }).fail(function () {
        $('#linesTable').after('<div class="alert alert-danger mt-2" role="alert">The lines could not be loaded. Reload the page.</div>');
    });

    if (cfg.hasChecked && cfg.isOpen) {
        $.getJSON(cfg.urls.demo).done(renderDemo);
    }
});
</script>
@include('admin.accounting.statement-uploads._undo-script', ['afterUndo' => 'window.location.reload();'])
@endpush
