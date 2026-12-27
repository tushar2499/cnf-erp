{{-- Payment numbers of one supplier bill, for the bill list. --}}
@forelse ($bill->payments() as $payment)
    <div class="text-nowrap">
        @if (auth()->user()->hasPermission('freight.supplier-payment.view'))
            <a href="{{ route('nas-freights.supplier-payments.show', $payment->id) }}">{{ $payment->payment_no }}</a>
        @else
            {{ $payment->payment_no }}
        @endif
    </div>
@empty
    —
@endforelse
