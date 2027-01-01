<style>
    .form-header {
        background: linear-gradient(135deg, #0a4f3c, #14b8a6);
        color: #fff;
        padding: .5rem 1rem;
        border-radius: .35rem .35rem 0 0;
        font-weight: 600;
        font-size: .78rem;
    }

    .section-card {
        border: 1px solid #dee2e6;
        border-radius: .35rem;
        margin-bottom: .75rem;
    }

    .section-card .section-body {
        padding: .6rem .75rem;
    }

    .fb-label {
        display: block;
        font-size: .7rem;
        font-weight: 600;
        color: #495057;
        margin-bottom: .1rem;
    }

    .fb-input {
        font-size: .75rem;
        height: 28px;
        padding: .18rem .4rem;
    }

    /*
     * Booking/Job sub-sections. Every group shares one 4-track grid (col-lg-3, wide fields col-lg-6)
     * so field edges line up vertically from group to group.
     */
    .fb-group {
        min-width: 0;
        margin: 0;
        padding: 0;
        border: 0;
    }

    .fb-group+.fb-group {
        margin-top: .75rem;
    }

    /* Every dropdown is Select2, which defaults to 38px / 1rem; size it like the 28px fields beside it. */
    :is(#fbForm, .quick-add) .select2-container--bootstrap-5 .select2-selection--single {
        display: flex;
        align-items: center;
        min-height: 28px;
        height: 28px;
        padding: .18rem 1.6rem .18rem .4rem;
        font-size: .75rem;
        background-position: right .45rem center;
        background-size: 12px 9px;
    }

    :is(#fbForm, .quick-add) .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
        width: 100%;
        padding-right: 1rem;
    }

    /* The open list is attached to <body>, so it cannot be scoped to the form. */
    .select2-container--bootstrap-5 .select2-dropdown .select2-search .select2-search__field,
    .select2-container--bootstrap-5 .select2-dropdown .select2-results__options .select2-results__option {
        font-size: .75rem;
    }

    :is(#fbForm, .quick-add) .select2-container--bootstrap-5 .select2-selection--single .select2-selection__clear {
        right: 1.4rem;
    }

    :is(#fbForm, .quick-add) .items-table .select2-container--bootstrap-5 .select2-selection--single {
        font-size: .72rem;
    }

    :is(#fbForm, .quick-add) .select2-container--bootstrap-5.is-invalid .select2-selection {
        border-color: #dc3545;
    }

    /* A dropdown with its "add new" button. */
    .fb-pick {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem;
    }

    .fb-pick .select2-container {
        flex: 1 1 0;
        width: auto !important;
        min-width: 0;
    }

    .fb-add-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        padding: 0;
        font-size: .7rem;
    }

    .quick-add .modal-header {
        background: #0a4f3c;
        color: #fff;
    }

    .quick-add .modal-title {
        font-size: .85rem;
        font-weight: 600;
    }

    .quick-add textarea.fb-input {
        height: auto;
    }

    .quick-add-switch {
        font-size: .75rem;
    }

    .payment-ref-list {
        display: grid;
        gap: .5rem;
    }

    /* The type keeps its width; the number takes the rest of the line. */
    .payment-ref-list .payment-ref-item > .select2-container {
        flex: 0 0 7.5rem;
    }

    .payment-ref-item .payment-ref-action {
        font-size: .75rem;
    }

    .hs-code-list {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .5rem;
    }

    @media (max-width: 575.98px) {
        .hs-code-list {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .hs-code-item .hs-code-action {
        font-size: .75rem;
    }

    /* ── Shipment mode tabs: native radios, so arrow keys move between them ── */
    .mode-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem;
        margin-bottom: .35rem;
    }

    .mode-tab {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 6.5rem;
        padding: .35rem 1rem;
        font-size: .75rem;
        font-weight: 600;
        color: #495057;
        background: #f1f3f5;
        border: 1px solid #ced4da;
        border-radius: .35rem;
        cursor: pointer;
    }

    .mode-tab:hover {
        color: #0a4f3c;
        background: #e8f5f1;
    }

    .btn-check:checked+.mode-tab {
        color: #fff;
        background: #0a4f3c;
        border-color: #0a4f3c;
    }

    .btn-check:focus-visible+.mode-tab {
        outline: 2px solid #14b8a6;
        outline-offset: 2px;
    }

    .cargo-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .5rem;
        padding: .35rem .75rem;
        border-top: 1px solid #dee2e6;
        font-size: .75rem;
        font-weight: 700;
        color: #0a4f3c;
        background: #f4faf8;
    }

    .items-table th {
        background: #f1f3f5;
        font-size: .68rem;
        font-weight: 700;
        padding: .25rem .4rem;
        white-space: nowrap;
    }

    .items-table td {
        padding: .2rem .3rem;
        vertical-align: middle;
    }

    .items-table .form-control,
    .items-table .sl-no {
        font-size: .72rem;
    }

    /* Bootstrap's error icon would cover the value in a narrow cell; the red border and message remain. */
    .items-table .form-control.is-invalid,
    .fin-table .is-invalid {
        background-image: none;
        padding-right: .4rem;
    }

    /*
     * Cargo table responsiveness: the wrapper is a size container, so the layout follows the
     * space the table actually gets (sidebar included), not the viewport.
     * Wide: classic one-line-per-item table. Narrower: each item becomes a labelled card grid,
     * so there is never a horizontal scrollbar.
     */
    .cargo-scroll {
        container: cargo / inline-size;
        overflow-x: auto;
    }

    .items-table {
        min-width: 1480px;
    }

    @container cargo (max-width: 1479.98px) {
        .items-table {
            min-width: 0;
            width: 100%;
        }

        .items-table thead {
            display: none;
        }

        .items-table,
        .items-table tbody {
            display: block;
        }

        .items-table tbody tr {
            position: relative;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(min(100%, 130px), 1fr));
            gap: .55rem .75rem;
            padding: .6rem .75rem .75rem;
            border: 0;
            border-bottom: 1px solid #dee2e6;
        }

        .items-table tbody tr:nth-child(even) {
            background: #f8f9fa;
        }

        .items-table tbody td {
            display: block;
            min-width: 0;
            padding: 0;
            border: 0;
            background: transparent;
            box-shadow: none;
        }

        .items-table tbody td[data-label]::before {
            content: attr(data-label);
            display: block;
            margin-bottom: .1rem;
            font-size: .7rem;
            font-weight: 600;
            color: #495057;
        }

        .items-table tbody td.sl-no {
            grid-column: 1 / -1;
            padding-right: 2.75rem;
            text-align: left !important;
            font-size: .78rem;
            color: #0a4f3c;
        }

        .items-table tbody td.sl-no::before {
            content: 'Cargo Item #';
        }

        .items-table tbody td.remove-cell {
            position: absolute;
            top: .4rem;
            right: .6rem;
        }

        .items-table tbody td.remove-cell .remove-item-row {
            min-width: 32px;
            min-height: 32px;
        }

        .items-table tbody td.special-cell {
            grid-column: 1 / -1;
        }

        /* Package rows have no container fields; drop them from the card instead of showing disabled inputs. */
        .items-table tbody td.container-only.is-na {
            display: none;
        }
    }

    @container cargo (min-width: 576px) and (max-width: 1479.98px) {
        .items-table tbody td.special-cell {
            grid-column: span 2;
        }
    }

    /* ── Financial Summary (compact right-aligned card) ── */
    .fin-summary-card {
        width: 100%;
        max-width: 580px;
        border: 1px solid #dee2e6;
        border-radius: .35rem;
    }

    .fin-summary-body {
        padding: .5rem .65rem .55rem;
    }

    .fin-table {
        width: 100%;
        table-layout: fixed;
        border-collapse: collapse;
    }

    .fin-col-description {
        width: 27%;
    }

    .fin-col-amount,
    .fin-col-bdt {
        width: 24%;
    }

    .fin-col-rate {
        width: 18%;
    }

    .fin-col-remove {
        width: 7%;
    }

    @media (max-width: 575.98px) {
        .fin-col-description {
            width: 22%;
        }

        .fin-col-amount {
            width: 29%;
        }

        .fin-col-rate {
            width: 19%;
        }

        .fin-col-bdt {
            width: 23%;
        }
    }

    /* An error message makes its row taller; keep the other fields of the row level with the field in error. */
    .booking-info .row:has(.invalid-feedback),
    .fin-summary-body .row:has(.invalid-feedback) {
        align-items: flex-start !important;
    }

    .fin-table tbody tr:has(.invalid-feedback)>* {
        vertical-align: top;
    }

    .fin-table thead th {
        font-size: .65rem;
        font-weight: 700;
        color: #6c757d;
        padding: 0 .25rem .2rem;
        border-bottom: 1px solid #dee2e6;
    }

    .fin-table tbody td,
    .fin-table tbody th {
        padding: .2rem .25rem;
        vertical-align: middle;
        border-bottom: 1px solid #f0f0f0;
    }

    .fin-table tbody th {
        font-size: .7rem;
        font-weight: 600;
        color: #495057;
    }

    /* A line under every row, and the buy and quote / sell rows set apart from the rest. */
    .fin-rated .fin-table tbody td,
    .fin-rated .fin-table tbody th {
        border-bottom-color: #dee2e6;
    }

    /* Every first cell is indented alike, so the group bar does not push its labels out of line. */
    .fin-rated .fin-table tr> :first-child {
        padding-left: .5rem;
    }

    .fin-rated .fin-table tr.fin-buy>* {
        background: #e7f0fd;
    }

    .fin-rated .fin-table tr.fin-buy> :first-child {
        box-shadow: inset 3px 0 0 #1d4ed8;
    }

    .fin-rated .fin-table tr.fin-buy>th {
        color: #1e3a8a;
    }

    .fin-rated .fin-table tr.fin-quote>*,
    .fin-rated .fin-table tr.fin-sell>* {
        background: #fdf3dc;
    }

    .fin-rated .fin-table tr.fin-quote> :first-child,
    .fin-rated .fin-table tr.fin-sell> :first-child {
        box-shadow: inset 3px 0 0 #b45309;
    }

    .fin-rated .fin-table tr.fin-quote>th,
    .fin-rated .fin-table tr.fin-sell>th {
        color: #78350f;
    }

    .fin-table tbody th label {
        margin: 0;
    }

    .fin-table .form-control {
        font-size: .72rem;
        height: 26px;
        padding: .15rem .35rem;
    }

    .fin-cur-badge {
        font-size: .6rem;
        font-weight: 700;
        color: #0a4f3c;
        background: #e8f5f1;
        border-radius: .2rem;
        padding: .05rem .25rem;
        margin-left: .2rem;
    }

    .fin-output {
        display: block;
        text-align: right;
        font-size: .75rem;
        font-weight: 600;
        color: #0a4f3c;
        overflow-wrap: anywhere;
    }

    .fin-table .fin-row-profit th,
    .fin-table .fin-row-profit .fin-output {
        color: #166534;
    }

    .fin-table .fin-row-loss th,
    .fin-table .fin-row-loss .fin-output {
        color: #991b1b;
    }

    /* Touch devices: 44px targets; phones: 16px text so iOS does not zoom on focus. */
    @media (pointer: coarse) {

        .booking-info .fb-input,
        :is(#fbForm, .quick-add) .select2-container--bootstrap-5 .select2-selection--single,
        .fin-summary-card .fb-input,
        .fin-table .form-control,
        .items-table .form-control,
        .quick-add .fb-input {
            height: auto;
            min-height: 44px;
        }

        .fb-add-btn {
            width: 44px;
            height: 44px;
        }

        .quick-add .modal-footer .btn {
            min-height: 44px;
        }

        .quick-add-switch {
            display: flex;
            align-items: center;
            gap: .5rem;
            min-height: 44px;
        }

        .quick-add-switch .form-check-input {
            flex: none;
            margin-top: 0;
        }

        .select2-container--bootstrap-5 .select2-dropdown .select2-results__options .select2-results__option {
            padding-block: .7rem;
        }

        .items-table .remove-item-row,
        .fin-table .add-rate,
        .fin-table .remove-rate,
        .fin-table .remove-other-cost {
            min-width: 44px;
            min-height: 44px;
        }

        .mode-tab,
        .add-item-row,
        #addOtherCost {
            min-height: 44px;
            padding-inline: 1rem;
        }

        .fin-table .add-rate,
        .fin-table .remove-rate,
        .fin-table .remove-other-cost {
            min-width: 28px;
            padding-inline: 0;
        }
    }

    @media (max-width: 767.98px) {

        .booking-info .fb-input,
        :is(#fbForm, .quick-add) .select2-container--bootstrap-5 .select2-selection--single,
        .fin-summary-card .fb-input,
        .fin-table .form-control,
        .items-table .form-control,
        .quick-add .fb-input {
            height: auto;
            font-size: 16px;
        }

        :is(#fbForm, .quick-add) .items-table .select2-container--bootstrap-5 .select2-selection--single,
        .select2-container--bootstrap-5 .select2-dropdown .select2-search .select2-search__field,
        .select2-container--bootstrap-5 .select2-dropdown .select2-results__options .select2-results__option {
            font-size: 16px;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .cargo-scroll {
            scroll-behavior: auto;
        }
    }
</style>
