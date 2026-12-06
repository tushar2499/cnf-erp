{{-- The customer's bill rules: the commission rule of each case, the fixed charges and the notes, as a list to read.
     Nothing here is filled in, checked or blocked (the commission rule line in the Summary does the only filling).
     Hidden until the selected job's customer has any of them (the script shows it). It also shows when they could not be loaded.
     The card starts closed: the header is the button that opens it. The count stays visible while it is closed. --}}
<section class="section-card rules-card d-none" id="rulesCard" aria-labelledby="rulesPanelTitle">
    <button type="button" class="rules-header rules-toggle" id="rulesToggle" aria-expanded="false" aria-controls="rulesBody">
        <span class="rules-header-icon" aria-hidden="true"><i class="fa fa-clipboard-list"></i></span>
        <span id="rulesPanelTitle">Bill Rules</span>
        <span id="rulesCount" class="rules-count"></span>
        <span class="rules-toggle-end">
            <span id="rulesSpinner" class="spinner-border spinner-border-sm d-none" role="status">
                <span class="visually-hidden">Loading bill rules</span>
            </span>
            <span class="rules-toggle-text" id="rulesToggleText" aria-hidden="true">Show</span>
            <i class="fa fa-chevron-down rules-chevron" aria-hidden="true"></i>
        </span>
    </button>
    <div class="rules-body" id="rulesBody" hidden>
        {{-- Shows a message for every state but "ready", where it stays for screen readers only --}}
        <div class="rules-note" id="rulesNote" role="status" aria-live="polite">Select a job to see the bill rules of its customer.</div>
        <div class="rules-retry d-none" id="rulesRetryWrap">
            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" id="rulesRetry">Try again</button>
        </div>
        {{-- Shown only when the customer has many rules --}}
        <div class="rules-filter d-none" id="rulesFilterWrap">
            <label class="visually-hidden" for="rulesFilter">Filter the bill rules</label>
            <input type="search" id="rulesFilter" class="form-control bill-input" placeholder="Filter rules…" autocomplete="off">
        </div>
        <div class="rules-scroll d-none" id="rulesList" tabindex="0" role="region" aria-label="Bill rules of the customer"></div>
    </div>
</section>
