{{--
    The "Print format" dropdown of the print page toolbar (context/plans/038). Included by the toolbar of the base
    layout of the 13 formats and by the toolbar of the General print, so it is the same in all 14. It is never printed:
    the toolbar is hidden by `@media print`. Needs $bill, $activeFormat, $customerFormat and $formatChosen.
--}}
<form method="get" action="{{ route('chevron.cnf.bills.print', $bill->id) }}" class="format-picker">
    <label for="printFormat">Print format</label>
    <select id="printFormat" name="format" onchange="this.form.submit()" @if ($formatChosen) autofocus @endif>
        @foreach (\App\Services\Chevron\BillFormats::options() as $code => $name)
            <option value="{{ $code }}" @selected($code === $activeFormat)>{{ $name }}@if ($code === $customerFormat) (customer's format)@endif</option>
        @endforeach
    </select>
</form>
