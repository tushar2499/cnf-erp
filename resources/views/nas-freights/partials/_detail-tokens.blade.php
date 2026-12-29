{{-- Colour tokens and shared classes of the RFQ and import booking/job view pages. Include inside @push('styles'). --}}
<style>
:root {
    --nf-brand:#0a4f3c;
    --nf-brand-light:#14b8a6;
    --nf-brand-tint:#f4faf8;
    --nf-brand-soft:#e8f5f1;
    --nf-brand-border:#c8e6de;
    --nf-on-brand:#fff;
    --nf-value:#1e293b;
    --nf-text:#374151;
    --nf-label:#5b6882;
    --nf-divider:#adb5bd;
    --nf-border:#dee2e6;
    --nf-row-border:#f0f0f0;
    --nf-table-head:#f1f3f5;
    --nf-radius:.35rem;

    --nf-neutral-bg:#e2e8f0;  --nf-neutral-text:#475569;
    --nf-warning-bg:#fef9c3;  --nf-warning-text:#92400e;
    --nf-success-bg:#dcfce7;  --nf-success-text:#166534;
    --nf-danger-bg:#fee2e2;   --nf-danger-text:#991b1b;
    --nf-info-bg:#dbeafe;     --nf-info-text:#1e40af;
    --nf-accent-bg:#ede9fe;   --nf-accent-text:#5b21b6;
}
.info-label   { font-size:.68rem; font-weight:700; color:var(--nf-label); text-transform:uppercase; letter-spacing:.04em; margin-bottom:.1rem; }
.info-value   { font-size:.82rem; color:var(--nf-value); overflow-wrap:anywhere; }
.info-sub     { font-size:.7rem; color:var(--nf-label); margin-top:.05rem; }
.section-card { border:1px solid var(--nf-border); border-radius:var(--nf-radius); margin-bottom:.9rem; }
.form-header  { background:linear-gradient(135deg,var(--nf-brand),var(--nf-brand-light)); color:var(--nf-on-brand); padding:.45rem .9rem; border-radius:var(--nf-radius) var(--nf-radius) 0 0; font-weight:600; font-size:.78rem; }
.section-body { padding:.65rem .85rem; }
.cargo-table th { background:var(--nf-table-head); font-size:.68rem; font-weight:700; padding:.25rem .5rem; white-space:nowrap; }
.cargo-table td { font-size:.75rem; padding:.3rem .5rem; vertical-align:middle; }
.status-pill  { font-size:.85rem; padding:.35rem .85rem; border-radius:2rem; font-weight:700; display:inline-block; }
</style>
