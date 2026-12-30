@extends('nas-freights.layouts.app')

@section('title', $exportBooking ? 'Edit Freight Export Booking/Job' : 'New Freight Export Booking/Job')

@push('styles')
    <style>
        .form-header {
            background: linear-gradient(135deg, #0a4f3c, #14b8a6);
            color: #fff;
            padding: .5rem 1rem;
            border-radius: .35rem .35rem 0 0;
            font-weight: 600;
            font-size: .78rem;
        }

        .section-card {
            border: 1px solid #dee2e6;
            border-radius: .35rem;
            margin-bottom: .75rem;
        }

        .section-card .section-body {
            padding: .6rem .75rem;
        }

        .fb-label {
            display: flex;
            align-items: center;
            gap: .4rem;
            min-height: 22px;
            font-size: .7rem;
            font-weight: 600;
            color: #495057;
            margin-bottom: .1rem;
        }

        .fb-input {
            font-size: .75rem;
            height: 28px;
            padding: .18rem .4rem;
        }

        .fb-mini-btn {
            padding: 0 .5rem;
            font-size: .66rem;
            line-height: 1.6;
        }

        .pd-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .6rem;
        }

        @media (max-width: 991.98px) {
            .pd-list {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        .pd-card {
            display: grid;
            gap: .35rem;
            align-content: start;
            border: 1px solid #dee2e6;
            border-radius: .35rem;
            padding: .5rem .65rem .6rem;
            background: #fff;
        }

        .pd-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 24px;
            padding-bottom: .3rem;
            border-bottom: 1px solid #e9ecef;
        }

        .pd-title {
            font-size: .75rem;
            font-weight: 700;
            color: #0a4f3c;
        }

        .pd-grid {
            display: grid;
            grid-template-columns: 5.5rem minmax(0, 1fr) minmax(0, 1fr);
            gap: .5rem;
            align-items: center;
        }

        .pd-error {
            grid-column: 2 / -1;
            margin-top: -.25rem;
        }

        .pd-row-label {
            font-size: .72rem;
            font-weight: 600;
            color: #495057;
            margin: 0;
        }

        #partyDocumentList .pd-card:first-child .pd-remove {
            display: none;
        }

        .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
            padding-right: 2rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        #itemsTable th {
            background: #f1f3f5;
            font-size: .68rem;
            font-weight: 700;
            padding: .25rem .4rem;
            white-space: nowrap;
        }

        #itemsTable td {
            padding: .2rem .3rem;
            vertical-align: middle;
        }
    </style>
@endpush

@section('content')
    <div class="d-flex align-items-center justify-content-between mb-2">
        <div></div>
        <div class="fw-bold" style="font-size:.9rem; color:#0a4f3c;">
            Freight Export Booking/Job Entry
            @if ($exportBooking)
                <span class="ms-2 badge bg-light text-dark border">{{ $exportBooking->export_booking_no }}</span>
            @endif
        </div>
        <div class="d-flex align-items-center gap-2">
            @if ($exportBooking)
                @if ($exportBooking->parent)
                    <a href="{{ route('nas-freights.freight-export-bookings.show', $exportBooking->parent_booking_id) }}" class="badge bg-warning text-dark text-decoration-none">
                        <i class="fa fa-level-up-alt me-1" aria-hidden="true"></i>Parent {{ $exportBooking->parent->export_booking_no }}
                    </a>
                @endif
                @include('nas-freights.freight-export-bookings._partial-job-button', ['exportBooking' => $exportBooking, 'isEditPage' => true])
            @endif
            @if ($exportBooking && auth()->user()?->hasPermission('freight.export-booking.view'))
                <a href="{{ route('nas-freights.freight-export-bookings.show', $exportBooking->id) }}" class="btn btn-sm btn-outline-info">
                    <i class="fa fa-eye me-1"></i> View
                </a>
            @endif
            <a href="{{ route('nas-freights.freight-export-bookings.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-arrow-left me-1"></i> Back To List
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show py-2 mb-2">
            <ul class="mb-0 small">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form method="POST"
        action="{{ $exportBooking ? route('nas-freights.freight-export-bookings.update', $exportBooking->id) : route('nas-freights.freight-export-bookings.store') }}">
        @csrf
        @if ($exportBooking)
            @method('PUT')
        @endif

        {{-- ═══ BOOKING/JOB INFORMATION ═══ --}}
        <div class="section-card">
            <div class="form-header"><i class="fa fa-ship me-1"></i> Booking/Job Information</div>
            <div class="section-body">

                {{-- Group 1: Booking/Job details --}}
                <div class="row g-2 mb-2">
                    {{-- Wider than its neighbours: an NF_EX number must show whole. --}}
                    <div class="col-6 col-md-3 col-xl-2">
                        @php $typedNo = old('export_booking_no'); @endphp
                        <label class="fb-label" for="fbBookingNo">
                            <span>Booking/Job No
                                @if ($exportBooking)
                                    <span class="text-danger">*</span>
                                @endif
                            </span>
                            @unless ($exportBooking)
                                <button type="button" id="fbBookingNoMode" class="btn btn-outline-secondary fb-mini-btn ms-auto"
                                    aria-controls="fbBookingNo">
                                    <i class="fa {{ $typedNo === null ? 'fa-pen' : 'fa-sync' }} me-1" aria-hidden="true"></i><span>{{ $typedNo === null ? 'Edit' : 'Auto' }}</span>
                                </button>
                            @endunless
                        </label>
                        @if ($exportBooking)
                            <input type="text" id="fbBookingNo" name="export_booking_no"
                                class="form-control fb-input @if ($exportBooking->isPartial()) bg-light @endif @error('export_booking_no') is-invalid @enderror"
                                value="{{ old('export_booking_no', $exportBooking->export_booking_no) }}" maxlength="255"
                                autocomplete="off" title="{{ $exportBooking->isPartial() ? 'A partial job number cannot be changed' : 'Must be unique' }}"
                                @readonly($exportBooking->isPartial()) required>
                            @error('export_booking_no')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            @if ($exportBooking->parent)
                                <div class="form-text">Follows the parent job.</div>
                            @endif
                        @else
                            {{-- The preview has no name, so it is not sent and the number is made at save. --}}
                            <input type="text" id="fbBookingNo"
                                @if ($typedNo === null) readonly @else name="export_booking_no" @endif
                                class="form-control fb-input @if ($typedNo === null) bg-light @endif @error('export_booking_no') is-invalid @enderror"
                                value="{{ $typedNo ?? $nextBookingNo }}" data-next="{{ $nextBookingNo }}" maxlength="255"
                                autocomplete="off" title="Must be unique" placeholder="e.g. {{ $nextBookingNo }}">
                            @error('export_booking_no')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        @endif
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <label class="fb-label" for="fbBookingDate">Booking/Job Date <span class="text-danger">*</span></label>
                        <input type="date" id="fbBookingDate" name="booking_date" class="form-control fb-input"
                            value="{{ old('booking_date', $exportBooking?->booking_date?->format('Y-m-d') ?? $today) }}"
                            required>
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <label class="fb-label" for="fbServiceType">Service Type/Mode <span class="text-danger">*</span></label>
                        <select id="fbServiceType" name="service_type" required
                            class="form-select fb-input @error('service_type') is-invalid @enderror"
                            @error('service_type') aria-invalid="true" aria-describedby="fbServiceTypeError" @enderror>
                            <option value="">-- Select Service Type --</option>
                            @foreach ($serviceTypes as $st)
                                <option value="{{ $st }}"
                                    {{ old('service_type', $exportBooking?->service_type) === $st ? 'selected' : '' }}>
                                    {{ $st }}</option>
                            @endforeach
                        </select>
                        @error('service_type')
                            <div class="invalid-feedback" id="fbServiceTypeError">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <label class="fb-label" for="fbCurrency">Currency</label>
                        <select id="fbCurrency" name="currency" class="form-select fb-input">
                            @foreach ($currencies as $cur)
                                <option value="{{ $cur }}"
                                    {{ old('currency', $exportBooking?->currency ?? 'BDT') === $cur ? 'selected' : '' }}>
                                    {{ $cur }}</option>
                            @endforeach
                        </select>
                    </div>
                    @php
                        $fbCurrencyValue   = old('currency', $exportBooking?->currency ?? 'BDT');
                        $fbIsBdt           = $fbCurrencyValue === 'BDT';
                        $fbExchangeRate    = $fbIsBdt ? 1 : old('exchange_rate', \App\Helpers\NumberHelper::trimDecimals($exportBooking?->exchange_rate));
                    @endphp
                    <div class="col-6 col-md-3 col-xl">
                        <label class="fb-label" for="fbExchangeRate">Exchange Rate
                            <span class="text-danger" id="fbExchangeRateReq" @if ($fbIsBdt) style="display:none" @endif>*</span>
                        </label>
                        <input type="number" id="fbExchangeRate" name="exchange_rate" step="0.001" min="0.001"
                            class="form-control fb-input @error('exchange_rate') is-invalid @enderror {{ $fbIsBdt ? 'bg-light' : '' }}"
                            value="{{ $fbExchangeRate }}"
                            placeholder="1 {{ $fbCurrencyValue }} = ? BDT"
                            title="BDT per 1 unit of the selected currency"
                            @if ($fbIsBdt) readonly @else required @endif>
                        @error('exchange_rate')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <label class="fb-label" for="fbIncoterms">Incoterms</label>
                        <select id="fbIncoterms" name="incoterms" data-lookup="incoterm"
                            class="form-select fb-input @error('incoterms') is-invalid @enderror"
                            @error('incoterms') aria-invalid="true" aria-describedby="fbIncotermsError" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($incoterms as $inc)
                                <option value="{{ $inc }}"
                                    {{ old('incoterms', $exportBooking?->incoterms) === $inc ? 'selected' : '' }}>
                                    {{ $inc }}</option>
                            @endforeach
                        </select>
                        @error('incoterms')
                            <div class="invalid-feedback" id="fbIncotermsError">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-6 col-md-3 col-xl">
                        <label class="fb-label" for="fbStatus">Status</label>
                        <select id="fbStatus" name="status" class="form-select fb-input">
                            @foreach ($statuses as $st)
                                <option value="{{ $st }}"
                                    {{ old('status', $exportBooking?->status ?? 'Draft') === $st ? 'selected' : '' }}>
                                    {{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Group 2: Parties --}}
                <div class="row g-2 mb-2">
                    <div class="col-12 col-md-4">
                        <label class="fb-label" for="customerSelect">
                            <span>Customer (Exporter) <span class="text-danger">*</span></span>
                            @if (auth()->user()?->hasPermission('freight.customer.create'))
                                <button type="button" class="btn btn-success fb-mini-btn ms-auto" id="btnQuickCustomer"
                                    title="Create new customer" aria-label="Create new customer">
                                    <i class="fa fa-plus"></i> New
                                </button>
                            @endif
                        </label>
                        <select name="customer_id" id="customerSelect" class="form-select fb-input" style="width:100%" required>
                            @if ($exportBooking?->customer_id)
                                <option value="{{ $exportBooking->customer_id }}" selected>
                                    {{ $exportBooking->customer?->customer_id }} — {{ $exportBooking->customer?->name }}
                                </option>
                            @endif
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="fb-label" for="overseasAgentSelect">
                            <span>Overseas Agent / Consignee</span>
                            @if (auth()->user()?->hasPermission('freight.overseas-agent.create'))
                                <button type="button" class="btn btn-success fb-mini-btn ms-auto" id="btnQuickAgent"
                                    title="Create new overseas agent" aria-label="Create new overseas agent">
                                    <i class="fa fa-plus"></i> New
                                </button>
                            @endif
                        </label>
                        <select name="overseas_agent_id" id="overseasAgentSelect" class="form-select fb-input"
                            style="width:100%">
                            @if ($exportBooking?->overseas_agent_id)
                                <option value="{{ $exportBooking->overseas_agent_id }}" selected>
                                    {{ $exportBooking->overseasAgent?->agent_code }} —
                                    {{ $exportBooking->overseasAgent?->name }}
                                    ({{ $exportBooking->overseasAgent?->country }})
                                </option>
                            @endif
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="fb-label" for="salespersonSelect">Salesperson</label>
                        <select name="salesperson_id" id="salespersonSelect" class="form-select fb-input"
                            style="width:100%">
                            @if ($exportBooking?->salesperson_id)
                                <option value="{{ $exportBooking->salesperson_id }}" selected>
                                    {{ $exportBooking->salesperson?->name }}</option>
                            @endif
                        </select>
                    </div>
                </div>

                {{-- Group 3: Party bill & invoice --}}
                <div class="row g-2 mb-2">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbPartyBillRefNo">Party Bill Ref No</label>
                        <input type="text" id="fbPartyBillRefNo" name="party_bill_ref_no"
                            class="form-control fb-input @error('party_bill_ref_no') is-invalid @enderror"
                            value="{{ old('party_bill_ref_no', $exportBooking?->party_bill_ref_no) }}"
                            maxlength="255" placeholder="e.g. PB-2024-0001">
                        @error('party_bill_ref_no')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbPartyBillRefDate">Party Bill Ref Date</label>
                        <input type="date" id="fbPartyBillRefDate" name="party_bill_date"
                            class="form-control fb-input @error('party_bill_date') is-invalid @enderror"
                            value="{{ old('party_bill_date', $exportBooking?->party_bill_date?->format('Y-m-d')) }}">
                        @error('party_bill_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                {{-- Group 4: Shipment & route --}}
                <div class="row g-2 mb-2">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="shippingCarrierSelect">Shipping Carrier</label>
                        <select name="shipping_carrier_id" id="shippingCarrierSelect" class="form-select fb-input"
                            style="width:100%">
                            @if ($exportBooking?->shipping_carrier_id)
                                <option value="{{ $exportBooking->shipping_carrier_id }}" selected>
                                    {{ $exportBooking->shippingCarrier?->carrier_code }} —
                                    {{ $exportBooking->shippingCarrier?->name }}
                                </option>
                            @endif
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbPol">Port of Loading (POL)</label>
                        <select id="fbPol" name="pol" data-lookup="pol" data-placeholder="Select port of loading"
                            class="form-select fb-input @error('pol') is-invalid @enderror" style="width:100%"
                            @error('pol') aria-invalid="true" aria-describedby="fbPolError" @enderror>
                            <option value=""></option>
                            @foreach ($polPorts as $port)
                                <option value="{{ $port }}" @selected(old('pol', $exportBooking?->pol) === $port)>{{ $port }}</option>
                            @endforeach
                        </select>
                        @error('pol')
                            <div class="invalid-feedback d-block" id="fbPolError">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbPod">Port of Discharge (POD)</label>
                        <select id="fbPod" name="pod" data-lookup="pod" data-placeholder="Select port of discharge"
                            class="form-select fb-input @error('pod') is-invalid @enderror" style="width:100%"
                            @error('pod') aria-invalid="true" aria-describedby="fbPodError" @enderror>
                            <option value=""></option>
                            @foreach ($podPorts as $port)
                                <option value="{{ $port }}" @selected(old('pod', $exportBooking?->pod) === $port)>{{ $port }}</option>
                            @endforeach
                        </select>
                        @error('pod')
                            <div class="invalid-feedback d-block" id="fbPodError">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbPlaceOfReceipt">Place of Receipt</label>
                        <input type="text" id="fbPlaceOfReceipt" name="place_of_receipt" class="form-control fb-input"
                            value="{{ old('place_of_receipt', $exportBooking?->place_of_receipt) }}"
                            placeholder="e.g. Dhaka ICD">
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbVesselName">Vessel Name</label>
                        <input type="text" id="fbVesselName" name="vessel_name" class="form-control fb-input"
                            value="{{ old('vessel_name', $exportBooking?->vessel_name) }}" placeholder="e.g. MSC ANNA">
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbVoyageNo">Voyage No</label>
                        <input type="text" id="fbVoyageNo" name="voyage_no" class="form-control fb-input"
                            value="{{ old('voyage_no', $exportBooking?->voyage_no) }}" placeholder="e.g. 024W">
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbEtd">ETD / Flight Date</label>
                        <input type="date" id="fbEtd" name="etd" class="form-control fb-input"
                            value="{{ old('etd', $exportBooking?->etd?->format('Y-m-d')) }}">
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbEta">ETA</label>
                        <input type="date" id="fbEta" name="eta" class="form-control fb-input"
                            value="{{ old('eta', $exportBooking?->eta?->format('Y-m-d')) }}">
                    </div>
                </div>

                {{-- Group 5: Cargo description --}}
                <div class="row g-2 mb-2">
                    <div class="col-12">
                        <label class="fb-label" for="fbCommodityDescription">Commodity Description</label>
                        <input type="text" id="fbCommodityDescription" name="commodity_description" class="form-control fb-input"
                            value="{{ old('commodity_description', $exportBooking?->commodity_description) }}"
                            placeholder="e.g. Garments, ceramics">
                    </div>
                </div>

                {{-- Group 6: Party Documents (Party Invoice, Export B/L, HAWB/HBL, EXP and S.B. kept together) --}}
                @php
                    $partyDocumentCards = old('party_documents', $exportBooking?->partyDocuments()
                        ->map(fn (array $parts) => collect($parts)
                            ->map(fn (array $pair) => ['no' => $pair['no'], 'date' => $pair['date']?->format('Y-m-d')])
                            ->all())
                        ->all()) ?: [[]];
                @endphp
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <div class="fb-label mb-0" id="partyDocumentsLabel">Party Documents</div>
                    <button type="button" class="btn btn-sm btn-success fb-mini-btn" id="addPartyDocument"
                        title="Add another Party Document" aria-label="Add another Party Document">
                        <i class="fa fa-plus me-1"></i> Add Party Document
                    </button>
                </div>
                <div id="partyDocumentList" class="pd-list mb-2" role="group" aria-labelledby="partyDocumentsLabel">
                    @foreach ($partyDocumentCards as $index => $partyDocument)
                        @include('nas-freights.freight-export-bookings._party-document', [
                            'index' => $index,
                            'number' => $loop->iteration,
                            'partyDocument' => $partyDocument,
                        ])
                    @endforeach
                </div>
                @error('party_documents')
                    <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
                @enderror
                <div class="row g-2">
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbBookingNoteNo">Booking Note No</label>
                        <input type="text" id="fbBookingNoteNo" name="booking_note_no" class="form-control fb-input"
                            value="{{ old('booking_note_no', $exportBooking?->booking_note_no) }}"
                            placeholder="e.g. MSL024W-8899">
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="fb-label" for="fbLcNo">LC No</label>
                        <input type="text" id="fbLcNo" name="lc_no" class="form-control fb-input"
                            value="{{ old('lc_no', $exportBooking?->lc_no) }}" placeholder="e.g. LC-2024-0001">
                    </div>
                    <div class="col-12 col-lg-6">
                        <label class="fb-label" for="fbRemarks">Remarks</label>
                        <input type="text" id="fbRemarks" name="remarks" class="form-control fb-input"
                            value="{{ old('remarks', $exportBooking?->remarks) }}"
                            placeholder="e.g. Customs clearance required">
                    </div>
                </div>
            </div>
        </div>

        {{-- ═══ CARGO ITEMS ═══ --}}
        <div class="section-card">
            <div class="form-header d-flex justify-content-between align-items-center">
                <span><i class="fa fa-boxes me-1"></i> Cargo / Shipment Details</span>
                <button type="button" class="btn btn-sm btn-light py-0 px-2" id="addItemRow">
                    <i class="fa fa-plus me-1"></i> Add Row
                </button>
            </div>
            <div class="section-body p-0">
                <div style="overflow-x:auto;">
                    <table class="table table-bordered mb-0" id="itemsTable" style="min-width:1640px;">
                        <thead>
                            <tr>
                                <th style="width:35px" class="text-center">#</th>
                                <th style="width:35px" class="text-center"></th>
                                <th style="width:115px">Item Type</th>
                                <th style="width:75px">Qty</th>
                                <th style="width:160px">Container Size / Pkg</th>
                                <th style="width:90px">Pkg Qty</th>
                                <th style="width:130px">Pkg Unit</th>
                                <th style="width:145px">Container No</th>
                                <th style="width:130px">Seal No</th>
                                <th style="width:120px">Gross Weight</th>
                                <th style="width:130px">Chargeable Weight</th>
                                <th style="width:80px" title="Applies to Gross and Chargeable Weight">Unit</th>
                                <th style="width:90px">CBM</th>
                                <th style="width:140px">Country of Origin</th>
                                <th style="width:90px">DG</th>
                                <th style="min-width:140px">Special Handling</th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-3 mb-3">
            <a href="{{ route('nas-freights.freight-export-bookings.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fa fa-times me-1"></i> Cancel
            </a>
            <button type="submit" class="btn btn-sm btn-success px-4">
                <i class="fa fa-save me-1"></i> {{ $exportBooking ? 'Update' : 'Save' }}
            </button>
        </div>

    </form>

    {{-- ═══ BILLS, EXPENSE & TRANSPORT (edit mode only, read-only; below the action buttons) ═══ --}}
    @if($exportBooking)

    @include('nas-freights.freight-export-bookings._partial-job-panel', ['exportBooking' => $exportBooking])

    @include('nas-freights.freight-export-bookings._bills', ['exportBooking' => $exportBooking])

    @include('nas-freights.freight-export-bookings._expense', ['exportBooking' => $exportBooking])

    @include('nas-freights.freight-export-bookings._transport', ['exportBooking' => $exportBooking])

    @endif
    {{-- /edit-mode sections --}}

    <template id="partyDocumentTemplate">
        @include('nas-freights.freight-export-bookings._party-document', [
            'index' => '__INDEX__',
            'number' => '',
            'partyDocument' => [],
        ])
    </template>

    <template id="itemTemplate">
        <tr>
            <td class="sl-no text-center fw-bold" style="font-size:.72rem;"></td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-item-row"><i
                        class="fa fa-times"></i></button>
            </td>
            <td>
                <select name="items[0][item_type]" class="form-select form-select-sm item-type-sel"
                    style="font-size:.72rem;">
                    <option value="container">Container</option>
                    <option value="package">Package</option>
                </select>
            </td>
            <td>
                <input type="number" name="items[0][quantity]" class="form-control form-control-sm text-center item-qty-input"
                    style="font-size:.72rem;" value="1" min="1" placeholder="1">
            </td>
            <td>
                <select name="items[0][container_size]" data-lookup="container" class="form-select form-select-sm container-size-sel"
                    style="font-size:.72rem;">
                    <option value="">-- Size --</option>
                    @foreach ($containerSizes as $cs)
                        <option value="{{ $cs }}">{{ $cs }}</option>
                    @endforeach
                </select>
                <select name="items[0][package_type]" data-lookup="package" class="form-select form-select-sm package-type-sel d-none"
                    style="font-size:.72rem;">
                    <option value="">-- Type --</option>
                    @foreach ($packageTypes as $pt)
                        <option value="{{ $pt }}">{{ $pt }}</option>
                    @endforeach
                </select>
            </td>
            <td>
                <input type="number" name="items[0][package_qty]"
                    class="form-control form-control-sm text-center pkg-qty-input" style="font-size:.72rem;"
                    min="1" step="1" placeholder="e.g. 500" aria-label="Package quantity inside container">
            </td>
            <td>
                <select name="items[0][package_unit]" data-lookup="package" class="form-select form-select-sm pkg-unit-sel"
                    style="font-size:.72rem;" aria-label="Package unit inside container">
                    <option value="">-- Unit --</option>
                    @foreach ($packageTypes as $pt)
                        <option value="{{ $pt }}">{{ $pt }}</option>
                    @endforeach
                </select>
            </td>
            <td>
                <input type="text" name="items[0][container_no]"
                    class="form-control form-control-sm container-no-input" style="font-size:.72rem;"
                    placeholder="e.g. MSCU1234567">
            </td>
            <td>
                <input type="text" name="items[0][seal_no]" class="form-control form-control-sm seal-no-input"
                    style="font-size:.72rem;" placeholder="e.g. SL1234567">
            </td>
            <td><input type="number" name="items[0][gross_weight]" class="form-control form-control-sm text-end"
                    style="font-size:.72rem;" step="0.001" min="0" placeholder="0" aria-label="Gross weight"></td>
            <td><input type="number" name="items[0][chargeable_weight]" class="form-control form-control-sm text-end"
                    style="font-size:.72rem;" step="0.001" min="0" placeholder="0" aria-label="Chargeable weight"></td>
            <td>
                <select name="items[0][weight_unit]" class="form-select form-select-sm" style="font-size:.72rem;"
                    aria-label="Weight unit for gross and chargeable weight">
                    @foreach ($weightUnits as $wu)
                        <option value="{{ $wu }}">{{ $wu }}</option>
                    @endforeach
                </select>
            </td>
            <td><input type="number" name="items[0][volume_cbm]" class="form-control form-control-sm text-end"
                    style="font-size:.72rem;" step="0.001" min="0" placeholder="0" aria-label="CBM"></td>
            <td><input type="text" name="items[0][country_of_origin]" class="form-control form-control-sm"
                    style="font-size:.72rem;" placeholder="e.g. Bangladesh"></td>
            <td>
                <select name="items[0][is_dangerous_goods]" class="form-select form-select-sm" style="font-size:.72rem;">
                    <option value="0">No DG</option>
                    <option value="1">DG</option>
                </select>
            </td>
            <td><input type="text" name="items[0][special_handling]" class="form-control form-control-sm"
                    style="font-size:.72rem;" placeholder="e.g. Fragile"></td>
        </tr>
    </template>

    {{-- Quick Create Customer Modal --}}
    @if (auth()->user()?->hasPermission('freight.customer.create'))
        <div class="modal fade" id="quickCustomerModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-sm">
                <div class="modal-content">
                    <div class="modal-header py-2" style="background:#0a4f3c;">
                        <h6 class="modal-title text-white mb-0"><i class="fa fa-user-plus me-1"></i> New Export Customer</h6>
                        <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-3">
                        <div class="mb-2">
                            <label class="form-label" style="font-size:.75rem; font-weight:600;">Name <span class="text-danger">*</span></label>
                            <input type="text" id="qc_name" class="form-control form-control-sm" placeholder="e.g. ABC Exports Ltd">
                            <div class="invalid-feedback" id="qc_name_err"></div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" style="font-size:.75rem; font-weight:600;">Phone</label>
                            <input type="text" id="qc_phone" class="form-control form-control-sm" placeholder="e.g. 01700000000">
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-sm btn-success" id="btnSaveQuickCustomer">
                            <i class="fa fa-save me-1"></i> Save &amp; Select
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
    {{-- Quick Create Overseas Agent Modal --}}
    @if (auth()->user()?->hasPermission('freight.overseas-agent.create'))
        <div class="modal fade" id="quickAgentModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header py-2" style="background:#0a4f3c;">
                        <h6 class="modal-title text-white mb-0"><i class="fa fa-globe me-2"></i> Add Overseas Agent</h6>
                        <button type="button" class="btn-close btn-close-white btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-2 mb-2">
                            <div class="col-md-3">
                                <label class="form-label fw-semibold" style="font-size:.78rem;">Agent Code</label>
                                <input type="text" class="form-control form-control-sm bg-light" readonly tabindex="-1" placeholder="Auto Generated">
                            </div>
                            <div class="col-md-9">
                                <label class="form-label fw-semibold" for="qa_name" style="font-size:.78rem;">Agent Name <span class="text-danger">*</span></label>
                                <input type="text" id="qa_name" class="form-control form-control-sm" maxlength="255" placeholder="Company name">
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="qa_country" style="font-size:.78rem;">Country <span class="text-danger">*</span></label>
                                <input type="text" id="qa_country" class="form-control form-control-sm" maxlength="100" placeholder="e.g. Singapore">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="qa_city" style="font-size:.78rem;">City</label>
                                <input type="text" id="qa_city" class="form-control form-control-sm" maxlength="100" placeholder="e.g. Singapore City">
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-12">
                                <label class="form-label fw-semibold" for="qa_address" style="font-size:.78rem;">Address</label>
                                <textarea id="qa_address" class="form-control form-control-sm" rows="2" placeholder="Full address"></textarea>
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="qa_contact_person" style="font-size:.78rem;">Contact Person</label>
                                <input type="text" id="qa_contact_person" class="form-control form-control-sm" maxlength="150" placeholder="Primary contact name">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="qa_designation" style="font-size:.78rem;">Designation</label>
                                <input type="text" id="qa_designation" class="form-control form-control-sm" maxlength="100" placeholder="e.g. Sales Manager">
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold" for="qa_email" style="font-size:.78rem;">Email</label>
                                <input type="email" id="qa_email" class="form-control form-control-sm" maxlength="255" placeholder="agent@email.com">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold" for="qa_phone" style="font-size:.78rem;">Phone</label>
                                <input type="text" id="qa_phone" class="form-control form-control-sm" maxlength="50" placeholder="Office phone">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold" for="qa_mobile" style="font-size:.78rem;">Mobile</label>
                                <input type="text" id="qa_mobile" class="form-control form-control-sm" maxlength="50" placeholder="Mobile number">
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold" for="qa_payment_terms" style="font-size:.78rem;">Payment Terms</label>
                                <input type="text" id="qa_payment_terms" class="form-control form-control-sm" maxlength="100" placeholder="e.g. 30 days net">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label fw-semibold" for="qa_remarks" style="font-size:.78rem;">Remarks</label>
                                <input type="text" id="qa_remarks" class="form-control form-control-sm" placeholder="Any notes">
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="form-check form-switch mt-1">
                            <input class="form-check-input" type="checkbox" id="qa_is_active" checked>
                            <label class="form-check-label" for="qa_is_active" style="font-size:.78rem;">Active</label>
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-sm btn-success" id="btnSaveQuickAgent">
                            <i class="fa fa-save me-1"></i> Save &amp; Select
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    @include('nas-freights.partials._lookup-quick-add')
    <script>
        var existingItems = @json($existingItems);
        var QUICK_STORE_CUSTOMER = '{{ route('nas-freights.freight-export-bookings.quick-store-customer') }}';
        var QUICK_STORE_AGENT = '{{ route('nas-freights.freight-export-bookings.quick-store-overseas-agent') }}';

        $(function() {
            // New job: the next Booking/Job No is only a preview until it is typed over.
            $('#fbBookingNoMode').on('click', function() {
                var $no = $('#fbBookingNo');
                var typing = $no.prop('readonly');

                $no.prop('readonly', !typing).toggleClass('bg-light', !typing);

                if (typing) {
                    $no.attr('name', 'export_booking_no').trigger('focus').trigger('select');
                } else {
                    $no.removeAttr('name').removeClass('is-invalid').val($no.data('next'));
                }

                $(this).find('i').toggleClass('fa-pen', !typing).toggleClass('fa-sync', typing);
                $(this).find('span').text(typing ? 'Auto' : 'Edit');
            });

            function syncExchangeRate() {
                var currency = $('#fbCurrency').val() || 'BDT';
                var $rate = $('#fbExchangeRate');
                var isBdt = currency === 'BDT';

                $rate.attr('placeholder', '1 ' + currency + ' = ? BDT');
                $('#fbExchangeRateReq').toggle(!isBdt);

                if (isBdt) {
                    $rate.val(1).prop('readonly', true).prop('required', false).addClass('bg-light');
                    return;
                }

                $rate.prop('readonly', false).prop('required', true).removeClass('bg-light');
            }

            $('#fbCurrency').on('change', function() {
                syncExchangeRate();
                if (($(this).val() || 'BDT') !== 'BDT') {
                    // A rate belongs to one currency: never carry it over to another.
                    $('#fbExchangeRate').val('').trigger('focus');
                }
            });

            $('#customerSelect').select2({
                theme: 'bootstrap-5',
                placeholder: 'Search customer...',
                allowClear: true,
                minimumInputLength: 1,
                ajax: {
                    url: '{{ route('nas-freights.freight-export-bookings.search-customers') }}',
                    dataType: 'json',
                    delay: 300,
                    data: d => ({
                        q: d.term
                    }),
                    processResults: d => ({
                        results: d
                    })
                },
            });

            $('#salespersonSelect').select2({
                theme: 'bootstrap-5',
                placeholder: 'Search salesperson...',
                allowClear: true,
                minimumInputLength: 1,
                ajax: {
                    url: '{{ route('nas-freights.freight-export-bookings.search-employees') }}',
                    dataType: 'json',
                    delay: 300,
                    data: d => ({
                        q: d.term
                    }),
                    processResults: d => ({
                        results: d
                    })
                },
            });

            $('#overseasAgentSelect').select2({
                theme: 'bootstrap-5',
                placeholder: 'Search overseas agent...',
                allowClear: true,
                minimumInputLength: 1,
                ajax: {
                    url: '{{ route('nas-freights.freight-export-bookings.search-overseas-agents') }}',
                    dataType: 'json',
                    delay: 300,
                    data: d => ({
                        q: d.term
                    }),
                    processResults: d => ({
                        results: d
                    })
                },
            });

            $('#shippingCarrierSelect').select2({
                theme: 'bootstrap-5',
                placeholder: 'Search shipping carrier...',
                allowClear: true,
                minimumInputLength: 1,
                ajax: {
                    url: '{{ route('nas-freights.freight-export-bookings.search-shipping-carriers') }}',
                    dataType: 'json',
                    delay: 300,
                    data: d => ({
                        q: d.term
                    }),
                    processResults: d => ({
                        results: d
                    })
                },
            });

            // Port lists are long, so they are searchable. "Add new" is never filtered out, and it
            // moves below the matches while typing, so Enter picks a matching port.
            $('#fbPol, #fbPod').select2({
                theme: 'bootstrap-5',
                allowClear: true,
                matcher: function(params, data) {
                    var term = $.trim(params.term || '').toUpperCase();

                    return !term || data.id === '__add_new__' || data.text.toUpperCase().indexOf(term) > -1 ? data : null;
                },
                sorter: function(results) {
                    if (!$.trim($('.select2-container--open .select2-search__field').val() || '')) {
                        return results;
                    }

                    return results.slice().sort(function(a, b) {
                        return (a.id === '__add_new__') - (b.id === '__add_new__');
                    });
                }
            });

            reindexPartyDocuments();

            $('#addPartyDocument').on('click', function() {
                addPartyDocument().find('input[type="text"]').first().trigger('focus');
            });

            $(document).on('click', '.remove-party-document', function() {
                var $card = $(this).closest('.pd-card');

                if (!partyDocumentHasValue($card)) {
                    $card.remove();
                    reindexPartyDocuments();
                    return;
                }

                Swal.fire({
                    icon: 'warning',
                    title: 'Remove ' + $card.attr('aria-label') + '?',
                    text: 'The numbers and dates typed in it will be removed when you save.',
                    showCancelButton: true,
                    confirmButtonText: 'Remove',
                    confirmButtonColor: '#dc3545'
                }).then(function(result) {
                    if (result.isConfirmed) {
                        $card.remove();
                        reindexPartyDocuments();
                    }
                });
            });

            $(document).on('input change', '#partyDocumentList .is-invalid', function() {
                $(this).removeClass('is-invalid');
            });

            if (existingItems.length > 0) {
                existingItems.forEach(function(item) {
                    addItemRow(item);
                });
            } else {
                addItemRow();
            }

            $('#addItemRow').on('click', function() {
                addItemRow();
            });

            $(document).on('click', '.remove-item-row', function() {
                if ($('#itemsBody tr').length <= 1) return;
                $(this).closest('tr').remove();
                reindexItems();
            });

            $(document).on('change', '.item-type-sel', function() {
                toggleItemTypeFields($(this).closest('tr'));
            });

            // ── Quick Create Customer ──
            $('#btnQuickCustomer').on('click', function() {
                $('#qc_name').val('').removeClass('is-invalid');
                $('#qc_phone').val('');
                $('#quickCustomerModal').modal('show');
            });

            $('#btnSaveQuickCustomer').on('click', function() {
                var name = $('#qc_name').val().trim();
                if (!name) {
                    $('#qc_name').addClass('is-invalid');
                    $('#qc_name_err').text('Required.');
                    return;
                }
                $('#qc_name').removeClass('is-invalid');

                $('#btnSaveQuickCustomer').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                $.ajax({
                    url: QUICK_STORE_CUSTOMER,
                    method: 'POST',
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        name: name,
                        phone: $('#qc_phone').val().trim()
                    },
                }).done(function(r) {
                    var opt = new Option(r.text, r.id, true, true);
                    $('#customerSelect').append(opt).trigger('change');
                    $('#quickCustomerModal').modal('hide');
                    Swal.fire({ icon: 'success', title: r.message, timer: 1800, showConfirmButton: false });
                }).fail(function(xhr) {
                    var errs = xhr.responseJSON?.errors;
                    if (errs?.name) {
                        $('#qc_name').addClass('is-invalid');
                        $('#qc_name_err').text(errs.name[0]);
                    } else {
                        Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Save failed.' });
                    }
                }).always(function() {
                    $('#btnSaveQuickCustomer').prop('disabled', false).html('<i class="fa fa-save me-1"></i> Save &amp; Select');
                });
            });

            // ── Quick Create Overseas Agent ──
            var quickAgentFields = ['name', 'country', 'city', 'address', 'contact_person', 'designation',
                'email', 'phone', 'mobile', 'payment_terms', 'remarks'
            ];
            var SAVE_AGENT_LABEL = '<i class="fa fa-save me-1"></i> Save &amp; Select';

            function clearQuickAgentErrors() {
                $('#quickAgentModal .is-invalid').removeClass('is-invalid');
                $('#quickAgentModal .invalid-feedback').text('');
            }

            function showQuickAgentError(field, message) {
                $('#qa_' + field).addClass('is-invalid').siblings('.invalid-feedback').text(message);
            }

            $('#btnQuickAgent').on('click', function() {
                clearQuickAgentErrors();
                quickAgentFields.forEach(function(f) { $('#qa_' + f).val(''); });
                $('#qa_is_active').prop('checked', true);
                $('#quickAgentModal').modal('show');
            });

            $('#quickAgentModal').on('shown.bs.modal', function() {
                $('#qa_name').trigger('focus');
            });

            $('#quickAgentModal input[type="text"], #quickAgentModal input[type="email"]').on('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    $('#btnSaveQuickAgent').trigger('click');
                }
            });

            $('#btnSaveQuickAgent').on('click', function() {
                clearQuickAgentErrors();

                var payload = { _token: $('meta[name="csrf-token"]').attr('content') };
                quickAgentFields.forEach(function(f) { payload[f] = $('#qa_' + f).val().trim(); });
                payload.is_active = $('#qa_is_active').is(':checked') ? 1 : 0;

                var missing = false;
                ['name', 'country'].forEach(function(f) {
                    if (!payload[f]) {
                        showQuickAgentError(f, 'Required.');
                        missing = true;
                    }
                });
                if (missing) {
                    return;
                }

                $('#btnSaveQuickAgent').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

                $.ajax({
                    url: QUICK_STORE_AGENT,
                    method: 'POST',
                    data: payload,
                }).done(function(r) {
                    var opt = new Option(r.text, r.id, true, true);
                    $('#overseasAgentSelect').append(opt).trigger('change');
                    $('#quickAgentModal').modal('hide');
                    Swal.fire({ icon: 'success', title: r.message, timer: 1800, showConfirmButton: false });
                }).fail(function(xhr) {
                    var errs = xhr.responseJSON?.errors;
                    if (errs) {
                        Object.keys(errs).forEach(function(f) { showQuickAgentError(f, errs[f][0]); });
                    } else {
                        Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Save failed.' });
                    }
                }).always(function() {
                    $('#btnSaveQuickAgent').prop('disabled', false).html(SAVE_AGENT_LABEL);
                });
            });
        });

        function addItemRow(data) {
            var tmpl = document.getElementById('itemTemplate').content.cloneNode(true);
            var $tr = $(tmpl.querySelector('tr'));
            $('#itemsBody').append($tr);
            var $row = $('#itemsBody tr:last');

            if (data) {
                $row.find('.item-type-sel').val(data.item_type || 'container');
                toggleItemTypeFields($row);
                setLookupValue($row.find('.container-size-sel'), data.container_size);
                setLookupValue($row.find('.package-type-sel'), data.package_type);
                $row.find('.pkg-qty-input').val(data.package_qty || '');
                setLookupValue($row.find('.pkg-unit-sel'), data.package_unit);
                $row.find('[name$="[container_no]"]').val(data.container_no || '');
                $row.find('[name$="[seal_no]"]').val(data.seal_no || '');
                $row.find('[name$="[quantity]"]').val(data.quantity || 1);
                $row.find('[name$="[gross_weight]"]').val(data.gross_weight || '');
                $row.find('[name$="[chargeable_weight]"]').val(data.chargeable_weight || '');
                $row.find('[name$="[weight_unit]"]').val(data.weight_unit || 'KG');
                $row.find('[name$="[volume_cbm]"]').val(data.volume_cbm || '');
                $row.find('[name$="[country_of_origin]"]').val(data.country_of_origin || '');
                $row.find('[name$="[is_dangerous_goods]"]').val(data.is_dangerous_goods == '1' ? '1' : '0');
                $row.find('[name$="[special_handling]"]').val(data.special_handling || '');
            }
            toggleItemTypeFields($row);
            reindexItems();
        }

        function addPartyDocument() {
            var $card = $(document.getElementById('partyDocumentTemplate').content.cloneNode(true).querySelector('.pd-card'));
            $('#partyDocumentList').append($card);
            reindexPartyDocuments();
            return $card;
        }

        function partyDocumentHasValue($card) {
            return $card.find('input').filter(function() {
                return $.trim($(this).val()) !== '';
            }).length > 0;
        }

        // Cards are rendered by the server (saved rows, old input or one empty card) or cloned from the
        // template. Renaming here keeps the posted indexes 0, 1, 2 without gaps and the labels in step.
        function reindexPartyDocuments() {
            $('#partyDocumentList .pd-card').each(function(i) {
                var $card = $(this);
                var number = i + 1;

                $card.attr('aria-label', 'Party Document ' + number);
                $card.find('.pd-number').text(number);
                $card.find('.pd-remove').attr('aria-label', 'Remove Party Document ' + number);

                $card.find('input[data-part]').each(function() {
                    var $input = $(this);
                    var part = $input.attr('data-part');
                    var field = $input.attr('data-field');
                    var id = 'pd' + i + part + field;

                    $input.attr({
                        id: id,
                        name: 'party_documents[' + i + '][' + part + '][' + field + ']'
                    });

                    if (field === 'no') {
                        $input.closest('.pd-grid').find('label').attr('for', id);
                    } else {
                        $input.attr('aria-label', $input.attr('aria-label').replace(/Party Document.*$/, 'Party Document ' + number));
                    }
                });
            });
        }

        function reindexItems() {
            $('#itemsBody tr').each(function(i) {
                var $tr = $(this);
                $tr.find('.sl-no').text(i + 1);
                $tr.find('[name]').each(function() {
                    $(this).attr('name', $(this).attr('name').replace(/items\[\d+\]/, 'items[' + i + ']'));
                });
            });
        }

        function toggleItemTypeFields($row) {
            var type = $row.find('.item-type-sel').val();
            var isContainer = type === 'container';
            $row.find('.container-size-sel').toggleClass('d-none', !isContainer);
            $row.find('.package-type-sel').toggleClass('d-none', isContainer);
            $row.find('.pkg-qty-input, .pkg-unit-sel').prop('disabled', !isContainer);
            $row.find('.container-no-input').prop('disabled', !isContainer);
            $row.find('.seal-no-input').prop('disabled', !isContainer);

            // A container line is always one container: show 1, disabled like Container No / Seal No on package rows.
            // Not submitted while disabled; the server saves quantity 1 for every container line.
            var $qty = $row.find('.item-qty-input');
            if (isContainer) {
                $qty.val(1).prop('disabled', true);
            } else {
                $qty.prop('disabled', false);
            }
        }
    </script>
@endpush
