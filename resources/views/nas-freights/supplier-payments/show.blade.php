@extends('nas-freights.layouts.app')

@section('title', 'Supplier Payment'.' '.$payment->payment_no)

@section('content')
@php
    $extraColumns = collect(['ait_amount' => 'AIT', 'vat_amount' => 'VAT', 'settled_amount' => 'Settled', 'excess_amount' => 'Excess'])
        ->filter(fn ($label, $column) => (float) $billRows->sum($column) > 0);
@endphp

<div class="page-header">
    <h4><i class="fa fa-hand-holding-usd me-2 text-primary"></i>Supplier Payment <small class="text-muted ms-1">{{ $payment->payment_no }}</small></h4>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('nas-freights.supplier-payments.index') }}" class="btn btn-sm btn-outline-secondary"><i class="fa fa-arrow-left me-1"></i> Back</a>
        @if(auth()->user()->hasPermission('freight.supplier-payment.print'))
            <a href="{{ route('nas-freights.supplier-payments.print', $payment->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark"><i class="fa fa-print me-1"></i> Print</a>
        @endif
        @if($canEdit)
            <a href="{{ route('nas-freights.supplier-payments.edit', $payment->id) }}" class="btn btn-sm btn-primary"><i class="fa fa-edit me-1"></i> Edit</a>
        @endif
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <dl class="row mb-0 small">
            <dt class="col-sm-2">Date</dt><dd class="col-sm-4">{{ $payment->payment_date->format('d M Y') }}</dd>
            <dt class="col-sm-2">Payment For</dt><dd class="col-sm-4">{{ $payment->payment_for }}</dd>
            <dt class="col-sm-2">Hard Copy No</dt><dd class="col-sm-4">{{ $payment->hard_copy_no ?: '—' }}</dd>
            <dt class="col-sm-2">Supplier MR No</dt><dd class="col-sm-4">{{ $payment->supplier_mr_no ?: '—' }}</dd>
            <dt class="col-sm-2">Supplier MR Date</dt><dd class="col-sm-4">{{ $payment->supplier_mr_date?->format('d M Y') ?? '—' }}</dd>
            <dt class="col-sm-2">Supplier</dt><dd class="col-sm-4">{{ $payment->supplier_name }}</dd>
            <dt class="col-sm-2">Total Paid</dt>
            <dd class="col-sm-4 fw-bold">BDT {{ number_format((float) $payment->amount_paid, 2) }}</dd>
            <dt class="col-sm-2">In Words</dt><dd class="col-sm-10">{{ $amountInWords }}</dd>
            @if($payment->note)
                <dt class="col-sm-2">Description</dt><dd class="col-sm-10">{{ $payment->note }}</dd>
            @endif
        </dl>
    </div>
</div>

@if($billRows->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header fw-bold">Paid Against Bills</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Pay Order No</th><th>Booking/Job No</th><th class="text-end">Bill Amount</th><th class="text-end">Paid</th>
                            @foreach($extraColumns as $label)<th class="text-end">{{ $label }}</th>@endforeach
                            <th class="text-end">Balance Now</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($billRows as $row)
                            @php $bill = $row->bill; @endphp
                            <tr>
                                <td>{{ $bill->pay_order_no }}</td>
                                <td>{{ $bill->jobRefNo() ?? '—' }}</td>
                                <td class="text-end">{{ number_format($bill->collectableAmount(), 2) }}</td>
                                <td class="text-end fw-semibold">{{ number_format((float) $row->amount, 2) }}</td>
                                @foreach($extraColumns as $column => $label)<td class="text-end">{{ number_format((float) $row->{$column}, 2) }}</td>@endforeach
                                <td class="text-end">{{ number_format($bill->balance, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@elseif($advanceRows->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header fw-bold">Advance Allocation</div>
        <div class="card-body p-0">
            <table class="table table-bordered table-sm mb-0">
                <thead class="table-light"><tr><th>Booking/Job No</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    @foreach($advanceRows as $row)
                        <tr>
                            <td>{{ $row->booking?->job_no ?? 'General advance (no job)' }}</td>
                            <td class="text-end">{{ number_format((float) $row->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header fw-bold">Payment Details</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-0">
                <thead class="table-light">
                    <tr><th>Type</th><th>Bank</th><th>Cheque/Card Holder</th><th>Cheque/Card No</th><th>Cheque Date</th><th class="text-end">Amount</th></tr>
                </thead>
                <tbody>
                    @forelse($payment->items as $item)
                        <tr>
                            <td>{{ $item->payment_type }}</td>
                            <td>{{ $item->bank ? $item->bank->account_name.' — '.$item->bank->account_no : '—' }}</td>
                            <td>{{ $item->cheque_card_holder ?: '—' }}</td>
                            <td>{{ $item->cheque_card_no ?: '—' }}</td>
                            <td>{{ $item->cheque_date?->format('d M Y') ?? '—' }}</td>
                            <td class="text-end">{{ number_format((float) $item->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted">No money paid on this payment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
