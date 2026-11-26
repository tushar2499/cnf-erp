{{--
    Says which posted entries the ledger period leaves out. Pass $outside, $allEntriesUrl, $from, $to, $hasRows and
    $allAccounts (no account chosen).
--}}
@php
    $day = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('d-m-Y');
    $span = fn (array $side) => $side['first'] === $side['last'] ? $day($side['first']) : $day($side['first']).' to '.$day($side['last']);
    // Entries are missing from view, not just carried in the opening balance.
    $warn = ! $hasRows || $outside['after']['count'] > 0;
@endphp
<div class="alert {{ $warn ? 'alert-warning' : 'alert-info py-2 small' }} no-print d-flex flex-wrap align-items-center gap-3" role="status">
    <i class="fa {{ $warn ? 'fa-triangle-exclamation' : 'fa-circle-info' }}" aria-hidden="true"></i>
    <div class="flex-grow-1">
        @if($outside['before']['count'])
            <div>
                <b>Before {{ $day($from) }}:</b>
                {{ $outside['before']['count'] }} {{ \Illuminate\Support\Str::plural('entry', $outside['before']['count']) }}
                dated {{ $span($outside['before']) }}, {{ $allAccounts ? 'not listed' : 'included in the opening balance only' }}.
            </div>
        @endif
        @if($outside['after']['count'])
            <div>
                <b>After {{ $day($to) }}:</b>
                {{ $outside['after']['count'] }} {{ \Illuminate\Support\Str::plural('entry', $outside['after']['count']) }}
                dated {{ $span($outside['after']) }}, not listed and not in any balance.
            </div>
        @endif
    </div>
    <a href="{{ $allEntriesUrl }}" class="btn btn-sm btn-outline-dark">Show all entries</a>
</div>
