{{-- What is paid on the bill, and the payments that paid it. --}}
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2" style="background:#0c2340;color:#fff;">
        <span><i class="fa fa-hand-holding-usd me-2"></i> Payments</span>
        <span>Paid {{ number_format($supplierBill->coveredAmount(), 2) }} &middot; Balance {{ number_format($supplierBill->balance, 2) }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-0">
                <thead class="table-light">
                    <tr><th>Payment No</th><th>Payment Date</th><th>Supplier MR No</th><th>Supplier MR Date</th><th class="text-end">Paid on this bill</th></tr>
                </thead>
                <tbody>
                    @forelse ($supplierBill->allocations as $row)
                        <tr>
                            <td>
                                @if (auth()->user()->hasPermission('freight.supplier-payment.view'))
                                    <a href="{{ route('nas-freights.supplier-payments.show', $row->payment_id) }}">{{ $row->payment->payment_no }}</a>
                                @else
                                    {{ $row->payment->payment_no }}
                                @endif
                            </td>
                            <td>{{ $row->payment->payment_date?->format('d-M-Y') }}</td>
                            <td>{{ $row->payment->supplier_mr_no ?: '—' }}</td>
                            <td>{{ $row->payment->supplier_mr_date?->format('d-M-Y') ?? '—' }}</td>
                            <td class="text-end">{{ number_format((float) $row->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">No payment yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
