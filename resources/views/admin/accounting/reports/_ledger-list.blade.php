{{--
    All entries of the period as one list, with only the total debit and credit at the end. Pass $entries (as from
    ReportService::entries). The Debit and Credit of a row belong to its own account (Parent, Code, Account); Particulars
    names the other sides of the voucher, each marked Dr or Cr as the voucher shows it.
--}}
<div class="table-responsive">
    <table class="table table-bordered table-sm table-hover report-table">
        <thead>
            <tr>
                <th class="num" style="width:45px">SL</th>
                <th style="width:90px">Date</th>
                <th style="width:120px">Job No</th>
                <th style="width:120px">Source No</th>
                <th>Type</th>
                <th>Parent Code</th>
                <th class="text-nowrap">Parent Name</th>
                <th>Code</th>
                <th class="text-nowrap">Account</th>
                <th>Particulars</th>
                <th class="num">Debit</th>
                <th class="num">Credit</th>
                <th class="no-print">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($entries['rows'] as $row)
                @php($type = \App\Models\Accounting\AccVoucher::TYPES[$row['voucher_type']] ?? ucfirst($row['voucher_type']))
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d-m-Y') }}</td>
                    <td class="text-nowrap">{{ $row['job_no'] ?? '' }}</td>
                    <td class="text-nowrap" @if($row['source_type'] ?? null) title="{{ $row['source_type'] }}" @endif>{{ $row['source_no'] ?? '' }}</td>
                    <td>{{ $type }}</td>
                    <td>{{ $row['parent_code'] ?? '' }}</td>
                    <td class="text-nowrap">{{ $row['parent_name'] ?? '' }}</td>
                    <td>{{ $row['code'] }}</td>
                    <td class="text-nowrap">{{ $row['account'] }}</td>
                    <td class="side-cell">@include('admin.accounting.reports._entry-sides', ['sides' => $row['others']])</td>
                    <td class="num">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                    <td class="num">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                    <td class="text-center no-print">
                        <a href="{{ route('admin.accounting.vouchers.show', $row['voucher_id']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary py-0 px-1 text-nowrap" title="{{ $row['voucher_no'] }}" aria-label="View voucher {{ $row['voucher_no'] }}"><i class="fa fa-eye me-1" aria-hidden="true"></i>View</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="text-center text-muted py-3">No entries in this period.</td>
                    <td class="no-print"></td>
                </tr>
            @endforelse
            {{-- A body row, not a footer: a printed footer would repeat the total on every page. --}}
            @if($entries['rows'])
                <tr class="total-row">
                    <td colspan="10">Total</td>
                    <td class="num">{{ number_format($entries['total_debit'], 2) }}</td>
                    <td class="num">{{ number_format($entries['total_credit'], 2) }}</td>
                    <td class="no-print"></td>
                </tr>
            @endif
        </tbody>
    </table>
</div>
