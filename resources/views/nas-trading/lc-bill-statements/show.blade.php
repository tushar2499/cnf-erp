@extends('nas-trading.layouts.app')
@section('title', 'LC Bill Statement — ' . $lcBillStatement->bill_no)
@push('styles')
<style>
.info-card { background:#fff; border:1px solid #dee2e6; border-radius:.5rem; margin-bottom:1rem; }
.info-header { background:#0c2340; color:#fff; padding:.45rem 1rem; font-size:.8rem; font-weight:700; border-radius:.5rem .5rem 0 0; }
.info-body { padding:.75rem 1rem; }
.info-label { font-size:.72rem; color:#6c757d; text-transform:uppercase; }
.info-value { font-size:.85rem; font-weight:600; }
.stmt-table th { background:#1a6b60; color:#fff; font-size:.77rem; padding:.4rem .5rem; white-space:nowrap; }
.stmt-table td { font-size:.8rem; padding:.35rem .5rem; vertical-align:middle; white-space:nowrap; }
.table-scroll-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
#lcEntriesTable thead tr.dt-search-row th {
    background:#fff; color:#333; padding:.3rem .4rem;
}
#lcEntriesTable thead tr.dt-search-row th input.form-control {
    min-width:80px; width:100%; font-size:.72rem; padding:.25rem .4rem;
}

@media print {
    .top-navbar, .mobile-context-bar, .sidebar, footer, .d-print-none { display:none !important; }
    .main-content { margin-left:0 !important; padding:0.5rem !important; }
    body { background:#fff !important; font-size:9px !important; }
    .info-card { border:1px solid #ccc; border-radius:0; margin-bottom:.35rem; page-break-inside:avoid; }
    .info-header { background:#0c2340 !important; color:#fff !important; -webkit-print-color-adjust:exact; print-color-adjust:exact; padding:.3rem .6rem; font-size:.7rem; }
    .stmt-table th { background:#1a6b60 !important; color:#fff !important; -webkit-print-color-adjust:exact; print-color-adjust:exact; padding:.25rem .35rem; font-size:.65rem; }
    .stmt-table td { padding:.2rem .35rem; font-size:.65rem; }
    a[href]::after { content:none !important; }
    .container-fluid { padding:0 !important; }
}
</style>
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
    <div>
        <h4 class="mb-0"><i class="fa fa-file-alt me-2 text-success"></i> {{ $lcBillStatement->bill_no }}</h4>
        <small class="text-muted">{{ $lcBillStatement->bill_date?->format('d-M-Y') }}</small>
    </div>
    <div class="d-flex gap-2">
        @if ($lcBillStatement->status === 'Draft')
            <a href="{{ route('nas-trading.lc-bill-statements.edit', $lcBillStatement->id) }}" class="btn btn-sm btn-outline-primary">
                <i class="fa fa-edit me-1"></i>Edit
            </a>
            <button class="btn btn-sm btn-outline-success" id="btnConfirm">
                <i class="fa fa-check me-1"></i>Confirm
            </button>
        @endif
        <div class="btn-group">
            <button type="button" class="btn btn-sm btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa fa-print me-1"></i>View / Print
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><h6 class="dropdown-header" style="font-size:.7rem;color:#6c757d;">LC Commission</h6></li>
                <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.commission-bill', $lcBillStatement->id) }}" target="_blank"><i class="fa fa-print me-2 text-secondary"></i>LC Commission Bills (All)</a></li>
                <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.commission-statement', $lcBillStatement->id) }}" target="_blank"><i class="fa fa-file-alt me-2 text-secondary"></i>LC Commission Bill Statement</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header" style="font-size:.7rem;color:#6c757d;">C&amp;F Bill</h6></li>
                <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.cnf-dues', $lcBillStatement->id) }}" target="_blank"><i class="fa fa-file-invoice me-2 text-secondary"></i>C&amp;F Bill (All)</a></li>
                <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.bill-statement', $lcBillStatement->id) }}" target="_blank"><i class="fa fa-receipt me-2 text-secondary"></i>C&amp;F Bill Statement</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header" style="font-size:.7rem;color:#6c757d;">LC Closing Bill</h6></li>
                <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.lc-closing-bill-all', $lcBillStatement->id) }}" target="_blank"><i class="fa fa-print me-2 text-secondary"></i>LC Closing Bills (All)</a></li>
                <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.lc-closing-statement', $lcBillStatement->id) }}" target="_blank"><i class="fa fa-file-alt me-2 text-secondary"></i>LC Closing Statement</a></li>
            </ul>
        </div>
        <a href="{{ route('nas-trading.lc-bill-statements.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1"></i>Back
        </a>
    </div>
</div>

{{-- ======== PRINT LAYOUT ======== --}}
<div class="d-none d-print-block">
    <table style="width:100%;border-collapse:collapse;margin-bottom:.6rem;font-size:.72rem;">
        <tbody>
            <tr>
                <td style="width:25%;padding:.25rem .5rem;color:#555;font-size:.62rem;text-transform:uppercase;">Bill No</td>
                <td style="width:25%;padding:.25rem .5rem;font-weight:600;color:#000;">{{ $lcBillStatement->bill_no }}</td>
                <td style="width:25%;padding:.25rem .5rem;color:#555;font-size:.62rem;text-transform:uppercase;">Bill Date</td>
                <td style="width:25%;padding:.25rem .5rem;font-weight:600;color:#000;">{{ $lcBillStatement->bill_date?->format('d-M-Y') }}</td>
            </tr>
            <tr>
                <td style="padding:.25rem .5rem;color:#555;font-size:.62rem;text-transform:uppercase;">Customer</td>
                <td style="padding:.25rem .5rem;font-weight:600;color:#000;">
                    {{ $lcBillStatement->customer?->company_name ?? '-' }}
                    @if ($lcBillStatement->customer?->address)
                        <div style="font-weight:400;font-size:.6rem;color:#555;margin-top:.1rem;">{{ $lcBillStatement->customer->address }}</div>
                    @endif
                </td>
                <td style="padding:.25rem .5rem;color:#555;font-size:.62rem;text-transform:uppercase;">Status</td>
                <td style="padding:.25rem .5rem;font-weight:600;color:#000;">{{ $lcBillStatement->status }}</td>
            </tr>
            @if ($lcBillStatement->note)
            <tr>
                <td style="padding:.25rem .5rem;color:#555;font-size:.62rem;text-transform:uppercase;">Note</td>
                <td colspan="3" style="padding:.25rem .5rem;color:#000;">{{ $lcBillStatement->note }}</td>
            </tr>
            @endif
            @if ($lcBillStatement->enclosed)
            <tr>
                <td style="padding:.25rem .5rem;color:#555;font-size:.62rem;text-transform:uppercase;">Enclosed</td>
                <td colspan="3" style="padding:.25rem .5rem;color:#000;">{{ $lcBillStatement->enclosed }}</td>
            </tr>
            @endif
        </tbody>
    </table>

    <table style="width:100%;border-collapse:collapse;font-size:.72rem;">
        <thead>
            <tr>
                <th style="border:1px solid #999;padding:.25rem .4rem;width:30px;text-align:center;font-size:.65rem;font-weight:700;color:#000;">#</th>
                <th style="border:1px solid #999;padding:.25rem .4rem;font-size:.65rem;font-weight:700;color:#000;">PFI No</th>
                <th style="border:1px solid #999;padding:.25rem .4rem;font-size:.65rem;font-weight:700;color:#000;">LC No</th>
                <th style="border:1px solid #999;padding:.25rem .4rem;font-size:.65rem;font-weight:700;color:#000;">LC Date</th>
                <th style="border:1px solid #999;padding:.25rem .4rem;font-size:.65rem;font-weight:700;color:#000;">LC Retirement Date</th>
                <th style="border:1px solid #999;padding:.25rem .4rem;text-align:right;font-size:.65rem;font-weight:700;color:#000;">LC RT Value (BDT)</th>
                <th style="border:1px solid #999;padding:.25rem .4rem;text-align:right;font-size:.65rem;font-weight:700;color:#000;">Commission %</th>
                <th style="border:1px solid #999;padding:.25rem .4rem;text-align:right;font-size:.65rem;font-weight:700;color:#000;">Commission Amt (BDT)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lcBillStatement->items as $i => $item)
            <tr>
                @php
                    $itemFirstRt = $item->lc?->rtValues?->sortBy('date')->first();
                    $itemRetirementDate = $itemFirstRt?->date ?? $item->lc?->lc_retirement_date;
                @endphp
                <td style="border:1px solid #999;padding:.25rem .4rem;text-align:center;color:#000;">{{ $i + 1 }}</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;color:#000;">{{ $item->lc?->pfi_no ?? '-' }}</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;color:#000;">{{ $item->lc?->lc_no ?? '-' }}</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;color:#000;">{{ $item->lc?->lc_open_date?->format('d-M-Y') ?? '-' }}</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;color:#000;">{{ $itemRetirementDate?->format('d-M-Y') ?? '-' }}</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;text-align:right;color:#000;">{{ $item->lc?->lc_rt_value ? number_format($item->lc->lc_rt_value, 2) : '-' }}</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;text-align:right;color:#000;">{{ $item->lc?->lc_commission_percent ? rtrim(rtrim(number_format($item->lc->lc_commission_percent, 4), '0'), '.').'%' : '-' }}</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;text-align:right;color:#000;">{{ $item->lc?->lc_commission_flat ? number_format($item->lc->lc_commission_flat, 2) : '-' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="8" style="border:1px solid #999;padding:.3rem;text-align:center;color:#555;">No items</td>
            </tr>
            @endforelse
        </tbody>
        @if ($lcBillStatement->items->count())
        <tfoot>
            <tr>
                <td colspan="7" style="border:1px solid #999;padding:.25rem .4rem;text-align:right;font-weight:700;color:#000;">Total Commission</td>
                <td style="border:1px solid #999;padding:.25rem .4rem;text-align:right;font-weight:700;color:#000;">
                    {{ number_format($lcBillStatement->items->sum(fn($i) => $i->lc?->lc_commission_flat ?? 0), 2) }}
                </td>
            </tr>
        </tfoot>
        @endif
    </table>
</div>
{{-- ======== END PRINT LAYOUT ======== --}}

{{-- ======== SCREEN LAYOUT ======== --}}
<div class="d-print-none">
    <div class="info-card">
        <div class="info-header"><i class="fa fa-info-circle me-2"></i> Statement Information</div>
        <div class="info-body">
            <div class="row g-2">
                <div class="col-md-3">
                    <div class="info-label">Bill No</div>
                    <div class="info-value">{{ $lcBillStatement->bill_no }}</div>
                </div>
                <div class="col-md-3">
                    <div class="info-label">Bill Date</div>
                    <div class="info-value">{{ $lcBillStatement->bill_date?->format('d-M-Y') }}</div>
                </div>
                <div class="col-md-3">
                    <div class="info-label">Customer</div>
                    <div class="info-value">{{ $lcBillStatement->customer?->company_name ?? '-' }}</div>
                    @if ($lcBillStatement->customer?->address)
                        <div class="text-muted" style="font-size:.75rem;">{{ $lcBillStatement->customer->address }}</div>
                    @endif
                </div>
                <div class="col-md-3">
                    <div class="info-label">Status</div>
                    <div class="info-value">
                        @php $badge = ['Draft' => 'secondary', 'Confirmed' => 'success', 'Paid' => 'primary'] @endphp
                        <span class="badge bg-{{ $badge[$lcBillStatement->status] ?? 'secondary' }}">{{ $lcBillStatement->status }}</span>
                    </div>
                </div>
                @if ($lcBillStatement->note)
                <div class="col-md-6">
                    <div class="info-label">Note</div>
                    <div class="info-value">{{ $lcBillStatement->note }}</div>
                </div>
                @endif
                @if ($lcBillStatement->enclosed)
                <div class="col-md-6">
                    <div class="info-label">Enclosed</div>
                    <div class="info-value">{{ $lcBillStatement->enclosed }}</div>
                </div>
                @endif
            </div>
        </div>
    </div>

    <div class="info-card">
        <div class="info-header"><i class="fa fa-file-contract me-2"></i> LC Entries</div>
        <div class="table-scroll-wrap">
            <table id="lcEntriesTable" class="table table-bordered stmt-table mb-0" style="min-width:1100px;width:100%">
                <thead>
                    <tr>
                        <th style="width:80px" class="text-center">Print</th>
                        <th style="width:40px">#</th>
                        <th>Serial</th>
                        <th>Bill No</th>
                        <th>PFI No</th>
                        <th>LC/TT No</th>
                        <th>LC/TT Date</th>
                        <th>LC Retirement Date</th>
                        <th class="text-end">LC RT/Invoice Value</th>
                        <th class="text-end">Commission %</th>
                        <th class="text-end">Commission Amt (BDT)</th>
                    </tr>
                    <tr class="dt-search-row">
                        <th></th>
                        <th></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Serial"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Bill No"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search PFI No"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search LC/TT No"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Date"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Date"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Value"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Comm %"></th>
                        <th><input type="text" class="form-control form-control-sm" placeholder="Search Comm Amt"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lcBillStatement->items as $i => $item)
                    <tr>
                        @php
                            $itemFirstRt = $item->lc?->rtValues?->sortBy('date')->first();
                            $itemRetirementDate = $itemFirstRt?->date ?? $item->lc?->lc_retirement_date;
                        @endphp
                        <td class="text-center">
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" style="padding:2px 7px;font-size:.7rem;">
                                    <i class="fa fa-print"></i>
                                </button>
                                <ul class="dropdown-menu" style="font-size:.78rem;min-width:170px;">
                                    <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.commission-bill-item', [$lcBillStatement->id, $item->id]) }}" target="_blank"><i class="fa fa-file-alt me-2 text-secondary"></i>LC Commission Bill</a></li>
                                    <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.cnf-dues-item', [$lcBillStatement->id, $item->id]) }}" target="_blank"><i class="fa fa-file-invoice me-2 text-secondary"></i>C&amp;F Bill</a></li>
                                    <li><a class="dropdown-item" href="{{ route('nas-trading.lc-bill-statements.print.lc-closing-bill', [$lcBillStatement->id, $item->id]) }}" target="_blank"><i class="fa fa-file-invoice-dollar me-2 text-secondary"></i>LC Closing Bill</a></li>
                                </ul>
                            </div>
                        </td>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $item->serial_number ?? '-' }}</td>
                        <td>{{ $item->bill_no ?? '-' }}</td>
                        <td>{{ $item->lc?->pfi_no ?? '-' }}</td>
                        <td>{{ $item->lc?->lc_no ?? '-' }}</td>
                        <td>{{ $item->lc?->lc_open_date?->format('d-M-Y') ?? '-' }}</td>
                        <td>{{ $itemRetirementDate?->format('d-M-Y') ?? '-' }}</td>
                        <td class="text-end fw-bold">{{ $item->lc?->lc_rt_value ? number_format($item->lc->lc_rt_value, 2) : '-' }}</td>
                        <td class="text-end">{{ $item->lc?->lc_commission_percent ? rtrim(rtrim(number_format($item->lc->lc_commission_percent, 4), '0'), '.').'%' : '-' }}</td>
                        <td class="text-end fw-bold">{{ $item->lc?->lc_commission_flat ? number_format($item->lc->lc_commission_flat, 2) : '-' }}</td>
                    </tr>
                    @endforeach
                </tbody>
                @if ($lcBillStatement->items->count())
                <tfoot>
                    <tr style="background:#f0f4f8">
                        <td colspan="10" class="text-end fw-bold" style="font-size:.82rem">Total Commission (BDT)</td>
                        <td class="text-end fw-bold text-success" style="font-size:.9rem">
                            {{ number_format($lcBillStatement->items->sum(fn($i) => $i->lc?->lc_commission_flat ?? 0), 2) }}
                        </td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
{{-- ======== END SCREEN LAYOUT ======== --}}

@include('shared.audit._info', ['record' => $lcBillStatement])
@endsection

@push('scripts')
<script>
$(function () {
    // Teleport row-level dropdown menus to <body> so they escape the overflow-x:auto table wrapper
    $('#lcEntriesTable').on('show.bs.dropdown', '.btn-group', function () {
        var $toggle = $(this).find('.dropdown-toggle');
        var $menu   = $(this).find('.dropdown-menu');
        var rect    = $toggle[0].getBoundingClientRect();

        $menu.data('lc-owner', $(this));
        $('body').append($menu.detach());
        $menu.css({
            position : 'fixed',
            top      : (rect.bottom + 2) + 'px',
            left     : rect.left + 'px',
            margin   : 0,
            'z-index': 9999
        });
    });

    $('#lcEntriesTable').on('hide.bs.dropdown', '.btn-group', function () {
        var $menu = $('body > ul.dropdown-menu[data-bs-popper]');
        if (!$menu.length) { $menu = $('body > ul.dropdown-menu.show'); }
        if ($menu.length && $menu.data('lc-owner')) {
            $menu.data('lc-owner').append($menu.detach());
            $menu.removeAttr('style').removeData('lc-owner');
        }
    });

    var timer;
    $('#lcEntriesTable thead tr.dt-search-row input').on('click mousedown keydown', function (e) {
        e.stopPropagation();
    }).on('input', function () {
        clearTimeout(timer);
        timer = setTimeout(filterLcRows, 300);
    });

    function filterLcRows() {
        var filters = [];
        $('#lcEntriesTable thead tr.dt-search-row th').each(function (i) {
            filters.push({ col: i, val: $(this).find('input').val().toLowerCase().trim() });
        });
        $('#lcEntriesTable tbody tr').each(function () {
            var $row = $(this);
            var show = filters.every(function (f) {
                if (!f.val) { return true; }
                return $row.find('td').eq(f.col).text().toLowerCase().indexOf(f.val) !== -1;
            });
            $row.toggle(show);
        });
    }
});

$('#btnConfirm').on('click', function () {
    Swal.fire({ title: 'Confirm this statement?', text: 'Status will move to Confirmed.', icon: 'question', showCancelButton: true, confirmButtonColor: '#198754', confirmButtonText: 'Yes, Confirm' })
        .then(res => {
            if (res.isConfirmed) {
                $.post('{{ route('nas-trading.lc-bill-statements.confirm', $lcBillStatement->id) }}', { _token: '{{ csrf_token() }}' })
                    .done(r => Swal.fire({ icon: 'success', title: r.message, timer: 1500, showConfirmButton: false }).then(() => location.reload()))
                    .fail(() => Swal.fire({ icon: 'error', title: 'Failed.' }));
            }
        });
});
</script>
@endpush
