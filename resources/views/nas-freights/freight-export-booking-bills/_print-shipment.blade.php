{{-- Shipment details cell of print.blade.php (used by both its layouts) --}}
<table class="ship">
    @if($booking->documentNumbers('shipping_bill') !== '')
    <tr>
        <td class="k">S.B. NO</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentNumbers('shipping_bill') }}</td>
    </tr>
    @endif
    @if($booking->documentDates('shipping_bill') !== '')
    <tr>
        <td class="k">S.B. DATE</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentDates('shipping_bill') }}</td>
    </tr>
    @endif
    @if($booking->documentNumbers('export_bl') !== '')
    <tr>
        <td class="k">MAWB / B/L NO.</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentNumbers('export_bl') }}</td>
    </tr>
    @endif
    @if($booking->documentDates('export_bl') !== '')
    <tr>
        <td class="k">DATE</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentDates('export_bl') }}</td>
    </tr>
    @endif

    @if($booking->documentNumbers('hawb_hbl') !== '')
    <tr>
        <td class="k">HAWB/HBL NO</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentNumbers('hawb_hbl') }}</td>
    </tr>
    @endif
    @if($booking->documentDates('hawb_hbl') !== '')
    <tr>
        <td class="k">HAWB/HBL DATE</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentDates('hawb_hbl') }}</td>
    </tr>
    @endif
    @if($booking->pol)
    <tr>
        <td class="k">PORT OF LOADING</td>
        <td class="sep">:</td>
        <td>{{ $booking->pol }}</td>
    </tr>
    @endif
    @if($booking->pod)
    <tr>
        <td class="k">DESTINATION</td>
        <td class="sep">:</td>
        <td>{{ $booking->pod }}</td>
    </tr>
    @endif
    @if($booking->commodity_description)
    <tr>
        <td class="k">COMMODITY</td>
        <td class="sep">:</td>
        <td>{{ $booking->commodity_description }}</td>
    </tr>
    @endif
    @if($quantityByType->isNotEmpty())
    <tr>
        <td class="k">QUANTITY</td>
        <td class="sep">:</td>
        <td>
            @foreach($quantityByType as $type => $count)
                {{ number_format($count) }}{{ $type !== '' ? ' '.$type : '' }}@if(! $loop->last)<br>@endif
            @endforeach
        </td>
    </tr>
    @endif
    @if($grossWeightTotal['value'] > 0)
    <tr>
        <td class="k">GROSS WEIGHT</td>
        <td class="sep">:</td>
        <td>{{ \App\Helpers\NumberHelper::trimDecimals($grossWeightTotal['value'], 3, true) }} {{ $grossWeightTotal['unit'] }}</td>
    </tr>
    @endif
    @if($chargeableWeightTotal['value'] > 0)
    <tr>
        <td class="k">CHARGEABLE WEIGHT</td>
        <td class="sep">:</td>
        <td>{{ \App\Helpers\NumberHelper::trimDecimals($chargeableWeightTotal['value'], 3, true) }} {{ $chargeableWeightTotal['unit'] }}</td>
    </tr>
    @endif
    @if($totalCbm > 0)
    <tr>
        <td class="k">CBM</td>
        <td class="sep">:</td>
        <td>{{ \App\Helpers\NumberHelper::trimDecimals($totalCbm, 3, true) }} CBM</td>
    </tr>
    @endif
    @if($containerLabels->isNotEmpty())
    <tr>
        <td class="k">CONTAINER</td>
        <td class="sep">:</td>
        <td>{{ $containerLabels->implode(', ') }}</td>
    </tr>
    @endif
    @if($booking->documentNumbers('exp') !== '')
    <tr>
        <td class="k">EXP NO</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentNumbers('exp') }}</td>
    </tr>
    @endif
    @if($booking->documentDates('exp') !== '')
    <tr>
        <td class="k">EXP DATE</td>
        <td class="sep">:</td>
        <td>{{ $booking->documentDates('exp') }}</td>
    </tr>
    @endif
    @if($booking->partyInvoices->isNotEmpty())
    <tr>
        <td class="k">INVOICE NO</td>
        <td class="sep">:</td>
        <td>{{ $booking->partyInvoices->pluck('invoice_no')->unique()->implode(', ') }}</td>
    </tr>
    @endif
    @if($booking->partyInvoices->whereNotNull('invoice_date')->isNotEmpty())
    <tr>
        <td class="k">INVOICE DATE</td>
        <td class="sep">:</td>
        <td>{{ $booking->partyInvoices->whereNotNull('invoice_date')->map(fn ($invoice) => $invoice->invoice_date->format('d.m.Y'))->unique()->implode(', ') }}</td>
    </tr>
    @endif
    @if(! $isOverseas && $booking->overseasAgent)
    <tr>
        <td class="k">CONSIGNEE</td>
        <td class="sep">:</td>
        <td>{{ $booking->overseasAgent->name }}</td>
    </tr>
    @endif
</table>
