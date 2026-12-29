{{--
    The "Print format" dropdown of the print page toolbar (context/plans/038). Included by the toolbar of the base
    layout of the 13 formats and by the toolbar of the General print, so it is the same in all 14. It is never printed:
    the toolbar is hidden by `@media print`. Needs $bill, $activeFormat, $customerFormat and $formatChosen.

    It is a Select2 with a search box. The print pages do not use the app layout, so the dropdown loads jQuery and
    Select2 itself. The list opens inside the form, so it stays off the paper too. If the CDN does not load, the plain
    select still works.

    The sample print of the Bill Format Guide (context/plans/111) has no saved bill to reload, so it has no dropdown.
--}}
@if (! ($isSample ?? false))
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
<style>
.format-picker { position: relative; display: flex; align-items: center; gap: 6px; margin-left: 8px; font-family: Arial, sans-serif; }
.format-picker label { font-size: 12px; font-weight: 600; color: #374151; }

/* The plain select, seen only when Select2 does not load */
.format-picker select { padding: 4px 8px; font-size: 12px; color: #111827; background: #fff; border: 1px solid #9ca3af; border-radius: 4px; }

/* Select2 at the size and colours of the toolbar */
.format-picker .select2-container--bootstrap-5 .select2-selection--single {
    min-height: 28px;
    padding: 4px 28px 4px 8px;
    font-size: 12px;
    border-color: #9ca3af;
    border-radius: 4px;
    background-position: right 8px center;
    background-size: 12px 9px;
    box-shadow: none;
    cursor: pointer;
}
.format-picker .select2-container--bootstrap-5.select2-container--open .select2-selection--single { border-color: #1a4a6b; }
.format-picker .select2-container--bootstrap-5 .select2-selection--single:focus-visible { outline: 2px solid #1a4a6b; outline-offset: 2px; }
.format-picker .select2-container--bootstrap-5 .select2-dropdown { border-color: #1a4a6b; }
.format-picker .select2-container--bootstrap-5 .select2-dropdown .select2-search { padding: 6px 8px; }
.format-picker .select2-container--bootstrap-5 .select2-dropdown .select2-search .select2-search__field {
    padding: 4px 8px;
    font-size: 12px;
    border-color: #9ca3af;
    border-radius: 4px;
}
.format-picker .select2-container--bootstrap-5 .select2-dropdown .select2-search .select2-search__field:focus {
    border-color: #1a4a6b;
    box-shadow: 0 0 0 1px #1a4a6b;
}
.format-picker .select2-container--bootstrap-5 .select2-dropdown .select2-results__options:not(.select2-results__options--nested) { max-height: min(440px, 60vh); }
.format-picker .select2-container--bootstrap-5 .select2-dropdown .select2-results__options .select2-results__option { padding: 6px 8px; font-size: 12px; }
.format-picker .select2-container--bootstrap-5 .select2-dropdown .select2-results__options .select2-results__option.select2-results__option--selected { background-color: #1a4a6b; }
</style>

<form method="get" action="{{ route('chevron.cnf.bills.print', $bill->id) }}" class="format-picker">
    <label for="printFormat">Print format</label>
    <select id="printFormat" name="format" onchange="this.form.submit()" @if ($formatChosen) autofocus @endif>
        @foreach (\App\Services\Chevron\BillFormats::options() as $code => $name)
            <option value="{{ $code }}" @selected($code === $activeFormat)>{{ $name }}@if ($code === $customerFormat) (customer's format)@endif</option>
        @endforeach
    </select>
</form>

{{-- Deferred: the bill below must not wait for the CDN --}}
<script defer src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var $ = window.jQuery;
    if (! $ || ! $.fn.select2) {
        return;
    }

    var $picker = $('.format-picker');
    var $select = $('#printFormat');

    // A choice submits the form. It is bound here in place of the inline handler, because jQuery runs an inline
    // handler even for `change.select2`, which only redraws the box.
    $select.removeAttr('onchange').on('change', function () {
        this.form.submit();
    });
    $select.select2({ theme: 'bootstrap-5', width: '290px', dropdownParent: $picker });

    var $selection = $picker.find('.select2-selection');
    var $label = $picker.children('label').attr('id', 'printFormatLabel');

    // Screen readers hear "Print format" and then the chosen name; a click on the label reaches the dropdown.
    $selection.attr('aria-labelledby', 'printFormatLabel ' + $selection.find('.select2-selection__rendered').attr('id'));
    $label.on('click', function (event) {
        event.preventDefault();
        $selection.trigger('focus');
    });

    $select.on('select2:open', function () {
        var search = $picker.find('.select2-search__field')[0];
        if (search) {
            search.placeholder = 'Search format, e.g. Beximco';
            search.setAttribute('aria-label', 'Search print format');
            search.focus();
        }
    });
@if ($formatChosen)

    // The page reloaded because of a choice: the keyboard stays on the dropdown.
    $selection.trigger('focus');
@endif

    // Back button: the browser brings the page back as it was left, so show the format that is on screen again.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            $select.closest('form')[0].reset();
            $select.trigger('change.select2');
        }
    });
});
</script>
@endif
