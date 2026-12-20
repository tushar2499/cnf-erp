{{-- "Quick add" modals. They sit outside the booking form, and each one posts to the record's own store route.
     Each one has the fields of the record's own add form: a field added there belongs here too.
     The code of a new record is generated, so it has no field. --}}

{{-- Same fields as Stakeholders > Customers --}}
@if (auth()->user()?->hasPermission('freight.customer.create'))
    <div class="modal fade quick-add" id="quickCustomerModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="quickCustomerTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('nas-freights.stakeholders.customers.store') }}" novalidate>
                @csrf
                {{-- The module fixes the business type, so there is no dropdown for it. --}}
                <input type="hidden" name="business_type" value="import">

                <div class="modal-header py-2">
                    <h6 class="modal-title" id="quickCustomerTitle">New Import Customer</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 small d-none quick-add-error" role="alert"></div>
                    <div class="row g-2">
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickCustomerPrefix">Customer Prefix <span class="text-danger">*</span></label>
                            <select name="id_prefix" id="quickCustomerPrefix" class="form-select fb-input fb-choice">
                                <option value="CUS-">CUS-</option>
                                <option value="CLI-">CLI-</option>
                                <option value="CT-">CT-</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="fb-label" for="quickCustomerGroup">Customer Group</label>
                            <select name="customer_group" id="quickCustomerGroup" class="form-select fb-input fb-choice">
                                <option value="">Select group</option>
                                @foreach ($customerGroups as $customerGroup)
                                    <option value="{{ $customerGroup }}">{{ $customerGroup }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="fb-label" for="quickCustomerName">Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="quickCustomerName" class="form-control fb-input" maxlength="255"
                                placeholder="e.g. ABC Imports Ltd" required>
                        </div>
                        <div class="col-12">
                            <label class="fb-label" for="quickCustomerMushakName">Mushak Customer Name <span class="text-muted fw-normal">(optional, used on Mushak-6.3)</span></label>
                            <input type="text" name="mushak_customer_name" id="quickCustomerMushakName" class="form-control fb-input" maxlength="255"
                                placeholder="Leave blank to use the customer name">
                        </div>
                        <div class="col-12">
                            <label class="fb-label" for="quickCustomerAddress">Address</label>
                            <textarea name="address" id="quickCustomerAddress" class="form-control fb-input" rows="2"
                                placeholder="e.g. 12 Agrabad C/A, Chattogram"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="fb-label" for="quickCustomerMushakAddress">Mushak Address <span class="text-muted fw-normal">(optional, used on Mushak-6.3)</span></label>
                            <textarea name="mushak_address" id="quickCustomerMushakAddress" class="form-control fb-input" rows="2" maxlength="1000"
                                placeholder="Leave blank to use the bill address"></textarea>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickCustomerBin">BIN No</label>
                            <input type="text" name="tin_bin_nid" id="quickCustomerBin" class="form-control fb-input" maxlength="255"
                                placeholder="e.g. 000123456-0101">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickCustomerMobile">Mobile</label>
                            <input type="tel" name="mobile" id="quickCustomerMobile" class="form-control fb-input" maxlength="30"
                                placeholder="e.g. 01700000000">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickCustomerEmail">Email</label>
                            <input type="email" name="email" id="quickCustomerEmail" class="form-control fb-input" maxlength="255"
                                placeholder="e.g. accounts@example.com">
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success">
                        <i class="fa fa-save me-1" aria-hidden="true"></i> Save &amp; Select
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- Same fields as Settings > Overseas Agents --}}
@if (auth()->user()?->hasPermission('freight.overseas-agent.create'))
    <div class="modal fade quick-add" id="quickAgentModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="quickAgentTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('nas-freights.settings.overseas-agents.store') }}" novalidate>
                @csrf

                <div class="modal-header py-2">
                    <h6 class="modal-title" id="quickAgentTitle">New Overseas Agent</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 small d-none quick-add-error" role="alert"></div>
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="fb-label" for="quickAgentName">Agent Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="quickAgentName" class="form-control fb-input" maxlength="255"
                                placeholder="e.g. Oceanic Logistics Pte Ltd" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="fb-label" for="quickAgentCountry">Country <span class="text-danger">*</span></label>
                            <input type="text" name="country" id="quickAgentCountry" class="form-control fb-input" maxlength="100"
                                placeholder="e.g. Singapore" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="fb-label" for="quickAgentCity">City</label>
                            <input type="text" name="city" id="quickAgentCity" class="form-control fb-input" maxlength="100"
                                placeholder="e.g. Singapore City">
                        </div>
                        <div class="col-12">
                            <label class="fb-label" for="quickAgentAddress">Address</label>
                            <textarea name="address" id="quickAgentAddress" class="form-control fb-input" rows="2"
                                placeholder="e.g. 10 Anson Road, Singapore"></textarea>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="fb-label" for="quickAgentContact">Contact Person</label>
                            <input type="text" name="contact_person" id="quickAgentContact" class="form-control fb-input" maxlength="150"
                                placeholder="e.g. Primary contact name">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="fb-label" for="quickAgentDesignation">Designation</label>
                            <input type="text" name="designation" id="quickAgentDesignation" class="form-control fb-input" maxlength="100"
                                placeholder="e.g. Sales Manager">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickAgentEmail">Email</label>
                            <input type="email" name="email" id="quickAgentEmail" class="form-control fb-input" maxlength="255"
                                placeholder="e.g. agent@example.com">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickAgentPhone">Phone</label>
                            <input type="tel" name="phone" id="quickAgentPhone" class="form-control fb-input" maxlength="50"
                                placeholder="e.g. +65 6123 4567">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickAgentMobile">Mobile</label>
                            <input type="tel" name="mobile" id="quickAgentMobile" class="form-control fb-input" maxlength="50"
                                placeholder="e.g. +65 9123 4567">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="fb-label" for="quickAgentPaymentTerms">Payment Terms</label>
                            <input type="text" name="payment_terms" id="quickAgentPaymentTerms" class="form-control fb-input" maxlength="100"
                                placeholder="e.g. 30 days net">
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="fb-label" for="quickAgentRemarks">Remarks</label>
                            <input type="text" name="remarks" id="quickAgentRemarks" class="form-control fb-input"
                                placeholder="e.g. Handles China shipments">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch quick-add-switch">
                                {{-- An unticked box sends nothing, which the server would read as active. --}}
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="quickAgentActive" checked>
                                <label class="form-check-label" for="quickAgentActive">Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success">
                        <i class="fa fa-save me-1" aria-hidden="true"></i> Save &amp; Select
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- Same fields as Settings > Shipping Carriers. Shipping lines, airlines and transporters are one list,
     so they share this modal and the button sets its title. --}}
@if (auth()->user()?->hasPermission('freight.shipping-carrier.create'))
    <div class="modal fade quick-add" id="quickCarrierModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="quickCarrierTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('nas-freights.settings.shipping-carriers.store') }}" novalidate>
                @csrf

                <div class="modal-header py-2">
                    <h6 class="modal-title" id="quickCarrierTitle">New Carrier</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 small d-none quick-add-error" role="alert"></div>
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="fb-label" for="quickCarrierName">Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="quickCarrierName" class="form-control fb-input" maxlength="255"
                                placeholder="e.g. Maersk Line" required>
                        </div>
                        <div class="col-12">
                            <label class="fb-label" for="quickCarrierScac">SCAC Code</label>
                            <input type="text" name="scac_code" id="quickCarrierScac" class="form-control fb-input" maxlength="20"
                                placeholder="e.g. MAEU">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch quick-add-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="quickCarrierActive" checked>
                                <label class="form-check-label" for="quickCarrierActive">Active</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success">
                        <i class="fa fa-save me-1" aria-hidden="true"></i> Save &amp; Select
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
