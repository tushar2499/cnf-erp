{{--
    All entries of the period as one list, with only the total debit and credit at the end. Pass $entries (as from
    ReportService::entries) and $ledgerUrl (account id => link).
--}}
<div class="table-responsive">
    <table class="table table-bordered table-sm table-hover report-table">
        <thead>
            <tr>
                <th class="num" style="width:45px">SL</th>
                <th style="width:90px">Date</th>
                <th>Voucher Type</th>
                <th>Code</th>
                <th>Account</th>
                <th>Narration</th>
                <th>Particulars</th>
                <th class="num">Debit</th>
                <th class="num">Credit</th>
            </tr>
        </thead>
        <tbody>
            @forelse($entries['rows'] as $row)
                @php($type = \App\Models\Accounting\AccVoucher::TYPES[$row['voucher_type']] ?? ucfirst($row['voucher_type']))
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d-m-Y') }}</td>
                    <td><a href="{{ route('admin.accounting.vouchers.show', $row['voucher_id']) }}" target="_blank" title="{{ $row['voucher_no'] }}" aria-label="{{ $type }} voucher {{ $row['voucher_no'] }}">{{ $type }}</a></td>
                    <td>{{ $row['code'] }}</td>
                    <td><a href="{{ $ledgerUrl($row['account_id']) }}">{{ $row['account'] }}</a></td>
                    <td>{{ $row['narration'] }}</td>
                    <td>{{ $row['particulars'] }}</td>
                    <td class="num">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                    <td class="num">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center text-muted py-3">No entries in this period.</td>
                </tr>
            @endforelse
            {{-- A body row, not a footer: a printed footer would repeat the total on every page. --}}
            @if($entries['rows'])
                <tr class="total-row">
                    <td colspan="7">Total</td>
                    <td class="num">{{ number_format($entries['total_debit'], 2) }}</td>
                    <td class="num">{{ number_format($entries['total_credit'], 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
</div>
