{{-- Who created and last updated a record. @include('shared.audit._info', ['record' => $job]) --}}
@php
    $audit = $record->auditInfo();
@endphp
<div class="card mb-3 d-print-none">
    <div class="card-body py-2">
        <dl class="row g-2 mb-0 small">
            <div class="col-12 col-sm-6">
                <dt class="text-body-secondary">Created by</dt>
                <dd class="mb-0 text-break">
                    <span class="fw-semibold">{{ $audit['created_by'] }}</span>
                    @if ($audit['created_at'])
                        <span class="text-body-secondary">· {{ $audit['created_at'] }}</span>
                    @endif
                </dd>
            </div>
            <div class="col-12 col-sm-6">
                <dt class="text-body-secondary">Last updated by</dt>
                <dd class="mb-0 text-break">
                    <span class="fw-semibold">{{ $audit['updated_by'] }}</span>
                    @if ($audit['updated_at'])
                        <span class="text-body-secondary">· {{ $audit['updated_at'] }}</span>
                    @endif
                </dd>
            </div>
        </dl>
    </div>
</div>
