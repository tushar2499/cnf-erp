{{--
    The sides of a voucher as the voucher shows them: Dr or Cr, the chart head (code and name), ">>", then the ledger
    (code and name) on its own line. Pass $sides: a list of arrays with debit, credit, head_code, head, code and name.
    Put it in a cell of class side-cell.
--}}
@foreach($sides as $side)
    @php($isDebit = $side['debit'] > 0)
    <div class="side-entry">
        @if($side['head'])
            <div class="side-head"><span class="side-mark" title="{{ $isDebit ? 'Debit' : 'Credit' }}">{{ $isDebit ? 'Dr' : 'Cr' }}</span>{{ $side['head_code'] ? $side['head_code'].' – ' : '' }}{{ $side['head'] }}</div>
            <div class="side-arrow" aria-hidden="true">&gt;&gt;</div>
            <div class="side-ledger">{{ $side['code'] }} – {{ $side['name'] }}</div>
        @else
            <div class="side-ledger"><span class="side-mark" title="{{ $isDebit ? 'Debit' : 'Credit' }}">{{ $isDebit ? 'Dr' : 'Cr' }}</span>{{ $side['code'] }} – {{ $side['name'] }}</div>
        @endif
    </div>
@endforeach
