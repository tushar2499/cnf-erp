{{-- The LC / TT / CAD / PI / PO row and the HS code row that the form script copies. --}}
<template id="paymentRefTemplate">
    <div class="input-group payment-ref-item">
        <select class="form-select fb-input fb-choice payment-ref-type">
            <option value="">Select type</option>
            @foreach ($paymentRefTypes as $type)
                <option value="{{ $type }}">{{ $type }}</option>
            @endforeach
        </select>
        <input type="text" class="form-control fb-input payment-ref-no" maxlength="255" placeholder="e.g. 222826013879">
        <button type="button" class="btn py-0 px-2 payment-ref-action"></button>
    </div>
</template>

<template id="hsCodeTemplate">
    <div class="input-group hs-code-item">
        <input type="text" name="hs_codes[]" class="form-control fb-input hs-code-input" maxlength="50" placeholder="e.g. 6109.10">
        <button type="button" class="btn py-0 px-2 hs-code-action"></button>
    </div>
</template>
