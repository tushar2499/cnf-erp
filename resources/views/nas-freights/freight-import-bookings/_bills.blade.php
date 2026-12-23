{{-- Read-only bill list of an import booking/job. A job can have several: partial bills carry a prefix. --}}
@php
    $billUser      = auth()->user();
    $canViewBill   = $billUser->hasPermission('freight.import-booking-bill.view');
    $canPrintBill  = $billUser->hasPermission('freight.import-booking-bill.print');
    $canEditBill   = $billUser->hasPermission('freight.import-booking-bill.edit');
    $canCreateBill = $billUser->hasPermission('freight.import-booking-bill.create');
    $canListBill   = $billUser->hasPermission('freight.import-booking-bill.list');
    $jobBills      = $freightBooking->bills;
@endphp

@if($canViewBill || $canPrintBill || $canEditBill || $canCreateBill || $canListBill)
@include('nas-freights.freight-export-bookings._sub-table-styles')
<div class="section-card mt-1" id="bookingBillsSection">
    <div class="form-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="background:linear-gradient(135deg,#155e75,#0e7490)">
        <span><i class="fa fa-file-invoice-dollar me-1" aria-hidden="true"></i> Bills
            @if($jobBills->isEmpty())
                <span class="ms-2 badge bg-warning text-dark fw-bold" style="font-size:.74rem;">
                    <i class="fa fa-exclamation-circle me-1" aria-hidden="true"></i>No bill created yet
                </span>
            @else
                <span class="ms-2 badge bg-light text-dark fw-bold" style="font-size:.74rem;">
                    <i class="fa fa-check-circle me-1 text-success" aria-hidden="true"></i>{{ $jobBills->count() }} {{ \Illuminate\Support\Str::plural('bill', $jobBills->count()) }} created
                </span>
            @endif
        </span>
        @if($canCreateBill)
        <a href="{{ route('nas-freights.freight-import-booking-bills.create', ['booking_id' => $freightBooking->id]) }}"
           class="btn btn-sm btn-light py-0 px-2 section-action">
            <i class="fa fa-plus me-1" aria-hidden="true"></i>Create Bill
        </a>
        @endif
    </div>
    @if($jobBills->isNotEmpty())
    <div class="sub-table-wrap sub-table-wrap--bills">
        <table class="table table-bordered table-hover mb-0 sub-table sub-table--bills">
            <thead>
                <tr style="background:#0e7490; color:#fff;">
                    <th>Bill No</th>
                    <th>Bill Date</th>
                    <th class="text-end">Total incl. VAT (BDT)</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($jobBills as $bill)
                <tr>
                    <td class="fw-semibold text-nowrap" data-label="Bill No">
                        <span class="cell-value">
                            {{ $bill->bill_no }}
                            @unless($bill->isPlain())
                                <span class="d-block text-muted fw-normal" style="font-size:.66rem;">
                                    Partial · {{ collect([$bill->bill_prefix_ref ? 'Bill Ref: '.$bill->bill_prefix_ref : null, $bill->bill_prefix_job ? 'Job No: '.$bill->bill_prefix_job : null])->filter()->implode(' · ') }}
                                </span>
                            @endunless
                        </span>
                    </td>
                    <td class="text-nowrap" data-label="Bill Date"><span class="cell-value">{{ $bill->bill_date?->format('d M Y') ?? '—' }}</span></td>
                    <td class="text-end" data-label="Total incl. VAT (BDT)">
                        <span class="cell-value">
                            {{ number_format($bill->totalWithVatBdt(), 2) }}
                            @if($bill->currency !== 'BDT')
                                <span class="d-block text-muted" style="font-size:.66rem;">{{ number_format($bill->totalWithVat(), 2) }} {{ $bill->currency }}</span>
                            @endif
                            @if((float) $bill->vat_amount_bdt > 0)
                                <span class="d-block text-muted" style="font-size:.66rem;">VAT {{ number_format($bill->vat_amount_bdt, 2) }}</span>
                            @endif
                        </span>
                    </td>
                    <td class="text-nowrap" data-label="Status">
                        <span class="cell-value"><span class="badge {{ $bill->status === 'Confirmed' ? 'bg-success' : 'bg-secondary' }}">{{ $bill->status }}</span></span>
                    </td>
                    <td data-label="Action">
                        <div class="d-flex flex-nowrap gap-1">
                            @if($canViewBill)
                            <a href="{{ route('nas-freights.freight-import-booking-bills.show', $bill->id) }}"
                               class="btn btn-sm btn-outline-info py-0 px-1" title="View bill" aria-label="View bill {{ $bill->bill_no }}"><i class="fa fa-eye" aria-hidden="true"></i></a>
                            @endif
                            @if($canPrintBill)
                            <a href="{{ route('nas-freights.freight-import-booking-bills.print', $bill->id) }}" target="_blank" rel="noopener"
                               class="btn btn-sm btn-outline-success py-0 px-1" title="Print bill" aria-label="Print bill {{ $bill->bill_no }}"><i class="fa fa-print" aria-hidden="true"></i></a>
                            @endif
                            @if($canEditBill)
                            <a href="{{ route('nas-freights.freight-import-booking-bills.edit', $bill->id) }}"
                               class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit bill" aria-label="Edit bill {{ $bill->bill_no }}"><i class="fa fa-edit" aria-hidden="true"></i></a>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr id="bookingBillsTotalRow" style="background:#ecfeff; font-weight:700; border-top:2px solid #155e75;">
                    <td colspan="2" class="text-end stack-hide">Total</td>
                    <td class="text-end" style="color:#155e75;" data-label="Total incl. VAT (BDT)"><span class="cell-value">{{ number_format($jobBills->sum(fn ($bill) => $bill->totalWithVatBdt()), 2) }}</span></td>
                    <td colspan="2" class="stack-hide"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif
</div>
@endif
