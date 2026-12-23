@extends('nas-freights.layouts.app')

@section('title', $direction->title().' '.$receipt->receipt_no)

@section('content')
@php
    $billRelation = $direction->allocationBillRelation();
    $bookingRelation = $direction->allocationBookingRelation();
    $bookingNo = $direction->bookingNoColumn();
    $extraColumns = collect(['ait_amount' => 'AIT', 'vat_amount' => 'VAT', 'settled_amount' => 'Settled', 'excess_amount' => 'Excess'])
        ->filter(fn ($label, $column) => (float) $billRows->sum($column) > 0);
@endphp

<div class="page-header">
    <h4><i class="fa fa-receipt me-2 text-primary"></i>{{ $direction->title() }} <small class="text-muted ms-1">{{ $receipt->receipt_no }}</small></h4>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route($direction->routeName('index')) }}" class="btn btn-sm btn-outline-secondary"><i class="fa fa-arrow-left me-1"></i> Back</a>
        @if(auth()->user()->hasPermission($direction->permission('print')))
            <a href="{{ route($direction->routeName('print'), $receipt->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-dark"><i class="fa fa-print me-1"></i> Print</a>
        @endif
        @if($canEdit)
            <a href="{{ route($direction->routeName('edit'), $receipt->id) }}" class="btn btn-sm btn-primary"><i class="fa fa-edit me-1"></i> Edit</a>
        @endif
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <dl class="row mb-0 small">
            <dt class="col-sm-2">Date</dt><dd class="col-sm-4">{{ $receipt->receipt_date->format('d M Y') }}</dd>
            <dt class="col-sm-2">Receipt For</dt><dd class="col-sm-4">{{ $receipt->receipt_type }}</dd>
            <dt class="col-sm-2">{{ $receipt->party_type }}</dt><dd class="col-sm-4">{{ $receipt->party_name }}</dd>
            <dt class="col-sm-2">Total Collected</dt>
            <dd class="col-sm-4 fw-bold">{{ $receipt->currency }} {{ number_format((float) $receipt->total_amount, 2) }}</dd>
            @if($receipt->currency !== 'BDT')
                <dt class="col-sm-2">Rate in BDT</dt><dd class="col-sm-4">{{ (float) $receipt->exchange_rate }}</dd>
                <dt class="col-sm-2">Total in BDT</dt><dd class="col-sm-4">{{ number_format($receipt->totalBdt(), 2) }}</dd>
            @endif
            <dt class="col-sm-2">In Words</dt><dd class="col-sm-10">{{ $amountInWords }}</dd>
            @if($receipt->description)
                <dt class="col-sm-2">Description</dt><dd class="col-sm-10">{{ $receipt->description }}</dd>
            @endif
        </dl>
    </div>
</div>

@if($billRows->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header fw-bold">Collected Against Bills</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Bill No</th><th>Booking/Job No</th><th class="text-end">Bill Amount</th><th class="text-end">Collected</th>
                            @foreach($extraColumns as $label)<th class="text-end">{{ $label }}</th>@endforeach
                            <th class="text-end">Balance Now</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($billRows as $row)
                            @php $bill = $row->{$billRelation}; @endphp
                            <tr>
                                <td>{{ $bill->bill_no.$bill->bill_prefix_ref }}</td>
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
                            <td>{{ $row->{$bookingRelation}?->{$bookingNo} ?? 'General advance (no job)' }}</td>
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
                    @forelse($receipt->items as $item)
                        <tr>
                            <td>{{ $item->payment_type }}</td>
                            <td>{{ $item->bank ? $item->bank->account_name.' — '.$item->bank->account_number : '—' }}</td>
                            <td>{{ $item->cheque_card_holder ?: '—' }}</td>
                            <td>{{ $item->cheque_card_no ?: '—' }}</td>
                            <td>{{ $item->cheque_date?->format('d M Y') ?? '—' }}</td>
                            <td class="text-end">{{ number_format((float) $item->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted">No money received on this receipt.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
