{{-- Booking rows of the customer bill and supplier bill item tables. --}}
<script>
function bookingKey(item) {
    return item.booking_id ? item.booking_id + '|' + item.item_code : '';
}

/* Fills the Booking No cell and remembers which booking van the row holds. Demurrage comes from
   the booking, so it is locked on a booking row; the price always is. */
function bindBookingRow($tr, item) {
    var $cell = $tr.find('.row-booking-no');
    $tr.data('bookingKey', bookingKey(item));

    if (item.booking_id) {
        $tr.find('.row-demday, .row-demamt').prop('readonly', true).attr('tabindex', '-1').addClass('bg-light');
    }
    if (item.billed_price !== undefined) {
        $tr.data('billed', { price: item.billed_price, demurrage: item.billed_demurrage_amount });
    }
    showBookingChange($tr, item.booking_note);

    if (!item.job_no) { $cell.text('—'); return; }
    if (!item.booking_url) { $cell.text(item.job_no); return; }

    $('<a target="_blank" rel="noopener" title="Open booking in new tab"></a>')
        .attr('href', item.booking_url)
        .text(item.job_no)
        .appendTo($cell);
}

/* Loaded items not already in the table: each matching row cancels one item. */
function itemsNotInTable(items) {
    var onScreen = {};
    $('#rowsBody tr').each(function () {
        var key = $(this).data('bookingKey');
        if (key) { onScreen[key] = (onScreen[key] || 0) + 1; }
    });

    return items.filter(function (item) {
        var key = bookingKey(item);
        if (!onScreen[key]) { return true; }
        onScreen[key]--;

        return false;
    });
}

/* The rows on screen that belong to a booking, to ask for their current amounts. */
function bookingRowsOnScreen() {
    return $('#rowsBody tr').filter(function () { return !!$(this).find('.row-booking-id').val(); });
}

function bookingRowsPayload($rows) {
    return JSON.stringify($rows.map(function () {
        var $tr = $(this);

        return {
            booking_id:       $tr.find('.row-booking-id').val(),
            booking_item_id:  $tr.find('.row-booking-item-id').val(),
            item_code:        $tr.find('.row-icode').val(),
            price:            $tr.find('.row-price').val(),
            demurrage_day:    $tr.find('.row-demday').val(),
            demurrage_amount: $tr.find('.row-demamt').val(),
        };
    }).get());
}

/* Puts the booking's current amounts on rows already on screen, in the order they were sent. */
function applyBookingAmounts($rows, current) {
    (current || []).forEach(function (amounts, i) {
        var $tr = $rows.eq(i);
        $tr.find('.row-price').val(parseFloat(amounts.price) || 0);
        $tr.find('.row-demday').val((parseFloat(amounts.demurrage_day) || 0).toFixed(2));
        $tr.find('.row-demamt').val((parseFloat(amounts.demurrage_amount) || 0).toFixed(2));
        $tr.find('.row-demrate').val(parseFloat(amounts.demurrage_rate) || 0);
        showBookingChange($tr, amounts.booking_note);
    });
}

function bookingAmountDiffers(a, b) {
    return Math.abs((parseFloat(a) || 0) - (parseFloat(b) || 0)) > 0.009;
}

/* A small line under an input of the row. */
function setRowNote($input, text) {
    var $note = $input.siblings('.row-note-line');
    if (!$note.length) {
        if (!text) { return; }
        $note = $('<div class="row-note-line small text-danger text-nowrap"></div>').insertAfter($input);
    }
    $note.text(text);
}

/* Says why a price could not come from the booking, and marks a row whose booking amount has
   changed since the bill was saved, for the count above the table. */
function showBookingChange($tr, note) {
    var billed = $tr.data('billed');
    var $price = $tr.find('.row-price');

    setRowNote($price, note === 'zero_rate' ? 'Booking rate is 0' : (note === 'not_found' ? 'Not found in booking' : ''));
    $tr.data('changed', !!billed && (bookingAmountDiffers(billed.price, $price.val())
        || bookingAmountDiffers(billed.demurrage, $tr.find('.row-demamt').val())));
    countChangedRows();
}

function countChangedRows() {
    var count = $('#rowsBody tr').filter(function () { return $(this).data('changed') === true; }).length;

    $('#changedRowsLine').prop('hidden', !count).text(count === 1
        ? '1 row has a new booking amount. Check it, then Update.'
        : count + ' rows have a new booking amount. Check them, then Update.');
}
</script>
