@extends('chevron.layouts.app')

@section('title', 'Job Expense — ' . $expense->expense_no)

@push('styles')
<style>
    .je-label { font-size: .7rem; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: var(--bs-secondary-color); margin-bottom: .15rem; }
    .je-value { font-size: .9rem; font-weight: 500; margin-bottom: 0; overflow-wrap: anywhere; }
    .je-total { border-left: 4px solid var(--bs-primary); background: var(--bs-primary-bg-subtle); }
    .je-table th, .je-table td { font-size: .8rem; vertical-align: middle; }
    .je-table td.num, .je-table th.num, .num { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
    .je-badge { font-size: .72rem; font-weight: 600; }
</style>
@endpush

@section('content')
@php
    $statusMeta = match ($expense->status) {
        'Approved'  => ['Approved', 'bg-success', 'fa-check-circle'],
        'Submitted' => ['Submitted', 'bg-warning text-dark', 'fa-paper-plane'],
        default     => ['Draft', 'bg-secondary', 'fa-pen'],
    };
    $claimed = (float) $expense->items->sum('expense_amount');
    $approved = (float) $expense->items->sum('approved_amount');
    $lockReason = $expense->lockReason();
@endphp

@include('chevron.cnf._page-hdr-styles')

<div class="page-hdr">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <i class="fa fa-file-alt text-primary" aria-hidden="true"></i>
        <h6 class="mb-0 fw-bold">Job Expense &mdash; <span class="text-primary">{{ $expense->expense_no }}</span></h6>
        <span class="badge {{ $statusMeta[1] }} ms-1">{{ $statusMeta[0] }}</span>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @if ($canEdit)
            <a href="{{ route('chevron.cnf.job-expenses.edit', $expense->id) }}" class="btn btn-sm btn-primary">
                <i class="fa fa-edit me-1" aria-hidden="true"></i> Edit
            </a>
        @endif
        @if ($canApprove)
            <button type="button" class="btn btn-sm btn-success btn-approve-expense" data-url="{{ route('chevron.cnf.job-expenses.approval.show', $expense->id) }}">
                <i class="fa fa-circle-check me-1" aria-hidden="true"></i> Approve
            </button>
        @endif
        @if ($canPostVoucher)
            <button type="button" class="btn btn-sm btn-success btn-post-voucher" data-url="{{ route('chevron.cnf.job-expenses.voucher.preview', $expense->id) }}">
                <i class="fa fa-book me-1" aria-hidden="true"></i> Post voucher
            </button>
        @endif
        <a href="{{ route('chevron.cnf.job-expenses.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back
        </a>
    </div>
</div>

@if ($isOtherBranch)
    {{-- Says why there is no Post voucher button, and no Edit for a branch that is not main --}}
    <div class="alert alert-info d-flex align-items-start gap-2 py-2" role="note">
        <i class="fa {{ $canEditBranch ? 'fa-code-branch' : 'fa-eye' }} mt-1" aria-hidden="true"></i>
        <div>
            @if ($canEditBranch)
                This expense belongs to the {{ $expense->branch?->name ?? 'another' }} branch. Approve, post voucher and delete stay with that branch.
            @else
                View only: this expense belongs to the {{ $expense->branch?->name ?? 'another' }} branch.
            @endif
        </div>
    </div>
@endif
@if ($lockReason && $canEditBranch)
    <div class="alert alert-secondary d-flex align-items-start gap-2 py-2" role="note">
        <i class="fa fa-lock mt-1" aria-hidden="true"></i>
        <div>{{ $lockReason }}</div>
    </div>
@endif

{{-- Summary --}}
<div class="card mb-3">
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span class="fs-5 fw-bold">{{ $expense->expense_no }}</span>
                    <span class="badge je-badge {{ $statusMeta[1] }}"><i class="fa {{ $statusMeta[2] }} me-1" aria-hidden="true"></i>{{ $statusMeta[0] }}</span>
                </div>

                <dl class="row g-3 mb-0">
                    <div class="col-sm-6">
                        <dt class="je-label">Job No</dt>
                        <dd class="je-value">{{ $expense->job_no ?: '—' }}</dd>
                    </div>
                    <div class="col-sm-6">
                        <dt class="je-label">Customer</dt>
                        <dd class="je-value">{{ $expense->job?->party_name ?: '—' }}</dd>
                    </div>
                    <div class="col-sm-6">
                        <dt class="je-label">Employee</dt>
                        <dd class="je-value">{{ $expense->employee?->name ?? '—' }}</dd>
                    </div>
                    <div class="col-sm-3">
                        <dt class="je-label">Date</dt>
                        <dd class="je-value">{{ $expense->date?->format('d M Y') ?? '—' }}</dd>
                    </div>
                    <div class="col-sm-3">
                        <dt class="je-label">Branch</dt>
                        <dd class="je-value">{{ $expense->branch?->name ?? '—' }}</dd>
                    </div>
                    <div class="col-sm-3">
                        <dt class="je-label">B/E No</dt>
                        <dd class="je-value">{{ $expense->be_no ?: '—' }}</dd>
                    </div>
                    <div class="col-sm-3">
                        <dt class="je-label">B/L No</dt>
                        <dd class="je-value">{{ $expense->bl_no ?: '—' }}</dd>
                    </div>
                    <div class="col-sm-6">
                        <dt class="je-label">Invoice No</dt>
                        <dd class="je-value">{{ $expense->invoice_no ?: '—' }}</dd>
                    </div>
                    <div class="col-sm-6">
                        <dt class="je-label">Invoice Value (USD)</dt>
                        <dd class="je-value num text-start">{{ $expense->invoice_value_usd ? number_format($expense->invoice_value_usd, 2) : '—' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="col-lg-4">
                <div class="je-total rounded p-3 h-100">
                    <div class="je-label">Total Approved</div>
                    <div class="fs-3 fw-bold num text-start">BDT {{ number_format($approved, 2) }}</div>
                    <div class="small text-muted mt-1">Claimed: BDT {{ number_format($claimed, 2) }}</div>
                </div>
            </div>
        </div>

        @if (filled($expense->remarks))
            <hr>
            <div class="je-label">Remarks</div>
            <p class="je-value mb-0">{!! nl2br(e($expense->remarks)) !!}</p>
        @endif
    </div>
</div>

{{-- Expense rows --}}
<div class="card mb-3">
    <div class="card-header fw-bold">
        <i class="fa fa-list-ul me-2" aria-hidden="true"></i>Expense Lines
        <span class="badge bg-secondary ms-1">{{ $expense->items->count() }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover mb-0 je-table">
                <caption class="visually-hidden">Expense lines of {{ $expense->expense_no }}</caption>
                <thead class="table-light">
                    <tr>
                        <th scope="col" style="width:44px">#</th>
                        <th scope="col">Expense Head</th>
                        <th scope="col">Receiptable</th>
                        <th scope="col">Expense Date</th>
                        <th scope="col">Note</th>
                        <th scope="col" class="num">Expense Amount</th>
                        <th scope="col" class="num">Approved Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($expense->items as $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $item->expenseHead?->name ?? '—' }}</td>
                            <td>{{ $item->receiptable }}</td>
                            <td class="text-nowrap">{{ $item->expense_date?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $item->note ?: '—' }}</td>
                            <td class="num">{{ number_format($item->expense_amount, 2) }}</td>
                            <td class="num fw-semibold">{{ number_format($item->approved_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-3">No expense lines.</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <th scope="row" colspan="5" class="text-end">Total</th>
                        <th class="num">{{ number_format($claimed, 2) }}</th>
                        <th class="num">{{ number_format($approved, 2) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

{{-- Accounting vouchers --}}
@foreach ($expense->postedVouchers as $voucher)
    <div class="card mb-3">
        <div class="card-header fw-bold">
            <i class="fa fa-book me-2" aria-hidden="true"></i>Accounting Voucher
            <span class="badge je-badge bg-success ms-1"><i class="fa fa-check me-1" aria-hidden="true"></i>Posted</span>
        </div>
        <div class="card-body">
            <dl class="row g-3 mb-0">
                <div class="col-sm-3">
                    <dt class="je-label">Voucher No</dt>
                    <dd class="je-value">
                        @if ($canViewVoucher)
                            <a href="{{ route('admin.accounting.vouchers.show', $voucher->id) }}" target="_blank" rel="noopener">{{ $voucher->voucher_no }}</a>
                        @else
                            {{ $voucher->voucher_no }}
                        @endif
                    </dd>
                </div>
                <div class="col-sm-3">
                    <dt class="je-label">Voucher Date</dt>
                    <dd class="je-value">{{ $voucher->voucher_date?->format('d M Y') }}</dd>
                </div>
                <div class="col-sm-3">
                    <dt class="je-label">Posted By</dt>
                    <dd class="je-value">{{ $voucher->creator?->name ?? '—' }}</dd>
                </div>
                <div class="col-sm-3">
                    <dt class="je-label">Posted From</dt>
                    <dd class="je-value">{{ $voucher->source_type === \App\Models\Chevron\ChevronJobExpense::WIP_SOURCE ? 'Job Expense list' : 'Posting screen' }}</dd>
                </div>
            </dl>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered mb-0 je-table">
                <caption class="visually-hidden">Lines of voucher {{ $voucher->voucher_no }}</caption>
                <thead class="table-light">
                    <tr>
                        <th scope="col">Account</th>
                        <th scope="col" class="num">Debit</th>
                        <th scope="col" class="num">Credit</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($voucher->lines as $line)
                        <tr>
                            <td><span class="fw-semibold">{{ $line->account?->code }}</span> {{ $line->account?->name }}</td>
                            <td class="num">{{ $line->debit > 0 ? number_format($line->debit, 2) : '—' }}</td>
                            <td class="num">{{ $line->credit > 0 ? number_format($line->credit, 2) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <th scope="row" class="text-end">Total</th>
                        <th class="num">{{ number_format($voucher->lines->sum('debit'), 2) }}</th>
                        <th class="num">{{ number_format($voucher->lines->sum('credit'), 2) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endforeach

<p class="text-muted small mb-0">
    Created {{ $expense->created_at?->format('d M Y h:i A') ?? '—' }}
    @if ($expense->updated_at && $expense->updated_at->ne($expense->created_at))
        · Last updated {{ $expense->updated_at->format('d M Y h:i A') }}
    @endif
</p>

@include('shared.audit._info', ['record' => $expense])
@endsection

@if ($canApprove)
    @push('scripts')
        @include('chevron.cnf.job-expenses._approve-script')
        <script>
            // Show the success message before reloading the page with the new status.
            $(document).on('expense:approved', () => setTimeout(() => window.location.reload(), 1500));
        </script>
    @endpush
@endif

@if ($canPostVoucher)
    @push('scripts')
        @include('shared.accounting.post-voucher-script')
        <script>
            // Show the success message before reloading the page with the voucher card.
            $(document).on('voucher:posted', () => setTimeout(() => window.location.reload(), 1500));
        </script>
    @endpush
@endif
