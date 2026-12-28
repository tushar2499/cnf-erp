{{-- ═══ COMMON DETAILS: on every booking, whatever the shipment mode ═══ --}}
<div class="section-card booking-info">
    <div class="form-header"><i class="fa fa-clipboard-list me-1" aria-hidden="true"></i> Common Details</div>
    <div class="section-body">

        <fieldset class="fb-group" aria-label="Job &amp; Parties">
            <div class="row g-2 align-items-end">
                @unless ($isRfqForm ?? false)
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbBookingDate">Booking/Job Date <span class="text-danger">*</span></label>
                    <input type="date" id="fbBookingDate" name="booking_date" class="form-control fb-input"
                        value="{{ old('booking_date', $freightBooking?->booking_date?->format('Y-m-d') ?? $today) }}" required>
                </div>
                @endunless
                @unless ($isRfqForm ?? false)
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbStatus">Status</label>
                    <select name="status" id="fbStatus" class="form-select fb-input fb-choice">
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(old('status', $freightBooking?->status ?? 'Draft') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>
                @endunless
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbCargoServiceType">Cargo Service Type</label>
                    <select name="cargo_service_type" id="fbCargoServiceType" data-lookup="cargo" class="form-select fb-input fb-choice">
                        <option value="">Select cargo service type</option>
                        @foreach ($cargoServiceTypes as $type)
                            <option value="{{ $type }}" @selected(old('cargo_service_type', $freightBooking?->cargo_service_type) === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbIncoterms">Incoterms</label>
                    <select name="incoterms" id="fbIncoterms" class="form-select fb-input fb-choice">
                        <option value="">Select incoterm</option>
                        @foreach ($incoterms as $incoterm)
                            <option value="{{ $incoterm }}" @selected(old('incoterms', $freightBooking?->incoterms) === $incoterm)>{{ $incoterm }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-lg-6">
                    <label class="fb-label" for="customerSelect">Customer (Importer) @unless ($isRfqForm ?? false)<span class="text-danger">*</span>@endunless</label>
                    <div class="fb-pick">
                        {{-- A job made from an RFQ keeps the RFQ's customer: the select is shown, the hidden input is sent. --}}
                        @if ($lockCustomer ?? false)
                            <input type="hidden" name="customer_id" value="{{ $selectedCustomer?->id }}">
                        @endif
                        <select @unless ($lockCustomer ?? false) name="customer_id" @endunless id="customerSelect" class="form-select fb-input" style="width:100%"
                            @required(! ($isRfqForm ?? false)) @disabled($lockCustomer ?? false)>
                            @if ($selectedCustomer)
                                <option value="{{ $selectedCustomer->id }}" selected>{{ $selectedCustomer->customer_id }} — {{ $selectedCustomer->name }}</option>
                            @endif
                        </select>
                        {{-- Always offered, except when the RFQ fixed the customer of a job. --}}
                        @unless ($lockCustomer ?? false)
                            <button type="button" class="btn btn-success fb-add-btn" data-bs-toggle="modal" data-bs-target="#quickCustomerModal"
                                data-select="#customerSelect" title="Add new customer" aria-label="Add new customer">
                                <i class="fa fa-plus" aria-hidden="true"></i>
                            </button>
                        @endunless
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="salespersonSelect">Salesperson</label>
                    <select name="salesperson_id" id="salespersonSelect" class="form-select fb-input" style="width:100%">
                        @if ($selectedSalesperson)
                            <option value="{{ $selectedSalesperson->id }}" selected>{{ $selectedSalesperson->name }}</option>
                        @endif
                    </select>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="overseasAgentSelect">Overseas Agent</label>
                    <div class="fb-pick">
                        <select name="overseas_agent_id" id="overseasAgentSelect" class="form-select fb-input" style="width:100%">
                            @if ($selectedAgent)
                                <option value="{{ $selectedAgent->id }}" selected>{{ $selectedAgent->agent_code }} — {{ $selectedAgent->name }} ({{ $selectedAgent->country }})</option>
                            @endif
                        </select>
                        <button type="button" class="btn btn-success fb-add-btn" data-bs-toggle="modal" data-bs-target="#quickAgentModal"
                            data-select="#overseasAgentSelect" title="Add new overseas agent" aria-label="Add new overseas agent">
                            <i class="fa fa-plus" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>
        </fieldset>

        <fieldset class="fb-group" aria-label="Routing &amp; Schedule">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbPol">Port of Loading (POL)</label>
                    <input type="text" id="fbPol" name="pol" class="form-control fb-input" maxlength="255"
                        value="{{ old('pol', $freightBooking?->pol) }}" placeholder="e.g. Singapore">
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbPod">Port of Discharge (POD)</label>
                    <input type="text" id="fbPod" name="pod" class="form-control fb-input" maxlength="255"
                        value="{{ old('pod', $freightBooking?->pod) }}" placeholder="e.g. Chittagong">
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbEtd" id="fbEtdLabel">{{ $etdLabels[$activeMode] }}</label>
                    <input type="date" id="fbEtd" name="etd" class="form-control fb-input"
                        value="{{ old('etd', $freightBooking?->etd?->format('Y-m-d')) }}">
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbEta">Arrival Date / ETA</label>
                    <input type="date" id="fbEta" name="eta" class="form-control fb-input"
                        value="{{ old('eta', $freightBooking?->eta?->format('Y-m-d')) }}">
                </div>
            </div>
        </fieldset>

        {{-- Top-aligned because the LC / TT / CAD list grows downward. --}}
        <fieldset class="fb-group" aria-label="Documents &amp; References">
            <div class="row g-2 align-items-start">
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbRfqTenderNo">RFQ/Tender No</label>
                    <input type="text" id="fbRfqTenderNo" name="rfq_tender_no" class="form-control fb-input" maxlength="255"
                        value="{{ old('rfq_tender_no', $freightBooking?->rfq_tender_no) }}" placeholder="e.g. TND-2026-0001">
                </div>
                @if (! ($isRfqForm ?? false) && $freightBooking?->rfq_no)
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbFromRfq">From RFQ</label>
                        <input type="text" id="fbFromRfq" class="form-control fb-input bg-light" value="{{ $freightBooking->rfq_no }}" readonly>
                    </div>
                @endif
                <div class="col-12 col-lg-6">
                    <div class="fb-label" id="paymentRefLabel">LC / TT / CAD No</div>
                    <div id="paymentRefList" class="payment-ref-list" role="group" aria-labelledby="paymentRefLabel"></div>
                </div>
            </div>
        </fieldset>

        <fieldset class="fb-group" aria-label="Commercial &amp; Payment">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbCustomerInvoiceNo">Customer Invoice No</label>
                    <input type="text" id="fbCustomerInvoiceNo" name="customer_invoice_no" class="form-control fb-input" maxlength="255"
                        value="{{ old('customer_invoice_no', $freightBooking?->customer_invoice_no) }}" placeholder="e.g. INV-2026-0001">
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbCustomerInvoiceDate">Customer Invoice Date</label>
                    <input type="date" id="fbCustomerInvoiceDate" name="customer_invoice_date" class="form-control fb-input"
                        value="{{ old('customer_invoice_date', $freightBooking?->customer_invoice_date?->format('Y-m-d')) }}">
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbAgentInvoiceNo">Agent Invoice No</label>
                    <input type="text" id="fbAgentInvoiceNo" name="agent_invoice_no" class="form-control fb-input" maxlength="255"
                        value="{{ old('agent_invoice_no', $freightBooking?->agent_invoice_no) }}" placeholder="e.g. AGT-2026-0001">
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="fb-label" for="fbCountryOfOrigin">Country of Origin</label>
                    <input type="text" id="fbCountryOfOrigin" name="country_of_origin" class="form-control fb-input" maxlength="255"
                        value="{{ old('country_of_origin', $freightBooking?->country_of_origin) }}" placeholder="e.g. China">
                </div>
            </div>
        </fieldset>

        {{-- Top-aligned because the HS code list grows downward. --}}
        <fieldset class="fb-group" aria-label="Cargo Description">
            <div class="row g-2">
                <div class="col-12 col-lg-6">
                    <label class="fb-label" for="fbCommodityDescription">Commodity Description</label>
                    <input type="text" id="fbCommodityDescription" name="commodity_description" class="form-control fb-input"
                        value="{{ old('commodity_description', $freightBooking?->commodity_description) }}"
                        placeholder="e.g. Raw materials, machinery">
                </div>
                <div class="col-12 col-lg-6">
                    <div class="fb-label" id="hsCodeLabel">HS Code</div>
                    <div id="hsCodeList" class="hs-code-list" role="group" aria-labelledby="hsCodeLabel"></div>
                </div>
                <div class="col-12">
                    <label class="fb-label" for="fbRemarks">Remarks</label>
                    <input type="text" id="fbRemarks" name="remarks" class="form-control fb-input"
                        value="{{ old('remarks', $freightBooking?->remarks) }}" placeholder="e.g. Bonded warehouse">
                </div>
            </div>
        </fieldset>
    </div>
</div>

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
