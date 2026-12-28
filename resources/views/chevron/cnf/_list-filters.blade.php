{{-- The filters of the job, job expense, bill and money receipt lists. $branches is set for the main branch only,
    and $withReceiptType by the money receipt list. --}}
@if ($branches)
    {{-- Starts on All Branches: the main branch sees every branch's records first and picks one to narrow.
        autocomplete is off so that a reload also starts there. --}}
    <select id="branchFilter" class="form-select form-select-sm" style="width:170px" aria-label="Filter by branch"
        autocomplete="off">
        <option value="" selected>All Branches</option>
        @foreach ($branches as $branch)
            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
        @endforeach
    </select>
@endif
@if ($withReceiptType ?? false)
    <select id="typeFilter" class="form-select form-select-sm" style="width:150px" aria-label="Filter by receipt type">
        <option value="">All Types</option>
        <option value="{{ \App\Models\Chevron\ChevronMoneyReceipt::TYPE_BILL }}">Bill Payment</option>
        <option value="{{ \App\Models\Chevron\ChevronMoneyReceipt::TYPE_ADVANCE }}">Advance</option>
    </select>
@endif
<input type="date" id="fromDate" class="form-control form-control-sm" style="width:145px" title="From Date"
    aria-label="From Date">
<span class="text-muted small fw-semibold">to</span>
<input type="date" id="toDate" class="form-control form-control-sm" style="width:145px" title="To Date"
    aria-label="To Date">
<button type="button" id="btnFilter" class="btn btn-sm btn-primary"><i class="fa fa-filter me-1"></i>Filter</button>
<button type="button" id="btnReset" class="btn btn-sm btn-outline-secondary"><i
        class="fa fa-times me-1"></i>Reset</button>
<div class="vr"></div>
