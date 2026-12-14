@extends('nas-freights.layouts.app')

@section('title', 'Payment Order — ' . $supplierBill->pay_order_no)

@push('styles')
<style>
.info-label { font-size:.78rem; color:#6b7280; font-weight:600; }
.info-val   { font-size:.83rem; font-weight:500; }
#itemsTable th { background:#1a6b60; color:#fff; font-size:.75rem; padding:.35rem .4rem; vertical-align:middle; }
#itemsTable td { font-size:.78rem; padding:.35rem .4rem; white-space:nowrap; vertical-align:middle; font-variant-numeric:tabular-nums; }
#itemsTable td.wrap { white-space:normal; min-width:8rem; }
#itemsTable tfoot td { background:#e8f4f1; font-weight:700; font-size:.8rem; }
</style>
@endpush

@section('content')
<div class="page-header">
    <h4><i class="fa fa-file-invoice me-2 text-info"></i> Payment Order — {{ $supplierBill->pay_order_no }}</h4>
    <a href="{{ route('nas-freights.supplier-bills.index') }}" class="btn btn-sm btn-outline-secondary">
        <i class="fa fa-arrow-left me-1"></i> Back
    </a>
</div>

<div class="card mb-3">
    <div class="card-header" style="background:#0c2340;color:#fff;">
        <i class="fa fa-info-circle me-2"></i> Payment Order Details
    </div>
    <div class="card-body">
        <div class="row g-3">
            {{-- Row 1: identification --}}
            <div class="col-md-3">
                <div class="info-label">Pay Order No</div>
                <div class="info-val">{{ $supplierBill->pay_order_no }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">Invoice No</div>
                <div class="info-val">{{ $supplierBill->invoice_no ?: '—' }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">Bill Date</div>
                <div class="info-val">{{ $supplierBill->bill_date?->format('d-M-Y') }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">From — To Date</div>
                <div class="info-val">{{ $supplierBill->from_date?->format('d-M-Y') }} &mdash; {{ $supplierBill->to_date?->format('d-M-Y') }}</div>
            </div>
            {{-- Row 2: parties --}}
            <div class="col-md-3">
                <div class="info-label">Supplier</div>
                <div class="info-val">{{ $supplierBill->supplier_name ?: '—' }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">Bill By</div>
                <div class="info-val">{{ $supplierBill->bill_by ?: '—' }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">Total Amount</div>
                <div class="info-val fw-bold text-success fs-6">{{ number_format($supplierBill->total_amount, 2) }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">Status</div>
                <div class="info-val">
                    @if($supplierBill->status === 'Approved')
                        <span class="badge bg-success">APPROVED</span>
                    @elseif($supplierBill->status === 'Submitted')
                        <span class="badge bg-warning text-dark">SUBMITTED</span>
                    @else
                        <span class="badge bg-secondary">DRAFT</span>
                    @endif
                </div>
            </div>
            {{-- Row 3: payment tracking --}}
            <div class="col-md-3">
                <div class="info-label">Payment Date</div>
                <div class="info-val">{{ $supplierBill->payment_date?->format('d-M-Y') ?: '—' }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">Money Receipt No</div>
                <div class="info-val">{{ $supplierBill->money_receipt_no ?: '—' }}</div>
            </div>
            <div class="col-md-3">
                <div class="info-label">Money Receipt Date</div>
                <div class="info-val">{{ $supplierBill->money_receipt_date?->format('d-M-Y') ?: '—' }}</div>
            </div>
            @if($supplierBill->note)
            <div class="col-md-3">
                <div class="info-label">Note</div>
                <div class="info-val">{{ $supplierBill->note }}</div>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header" style="background:#0c2340;color:#fff;">
        <i class="fa fa-list me-2"></i> Supplier Payment Order ({{ $paymentOrderRows->count() }})
    </div>
    <div class="card-body p-0">
        <div style="overflow-x:auto">
            <table class="table table-bordered table-hover table-striped mb-0" id="itemsTable">
                <thead>
                    <tr>
                        <th class="text-center">SL</th>
                        <th>Supplier Name</th>
                        <th>Payment Order No</th>
                        <th>Job No</th>
                        <th class="text-center">Delivery Date</th>
                        <th>Cover Van No</th>
                        <th>Location</th>
                        <th class="text-center">NOD</th>
                        <th class="text-end">Rate</th>
                        <th class="text-center">Dem. Days</th>
                        <th class="text-end">Dem. Amount</th>
                        <th class="text-end">Total Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($paymentOrderRows as $i => $row)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td class="wrap">{{ $row->supplier_name ?: '—' }}</td>
                        <td>{{ $row->pay_order_no }}</td>
                        <td>{{ $row->job_no ?? '—' }}</td>
                        <td class="text-center">{{ $row->delivery_date ? \Carbon\Carbon::parse($row->delivery_date)->format('d M Y') : '—' }}</td>
                        <td>{{ $row->cover_van_no ?? '—' }}</td>
                        <td class="wrap">{{ $row->location ?? '—' }}</td>
                        <td class="text-center">{{ number_format($row->nod, 2) }}</td>
                        <td class="text-end">{{ number_format($row->rate, 2) }}</td>
                        <td class="text-center">{{ number_format((float) ($row->demurrage_days ?? 0), 2) }}</td>
                        <td class="text-end">{{ number_format((float) ($row->demurrage_amount ?? 0), 2) }}</td>
                        <td class="text-end fw-bold">{{ number_format($row->total_amount, 2) }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="7" class="text-end">Total</td>
                        <td class="text-center">{{ number_format($paymentOrderRows->sum('nod'), 2) }}</td>
                        <td class="text-end">{{ number_format($paymentOrderRows->sum('rate'), 2) }}</td>
                        <td class="text-center">{{ $paymentOrderRows->sum('demurrage_days') }}</td>
                        <td class="text-end">{{ number_format($paymentOrderRows->sum('demurrage_amount'), 2) }}</td>
                        <td class="text-end text-success">{{ number_format($paymentOrderRows->sum('total_amount'), 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

@include('shared.audit._info', ['record' => $supplierBill])
@endsection
