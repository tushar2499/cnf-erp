<script>
    // Used by the job, job expense, bill and money receipt lists with chevron.cnf._list-filters. Include before the
    // table is made.
    const cnfListFilters = {
        // Sent with every load of the table.
        params: function(d) {
            d.branch_id = $('#branchFilter').val();
            d.receipt_type = $('#typeFilter').val();
            d.from_date = $('#fromDate').val();
            d.to_date = $('#toDate').val();
        },

        // Exports have no Action column, which holds only buttons, and no Total row. The second header row holds the
        // search boxes, which Buttons would export as a blank row. `extra` is added to every export's options.
        buttons: function(extra = {}) {
            const exportOptions = Object.assign({
                columns: (index) => index !== 1,
                customizeData: (data) => data.headerStructure.splice(1)
            }, extra);

            return ['csv', 'excel', 'pdf', 'print'].map((type) => Object.assign({
                extend: type,
                footer: false,
                exportOptions: exportOptions
            }, type === 'pdf' ? {
                orientation: 'landscape',
                pageSize: 'A2'
            } : {}));
        },

        bind: function(table) {
            $('#fromDate').on('change', function() {
                const from = $(this).val();
                if (from) {
                    $('#toDate').attr('min', from);
                    if ($('#toDate').val() && $('#toDate').val() < from) {
                        $('#toDate').val('');
                    }
                } else {
                    $('#toDate').removeAttr('min');
                }
            });

            $('#toDate').on('change', function() {
                const to = $(this).val();
                if (to) {
                    $('#fromDate').attr('max', to);
                    if ($('#fromDate').val() && $('#fromDate').val() > to) {
                        $('#fromDate').val('');
                    }
                } else {
                    $('#fromDate').removeAttr('max');
                }
            });

            $('#btnFilter').on('click', function() {
                // With a dropdown, "All" is a choice too, so only a list with dates alone needs one of them.
                if (!$('#branchFilter, #typeFilter').length && !$('#fromDate').val() && !$('#toDate').val()) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Select at least one date.',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    return;
                }
                table.ajax.reload();
            });

            $('#btnReset').on('click', function() {
                $('#fromDate, #toDate').val('').removeAttr('min max');
                $('#typeFilter').val('');
                // Back to the branch the list opened with: the main branch's own.
                $('#branchFilter option').prop('selected', function() {
                    return this.defaultSelected;
                });
                table.ajax.reload();
            });
        }
    };
</script>
