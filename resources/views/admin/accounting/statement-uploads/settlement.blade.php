@extends('admin.layouts.app')

@section('title', 'Statement Settlement')

@php
    $user = auth()->user();
    $statement = $upload->statement;
    $fundLabel = $upload->fund ? \App\Services\Accounting\BankStatementImporter::fundLabel($upload->fund) : 'The account no longer exists';
    $period = $upload->from_date->format('d-m-Y').' to '.$upload->to_date->format('d-m-Y');
    $canViewVoucher = $user->hasPermission('admin.accounting.voucher.view');
    $showLines = $statement && $upload->isPosted();
@endphp

@section('content')
<div class="page-header">
    <h4>
        <i class="fa fa-file-arrow-up me-2 text-success" aria-hidden="true"></i>
        {{ $upload->label() }}
    </h4>
    <div class="d-flex gap-2">
        @if($statement)
            <a href="{{ route('admin.accounting.statement-uploads.show', $statement) }}" class="btn btn-sm btn-outline-primary">
                <i class="fa fa-folder-open me-1" aria-hidden="true"></i> {{ $statement->number() }}
            </a>
        @endif
        @if($user->hasPermission('admin.accounting.statement.list'))
            <a href="{{ route('admin.accounting.statement-uploads.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> All statements
            </a>
        @endif
    </div>
</div>

@unless($upload->isPosted())
    <div class="alert alert-secondary" role="status">
        <i class="fa fa-rotate-left me-1" aria-hidden="true"></i>
        This settlement was undone by {{ $upload->updatedBy?->name ?? 'Not recorded' }} on {{ $upload->updated_at->format('d-m-Y') }}. Its vouchers are cancelled and its lines are back in {{ $statement?->number() ?? 'the statement' }}.
    </div>
@endunless

<div class="card mb-3">
    <div class="card-body">
        <dl class="row mb-3 small">
            @if($statement)
                <dt class="col-sm-2">Statement</dt><dd class="col-sm-10">{{ $statement->number() }} · {{ $statement->stageLabel() }} · {{ $statement->lines_settled }} of {{ $statement->lines_total - $statement->lines_skipped }} lines settled</dd>
            @endif
            <dt class="col-sm-2">Chevron fund</dt><dd class="col-sm-10">{{ $fundLabel }}</dd>
            <dt class="col-sm-2">Books</dt><dd class="col-sm-10">{{ $upload->company->name }}</dd>
            <dt class="col-sm-2">Ledger</dt><dd class="col-sm-10">{{ $upload->ledger->code }} {{ $upload->ledger->name }}</dd>
            <dt class="col-sm-2">File</dt><dd class="col-sm-10">{{ $upload->file_name }}</dd>
            <dt class="col-sm-2">Period</dt><dd class="col-sm-10">From {{ $upload->from_date->format('d-m-Y') }} To {{ $upload->to_date->format('d-m-Y') }}</dd>
            <dt class="col-sm-2">Settled</dt><dd class="col-sm-10">{{ $upload->lines_posted }} lines{{ $upload->lines_skipped ? ', '.$upload->lines_skipped.' already posted before' : '' }}, by {{ $upload->createdBy?->name ?? 'Not recorded' }} on {{ $upload->created_at->format('d-m-Y') }}</dd>
            <dt class="col-sm-2">Opening</dt><dd class="col-sm-10">{{ number_format((float) $upload->opening_balance, 2) }}</dd>
            <dt class="col-sm-2">Money in</dt><dd class="col-sm-10">{{ number_format((float) $upload->money_in, 2) }}</dd>
            <dt class="col-sm-2">Money out</dt><dd class="col-sm-10">{{ number_format((float) $upload->money_out, 2) }}</dd>
            <dt class="col-sm-2">Closing</dt><dd class="col-sm-10">{{ number_format((float) $upload->closing_balance, 2) }}</dd>
        </dl>
        <div class="d-flex flex-wrap gap-2">
            @if($user->hasPermission('admin.accounting.report.ledger'))
                <a class="btn btn-sm btn-primary" href="{{ route('admin.accounting.reports.ledger', ['company_id' => $upload->company_id, 'account_id' => $upload->account_id, 'from' => $upload->from_date->toDateString(), 'to' => $upload->to_date->toDateString()]) }}">
                    <i class="fa fa-book me-1" aria-hidden="true"></i> Open ledger
                </a>
            @endif
            @if($user->hasPermission('admin.accounting.statement.undo') && $isNewest)
                <button type="button" class="btn btn-sm btn-outline-danger btn-undo" data-url="{{ route('admin.accounting.statement-uploads.settlements.undo', $upload) }}" data-count="{{ $upload->lines_posted }}">
                    <i class="fa fa-rotate-left me-1" aria-hidden="true"></i> Undo this settlement
                </button>
            @elseif($upload->isPosted() && $user->hasPermission('admin.accounting.statement.undo'))
                <span class="small text-muted align-self-center">A later settlement of this fund must be undone first.</span>
            @endif
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header fw-semibold">{{ $showLines ? 'Lines of this settlement' : 'Vouchers of this settlement' }}</div>
    <div class="card-body">
        <div class="table-responsive">
            @if($showLines)
                <table class="table table-bordered table-sm w-100 small" id="settlementLines">
                    <thead class="table-light">
                        <tr><th>Reference</th><th class="text-end">Row</th><th>Date</th><th>Details</th><th>Voucher</th><th>Type</th><th>Ledger</th><th class="text-end">Amount</th></tr>
                    </thead>
                    <tbody>
                        @foreach($lines as $line)
                            <tr>
                                <td class="text-nowrap">{{ $line->reference_no }}</td>
                                <td class="text-end">{{ $line->sheet_row }}</td>
                                <td class="text-nowrap" data-order="{{ $line->line_date->format('Y-m-d') }}">{{ $line->line_date->format('d-m-Y') }}</td>
                                <td>{{ $line->details }}</td>
                                <td class="text-nowrap">
                                    @if($line->voucher && $canViewVoucher)
                                        <a href="{{ route('admin.accounting.vouchers.show', $line->voucher) }}">{{ $line->voucher->voucher_no }}</a>
                                    @else
                                        {{ $line->voucher?->voucher_no ?? '—' }}
                                    @endif
                                </td>
                                <td>{{ \App\Models\Accounting\AccVoucher::TYPES[$line->voucher_type] ?? '—' }}</td>
                                <td>{{ $line->chart ? $line->chart->name.' › ' : '' }}{{ $line->ledger ? $line->ledger->code.' – '.$line->ledger->name : '—' }}</td>
                                <td class="text-end text-nowrap">{{ number_format((float) $line->amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <table class="table table-bordered table-sm w-100 small" id="settlementLines">
                    <thead class="table-light">
                        <tr><th>Voucher</th><th>Date</th><th>Type</th><th>Narration</th><th class="text-end">Amount</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @foreach($vouchers as $voucher)
                            <tr>
                                <td class="text-nowrap">
                                    @if($canViewVoucher)
                                        <a href="{{ route('admin.accounting.vouchers.show', $voucher) }}">{{ $voucher->voucher_no }}</a>
                                    @else
                                        {{ $voucher->voucher_no }}
                                    @endif
                                </td>
                                <td class="text-nowrap" data-order="{{ $voucher->voucher_date->format('Y-m-d') }}">{{ $voucher->voucher_date->format('d-m-Y') }}</td>
                                <td>{{ \App\Models\Accounting\AccVoucher::TYPES[$voucher->voucher_type] }}</td>
                                <td>{{ $voucher->narration }}</td>
                                <td class="text-end text-nowrap">{{ number_format((float) $voucher->total_amount, 2) }}</td>
                                <td class="text-nowrap">
                                    @if($voucher->isPosted())
                                        <i class="fa fa-circle-check text-success me-1" aria-hidden="true"></i>Posted
                                    @else
                                        <i class="fa fa-ban text-danger me-1" aria-hidden="true"></i>Cancelled
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    $('#settlementLines').DataTable({ order: [], pageLength: 50, autoWidth: false });
});
</script>
@include('admin.accounting.statement-uploads._undo-script', ['afterUndo' => 'window.location.reload();'])
@endpush
