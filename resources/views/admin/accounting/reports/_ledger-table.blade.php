{{--
    One ledger's table. Pass $book: account, opening, rows, total_debit, total_credit and closing; and $bothSides to
    show this ledger's own side of each entry, with the other sides of the voucher under it. The other sides are not
    part of this ledger, so they are greyed and not added to the totals. Every side is laid out as the voucher shows it:
    Dr or Cr, the chart head, ">>", then the ledger.
--}}
@php
    $ownAccount = $book['account'];
    $ownSide = ['head_code' => $ownAccount->parent?->code, 'head' => $ownAccount->parent?->name, 'code' => $ownAccount->code, 'name' => $ownAccount->name];
@endphp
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
                <td class="side-cell">
                    @if($bothSides)
                        @include('admin.accounting.reports._entry-sides', ['sides' => [$ownSide + ['debit' => $row['debit'], 'credit' => $row['credit']]]])
                    @else
                        @include('admin.accounting.reports._entry-sides', ['sides' => $row['others']])
                    @endif
                </td>
                <td>{{ $row['party_name'] }}</td>
                <td>{{ $row['narration'] }}</td>
                <td class="num">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                <td class="num">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                <td class="num">@include('admin.accounting.reports._balance', ['amount' => $row['balance']])</td>
            </tr>
            {{-- Rows of one voucher stay together, so its other sides come after the last of them. --}}
            @if($bothSides && ($book['rows'][$loop->index + 1]['voucher_id'] ?? null) !== $row['voucher_id'])
                @foreach($row['others'] as $other)
                    <tr class="other-side">
                        <td></td>
                        <td></td>
                        <td class="side-cell">@include('admin.accounting.reports._entry-sides', ['sides' => [$other]])</td>
                        <td></td>
                        <td></td>
                        <td class="num">{{ $other['debit'] > 0 ? number_format($other['debit'], 2) : '' }}</td>
                        <td class="num">{{ $other['credit'] > 0 ? number_format($other['credit'], 2) : '' }}</td>
                        <td></td>
                    </tr>
                @endforeach
            @endif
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
