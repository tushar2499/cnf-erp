@extends('admin.layouts.app')

@section('title', 'Voucher '.$voucher->voucher_no)

@include('admin.accounting.partials.print-styles')

@section('content')
<div class="page-header no-print">
    <h4><i class="fa fa-file-invoice-dollar me-2 text-success"></i> Voucher {{ $voucher->voucher_no }}</h4>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.accounting.vouchers.index') }}" class="btn btn-sm btn-outline-secondary"><i class="fa fa-arrow-left me-1"></i> Vouchers</a>
        @if(! $voucher->is_auto && $voucher->isPosted() && auth()->user()->hasPermission('admin.accounting.voucher.edit'))
            <a href="{{ route('admin.accounting.vouchers.edit', $voucher) }}" class="btn btn-sm btn-outline-primary"><i class="fa fa-edit me-1"></i> Edit</a>
        @endif
        <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="fa fa-print me-1"></i> Print</button>
    </div>
</div>

<div class="card report-card">
    <div class="card-body">
        <div class="report-title mb-4">
            <h5>{{ $voucher->company->name }}</h5>
            <div class="period text-uppercase fw-semibold mt-1">{{ \App\Models\Accounting\AccVoucher::TYPES[$voucher->voucher_type] }} Voucher</div>
            @unless($voucher->isPosted())
                <div class="text-danger fw-bold mt-2">CANCELLED — {{ $voucher->cancel_reason }}</div>
            @endunless
        </div>

        <div class="row mb-4">
            <div class="col-6">
                <dl class="voucher-meta mb-0">
                    <dt>Voucher No</dt>
                    <dd>{{ $voucher->voucher_no }}</dd>
                    <dt>Date</dt>
                    <dd>{{ $voucher->voucher_date->format('d-m-Y') }}</dd>
                </dl>
            </div>
            <div class="col-6">
                <dl class="voucher-meta mb-0">
                    <dt>Source</dt>
                    <dd>{{ $sourceLabel ?? ($voucher->is_auto ? $voucher->source_type : 'Manual') }}</dd>
                    <dt>Document</dt>
                    <dd>
                        @if($voucher->source_type === \App\Models\Accounting\AccStatementUpload::SOURCE_TYPE && $voucher->source_doc_no && auth()->user()->hasPermission('admin.accounting.statement.list'))
                            <a href="{{ route('admin.accounting.statement-uploads.settlements.show', $voucher->source_id) }}" title="Open the settlement">{{ $voucher->source_doc_no }}</a>
                        @else
                            {{ $voucher->source_doc_no ?: '—' }}
                        @endif
                    </dd>
                    <dt>Job No</dt>
                    <dd>{{ $jobNo ?? '—' }}</dd>
                </dl>
            </div>
        </div>

        <table class="table table-bordered table-sm report-table">
            <thead class="table-light">
                <tr>
                    <th style="width:18%">Parent Code / Description</th>
                    <th style="width:12%">Code</th>
                    <th>Account</th>
                    <th>Party</th>
                    <th class="text-end" style="width:15%">Debit</th>
                    <th class="text-end" style="width:15%">Credit</th>
                </tr>
            </thead>
            <tbody>
                @foreach($voucher->lines as $line)
                    <tr>
                        <td>
                            @if($line->account->parent)
                                {{ $line->account->parent->code }} – {{ $line->account->parent->name }}
                            @endif
                        </td>
                        <td>{{ $line->account->code }}</td>
                        <td>{{ $line->account->name }}@if($line->narration)<br><small class="text-muted">{{ $line->narration }}</small>@endif</td>
                        <td>{{ $line->party_name }}</td>
                        <td class="text-end">{{ $line->debit > 0 ? number_format($line->debit, 2) : '' }}</td>
                        <td class="text-end">{{ $line->credit > 0 ? number_format($line->credit, 2) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="4" class="text-end">Total</td>
                    <td class="text-end">{{ number_format($voucher->lines->sum('debit'), 2) }}</td>
                    <td class="text-end">{{ number_format($voucher->lines->sum('credit'), 2) }}</td>
                </tr>
            </tfoot>
        </table>

        <p class="small"><b>Narration:</b> {{ $voucher->narration }}</p>

        <div class="row text-center small signatures">
            <div class="col"><div class="sign-line">Prepared by<br>{{ $voucher->creator?->name }}</div></div>
            <div class="col"><div class="sign-line">Checked by</div></div>
            <div class="col"><div class="sign-line">Approved by</div></div>
        </div>
    </div>
</div>

@include('shared.audit._info', ['record' => $voucher])
@endsection
