{{--
    Shows "Created by" and "Last updated by" at the bottom of an edit or view dialog. The values come from
    the clicked row of a server-side table (see AddAuditInfoToTables), or from the button's data-audit-info.
    A dialog that carries the data-no-audit attribute does not show it.
--}}
<script>
    (function () {
        // Dialogs that show or change the row's own record.
        const rowButtons = /(^|\s)btn-(edit|edit-nf|edit-nt|view-employee|manage-access)(\s|$)/;
        let info = null;

        // On window, in the capture phase: it must run before Bootstrap (which also captures, on
        // document) and before the page's own click handler open the dialog.
        window.addEventListener('click', function (event) {
            const button = event.target.closest('button, a');
            if (!button || button.closest('.modal')) {
                return;
            }

            info = null;
            if (button.dataset.auditInfo) {
                info = JSON.parse(button.dataset.auditInfo);
                return;
            }

            let row = button.closest('table.dataTable > tbody > tr');
            if (!row || !rowButtons.test(button.className)) {
                return;
            }
            if (row.classList.contains('child')) {
                row = row.previousElementSibling;
            }
            info = $(row.closest('table')).DataTable().row(row).data()?.audit_info ?? null;
        }, true);

        function entry(label, name, time) {
            const column = document.createElement('div');
            column.className = 'col-12 col-sm-6';

            const term = document.createElement('dt');
            term.className = 'text-body-secondary';
            term.textContent = label;

            const detail = document.createElement('dd');
            detail.className = 'mb-0 text-break';
            const who = document.createElement('span');
            who.className = 'fw-semibold';
            who.textContent = name;
            detail.append(who);
            if (time) {
                const when = document.createElement('span');
                when.className = 'text-body-secondary';
                when.textContent = ' · ' + time;
                detail.append(when);
            }

            column.append(term, detail);

            return column;
        }

        document.addEventListener('show.bs.modal', function (event) {
            const body = event.target.querySelector('.modal-body');
            event.target.querySelector('[data-audit-block]')?.remove();
            if (!body || !info || event.target.hasAttribute('data-no-audit')) {
                return;
            }

            const list = document.createElement('dl');
            list.className = 'row g-2 small border-top pt-2 mt-3 mb-0';
            list.setAttribute('data-audit-block', '');
            list.append(
                entry('Created by', info.created_by, info.created_at),
                entry('Last updated by', info.updated_by, info.updated_at),
            );
            body.append(list);
        });
    })();
</script>
