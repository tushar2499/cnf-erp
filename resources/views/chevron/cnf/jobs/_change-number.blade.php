<div class="modal fade" id="changeNumberModal" tabindex="-1" aria-labelledby="changeNumberTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="changeNumberForm" method="POST" action="{{ route('chevron.cnf.jobs.number.update', $job->id) }}" novalidate>
            @csrf
            @method('PATCH')
            <div class="modal-header">
                <h5 class="modal-title" id="changeNumberTitle">Change Job No</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Current: <strong data-current-number>{{ $job->job_no }}</strong></p>
                <label for="newNumber" class="form-label">New Job No</label>
                <input type="text" class="form-control" id="newNumber" name="number" value="{{ $job->job_no }}" maxlength="100" autocomplete="off"
                    placeholder="e.g. {{ $job->job_no }}" aria-describedby="newNumberError" required>
                <div class="invalid-feedback" id="newNumberError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>Save
                </button>
            </div>
        </form>
    </div>
</div>

@include('chevron.cnf._change-number-script')
