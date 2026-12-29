{{--
    One Party Document card: Party Invoice, Export B/L, HAWB/HBL, EXP and S.B., each with a No and a Date.
    $index: position in the posted array (0, 1, 2, or __INDEX__ in the template)
    $number: the number shown in the title
    $partyDocument: part => ['no' => ..., 'date' => 'Y-m-d'] (empty array for a blank card)
--}}
@php
    $invalid = fn (string $part, string $field) => $errors->has('party_documents.' . $index . '.' . $part . '.' . $field) ? 'is-invalid' : '';
    $invoiceNoKey = 'party_documents.' . $index . '.party_invoice.no';
    $invoiceNoError = $errors->first($invoiceNoKey);
    $cardMessages = collect($errors->get('party_documents.' . $index . '.*'))->except($invoiceNoKey)->flatten()->unique()->all();
@endphp
<div class="pd-card" data-party-document role="group" aria-label="Party Document {{ $number }}">
    <div class="pd-card-head">
        <span class="pd-title">Party Document <span class="pd-number">{{ $number }}</span></span>
        <button type="button" class="btn btn-outline-danger fb-mini-btn pd-remove remove-party-document"
            title="Remove this Party Document" aria-label="Remove Party Document {{ $number }}">
            <i class="fa fa-times me-1"></i> Remove
        </button>
    </div>

    <div class="pd-grid" aria-hidden="true">
        <span></span>
        <span class="fb-label">No</span>
        <span class="fb-label">Date</span>
    </div>

    <div class="pd-grid">
        <label class="pd-row-label" for="pd{{ $index }}PartyInvoiceNo">Party Invoice</label>
        <input type="text" id="pd{{ $index }}PartyInvoiceNo" data-part="party_invoice" data-field="no"
            name="party_documents[{{ $index }}][party_invoice][no]"
            class="form-control fb-input {{ $invalid('party_invoice', 'no') }}" maxlength="255"
            value="{{ $partyDocument['party_invoice']['no'] ?? '' }}" placeholder="e.g. PI-2024-0001"
            @if ($invoiceNoError) aria-invalid="true" aria-describedby="pd{{ $index }}PartyInvoiceNoError" @endif>
        <input type="date" id="pd{{ $index }}PartyInvoiceDate" data-part="party_invoice" data-field="date"
            name="party_documents[{{ $index }}][party_invoice][date]"
            class="form-control fb-input {{ $invalid('party_invoice', 'date') }}"
            value="{{ $partyDocument['party_invoice']['date'] ?? '' }}"
            aria-label="Party Invoice Date, Party Document {{ $number }}">
        @if ($invoiceNoError)
            <div class="invalid-feedback d-block pd-error" id="pd{{ $index }}PartyInvoiceNoError">{{ $invoiceNoError }}</div>
        @endif
    </div>

    <div class="pd-grid">
        <label class="pd-row-label" for="pd{{ $index }}ExportBlNo">Export B/L</label>
        <input type="text" id="pd{{ $index }}ExportBlNo" data-part="export_bl" data-field="no"
            name="party_documents[{{ $index }}][export_bl][no]"
            class="form-control fb-input {{ $invalid('export_bl', 'no') }}" maxlength="255"
            value="{{ $partyDocument['export_bl']['no'] ?? '' }}" placeholder="e.g. EXP024W-0001">
        <input type="date" id="pd{{ $index }}ExportBlDate" data-part="export_bl" data-field="date"
            name="party_documents[{{ $index }}][export_bl][date]"
            class="form-control fb-input {{ $invalid('export_bl', 'date') }}"
            value="{{ $partyDocument['export_bl']['date'] ?? '' }}"
            aria-label="Export B/L Date, Party Document {{ $number }}">
    </div>

    <div class="pd-grid">
        <label class="pd-row-label" for="pd{{ $index }}HawbHblNo">HAWB/HBL</label>
        <input type="text" id="pd{{ $index }}HawbHblNo" data-part="hawb_hbl" data-field="no"
            name="party_documents[{{ $index }}][hawb_hbl][no]"
            class="form-control fb-input {{ $invalid('hawb_hbl', 'no') }}" maxlength="255"
            value="{{ $partyDocument['hawb_hbl']['no'] ?? '' }}" placeholder="e.g. HBL-2024-0001">
        <input type="date" id="pd{{ $index }}HawbHblDate" data-part="hawb_hbl" data-field="date"
            name="party_documents[{{ $index }}][hawb_hbl][date]"
            class="form-control fb-input {{ $invalid('hawb_hbl', 'date') }}"
            value="{{ $partyDocument['hawb_hbl']['date'] ?? '' }}"
            aria-label="HAWB/HBL Date, Party Document {{ $number }}">
    </div>

    <div class="pd-grid">
        <label class="pd-row-label" for="pd{{ $index }}ExpNo">EXP</label>
        <input type="text" id="pd{{ $index }}ExpNo" data-part="exp" data-field="no"
            name="party_documents[{{ $index }}][exp][no]"
            class="form-control fb-input {{ $invalid('exp', 'no') }}" maxlength="255"
            value="{{ $partyDocument['exp']['no'] ?? '' }}" placeholder="e.g. EXP-2024-0001">
        <input type="date" id="pd{{ $index }}ExpDate" data-part="exp" data-field="date"
            name="party_documents[{{ $index }}][exp][date]"
            class="form-control fb-input {{ $invalid('exp', 'date') }}"
            value="{{ $partyDocument['exp']['date'] ?? '' }}"
            aria-label="EXP Date, Party Document {{ $number }}">
    </div>

    <div class="pd-grid">
        <label class="pd-row-label" for="pd{{ $index }}ShippingBillNo">S.B.</label>
        <input type="text" id="pd{{ $index }}ShippingBillNo" data-part="shipping_bill" data-field="no"
            name="party_documents[{{ $index }}][shipping_bill][no]"
            class="form-control fb-input {{ $invalid('shipping_bill', 'no') }}" maxlength="255"
            value="{{ $partyDocument['shipping_bill']['no'] ?? '' }}" placeholder="e.g. SB-2024-0001">
        <input type="date" id="pd{{ $index }}ShippingBillDate" data-part="shipping_bill" data-field="date"
            name="party_documents[{{ $index }}][shipping_bill][date]"
            class="form-control fb-input {{ $invalid('shipping_bill', 'date') }}"
            value="{{ $partyDocument['shipping_bill']['date'] ?? '' }}"
            aria-label="S.B. Date, Party Document {{ $number }}">
    </div>

    @foreach ($cardMessages as $message)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @endforeach
</div>
