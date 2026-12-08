{{-- Sea tab. An inactive tab is disabled, so it is never submitted.
     A new header field also goes in the model ($fillable, modeFieldLabels) and in ValidatesFreightImportBooking. --}}
@php
    $isActive = $activeMode === 'Sea';
    // Only the chosen tab shows saved or submitted values; the others start empty.
    $showsValues = $isActive || $isRetiredMode;
@endphp

<fieldset class="section-card booking-info mode-pane {{ $isActive ? '' : 'd-none' }}" data-pane="Sea"
    aria-label="Sea shipment details" @disabled(! $isActive)>
    <div class="form-header">
        <i class="fa fa-ship me-1" aria-hidden="true"></i> Sea Details
    </div>

    <div class="section-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_mbl_mawb_no">MBL No</label>
                <input type="text" name="mbl_mawb_no" id="fbSea_mbl_mawb_no" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('mbl_mawb_no', $freightBooking?->mbl_mawb_no) : '' }}" placeholder="e.g. MAEU123456789">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_mbl_mawb_date">MBL Date</label>
                <input type="date" name="mbl_mawb_date" id="fbSea_mbl_mawb_date" class="form-control fb-input"
                    value="{{ $showsValues ? old('mbl_mawb_date', $freightBooking?->mbl_mawb_date?->format('Y-m-d')) : '' }}">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_hbl_hawb_no">HBL No</label>
                <input type="text" name="hbl_hawb_no" id="fbSea_hbl_hawb_no" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('hbl_hawb_no', $freightBooking?->hbl_hawb_no) : '' }}" placeholder="e.g. HBL-2026-0001">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_hbl_hawb_date">HBL Date</label>
                <input type="date" name="hbl_hawb_date" id="fbSea_hbl_hawb_date" class="form-control fb-input"
                    value="{{ $showsValues ? old('hbl_hawb_date', $freightBooking?->hbl_hawb_date?->format('Y-m-d')) : '' }}">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_shipping_carrier_id">Shipping Line / Carrier</label>
                <div class="fb-pick">
                    <select name="shipping_carrier_id" id="fbSea_shipping_carrier_id" class="form-select fb-input carrier-select" style="width:100%"
                        data-placeholder="Search shipping line...">
                        @if ($showsValues && $selectedCarrier)
                            <option value="{{ $selectedCarrier->id }}" selected>{{ $selectedCarrier->carrier_code }} — {{ $selectedCarrier->name }}</option>
                        @endif
                    </select>
                    @if (auth()->user()?->hasPermission('freight.shipping-carrier.create'))
                        <button type="button" class="btn btn-success fb-add-btn" data-bs-toggle="modal" data-bs-target="#quickCarrierModal"
                            data-select="#fbSea_shipping_carrier_id" data-title="New Shipping Line / Carrier"
                            title="Add new shipping line" aria-label="Add new shipping line">
                            <i class="fa fa-plus" aria-hidden="true"></i>
                        </button>
                    @endif
                </div>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_vessel_name">Vessel Name</label>
                <input type="text" name="vessel_name" id="fbSea_vessel_name" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('vessel_name', $freightBooking?->vessel_name) : '' }}" placeholder="e.g. MSC AURORA">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_voyage_no">Voyage No</label>
                <input type="text" name="voyage_no" id="fbSea_voyage_no" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('voyage_no', $freightBooking?->voyage_no) : '' }}" placeholder="e.g. 024W">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_move_type">Type of Move</label>
                <select name="move_type" id="fbSea_move_type" class="form-select fb-input fb-choice">
                    <option value="">Select type of move</option>
                    @foreach ($moveTypes as $moveType)
                        <option value="{{ $moveType }}" @selected($showsValues && old('move_type', $freightBooking?->move_type) === $moveType)>{{ $moveType }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="fb-label" for="fbSea_bl_no">B/L No</label>
                <input type="text" name="bl_no" id="fbSea_bl_no" class="form-control fb-input" maxlength="255"
                    value="{{ $showsValues ? old('bl_no', $freightBooking?->bl_no) : '' }}" placeholder="e.g. BL-2026-0001">
            </div>
        </div>
    </div>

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
                    <th>Item Type</th>
                    <th>Qty</th>
                    <th>Container Size / Pkg</th>
                    <th>Pkg Qty</th>
                    <th>Pkg Unit</th>
                    <th>Container No</th>
                    <th>Seal No</th>
                    <th>Net Weight</th>
                    <th>Gross Weight</th>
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
            </td>
            <td data-label="Item Type" style="min-width:105px">
                <select name="items[0][item_type]" class="form-select form-select-sm fb-choice item-type-sel" aria-label="Item type">
                    <option value="container">Container</option>
                    <option value="package">Package</option>
                </select>
            </td>
            <td data-label="Qty" style="min-width:65px">
                <input type="number" name="items[0][quantity]" class="form-control form-control-sm text-center" value="1" min="1" step="1"
                    placeholder="e.g. 1" aria-label="Quantity">
            </td>
            {{-- A container row picks a size, a package row picks a package type. --}}
            <td class="size-cell" data-label="Container Size" style="min-width:120px">
                <div class="container-size-choice">
                    <select name="items[0][container_size]" class="form-select form-select-sm fb-choice" aria-label="Container size">
                        <option value="">Select size</option>
                        @foreach ($containerSizes as $containerSize)
                            <option value="{{ $containerSize }}">{{ $containerSize }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="package-type-choice d-none">
                    <select name="items[0][package_type]" class="form-select form-select-sm fb-choice" aria-label="Package type">
                        <option value="">Select type</option>
                        @foreach ($packageTypes as $packageType)
                            <option value="{{ $packageType }}">{{ $packageType }}</option>
                        @endforeach
                    </select>
                </div>
            </td>
            <td class="container-only" data-label="Pkg Qty" style="min-width:80px">
                <input type="number" name="items[0][package_qty]" class="form-control form-control-sm text-center" min="1" step="1"
                    placeholder="e.g. 500" aria-label="Package quantity inside container">
            </td>
            <td class="container-only" data-label="Pkg Unit" style="min-width:100px">
                <select name="items[0][package_unit]" class="form-select form-select-sm fb-choice" aria-label="Package unit inside container">
                    <option value="">Select unit</option>
                    @foreach ($packageTypes as $packageType)
                        <option value="{{ $packageType }}">{{ $packageType }}</option>
                    @endforeach
                </select>
            </td>
            <td class="container-only" data-label="Container No" style="min-width:120px">
                <input type="text" name="items[0][container_no]" class="form-control form-control-sm" maxlength="255"
                    placeholder="e.g. MSCU1234567" aria-label="Container number">
            </td>
            <td class="container-only" data-label="Seal No" style="min-width:100px">
                <input type="text" name="items[0][seal_no]" class="form-control form-control-sm" maxlength="255"
                    placeholder="e.g. SL1234567" aria-label="Seal number">
            </td>
            <td data-label="Net Weight" style="min-width:90px">
                <input type="number" name="items[0][net_weight]" class="form-control form-control-sm text-end" step="0.001" min="0"
                    placeholder="e.g. 950" aria-label="Net weight">
            </td>
            <td data-label="Gross Weight" style="min-width:90px">
                <input type="number" name="items[0][gross_weight]" class="form-control form-control-sm text-end" step="0.001" min="0"
                    placeholder="e.g. 1000" aria-label="Gross weight">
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
