{{-- Needs $ajaxUrl, $exportUrl (with __FORMAT__) and $showUsers. Every cell value arrives HTML-escaped from the server. --}}
<script>
$(function () {
    const badges = {
        CREATE: 'text-bg-success', UPDATE: 'text-bg-primary', DELETE: 'text-bg-danger',
        LOGIN: 'text-bg-info', LOGOUT: 'text-bg-secondary', LOGIN_FAILED: 'text-bg-danger', PASSWORD_CHANGE: 'text-bg-warning',
        POST: 'text-bg-success', CANCEL: 'text-bg-danger', BRANCH_ACCESS: 'text-bg-warning', EMPLOYEES: 'text-bg-warning',
        CONFIRM: 'text-bg-success', REJECT: 'text-bg-danger', STATUS_CHANGE: 'text-bg-warning', CONVERT: 'text-bg-info', DELIVER: 'text-bg-success', DISPATCH: 'text-bg-info', IMPORT: 'text-bg-info',
    };

    const filters = () => ({
        from_date: $('#alFrom').val(),
        to_date: $('#alTo').val(),
        user_ids: $('#alUserIds').val() || [],
        events: $('#alEvents').val() || [],
        log_names: $('#alModules').val() || [],
        company_ids: $('#alCompanies').val() || [],
    });

    $('.al-multi').each(function () {
        $(this).select2({ theme: 'bootstrap-5', width: '100%', placeholder: $(this).data('placeholder'), closeOnSelect: false });
    });

    $.fn.dataTable.ext.errMode = 'none';

    const table = $('#activityTable')
        .on('xhr.dt', function (e, settings, json) {
            if (!json || !json.summary) { return; }
            $('#alTotal').text(json.summary.total.toLocaleString());
            $('#alUsersCount').text(json.summary.unique_users.toLocaleString());
            $('#alTopAction').text(json.summary.top_action);
        })
        .on('dt-error.dt', function () {
            Swal.fire({ icon: 'error', title: 'Could not load the activity log.', text: 'Check the dates and try again.' });
        })
        .DataTable({
            processing: true,
            serverSide: true,
            autoWidth: false,
            order: [],
            pageLength: 25,
            ajax: {
                url: @json($ajaxUrl),
                data: function (d) { Object.assign(d, filters()); },
            },
            columns: [
                { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false, className: 'text-center' },
                { data: 'date_time', name: 'date_time', searchable: false, className: 'text-nowrap' },
                { data: 'user', name: 'user', visible: @json($showUsers), searchable: @json($showUsers) },
                { data: 'company', name: 'company' },
                { data: 'action', name: 'action', render: (value, type, row) => '<span class="badge ' + (badges[row.event] || 'text-bg-dark') + '">' + value + '</span>' },
                { data: 'module', name: 'module' },
                { data: 'description', name: 'description', render: (value) => '<div class="al-description" title="' + value + '">' + value + '</div>' },
                { data: 'ip_address', name: 'ip_address', className: 'text-nowrap' },
                { data: 'browser', name: 'browser', orderable: false, searchable: false },
                {
                    data: null, orderable: false, searchable: false, className: 'text-center',
                    render: (value, type, row) => row.details.length
                        ? '<button type="button" class="btn btn-sm btn-outline-primary al-view" title="View details" aria-label="View details"><i class="fa fa-eye"></i></button>'
                        : '',
                },
            ],
            language: { emptyTable: '<div class="text-center py-3 text-muted"><i class="fa fa-inbox fa-2x mb-2 d-block"></i>No activity in this period.</div>' },
        });

    $('#alFrom, #alTo, #alUserIds, #alEvents, #alModules, #alCompanies').on('change', function () {
        $('#alTo').attr('min', $('#alFrom').val());
        table.ajax.reload();
    });

    $('#alReset').on('click', function () {
        $('#alFrom, #alTo').each(function () { $(this).val($(this).data('default')); });
        $('.al-multi').val(null).trigger('change.select2');
        $('#alFrom').trigger('change');
    });

    $('.al-download').on('click', function () {
        window.location = @json($exportUrl).replace('__FORMAT__', $(this).data('format')) + '?' + $.param(filters());
    });

    $('#activityTable').on('click', '.al-view', function () {
        const row = table.row($(this).closest('tr')).data();

        $('#activityModalTitle').html(row.description);
        $('#activityModalMeta').html([row.date_time, row.user, row.module].join(' · '));
        $('#activityModalRows').html(row.details
            .map((d) => '<tr><th>' + d.field + '</th><td>' + d.old + '</td><td>' + d.new + '</td></tr>')
            .join(''));

        bootstrap.Modal.getOrCreateInstance('#activityModal').show();
    });
});
</script>
