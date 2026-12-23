<div class="col-md-4">
    <label class="form-label" for="partySelect">Customer Name <span class="text-danger">*</span></label>
    <input type="hidden" name="party_type" value="Customer">
    <select id="partySelect" name="party_id" class="form-select form-select-sm @error('party_id') is-invalid @enderror" style="width:100%"
            data-placeholder="Type a customer name, e.g. Acme">
        @if($partyId)
            <option value="{{ $partyId }}" selected>{{ $partyName }}</option>
        @endif
    </select>
    <div class="small mt-1 d-none" id="advanceChip">
        <i class="fa fa-wallet text-primary me-1" aria-hidden="true"></i>Advance balance
        <strong class="ms-1" id="advanceBalanceText">0.00</strong>
    </div>
</div>
