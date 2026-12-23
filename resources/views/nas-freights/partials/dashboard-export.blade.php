{{-- Freight Export overview on the dashboard. Uses $export from DashboardController. --}}
@push('styles')
<style>
/* darker than the .bg-grad-* cards, so the small white labels stay readable */
.bg-ex-teal   { background: linear-gradient(135deg, #134e4a, #0f766e); }
.bg-ex-amber  { background: linear-gradient(135deg, #78350f, #b45309); }
.bg-ex-blue   { background: linear-gradient(135deg, #1e3a8a, #1d4ed8); }
.bg-ex-purple { background: linear-gradient(135deg, #4c1d95, #6d28d9); }
.bg-ex-slate  { background: linear-gradient(135deg, #1e293b, #475569); }
a.kpi-card:hover, a.kpi-card:focus-visible { color: #fff; filter: brightness(1.1); }
.ex-head { background: #1a6b60; color: #fff; font-size: .82rem; font-weight: 600; }
</style>
@endpush

@php
    $can = $export['can'];
    $statusColors = [
        'Draft'      => '#374151',
        'Confirmed'  => '#15803d',
        'In-Transit' => '#0e7490',
        'Delivered'  => '#1d4ed8',
        'Cancelled'  => '#b91c1c',
    ];
    $statusBadge = fn (string $status) => '<span class="badge" style="font-size:.65rem;background:'.($statusColors[$status] ?? '#374151').'">'.e($status).'</span>';
@endphp

<section class="mt-3" aria-labelledby="export-overview-title">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h5 class="mb-0" id="export-overview-title">
            <i class="fa fa-plane-departure me-2 text-info" aria-hidden="true"></i>Freight Export
            <span class="text-muted small">{{ session('nas_freights_branch_name') }}</span>
        </h5>
        @if($can['createJob'])
        <a href="{{ route('nas-freights.freight-export-bookings.create') }}" class="btn btn-sm btn-success">
            <i class="fa fa-plus me-1" aria-hidden="true"></i>New Export Job
        </a>
        @endif
    </div>

    <div class="row g-3 mb-3">
        @if($can['jobs'])
        <div class="col-6 col-lg">
            <a href="{{ route('nas-freights.freight-export-bookings.index') }}" class="card kpi-card bg-ex-teal p-3 h-100 text-decoration-none">
                <div class="kpi-val">{{ number_format($export['jobsTotal']) }}</div>
                <div class="kpi-lbl">Export Jobs</div>
                <div class="kpi-sub">This month: {{ $export['jobsMonth'] }}</div>
                <i class="fa fa-ship kpi-icon" aria-hidden="true"></i>
            </a>
        </div>
        <div class="col-6 col-lg">
            <a href="{{ route('nas-freights.freight-export-bookings.index') }}" class="card kpi-card bg-ex-amber p-3 h-100 text-decoration-none">
                <div class="kpi-val">{{ number_format($export['statusCounts']->only(['Draft', 'Confirmed', 'In-Transit'])->sum()) }}</div>
                <div class="kpi-lbl">Open Jobs</div>
                <div class="kpi-sub">In-Transit: {{ $export['statusCounts']['In-Transit'] }}</div>
                <i class="fa fa-hourglass-half kpi-icon" aria-hidden="true"></i>
            </a>
        </div>
        @endif
        @if($can['bills'])
        <div class="col-6 col-lg">
            <a href="{{ route('nas-freights.freight-export-booking-bills.index') }}" class="card kpi-card bg-ex-blue p-3 h-100 text-decoration-none">
                <div class="kpi-val" style="font-size:1.3rem">৳{{ number_format($export['billedMonth'], 0) }}</div>
                <div class="kpi-lbl">Billed (Month)</div>
                <div class="kpi-sub">
                    Draft bills: {{ $export['draftBills'] }}@isset($export['unbilledJobs']) · Jobs not billed: {{ $export['unbilledJobs'] }}@endisset
                </div>
                <i class="fa fa-file-invoice-dollar kpi-icon" aria-hidden="true"></i>
            </a>
        </div>
        @endif
        @if($can['expense'])
        <div class="col-6 col-lg">
            <div class="card kpi-card bg-ex-purple p-3 h-100">
                <div class="kpi-val" style="font-size:1.3rem">৳{{ number_format($export['expenseMonth'], 0) }}</div>
                <div class="kpi-lbl">Export Expense (Month)</div>
                <i class="fa fa-receipt kpi-icon" aria-hidden="true"></i>
            </div>
        </div>
        @endif
        @if($can['transport'])
        <div class="col-6 col-lg">
            <div class="card kpi-card bg-ex-slate p-3 h-100">
                <div class="kpi-val" style="font-size:1.3rem">৳{{ number_format($export['transportMonth'], 0) }}</div>
                <div class="kpi-lbl">Transport (Month)</div>
                <i class="fa fa-truck kpi-icon" aria-hidden="true"></i>
            </div>
        </div>
        @endif
    </div>

    @if($can['jobs'])
    <div class="row g-3 mb-3">
        <div class="col-lg-3">
            <div class="card h-100">
                <div class="card-header py-2 ex-head">Job Status</div>
                <div class="card-body py-2 px-3">
                    @foreach($export['statusCounts'] as $status => $count)
                    <div class="status-item">
                        {!! $statusBadge($status) !!}
                        <span class="fw-bold">{{ $count }}</span>
                    </div>
                    <div class="status-bar mb-2" style="background:#e9ecef" aria-hidden="true">
                        <div class="status-bar" style="width:{{ round($count / max(1, $export['jobsTotal']) * 100) }}%;background:{{ $statusColors[$status] }}"></div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-lg-9">
            <div class="card h-100">
                <div class="card-header py-2 ex-head">Recent Export Jobs</div>
                <div class="card-body p-0 dash-table-wrap">
                    <table class="table table-hover table-striped table-bordered mb-0 dash-table">
                        <thead>
                            <tr>
                                <th scope="col">Job No</th>
                                <th scope="col">Date</th>
                                <th scope="col">Customer</th>
                                <th scope="col">Route</th>
                                <th scope="col">Status</th>
                                @if($can['bills'])<th scope="col">Billed</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($export['recentJobs'] as $job)
                            <tr>
                                <td class="fw-bold">
                                    @if($can['viewJob'])
                                    <a href="{{ route('nas-freights.freight-export-bookings.show', $job) }}" class="text-decoration-none">{{ $job->export_booking_no }}</a>
                                    @else
                                    {{ $job->export_booking_no }}
                                    @endif
                                </td>
                                <td>{{ $job->booking_date?->format('d-M-Y') }}</td>
                                <td>{{ $job->customer?->name ?? '—' }}</td>
                                <td>{{ $job->pol ?? '—' }} → {{ $job->pod ?? '—' }}</td>
                                <td>{!! $statusBadge($job->status) !!}</td>
                                @if($can['bills'])
                                <td>
                                    <span class="badge {{ $job->bills_exists ? 'bg-success' : 'bg-secondary' }}" style="font-size:.65rem">{{ $job->bills_exists ? 'Billed' : 'Not billed' }}</span>
                                </td>
                                @endif
                            </tr>
                            @empty
                            <tr>
                                <td colspan="{{ $can['bills'] ? 6 : 5 }}" class="text-center text-muted py-3">No export jobs in this branch yet.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($can['bills'])
    <div class="card">
        <div class="card-header py-2 ex-head">Recent Export Bills</div>
        <div class="card-body p-0 dash-table-wrap">
            <table class="table table-hover table-striped table-bordered mb-0 dash-table">
                <thead>
                    <tr>
                        <th scope="col">Bill No</th>
                        <th scope="col">Date</th>
                        <th scope="col">Job No</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Bill To</th>
                        <th scope="col" class="text-end">Amount (BDT)</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($export['recentBills'] as $bill)
                    <tr>
                        <td class="fw-bold">
                            @if($can['viewBill'])
                            <a href="{{ route('nas-freights.freight-export-booking-bills.show', $bill) }}" class="text-decoration-none">{{ $bill->bill_no }}</a>
                            @else
                            {{ $bill->bill_no }}
                            @endif
                        </td>
                        <td>{{ $bill->bill_date?->format('d-M-Y') ?? '—' }}</td>
                        <td>{{ $bill->jobRefNo() ?? '—' }}</td>
                        <td>{{ $bill->exportBooking?->customer?->name ?? '—' }}</td>
                        <td>{{ $bill->bill_type }}</td>
                        <td class="text-end fw-bold">{{ number_format($bill->totalWithVatBdt(), 2) }}</td>
                        <td>{!! $statusBadge($bill->status) !!}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-3">No export bills in this branch yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif
</section>
