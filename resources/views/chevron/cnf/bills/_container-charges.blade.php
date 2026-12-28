{{-- Container charges (context/plans/093), on every bill. For a customer with a charge per container: every fixed charge
     of the chosen case with its rate, quantity, amount and VAT, before any is added to the bill. For any other bill the
     box says why it lists nothing, and those customers keep the "Add customer charges" button of Bill Items. Open job and
     Refresh are always there. The script fills the box. Nothing here is submitted. --}}
<section class="section-card" id="containerCharges" aria-labelledby="containerChargesTitle">
    <div class="form-header d-flex justify-content-between align-items-center gap-2">
        <span id="containerChargesTitle"><i class="fa fa-boxes-stacked me-1" aria-hidden="true"></i> Container Charges</span>
        <span class="d-flex gap-1">
            {{-- A greyed out link takes no hover, so its wrapper carries the reason --}}
            <span class="d-inline-flex" id="containerJobWrap" title="Select a job first.">
                <a class="btn btn-sm btn-light py-0 px-2 disabled" id="containerJobLink" role="link" aria-disabled="true"
                    target="_blank" rel="noopener">
                    <i class="fa fa-pen me-1" aria-hidden="true"></i> Open job<span class="visually-hidden"> (opens in a new tab)</span>
                </a>
            </span>
            <button type="button" class="btn btn-sm btn-light py-0 px-2" id="containerRefresh" disabled>
                <i class="fa fa-rotate me-1" aria-hidden="true"></i> Refresh
            </button>
        </span>
    </div>
    <div class="section-body p-0">
        <div class="container-job" id="containerJobText"></div>
        <div class="container-note" id="containerNote" role="status" aria-live="polite"></div>
        <div class="table-responsive d-none" id="containerTableWrap">
            <table class="table table-sm table-bordered mb-0" id="containerTable">
                <caption class="visually-hidden">The customer's charges for this job</caption>
                <thead>
                    <tr>
                        <th scope="col">Charge</th>
                        <th scope="col" class="num">Rate</th>
                        <th scope="col" class="num">Qty</th>
                        <th scope="col" class="num">Amount</th>
                        <th scope="col" class="num">VAT</th>
                    </tr>
                </thead>
                <tbody id="containerRows"></tbody>
            </table>
        </div>
        <div class="container-foot d-none" id="containerFoot">
            <span class="container-total" id="containerTotal"></span>
            <button type="button" class="btn btn-sm btn-success" id="addContainerCharges">Add to bill</button>
        </div>
    </div>
</section>
