@push('styles')
    <style>
        :root {
            --bill-bar-height: 3.25rem;
        }

        /* Keeps a focused field from hiding under the action bar */
        html {
            scroll-padding-bottom: calc(var(--bill-bar-height) + .5rem);
        }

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
            background: #fff;
        }

        .section-card .section-body {
            padding: .6rem .75rem;
        }

        .bill-form-label {
            display: block;
            font-size: .7rem;
            font-weight: 600;
            color: #495057;
            margin-bottom: .1rem;
        }

        .bill-input {
            font-size: .75rem;
            height: 28px;
            padding: .18rem .4rem;
        }

        /* The bank account search box stands as high as the inputs beside it (context/plans/142) */
        #bankFundId + .select2-container .select2-selection {
            display: flex;
            align-items: center;
            min-height: 28px;
            height: 28px;
            padding-block: 0;
            font-size: .75rem;
        }

        #bankFundId.is-invalid + .select2-container .select2-selection {
            border-color: var(--bs-form-invalid-border-color);
        }

        /* Bill items scroll as the list tables do: one line per item, sideways where the card is narrow, up and down
           past 65% of the screen, under a header that stays. */
        .bill-items-wrap {
            max-height: 65vh;
            overflow: auto;
            /* A field focused by Tab is not left under that header */
            scroll-padding-top: 2rem;
        }

        .bill-items-wrap::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .bill-items-wrap::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .bill-items-wrap::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 3px;
        }

        #rowsTable thead {
            position: sticky;
            /* 1px over the edge: at 125% screen scale a row would peek above it */
            top: -1px;
            z-index: 2;
        }

        /* Fixed columns: a long head name is cut off with … instead of squeezing the amount */
        #rowsTable {
            table-layout: fixed;
            min-width: 940px;
        }

        /* Less room for the arrow, so "Non-receiptable" is not cut off */
        #rowsTable .row-receiptable {
            padding-left: .4rem;
            padding-right: 1.4rem;
            background-position: right .35rem center;
        }

        #rowsTable th {
            background: #f1f3f5;
            font-size: .68rem;
            font-weight: 700;
            padding: .25rem .4rem;
            white-space: nowrap;
            /* A collapsed border stays behind when the header sticks */
            box-shadow: inset 0 -1px 0 #dee2e6;
        }

        #rowsTable td {
            padding: .2rem .3rem;
            vertical-align: middle;
        }

        /* The head is a share, so it grows on a wide screen. Note takes what is left. */
        #rowsTable thead th:nth-child(1) { width: 32px; }
        #rowsTable thead th:nth-child(2) { width: 62px; }
        #rowsTable thead th:nth-child(3) { width: 40%; }
        #rowsTable thead th:nth-child(4) { width: 110px; }
        #rowsTable thead th:nth-child(5) { width: 140px; }
        #rowsTable thead th:nth-child(6) { width: 40px; }

        /* Phones and tablets set form text to 16px, so "Non-receiptable" needs a wider column */
        @media (max-width: 768px) {
            #rowsTable { min-width: 980px; }
            #rowsTable thead th:nth-child(5) { width: 180px; }
        }

        /* ── Category blocks (context/plans/140) ── */
        .add-category {
            display: flex;
            align-items: center;
            gap: .5rem;
            padding: .4rem .6rem;
            border-bottom: 1px solid #dee2e6;
        }

        .add-category-field {
            flex: 0 1 22rem;
            min-width: 0;
            font-size: .72rem;
        }

        #rowsTable .block-head th {
            background: #e6f6f3;
            color: #0a4f3c;
            font-size: .74rem;
            border-top: 2px solid #b7e4dc;
        }

        #rowsTable .block-count {
            margin-left: .5rem;
            color: #495057;
            font-weight: 400;
        }

        #rowsTable .block-add td {
            background: #fbfdfd;
        }

        #rowsTable .row-actions {
            white-space: nowrap;
        }

        #rowsTable .head-cell {
            display: flex;
            align-items: center;
            gap: .35rem;
        }

        #rowsTable .head-box {
            flex: 1 1 auto;
            min-width: 0;
        }

        /* The head's own category, or where a row prints, when it is not the block's */
        #rowsTable .head-from {
            flex: 0 1 auto;
            max-width: 40%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            padding: 0 .3rem;
            border-radius: .25rem;
            background: #fff3cd;
            color: #6c4a00;
            font-size: .65rem;
        }

        #rowsTable .select2-selection {
            font-size: .72rem;
        }

        /* The Move button is a Select2 that shows only its icon */
        #rowsTable .move-box {
            display: inline-block;
            width: 26px;
            vertical-align: middle;
        }

        #rowsTable .move-box .select2-selection {
            height: 24px;
            min-height: 0;
            padding: 0;
            border-color: #6c757d;
            background-image: none;
            line-height: 22px;
            text-align: center;
        }

        #rowsTable .move-box .select2-selection__rendered {
            padding: 0;
            color: #6c757d;
        }

        #rowsTable .move-box .select2-selection__arrow {
            display: none;
        }

        /* Its list is wider than the button */
        .select2-container--bootstrap-5 .select2-dropdown.move-dropdown {
            min-width: 14rem;
            border: 1px solid #ced4da;
            border-radius: .375rem;
        }

        .select2-container--bootstrap-5 .select2-dropdown.move-dropdown .select2-results__option,
        .select2-container--bootstrap-5 .select2-dropdown.move-dropdown .select2-search__field {
            font-size: .72rem;
        }

        /* In the head search list: the category headings, and where an added head already is */
        .head-heading {
            color: #0a4f3c;
            font-size: .68rem;
            font-weight: 700;
            text-transform: uppercase;
        }

        .head-used {
            color: #6c757d;
            font-size: .68rem;
        }

        /* The whole cell ticks the box */
        .vat-check {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 28px;
            margin: 0;
            cursor: pointer;
        }

        .vat-check .form-check-input {
            margin: 0;
        }

        .rows-empty {
            padding: .75rem;
            color: #495057;
            font-size: .72rem;
            text-align: center;
        }

        .rows-error {
            padding: .35rem .75rem;
            background: #fff1f0;
            color: #b42318;
            font-size: .72rem;
            font-weight: 600;
        }

        .expense-note {
            padding: .55rem 0 0;
            color: #495057;
            font-size: .72rem;
        }

        /* ── Print header details (context/plans/040): a closed block in the Job Information card, in its colours ── */
        .hdr-check {
            margin-top: .6rem;
            border: 1px solid #b7e4dc;
            border-radius: .35rem;
            background: #f7fcfb;
            overflow: hidden;
        }

        /* The header is the open/close button of the block */
        .hdr-toggle {
            display: flex;
            align-items: center;
            gap: .5rem;
            width: 100%;
            padding: .4rem .6rem;
            border: 0;
            border-bottom: 1px solid #b7e4dc;
            background: #e6f6f3;
            color: #0a4f3c;
            font-size: .76rem;
            font-weight: 700;
            text-align: left;
            cursor: pointer;
            transition: background-color .15s ease;
        }

        .hdr-toggle:hover {
            background: #d7efea;
        }

        .hdr-toggle:focus-visible {
            outline: 2px solid #0a4f3c;
            outline-offset: -2px;
        }

        /* Closed: the block is just the header, so the divider under it goes */
        .hdr-toggle[aria-expanded="false"] {
            border-bottom-color: transparent;
        }

        .hdr-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.35rem;
            height: 1.35rem;
            border-radius: .3rem;
            background: #0a4f3c;
            color: #fff;
            font-size: .68rem;
        }

        .hdr-toggle-end {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            margin-left: auto;
            font-weight: 600;
        }

        .hdr-toggle-text {
            font-size: .68rem;
        }

        .hdr-chevron {
            font-size: .68rem;
            transition: transform .2s ease;
        }

        .hdr-toggle[aria-expanded="true"] .hdr-chevron {
            transform: rotate(180deg);
        }

        @media (prefers-reduced-motion: reduce) {

            .hdr-toggle,
            .hdr-chevron {
                transition: none;
            }
        }

        .hdr-note {
            padding: .5rem .6rem;
            color: #495057;
            font-size: .72rem;
        }

        .hdr-note.is-error {
            color: #b42318;
        }

        .hdr-retry {
            padding: 0 .6rem .6rem;
        }

        /* A long list scrolls inside the block, so the job expenses stay in reach */
        .hdr-scroll {
            max-height: 21rem;
            overflow-y: auto;
            padding: .15rem .6rem .6rem;
        }

        .hdr-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr));
            gap: .35rem .75rem;
            margin: 0;
        }

        .hdr-item.is-wide {
            grid-column: 1 / -1;
        }

        .hdr-item dt {
            color: #6b7280;
            font-size: .62rem;
            font-weight: 600;
            line-height: 1.3;
        }

        .hdr-item dd {
            margin: 0;
            color: #111827;
            font-size: .72rem;
            line-height: 1.35;
            overflow-wrap: anywhere;
        }

        /* Missing: an amber edge, the word and an icon, so it never rests on colour alone */
        .hdr-item.is-missing {
            border-left: 2px solid #d97706;
            padding-left: .45rem;
        }

        .hdr-item.is-missing dt {
            color: #92400e;
        }

        .hdr-status {
            color: #b42318;
            font-weight: 700;
        }

        .hdr-where {
            display: block;
            color: #495057;
            font-size: .64rem;
        }

        /* A blank field the customer's format does not print: nothing to fix */
        .hdr-item.is-unprinted dd {
            color: #6b7280;
        }

        .hdr-formats {
            display: block;
            color: #6b7280;
            font-size: .6rem;
            font-weight: 400;
        }

        /* ── Customer bill rules: an amber advisory card, apart from the green job cards ── */
        .rules-card {
            border: 1px solid #f1d9a8;
            border-left: 4px solid #d97706;
            background: #fffdf7;
            overflow: hidden;
        }

        .rules-header {
            display: flex;
            align-items: center;
            gap: .5rem;
            padding: .45rem .75rem;
            background: #fff4d6;
            border-bottom: 1px solid #f1d9a8;
            color: #78350f;
            font-size: .78rem;
            font-weight: 700;
        }

        /* The header is the open/close button of the card: it keeps the header look and adds a pointer, hover and focus ring */
        .rules-toggle {
            width: 100%;
            border: 0;
            border-bottom: 1px solid #f1d9a8;
            text-align: left;
            cursor: pointer;
            transition: background-color .15s ease;
        }

        .rules-toggle:hover {
            background: #ffedb8;
        }

        .rules-toggle:focus-visible {
            outline: 2px solid #b45309;
            outline-offset: -2px;
        }

        /* Closed: the card is just the header, so the divider under it goes */
        .rules-toggle[aria-expanded="false"] {
            border-bottom-color: transparent;
        }

        .rules-toggle-end {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            margin-left: auto;
            font-weight: 600;
        }

        .rules-toggle-text {
            font-size: .68rem;
        }

        .rules-chevron {
            font-size: .68rem;
            transition: transform .2s ease;
        }

        .rules-toggle[aria-expanded="true"] .rules-chevron {
            transform: rotate(180deg);
        }

        @media (prefers-reduced-motion: reduce) {

            .rules-toggle,
            .rules-chevron {
                transition: none;
            }
        }

        .rules-header-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.35rem;
            height: 1.35rem;
            border-radius: .3rem;
            background: #b45309;
            color: #fff;
            font-size: .68rem;
        }

        .rules-count {
            min-width: 1.35rem;
            padding: .05rem .4rem;
            border-radius: 999px;
            background: #fde68a;
            color: #78350f;
            font-size: .68rem;
            font-weight: 700;
            line-height: 1.3;
            text-align: center;
        }

        .rules-count:empty {
            display: none;
        }

        .rules-note {
            padding: .5rem .75rem;
            color: #495057;
            font-size: .72rem;
        }

        .rules-note.is-error {
            color: #b42318;
        }

        .rules-retry {
            padding: 0 .75rem .6rem;
        }

        .rules-filter {
            padding: .5rem .75rem .25rem;
        }

        /* A long list scrolls inside the card, so the job expenses stay in reach */
        .rules-scroll {
            max-height: 21rem;
            overflow-y: auto;
        }

        .rule-group+.rule-group {
            border-top: 1px solid #f3e3bf;
        }

        .rule-group-title {
            margin: 0;
            padding: .5rem .75rem .15rem;
            color: #b45309;
            font-size: .66rem;
            font-weight: 700;
            letter-spacing: .06em;
            line-height: 1.25;
            overflow-wrap: anywhere;
            text-transform: uppercase;
        }

        .rule-list {
            margin: 0;
            padding: 0 0 .35rem;
            list-style: none;
        }

        .rule-item {
            display: grid;
            grid-template-columns: minmax(5.25rem, 34%) 1fr;
            align-items: start;
            gap: .15rem .6rem;
            padding: .25rem .75rem;
            font-size: .74rem;
            line-height: 1.4;
        }

        /* A label, not a button: the When text can be long, so it wraps instead of being cut */
        .rule-when {
            justify-self: start;
            max-width: 100%;
            padding: .05rem .5rem;
            border-radius: .3rem;
            background: #fef3c7;
            color: #78350f;
            font-size: .68rem;
            font-weight: 600;
            line-height: 1.45;
            overflow-wrap: anywhere;
            white-space: pre-line;
        }

        .rule-when.is-always {
            background: #f3f4f6;
            color: #4b5563;
            font-weight: 500;
        }

        .rule-then {
            color: #111827;
            font-weight: 500;
            overflow-wrap: anywhere;
            white-space: pre-line;
        }

        /* Words as well as the tint, so the mark is not a colour alone */
        .rule-case-mark {
            margin-left: .35rem;
            padding: 0 .35rem;
            border-radius: .25rem;
            background: #0f766e;
            color: #fff;
            font-size: .6rem;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .rule-item.is-this-case {
            background: #fffbeb;
        }

        /* A fixed charge: its text, and the "+" that adds it to the bill items at the end of the line */
        .rule-then.has-action {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
        }

        .rules-none {
            margin: 0;
            padding: .5rem .75rem;
            color: #495057;
            font-size: .72rem;
        }

        @media (max-width: 575.98px) {
            .rule-item {
                grid-template-columns: 1fr;
            }
        }

        /* ── Job expenses ── */
        .expense-note {
            padding: .6rem .75rem;
        }

        .expense-note.is-error {
            color: #b42318;
        }

        .expense-add-message {
            padding: .35rem .75rem;
            background: #e8f5f0;
            color: #0a4f3c;
            font-size: .72rem;
            font-weight: 600;
        }

        /* Container charges (context/plans/093) */
        .container-job {
            padding: .4rem .75rem 0;
            font-size: .72rem;
            font-weight: 600;
        }

        .container-job:empty {
            padding: 0;
        }

        .container-note {
            padding: .35rem .75rem;
            color: #495057;
            font-size: .72rem;
        }

        .container-note:empty {
            padding: 0;
        }

        .container-note.is-warning {
            background: #fff8e6;
            color: #7a4b00;
            font-weight: 600;
        }

        #containerTable {
            font-size: .72rem;
        }

        #containerTable th {
            background: #f1f3f5;
            font-size: .68rem;
            font-weight: 700;
        }

        #containerTable .num {
            width: 1%;
            text-align: right;
            white-space: nowrap;
        }

        #containerTable .container-basis {
            display: block;
            color: #6c757d;
            font-size: .66rem;
        }

        .container-foot {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            padding: .45rem .75rem;
        }

        .container-total {
            font-size: .75rem;
            font-weight: 700;
        }

        .expense-add-message.is-error {
            background: #fff1f0;
            color: #b42318;
        }

        .expense-retry {
            padding: 0 .75rem .6rem;
        }

        .expense-category-group+.expense-category-group {
            border-top: 1px solid #b2d8c8;
        }

        .expense-category-heading {
            margin: 0;
            padding: .3rem .75rem;
            background: #e8f5f0;
            color: #0a4f3c;
            font-size: .72rem;
            font-weight: 700;
            line-height: 1.25;
            overflow-wrap: anywhere;
        }

        .expense-entry+.expense-entry {
            border-top: 1px solid #dee2e6;
        }

        .expense-entry-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: .5rem;
            padding: .35rem .75rem .25rem;
            background: #f4faf7;
            font-size: .72rem;
        }

        .expense-entry-title {
            min-width: 0;
        }

        .expense-entry-side {
            display: flex;
            flex: 0 0 auto;
            align-items: center;
            gap: .35rem;
        }

        .expense-add-btn {
            min-width: 24px;
            min-height: 24px;
            line-height: 1;
            padding: .1rem .35rem;
        }

        .expense-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: .35rem .5rem;
            padding: .4rem .75rem;
            border-bottom: 1px solid #b2d8c8;
            font-size: .72rem;
        }

        .expense-toolbar strong {
            font-variant-numeric: tabular-nums;
        }

        .expense-toolbar .btn {
            margin-left: auto;
            font-size: .72rem;
            font-weight: 600;
        }

        .expense-ref-branch {
            color: #374151;
            font-weight: 600;
        }

        .expense-voucher-btn {
            min-height: 24px;
            padding: 0 .35rem;
            font-size: .64rem;
            font-weight: 600;
        }

        .expense-refs {
            color: #6b7280;
            font-size: .66rem;
            overflow-wrap: anywhere;
        }

        .expense-ref {
            color: #0a4f3c;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }

        .expense-ref:hover,
        .expense-ref:focus-visible {
            text-decoration: underline;
        }

        .expense-entry-total {
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .expense-head {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .expense-line-note {
            display: block;
            color: #6b7280;
        }

        .expense-tag {
            display: inline-block;
            padding: 0 .3rem;
            border: 1px solid #b2d8c8;
            border-radius: .2rem;
            color: #0a4f3c;
            font-size: .6rem;
            font-weight: 600;
        }

        .expense-tag.is-unapproved {
            border-color: #e0b252;
            color: #8a5300;
        }

        .expense-entry.is-unapproved .expense-entry-total {
            color: #6b7280;
        }

        .expense-totals {
            margin: 0;
            border-top: 2px solid #b2d8c8;
        }

        .expense-total-line {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: .5rem;
            padding: .35rem .75rem;
            background: #e8f5f0;
            font-size: .76rem;
        }

        .expense-total-line dt {
            color: #0a4f3c;
            font-weight: 700;
        }

        .expense-total-line dd {
            margin: 0;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }

        .expense-total-line small {
            font-weight: 400;
        }

        .expense-total-line.is-other-branch {
            background: #fff;
            font-size: .72rem;
        }

        .expense-total-line.is-unapproved {
            background: #fff8e8;
        }

        .expense-total-line.is-unapproved dt {
            color: #8a5300;
        }

        /* ── Summary ── */
        .summary-col.is-advance {
            border-top: 1px solid #eef0f2;
        }

        @media (min-width: 768px) {
            .summary-col.is-advance {
                border-top: 0;
                border-left: 1px solid #eef0f2;
            }
        }

        .totals-row {
            display: flex;
            align-items: center;
            padding: .3rem .65rem;
            border-bottom: 1px solid #eef0f2;
            gap: .5rem;
        }

        .totals-row:last-child {
            border-bottom: none;
        }

        .totals-label {
            margin: 0;
            font-weight: 600;
            color: #374151;
            font-size: .68rem;
            letter-spacing: .03em;
            white-space: nowrap;
            width: 112px;
            min-width: 112px;
            text-transform: uppercase;
        }

        .totals-input {
            flex: 1;
            min-width: 0;
            font-size: .72rem;
            height: 26px;
            padding: .15rem .45rem;
            border-radius: .25rem;
            background: #fff;
            border: 1px solid #ced4da;
        }

        .totals-input[readonly],
        .epayment-amount[readonly] {
            background: #e9ecef;
            color: #6c757d;
            border-color: #dee2e6;
            cursor: not-allowed;
            font-style: italic;
        }

        .totals-row-subtotal {
            background: #f1f5f9;
        }

        .totals-row-total {
            background: #e8f5f0;
        }

        .totals-row-net {
            background: #d1ece3;
        }

        .due-row {
            background: #fff0f0;
        }

        .due-row .totals-label {
            color: #dc2626;
            font-weight: 700;
        }

        .totals-divider {
            border-top: 2px solid #dee2e6;
            margin: 0;
        }

        /* ── Customer advance panel ── */
        .advance-panel {
            margin: .45rem .65rem;
            border: 1px solid #b2d8c8;
            border-radius: .35rem;
            background: #f4faf7;
        }

        .advance-panel-head {
            display: flex;
            align-items: center;
            gap: .4rem;
            padding: .3rem .6rem;
            color: #0a4f3c;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
            list-style: none;
            cursor: pointer;
        }

        .advance-panel-head::-webkit-details-marker {
            display: none;
        }

        .advance-panel[open] .advance-panel-head {
            border-bottom: 1px solid #d6ebe2;
        }

        .advance-brief {
            margin-left: auto;
            font-variant-numeric: tabular-nums;
            text-transform: none;
        }

        .advance-chevron {
            transition: transform .2s ease;
        }

        .advance-panel[open] .advance-chevron {
            transform: rotate(180deg);
        }

        @media (prefers-reduced-motion: reduce) {
            .advance-chevron {
                transition: none;
            }
        }

        .advance-note {
            padding: .55rem .6rem;
            color: #495057;
            font-size: .72rem;
        }

        .advance-note.is-error {
            color: #b42318;
        }

        .advance-line {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: .5rem;
            padding: .22rem .6rem;
            font-size: .72rem;
        }

        .advance-line dt {
            margin: 0;
            font-weight: 600;
            color: #374151;
        }

        .advance-line dd {
            margin: 0;
            text-align: right;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
        }

        .advance-collections {
            margin: .25rem .6rem .35rem;
            border: 1px solid #d6ebe2;
            border-radius: .3rem;
            background: #fff;
        }

        .advance-collections-title {
            padding: .25rem .5rem;
            border-bottom: 1px solid #d6ebe2;
            background: #eaf5f0;
            color: #0a4f3c;
            font-size: .66rem;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
        }

        .advance-collections-scroll {
            max-height: 8.5rem;
            overflow: auto;
        }

        .advance-collections-table {
            width: 100%;
            border-collapse: collapse;
            font-size: .7rem;
            font-variant-numeric: tabular-nums;
        }

        .advance-collections-table th,
        .advance-collections-table td {
            padding: .2rem .5rem;
            white-space: nowrap;
        }

        .advance-collections-table thead th {
            position: sticky;
            top: 0;
            background: #fff;
            border-bottom: 1px solid #e3efe9;
            color: #4b5563;
            font-weight: 600;
        }

        .advance-collections-table tbody tr+tr td {
            border-top: 1px solid #f0f5f2;
        }

        .advance-collections-table tfoot th,
        .advance-collections-table tfoot td {
            border-top: 1px solid #d6ebe2;
            background: #f4faf7;
            font-weight: 700;
        }

        .advance-collections-table a {
            color: #0a4f3c;
            font-weight: 600;
            text-decoration: none;
        }

        .advance-collections-table a:hover,
        .advance-collections-table a:focus-visible {
            text-decoration: underline;
        }

        .advance-line-max {
            border-top: 1px solid #d6ebe2;
            background: #e8f5f0;
        }

        .advance-line-max dt,
        .advance-line-max dd {
            color: #0a4f3c;
            font-weight: 700;
        }

        .advance-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            padding: .4rem .6rem .5rem;
        }

        .advance-feedback {
            min-height: 1.35rem;
            padding: .1rem .65rem .35rem;
            color: #495057;
            font-size: .68rem;
        }

        .advance-feedback.is-error {
            color: #b42318;
            font-weight: 600;
        }

        .advance-feedback.is-warning {
            color: #8a5300;
            font-weight: 600;
        }

        /* The commission rule line under the rate. Text and an icon say the state, the colour only adds to it. */
        .rule-line {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .25rem .5rem;
            padding: .3rem .65rem;
            border-bottom: 1px solid #eef0f2;
            color: #374151;
            font-size: .68rem;
            line-height: 1.4;
        }

        .rule-line-text {
            flex: 1 1 10rem;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .rule-line-icon {
            margin-right: .35rem;
        }

        .rule-line.is-applied .rule-line-icon {
            color: #15803d;
        }

        .rule-line.is-differs .rule-line-icon {
            color: #0f766e;
        }

        .rule-line.is-warning {
            color: #8a5300;
        }

        .rule-line.is-error {
            color: #b42318;
        }

        .rule-line-actions {
            display: inline-flex;
            gap: .35rem;
        }

        /* ── Action bar ── */
        .bill-action-bar {
            position: sticky;
            bottom: 0;
            z-index: 1020;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: .5rem 1rem;
            min-height: var(--bill-bar-height);
            padding: .5rem .75rem;
            border: 1px solid #dee2e6;
            border-radius: .35rem;
            background: #fff;
            box-shadow: 0 -2px 8px rgba(0, 0, 0, .08);
        }

        .bill-bar-totals {
            display: flex;
            flex-wrap: wrap;
            gap: .25rem 1.25rem;
            margin: 0;
        }

        .bill-bar-totals>div {
            display: flex;
            align-items: baseline;
            gap: .4rem;
        }

        .bill-bar-totals dt {
            color: #374151;
            font-size: .68rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .bill-bar-totals dd {
            margin: 0;
            font-size: .85rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }

        .bill-bar-totals .is-due dt,
        .bill-bar-totals .is-due dd {
            color: #b42318;
        }

        .bill-bar-actions {
            display: flex;
            gap: .5rem;
            margin-left: auto;
        }

        /* ── Two sides: the job stays in view while the bill is entered ── */
        @media (min-width: 1200px) {

            /* The 8.25rem leaves room for the action bar and the page footer, so the side never slides under the navbar */
            .bill-pane {
                position: sticky;
                top: calc(var(--navbar-height) + .5rem);
                max-height: calc(100vh - var(--navbar-height) - 8.25rem);
                overflow-y: auto;
            }

            .bill-pane>.expense-card {
                margin-bottom: 0;
            }

            /* The side scrolls as one, and the expense totals stay in view while it does */
            .expense-totals {
                position: sticky;
                bottom: 0;
            }
        }

        /* Stacked: a long expense list must not push the bill far down */
        @media (max-width: 1199.98px) {
            .expense-scroll {
                max-height: 22rem;
                overflow-y: auto;
            }
        }

        /* ── Responsive ── */
        @media (max-width: 575.98px) {

            /* The bar wraps to two lines here */
            :root {
                --bill-bar-height: 5.75rem;
            }

            .advance-actions .btn,
            .rules-retry .btn,
            .rule-line-actions .btn,
            .rules-toggle,
            .hdr-toggle,
            .hdr-retry .btn,
            .rules-filter .bill-input,
            .expense-toolbar .btn,
            .expense-voucher-btn,
            .expense-add-btn,
            .vat-check {
                min-height: 44px;
            }

            .expense-add-btn {
                min-width: 44px;
            }

            .bill-input {
                height: 38px;
                font-size: .8rem;
                padding: .35rem .5rem;
            }

            .totals-input {
                height: 36px;
                font-size: .75rem;
            }

            .totals-label {
                width: 95px;
                min-width: 95px;
                font-size: .62rem;
            }

            .form-header {
                font-size: .75rem;
            }

            .bill-bar-actions {
                width: 100%;
            }

            .bill-bar-actions .btn {
                flex: 1;
            }
        }

        @media (min-width: 576px) and (max-width: 767.98px) {
            .bill-input {
                height: 34px;
                font-size: .78rem;
            }
        }
    </style>
@endpush
