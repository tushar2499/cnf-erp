{{--
    Amount totals of a server-side list, styled as the Chevron job expense list: grey header, a total under each
    amount title and a sticky Total row. Include inside the content section with ['table' => '<table id>'].
--}}
@push('styles')
    <style>
        #{{ $table }}>thead>tr>th {
            background: #e9ecef;
            font-weight: 600;
            position: sticky;
            top: 0;
            z-index: 2;
        }

        #{{ $table }}>thead>tr:last-child>th {
            background: #f8f9fa;
        }

        #{{ $table }}>tfoot>tr>td {
            background: #d4e8ff;
            font-weight: 700;
            position: sticky;
            bottom: 0;
            z-index: 2;
        }

        #{{ $table }} .head-total {
            display: block;
            margin-top: 3px;
            padding-top: 3px;
            border-top: 1px dashed #9bb8d6;
            font-size: 11px;
            font-weight: 700;
            color: #12405f;
        }

        /* A total of more than one currency has a line for each. */
        #{{ $table }} [data-total] {
            white-space: pre;
        }

        /* Room for the sort arrows beside the right aligned total. */
        #{{ $table }}>thead>tr>th.list-total {
            padding-right: 1.6rem;
        }
    </style>
@endpush

@push('scripts')
    <script>
        // Export buttons: plain column titles, one header row and no Total row, as they hold only the rows on screen.
        function listExportButtons(options = {}) {
            const header = (title) => $.fn.dataTable.Buttons.stripData(
                $('<div>').html(title).find('.head-total').remove().end().html()
            );

            return ['csv', 'excel', 'pdf', 'print'].map((type) => ({
                extend: type,
                footer: false,
                exportOptions: Object.assign({
                    format: {
                        header
                    },
                    customizeData: (data) => data.headerStructure.splice(1)
                }, options)
            }));
        }

        // Writes the totals of each table response into the header and the Total row.
        function bindListTotals(table) {
            $(table).on('xhr.dt', function(e, settings, json) {
                $.each(json?.totals, (key, total) => $(table + ' [data-total="' + key + '"]').text(total));
            });

            // The title row grows with the lines of a total, so the search row sticks right below it.
            $(table).on('draw.dt', function() {
                $(table + ' thead tr:last-child th').css('top', $(table + ' thead tr:first-child').outerHeight() + 'px');
            });
        }
    </script>
@endpush
