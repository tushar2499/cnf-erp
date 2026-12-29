{{-- Air tab. An inactive tab is disabled, so it is never submitted.
     A new header field also goes in the model ($fillable, modeFieldLabels) and in ValidatesFreightImportBooking. --}}
@php
    $isActive = $activeMode === 'Air';
    // Only the chosen tab shows saved or submitted values; the others start empty.
    $showsValues = $isActive || $isRetiredMode;
@endphp

<fieldset class="section-card booking-info mode-pane {{ $isActive ? '' : 'd-none' }}" data-pane="Air"
    aria-label="Air shipment details" @disabled(! $isActive)>
    <div class="form-header">
        <i class="fa fa-plane me-1" aria-hidden="true"></i> Air Details
    </div>

    @unless ($isRfqForm ?? false)
    <div class="section-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbAir_mbl_mawb_no">MAWB No</label>
                <input type="text" name="mbl_mawb_no" id="fbAir_mbl_mawb_no" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('mbl_mawb_no', $freightBooking?->mbl_mawb_no) : '' }}" placeholder="e.g. 157-12345675">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbAir_mbl_mawb_date">MAWB Date</label>
                <input type="date" name="mbl_mawb_date" id="fbAir_mbl_mawb_date" class="form-control fb-input"
                    value="{{ $showsValues ? old('mbl_mawb_date', $freightBooking?->mbl_mawb_date?->format('Y-m-d')) : '' }}">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbAir_hbl_hawb_no">HAWB No</label>
                <input type="text" name="hbl_hawb_no" id="fbAir_hbl_hawb_no" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('hbl_hawb_no', $freightBooking?->hbl_hawb_no) : '' }}" placeholder="e.g. HAWB-2026-0001">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbAir_hbl_hawb_date">HAWB Date</label>
                <input type="date" name="hbl_hawb_date" id="fbAir_hbl_hawb_date" class="form-control fb-input"
                    value="{{ $showsValues ? old('hbl_hawb_date', $freightBooking?->hbl_hawb_date?->format('Y-m-d')) : '' }}">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbAir_shipping_carrier_id">Airline</label>
                <div class="fb-pick">
                    <select name="shipping_carrier_id" id="fbAir_shipping_carrier_id" class="form-select fb-input carrier-select" style="width:100%"
                        data-placeholder="Search airline...">
                        @if ($showsValues && $selectedCarrier)
                            <option value="{{ $selectedCarrier->id }}" selected>{{ $selectedCarrier->carrier_code }} — {{ $selectedCarrier->name }}</option>
                        @endif
                    </select>
                    @if (auth()->user()?->hasPermission('freight.shipping-carrier.create'))
                        <button type="button" class="btn btn-success fb-add-btn" data-bs-toggle="modal" data-bs-target="#quickCarrierModal"
                            data-select="#fbAir_shipping_carrier_id" data-title="New Airline"
                            title="Add new airline" aria-label="Add new airline">
                            <i class="fa fa-plus" aria-hidden="true"></i>
                        </button>
                    @endif
                </div>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbAir_flight_no">Flight No</label>
                <input type="text" name="flight_no" id="fbAir_flight_no" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('flight_no', $freightBooking?->flight_no) : '' }}" placeholder="e.g. EK-582">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbAir_flight_date">Flight Date</label>
                <input type="date" name="flight_date" id="fbAir_flight_date" class="form-control fb-input"
                    value="{{ $showsValues ? old('flight_date', $freightBooking?->flight_date?->format('Y-m-d')) : '' }}">
            </div>
        </div>
    </div>
    @endunless

    <div class="cargo-head">
        <span><i class="fa fa-boxes me-1" aria-hidden="true"></i> Cargo / Shipment Details</span>
        <button type="button" class="btn btn-sm btn-success py-0 px-2 add-item-row">
            <i class="fa fa-plus me-1" aria-hidden="true"></i> Add Row
        </button>
    </div>

    <div class="cargo-scroll">
        <table class="table table-bordered mb-0 items-table">
            <thead>
                <tr>
                    <th style="width:35px" class="text-center">#</th>
                    <th style="width:35px" class="text-center"><span class="visually-hidden">Remove</span></th>
                    <th>Package Unit</th>
                    <th>PKGS / PCS</th>
                    <th>Net Weight</th>
                    <th>Gross Weight</th>
                    <th>Chargeable Weight</th>
                    <th>Wt Unit</th>
                    <th>CBM</th>
                    <th>Cargo Type</th>
                    <th>Special Handling</th>
                </tr>
            </thead>
            <tbody class="items-body"></tbody>
        </table>
    </div>

    <template class="item-template">
        <tr>
            <td class="sl-no text-center fw-bold"></td>
            <td class="remove-cell text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-item-row" title="Remove row"
                    aria-label="Remove cargo row"><i class="fa fa-times" aria-hidden="true"></i></button>
                {{-- Air cargo is always packages. --}}
                <input type="hidden" name="items[0][item_type]" value="package">
            </td>
            <td data-label="Package Unit" style="min-width:120px">
                <select name="items[0][package_type]" data-lookup="package" class="form-select form-select-sm fb-choice" aria-label="Package unit">
                    <option value="">Select unit</option>
                    @foreach ($packageTypes as $packageType)
                        <option value="{{ $packageType }}">{{ $packageType }}</option>
                    @endforeach
                </select>
            </td>
            <td data-label="PKGS / PCS" style="min-width:65px">
                <input type="number" name="items[0][quantity]" class="form-control form-control-sm text-center" value="1" min="1" step="1"
                    placeholder="e.g. 1" aria-label="Quantity">
            </td>
            <td data-label="Net Weight" style="min-width:90px">
                <input type="number" name="items[0][net_weight]" class="form-control form-control-sm text-end" step="0.001" min="0"
                    placeholder="e.g. 950" aria-label="Net weight">
            </td>
            <td data-label="Gross Weight" style="min-width:90px">
                <input type="number" name="items[0][gross_weight]" class="form-control form-control-sm text-end" step="0.001" min="0"
                    placeholder="e.g. 1000" aria-label="Gross weight">
            </td>
            <td data-label="Chargeable Weight" style="min-width:90px">
                <input type="number" name="items[0][chargeable_weight]" class="form-control form-control-sm text-end" step="0.001" min="0"
                    placeholder="e.g. 1200" aria-label="Chargeable weight">
            </td>
            <td data-label="Wt Unit" style="min-width:70px">
                <select name="items[0][weight_unit]" class="form-select form-select-sm fb-choice" aria-label="Weight unit">
                    @foreach ($weightUnits as $weightUnit)
                        <option value="{{ $weightUnit }}">{{ $weightUnit }}</option>
                    @endforeach
                </select>
            </td>
            <td data-label="CBM" style="min-width:80px">
                <input type="number" name="items[0][volume_cbm]" class="form-control form-control-sm text-end" step="0.001" min="0"
                    placeholder="e.g. 12.500" aria-label="Volume in CBM">
            </td>
            <td data-label="Cargo Type" style="min-width:90px">
                <select name="items[0][is_dangerous_goods]" class="form-select form-select-sm fb-choice" aria-label="Cargo type">
                    <option value="0">Non-DG</option>
                    <option value="1">DG</option>
                </select>
            </td>
            <td class="special-cell" data-label="Special Handling" style="min-width:120px">
                <input type="text" name="items[0][special_handling]" class="form-control form-control-sm" maxlength="255"
                    placeholder="e.g. Fragile" aria-label="Special handling">
            </td>
        </tr>
    </template>
</fieldset>
