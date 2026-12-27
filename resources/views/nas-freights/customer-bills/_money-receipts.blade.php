{{-- Money receipt numbers of one bill, for the bill list and the bill view page. --}}
@forelse ($bill->moneyReceipts() as $receipt)
    <div class="text-nowrap">{{ $receipt->receipt_no }}</div>
@empty
    —
@endforelse
