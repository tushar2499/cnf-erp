{{--
    One ledger's table. Pass $book: opening, rows, total_debit, total_credit and closing.
--}}
<table class="table table-bordered table-sm report-table">
    <thead>
        <tr>
            <th style="width:85px">Date</th>
            <th>Voucher</th>
            <th>Particulars</th>
            <th>Party</th>
            <th>Narration</th>
            <th class="num">Debit</th>
            <th class="num">Credit</th>
            <th class="num">Balance</th>
        </tr>
    </thead>
    <tbody>
        <tr class="subgroup-row">
            <td colspan="7">Opening balance</td>
            <td class="num">@include('admin.accounting.reports._balance', ['amount' => $book['opening']])</td>
        </tr>
        @forelse($book['rows'] as $row)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d-m-Y') }}</td>
                <td><a href="{{ route('admin.accounting.vouchers.show', $row['voucher_id']) }}" target="_blank">{{ $row['voucher_no'] }}</a></td>
                <td>{{ $row['particulars'] }}</td>
                <td>{{ $row['party_name'] }}</td>
                <td>{{ $row['narration'] }}</td>
                <td class="num">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                <td class="num">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                <td class="num">@include('admin.accounting.reports._balance', ['amount' => $row['balance']])</td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="text-center text-muted">No entries in this period.</td>
            </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr class="total-row">
            <td colspan="5">Total / Closing balance</td>
            <td class="num">{{ number_format($book['total_debit'], 2) }}</td>
            <td class="num">{{ number_format($book['total_credit'], 2) }}</td>
            <td class="num">@include('admin.accounting.reports._balance', ['amount' => $book['closing']])</td>
        </tr>
    </tfoot>
</table>
