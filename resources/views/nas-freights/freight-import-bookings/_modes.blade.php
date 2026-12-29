{{-- ═══ SHIPMENT MODE: the tabs are the mode field; only the chosen tab is filled and saved ═══ --}}
@unless ($isRfqForm ?? false)
<div class="mode-switch">
    <div class="fb-label" id="fbModeLabel">Shipment Mode <span class="text-danger">*</span></div>
    <div class="mode-tabs" role="radiogroup" aria-labelledby="fbModeLabel">
        <input type="radio" class="btn-check fb-mode" name="service_type" id="fbModeSea" value="Sea" @checked($activeMode === 'Sea') required>
        <label class="mode-tab" for="fbModeSea"><i class="fa fa-ship me-1" aria-hidden="true"></i>Sea</label>

        <input type="radio" class="btn-check fb-mode" name="service_type" id="fbModeAir" value="Air" @checked($activeMode === 'Air') required>
        <label class="mode-tab" for="fbModeAir"><i class="fa fa-plane me-1" aria-hidden="true"></i>Air</label>

        <input type="radio" class="btn-check fb-mode" name="service_type" id="fbModeRoad" value="Road" @checked($activeMode === 'Road') required>
        <label class="mode-tab" for="fbModeRoad"><i class="fa fa-truck me-1" aria-hidden="true"></i>Road</label>
    </div>
</div>
@endunless

@include('nas-freights.freight-import-bookings._sea')
@include('nas-freights.freight-import-bookings._air')
@include('nas-freights.freight-import-bookings._road')
