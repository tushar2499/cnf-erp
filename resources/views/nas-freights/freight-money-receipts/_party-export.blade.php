<div class="col-md-4">
    <span class="form-label d-block" id="partyTypeLabel">Party Type <span class="text-danger">*</span></span>
    <div class="btn-group w-100" role="group" aria-labelledby="partyTypeLabel">
        <input type="radio" class="btn-check" name="party_type" id="partyTypeCustomer" value="Customer" autocomplete="off" @checked($partyType === 'Customer')>
        <label class="btn btn-sm btn-outline-primary" for="partyTypeCustomer">Customer</label>
        <input type="radio" class="btn-check" name="party_type" id="partyTypeAgent" value="Overseas Agent" autocomplete="off" @checked($partyType === 'Overseas Agent')>
        <label class="btn btn-sm btn-outline-primary" for="partyTypeAgent">Overseas Agent</label>
    </div>
</div>

<div class="col-md-4">
    <label class="form-label" for="partySelect">Party Name <span class="text-danger">*</span></label>
    <select id="partySelect" name="party_id" class="form-select form-select-sm @error('party_id') is-invalid @enderror" style="width:100%"
            data-placeholder="Type a party name, e.g. Acme">
        @if($partyId)
            <option value="{{ $partyId }}" selected>{{ $partyName }}</option>
        @endif
    </select>
    <div class="small mt-1 d-none" id="advanceChip">
        <i class="fa fa-wallet text-primary me-1" aria-hidden="true"></i>Advance balance
        <strong class="ms-1" id="advanceBalanceText">0.00</strong>
    </div>
</div>
