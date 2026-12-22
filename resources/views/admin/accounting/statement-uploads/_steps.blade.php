{{--
    The four steps of a statement: park the file, pick ledgers, check a batch, settle it. Pass $current (1 to 4).
--}}
@once
    @push('styles')
    <style>
    .statement-steps { display: flex; flex-wrap: wrap; gap: .5rem 1.5rem; list-style: none; margin: 0 0 1rem; padding: 0; }
    .statement-steps li { display: flex; align-items: center; gap: .45rem; color: #6c757d; font-size: .85rem; }
    .statement-steps .step-number { display: inline-grid; place-items: center; width: 1.6rem; height: 1.6rem; border: 1px solid #adb5bd; border-radius: 50%; font-variant-numeric: tabular-nums; }
    .statement-steps li[aria-current="step"] { color: #0f5132; font-weight: 700; }
    .statement-steps li[aria-current="step"] .step-number { background: #198754; border-color: #198754; color: #fff; }
    .statement-steps li.is-done .step-number { border-color: #198754; color: #198754; }
    </style>
    @endpush
@endonce

<ol class="statement-steps" aria-label="Statement steps">
    @foreach(['Park file', 'Pick ledgers', 'Check batch', 'Settle'] as $index => $label)
        <li data-step="{{ $index + 1 }}" @class(['is-done' => $index + 1 < $current]) @if($index + 1 === $current) aria-current="step" @endif>
            <span class="step-number">@if($index + 1 < $current)<i class="fa fa-check" aria-hidden="true"></i>@else{{ $index + 1 }}@endif</span>
            {{ $label }}
        </li>
    @endforeach
</ol>
