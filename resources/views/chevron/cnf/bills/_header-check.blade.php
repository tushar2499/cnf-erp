{{-- The information the bill print headers show (context/plans/040), for the selected job: each field with the label the
     print uses, its value, or "Missing" when the print would show it blank. Nothing here fills in, checks or blocks a bill.
     Shown once a job is chosen. Its title is the job number. It starts closed: the header is the button that opens it. --}}
<div class="hdr-check d-none" id="headerCheck">
    <button type="button" class="hdr-toggle" id="headerToggle" aria-expanded="false" aria-controls="headerBody">
        <span class="hdr-icon" aria-hidden="true"><i class="fa fa-file-alt"></i></span>
        <span class="visually-hidden">Print header details of job </span>
        <span id="headerTitle">{{ old('job_no', $bill?->job_no) }}</span>
        <span class="hdr-toggle-end">
            <span id="headerSpinner" class="spinner-border spinner-border-sm d-none" role="status">
                <span class="visually-hidden">Loading print header details</span>
            </span>
            <span class="hdr-toggle-text" id="headerToggleText" aria-hidden="true">Show</span>
            <i class="fa fa-chevron-down hdr-chevron" aria-hidden="true"></i>
        </span>
    </button>
    <div class="hdr-body" id="headerBody" hidden>
        <div class="hdr-note" id="headerNote" role="status" aria-live="polite">Select a job to see its print header details.</div>
        <div class="hdr-retry d-none" id="headerRetryWrap">
            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="headerRetry">Try again</button>
        </div>
        <div class="hdr-scroll d-none" id="headerList" tabindex="0" role="region" aria-label="Print header details of the job"></div>
    </div>
</div>
