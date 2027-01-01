@extends('nas-freights.layouts.app')

@section('title', 'Transport Booking — ' . $booking->job_no)

@push('styles')
    <style>
        .info-label { font-size: .78rem; color: #6b7280; font-weight: 600; }
        .info-val { font-size: .83rem; font-weight: 500; overflow-wrap: anywhere; }
        .view-table th { background: #1a6b60; color: #fff; font-size: .75rem; padding: .35rem .5rem; white-space: nowrap; }
        .view-table td { font-size: .78rem; padding: .35rem .5rem; white-space: nowrap; vertical-align: middle; }
        .view-table .van-reason { white-space: normal; min-width: 140px; max-width: 240px; overflow-wrap: anywhere; }
        .view-table tfoot td { background: #e8f4f1; font-weight: 700; font-size: .8rem; }
    </style>
@endpush

@section('content')
    @php
        $canActOnVans = $canChangeVans || $canCorrectVans;
        $user = auth()->user();
        $money = fn ($value) => number_format((float) $value, 2);
        $date = fn ($value) => $value ? $value->format('d-M-Y') : '—';
        $statusClass = match ($booking->status) {
            'Approved' => 'bg-success',
            'Submitted' => 'bg-warning text-dark',
            'Rejected' => 'bg-danger',
            default => 'bg-secondary',
        };
        $details = [
            'Job No' => $booking->job_no,
            'Job Date' => $date($booking->job_date),
            'Delivery Date' => $date($booking->delivery_date),
            'Branch' => $booking->branch?->name,
            'Booking Prefix' => str_replace('_', ' ', (string) $booking->booking_prefix),
            'Sales Type' => $booking->sales_type,
            'Sales Person' => $booking->sales_person_name,
            'Customer' => $booking->customer_name,
            'LC No' => $booking->lc_no,
            'Invoice No' => $booking->invoice_no,
            'P/O Number' => $booking->po_number,
            'Cover Van No' => $booking->cover_van_no,
            'Delivery Address' => $booking->delivery_address,
            'Note' => $booking->note,
        ];
        $activeItems = $booking->items->reject->isBlocked();
        $summary = [
            'TDS Section' => $booking->tds_section ?: '—',
            'TDS (' . $money($booking->tds_percent) . '%)' => $money($booking->tds_amount),
            'VAT (' . $money($booking->vat_percent) . '%)' => $money($booking->vat_amount),
            'AIT (' . $money($booking->ait_percent) . '%)' => $money($booking->ait_amount),
        ];
    @endphp

    <div class="page-header">
        <h4><i class="fa fa-truck me-2 text-info"></i> Booking — {{ $booking->job_no }}
            <span class="badge {{ $statusClass }} fs-6">{{ strtoupper($booking->status ?: 'Draft') }}</span>
        </h4>
        <div class="d-flex gap-2">
            @if ($user->hasPermission('freight.booking.print'))
                <a href="{{ route('nas-freights.bookings.print', $booking->id) }}" target="_blank" rel="noopener"
                    class="btn btn-sm btn-outline-dark"><i class="fa fa-print me-1"></i> Print</a>
            @endif
            @if ($user->hasPermission('freight.booking.edit') && ! in_array($booking->status, ['Approved', 'Rejected']))
                <a href="{{ route('nas-freights.bookings.edit', $booking->id) }}" class="btn btn-sm btn-outline-primary">
                    <i class="fa fa-edit me-1"></i> Edit</a>
            @endif
            <a href="{{ route('nas-freights.bookings.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1"></i> Back</a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header" style="background:#0c2340;color:#fff;"><i class="fa fa-info-circle me-2"></i> Booking Details</div>
        <div class="card-body">
            <div class="row g-3">
                @foreach ($details as $label => $value)
                    <div class="col-6 col-md-3">
                        <div class="info-label">{{ $label }}</div>
                        <div class="info-val">{{ $value ?: '—' }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header" style="background:#0c2340;color:#fff;"><i class="fa fa-boxes me-2"></i> Product Details ({{ $booking->products->count() }})</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-striped mb-0 view-table">
                <thead>
                    <tr>
                        <th>SL</th>
                        <th>Goods Name</th>
                        <th class="text-end">Qty</th>
                        <th>Qty Unit</th>
                        <th class="text-end">Net Weight</th>
                        <th>Weight Unit</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($booking->products as $i => $product)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $product->goods_name ?: '—' }}</td>
                            <td class="text-end">{{ $money($product->qty) }}</td>
                            <td>{{ $product->qty_unit ?: '—' }}</td>
                            <td class="text-end">{{ $money($product->net_weight) }}</td>
                            <td>{{ $product->weight_unit ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">No products on this booking.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header" style="background:#0c2340;color:#fff;"><i class="fa fa-truck me-2"></i> Cover Van Details ({{ $booking->items->count() }})</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-striped mb-0 view-table">
                <thead>
                    <tr>
                        <th>SL</th>
                        <th>Cover Van No</th>
                        <th>Status</th>
                        <th>Bills</th>
                        @if ($canActOnVans)
                            <th>Action</th>
                        @endif
                        <th>Challan No</th>
                        <th>Capacity</th>
                        <th>Supplier</th>
                        <th class="text-end">Supplier Rate</th>
                        <th class="text-end">Customer Rate</th>
                        <th class="text-end">Demrr. Days</th>
                        <th class="text-end">Cus. Demurrage Charge</th>
                        <th class="text-end">Sup. Demurrage Charge</th>
                        <th class="text-end">Amount</th>
                        <th>Location From</th>
                        <th>Location To</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($booking->items as $i => $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $item->cover_van_no ?: '—' }}</td>
                            <td>
                                @if ($item->isBlocked())
                                    <span class="badge {{ $item->currentStatus()->value === 'Refunded' ? 'bg-secondary' : 'bg-danger' }}">{{ strtoupper($item->currentStatus()->value) }}</span>
                                    <div class="van-reason">{{ $item->status_reason }}</div>
                                @else
                                    <span class="badge bg-success">ACTIVE</span>
                                @endif
                            </td>
                            <td>
                                @forelse ($billGroups[$item->id] ?? [] as $group)
                                    <div>{{ $group['label'] }}:
                                        @foreach ($group['bills'] as $bill)
                                            @if ($bill['url'])
                                                <a href="{{ $bill['url'] }}" target="_blank" rel="noopener"
                                                    aria-label="{{ $group['label'] }} {{ $bill['number'] }}, opens in a new tab">{{ $bill['number'] }}</a>{{ $loop->last ? '' : ',' }}
                                            @else
                                                {{ $bill['number'] }}{{ $loop->last ? '' : ',' }}
                                            @endif
                                        @endforeach
                                    </div>
                                @empty
                                    —
                                @endforelse
                            </td>
                            @if ($canActOnVans)
                                <td>
                                    @if ($item->isBlocked())
                                        @if ($canChangeVans)
                                        <button type="button" class="btn btn-sm btn-outline-success btn-van-restore"
                                            data-url="{{ route('nas-freights.bookings.items.status', [$booking->id, $item->id]) }}"
                                            data-van="{{ $item->cover_van_no ?: '—' }}"
                                            aria-label="Restore cover van {{ $item->cover_van_no }}">Restore</button>
                                        @endif
                                    @elseif ($billNumbers[$item->id] ?? [])
                                        @if ($canCorrectVans)
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-van-correct"
                                                data-url="{{ route('nas-freights.bookings.items.correct', [$booking->id, $item->id]) }}"
                                                data-van="{{ $item->cover_van_no ?: '—' }}"
                                                data-bills="{{ implode(', ', $billNumbers[$item->id]) }}"
                                                data-customer-rate="{{ (float) $item->customer_rate }}"
                                                data-supplier-rate="{{ (float) $item->supplier_rate }}"
                                                data-days="{{ (int) $item->demurrage_days }}"
                                                data-cus-demurrage="{{ (float) $item->cus_demurrage_charge }}"
                                                data-sup-demurrage="{{ (float) $item->sup_demurrage_charge }}"
                                                data-challan="{{ $item->challan_no }}"
                                                data-supplier-lock="{{ implode(', ', $confirmedSupplierBills[$item->id] ?? []) }}"
                                                aria-label="Correct cover van {{ $item->cover_van_no }}">Correct</button>
                                        @endif
                                    @elseif ($canChangeVans)
                                        <div class="d-flex gap-2">
                                            <button type="button" class="btn btn-sm btn-outline-danger btn-van-block" data-status="Rejected"
                                                data-url="{{ route('nas-freights.bookings.items.status', [$booking->id, $item->id]) }}"
                                                data-van="{{ $item->cover_van_no ?: '—' }}" data-supplier="{{ $item->supplier_name ?: '—' }}"
                                                data-amount="{{ $money($item->amount) }}"
                                                aria-label="Reject cover van {{ $item->cover_van_no }}">Reject</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary btn-van-block" data-status="Refunded"
                                                data-url="{{ route('nas-freights.bookings.items.status', [$booking->id, $item->id]) }}"
                                                data-van="{{ $item->cover_van_no ?: '—' }}" data-supplier="{{ $item->supplier_name ?: '—' }}"
                                                data-amount="{{ $money($item->amount) }}"
                                                aria-label="Refund cover van {{ $item->cover_van_no }}">Refund</button>
                                        </div>
                                    @endif
                                </td>
                            @endif
                            <td>{{ $item->challan_no ?: '—' }}</td>
                            <td>{{ $item->capacity ?: '—' }}</td>
                            <td>{{ $item->supplier_name ?: '—' }}</td>
                            <td class="text-end">{{ $money($item->supplier_rate) }}</td>
                            <td class="text-end">{{ $money($item->customer_rate) }}</td>
                            <td class="text-end">{{ (float) $item->demurrage_days }}</td>
                            <td class="text-end">{{ $money($item->cus_demurrage_charge) }}</td>
                            <td class="text-end">{{ $money($item->sup_demurrage_charge) }}</td>
                            <td class="text-end">@if ($item->isBlocked())<del>{{ $money($item->amount) }}</del>@else{{ $money($item->amount) }}@endif</td>
                            <td>{{ $item->location_from ?: '—' }}</td>
                            <td>{{ $item->location_to ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canActOnVans ? 16 : 15 }}" class="text-muted">No cover vans on this booking.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="{{ $canActOnVans ? 8 : 7 }}" class="text-end">Total</td>
                        <td class="text-end">{{ $money($activeItems->sum('supplier_rate')) }}</td>
                        <td class="text-end">{{ $money($activeItems->sum('customer_rate')) }}</td>
                        <td></td>
                        <td class="text-end">{{ $money($activeItems->sum('cus_demurrage_charge')) }}</td>
                        <td class="text-end">{{ $money($activeItems->sum('sup_demurrage_charge')) }}</td>
                        <td class="text-end">{{ $money($activeItems->sum('amount')) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header" style="background:#0c2340;color:#fff;"><i class="fa fa-calculator me-2"></i> Financial Summary</div>
        <div class="card-body">
            <table class="table table-sm mb-0 ms-auto" style="max-width:420px">
                @foreach ($summary as $label => $value)
                    <tr>
                        <td class="info-label">{{ $label }}</td>
                        <td class="info-val text-end">{{ $value }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td class="fw-bold">Total Amount</td>
                    <td class="fw-bold text-end">{{ $money($booking->total_amount) }}</td>
                </tr>
            </table>
        </div>
    </div>

    @include('shared.audit._info', ['record' => $booking])

    @if ($canCorrectVans)
        @include('nas-freights.bookings._van-correct-modal')
    @endif
    @if ($canChangeVans)
        @include('nas-freights.bookings._van-status-modal')
    @endif
@endsection
