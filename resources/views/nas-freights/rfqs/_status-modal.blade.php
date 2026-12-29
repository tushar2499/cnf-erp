{{-- The status popup of the RFQ list: the record on top, the choice in a footer that stays in view. --}}
<div class="modal fade" id="statusModal" tabindex="-1" aria-labelledby="statusModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" id="statusForm" novalidate>
            <div class="modal-header py-2">
                <h5 class="modal-title fs-6 fw-bold" id="statusModalTitle">Update Status · <span id="statusRfqNo"></span></h5>
                <span class="status-pill ms-auto me-3" id="statusCurrent"></span>
                <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body" id="statusInfo" aria-live="polite"></div>

            <div class="modal-footer d-block">
                <div class="alert alert-danger py-2 small d-none" id="statusError" role="alert"></div>

                <div class="row g-2 align-items-start">
                    <fieldset class="col-12 col-md-7">
                        <legend class="info-label mb-1">New Status</legend>
                        <div class="btn-group status-choice" role="group">
                            <input type="radio" class="btn-check" name="status" id="statusPending" value="Pending" autocomplete="off">
                            <label class="btn btn-outline-warning text-dark" for="statusPending">
                                <i class="fa fa-paper-plane me-1" aria-hidden="true"></i>Pending
                            </label>
                            <input type="radio" class="btn-check" name="status" id="statusWin" value="Win" autocomplete="off">
                            <label class="btn btn-outline-success" for="statusWin">
                                <i class="fa fa-thumbs-up me-1" aria-hidden="true"></i>Win
                            </label>
                            <input type="radio" class="btn-check" name="status" id="statusLose" value="Lose" autocomplete="off">
                            <label class="btn btn-outline-danger" for="statusLose">
                                <i class="fa fa-thumbs-down me-1" aria-hidden="true"></i>Lose
                            </label>
                        </div>
                    </fieldset>

                    <div class="col-12 col-md-5 d-none" id="statusLostWrap">
                        <label class="info-label mb-1 d-block" for="statusLostReason">Lost Reason <span class="text-danger">*</span></label>
                        <select class="form-select" name="lost_reason" id="statusLostReason" aria-describedby="statusLostError">
                            <option value="">Select lost reason</option>
                            @foreach ($lostReasons as $reason)
                                <option value="{{ $reason }}">{{ $reason }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" id="statusLostError" role="alert">Select the lost reason.</div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="statusSave" disabled>
                        <span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
                        <i class="fa fa-check me-1" aria-hidden="true"></i>Update Status
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
