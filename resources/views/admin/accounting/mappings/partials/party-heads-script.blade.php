@push('scripts')
<script>
$(function () {
    const partyCsrf = $('meta[name="csrf-token"]').attr('content');
    const saveUrl = '{{ route('admin.accounting.mappings.party-heads.save') }}';
    const esc = function (text) { return $('<div>').text(text).html(); };

    function renderPreview($role) {
        const prefix = String($role.attr('data-prefix') || '');
        const serial = parseInt($role.attr('data-serial'), 10) || 1;
        const label = parseInt($role.attr('data-linked'), 10) > 0 ? 'Next ledger' : 'First ledger';
        const $out = $role.find('.party-preview');

        if (!prefix) { $out.text('Pick a group to see the ledger code.'); return; }

        const width = 10 - prefix.length;
        $out.html(label + ' <code>' + prefix + String(serial).padStart(width, '0') + '</code>');
    }

    // A group that is not saved yet can already hold ledgers, so its next free code is read from the server.
    // The businesses of a company suggest the same groups, so each group is asked for once.
    const nextCodes = {};

    function loadNextSerial($role, groupId) {
        nextCodes[groupId] = nextCodes[groupId] || $.get('{{ route('admin.accounting.accounts.next-code') }}', { parent_id: groupId });
        nextCodes[groupId].done(function (r) {
            const prefix = String($role.attr('data-prefix') || '');
            if (!r.code.startsWith(prefix)) { return; }

            $role.attr('data-serial', parseInt(r.code.slice(prefix.length), 10));
            renderPreview($role);
        });
    }

    function renderSharedNote($role, groupId) {
        const $card = $role.closest('.party-card');
        const usage = Object.assign({}, ($card.data('usage') || {})[groupId]);
        delete usage[$role.data('party-type')];
        const labels = Object.values(usage);

        $role.find('.party-shared').toggleClass('d-none', !labels.length);
        $role.find('.party-shared-list').text(labels.join(', '));
    }

    $('.party-role').each(function () {
        const $role = $(this);
        renderPreview($role);
        if ($role.attr('data-suggested-group')) { loadNextSerial($role, $role.attr('data-suggested-group')); }
    });

    $('.party-group:not(:disabled)').each(function () {
        const $select = $(this);

        $select.select2({
            theme: 'bootstrap-5',
            placeholder: 'Search group code or name…',
            ajax: {
                url: '{{ route('admin.accounting.accounts.parents') }}',
                delay: 300,
                data: function (params) { return { q: params.term, level: 3, type: $select.data('type') }; },
                processResults: function (data) {
                    // The branch card also offers to create its group, until the chart has one.
                    if ($select.attr('data-new-code')) {
                        data.results.unshift({ id: 'new', text: $select.attr('data-new-text'), code: $select.attr('data-new-code') });
                    }

                    return data;
                },
            },
        }).on('select2:select', function (e) {
            const $role = $select.closest('.party-role');
            const id = String(e.params.data.id);
            const ledgerGroup = String($role.attr('data-ledger-group') || '');

            $role.attr('data-prefix', e.params.data.code).attr('data-serial', 1).attr('data-linked', 0);
            $role.find('.party-move').toggleClass('d-none', !ledgerGroup || ledgerGroup === id);
            $select.removeClass('is-invalid').siblings('.invalid-feedback').remove();
            renderPreview($role);
            renderSharedNote($role, id);
            if (id !== 'new') { loadNextSerial($role, id); }
            lockApply($select.closest('.party-card'));
        });
    });

    // Apply uses the saved groups, so it waits while a picked group is not saved yet.
    function lockApply($card) {
        const unsaved = $card.find('.party-group:not(:disabled)').toArray().some(function (el) {
            return String($(el).val() || '') !== String($(el).attr('data-saved') || '');
        });

        $card.find('.btn-party-apply').prop('disabled', unsaved);
        $card.find('.party-apply-status').text(unsaved ? 'Save the changed group first.' : '');
    }

    // Give existing customers their ledgers, one batch per request.
    $('.btn-party-apply').on('click', function () {
        const $card = $(this).closest('.party-card');
        const $buttons = $card.find('.btn-party-save, .btn-party-apply');
        const $status = $card.find('.party-apply-status');
        const missing = parseInt($(this).attr('data-missing'), 10) || 0;
        const reload = function () { location.reload(); };
        let created = 0;
        let attached = 0;
        let errors = [];

        // Ledgers that were in the chart already are counted apart, so the admin sees that none was made twice.
        function result() {
            return created + (created === 1 ? ' ledger created' : ' ledgers created') + (attached ? ', ' + attached + ' taken from the chart.' : '.');
        }

        function step(afterId) {
            $status.text('Creating ledgers… ' + (created + attached) + ' of ' + missing);

            $.post('{{ route('admin.accounting.mappings.party-heads.sync') }}', { _token: partyCsrf, company: $card.data('company'), business: $card.data('business'), after_id: afterId })
                .done(function (r) {
                    created += r.created;
                    attached += r.attached;
                    errors = errors.concat(r.errors);
                    if (!r.done) { step(r.last_id); return; }

                    $status.text('');
                    Swal.fire({
                        icon: errors.length ? 'warning' : 'success',
                        title: result(),
                        text: errors.slice(0, 5).join(' | '),
                    }).then(reload);
                })
                .fail(function (xhr) {
                    // Ledgers already created stay; running it again creates only the missing ones.
                    Swal.fire({
                        icon: 'error',
                        title: xhr.responseJSON?.message || 'Something went wrong.',
                        text: 'Before this: ' + result(),
                    }).then(reload);
                });
        }

        Swal.fire({
            title: 'Create ' + missing + (missing === 1 ? ' ledger?' : ' ledgers?'),
            text: 'Every customer without a ledger gets one under the saved groups.' + ($card.data('business') ? ' A ledger the chart already has for the customer is used first.' : ''),
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, create',
        }).then(function (res) {
            if (!res.isConfirmed) { return; }

            $buttons.prop('disabled', true);
            step(0);
        });
    });

    function clearErrors($card) {
        $card.find('.is-invalid').removeClass('is-invalid');
        $card.find('.invalid-feedback').remove();
    }

    // Field errors of a refused save, under the group they belong to.
    function showHeadErrors($card, xhr) {
        if (xhr.status !== 422 || !xhr.responseJSON || !xhr.responseJSON.errors) {
            Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Something went wrong.' });
            return;
        }

        $.each(xhr.responseJSON.errors, function (field, messages) {
            const $role = $card.find('.party-role[data-role="' + field.split('.')[1] + '"]');
            const $el = $role.find('.party-group');
            const $anchor = $el.hasClass('select2-hidden-accessible') ? $el.next('.select2') : $el;
            $el.addClass('is-invalid');
            $anchor.after('<div class="invalid-feedback d-block">' + esc(messages[0]) + '</div>');
        });
    }

    $('.btn-party-save').on('click', function () {
        const $card = $(this).closest('.party-card');
        const $btn = $(this);
        const heads = {};
        clearErrors($card);

        // One section can hold two kinds of head (fund and contra); each kind is saved by its own request.
        $card.find('.party-role').each(function () {
            const type = $(this).data('party-type');
            const value = $(this).find('.party-group').val();
            heads[type] = heads[type] || {};
            heads[type][$(this).data('role')] = value === 'new' ? { create_group: 1 } : { group_account_id: value };
        });

        // A kind with nothing picked is left alone, so one can be saved without the other.
        const picked = Object.keys(heads).filter(function (type) {
            return Object.values(heads[type]).some(function (head) { return head.create_group || head.group_account_id; });
        });
        const types = picked.length ? picked : Object.keys(heads);

        const send = function () {
            const saved = [];
            $btn.prop('disabled', true);

            (function step(index) {
                if (index === types.length) {
                    Swal.fire({ icon: 'success', title: saved.join(' '), timer: 1500, showConfirmButton: false }).then(function () { location.reload(); });
                    return;
                }

                $.post(saveUrl, { _token: partyCsrf, company: $card.data('company'), business: $card.data('business'), party_type: types[index], heads: heads[types[index]] })
                    .done(function (r) { saved.push(r.message); step(index + 1); })
                    .fail(function (xhr) {
                        $btn.prop('disabled', false);
                        showHeadErrors($card, xhr);
                        if (saved.length) { Swal.fire({ icon: 'warning', title: saved.join(' '), text: 'The highlighted field was not saved.' }); }
                    });
            })(0);
        };

        let moving = 0;
        $card.find('.party-move:not(.d-none)').each(function () { moving += parseInt($(this).attr('data-count'), 10) || 0; });
        if (!moving) { send(); return; }

        Swal.fire({
            title: 'Move ' + moving + (moving === 1 ? ' ledger?' : ' ledgers?'),
            text: 'They move to the selected group and get new codes.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, move',
        }).then(function (res) { if (res.isConfirmed) { send(); } });
    });

    // Job cost card: attach the ledger the chart has, or create the one it does not have.
    function renderJobCost($card) {
        const creating = {};

        $card.find('.job-cost-role').each(function () {
            const $role = $(this);
            const $ledger = $role.find('.job-cost-ledger');
            const state = $role.attr('data-state');
            const value = String($ledger.val() || '');
            const isCurrent = value === String($role.attr('data-ledger') || '');
            const code = esc($role.attr('data-code') || '');
            let status = ['fa-link', 'text-success-emphasis', 'Saving attaches this ledger.'];
            let isNew = false;
            const warn = function (text) { return ['fa-triangle-exclamation', 'text-warning-emphasis', text]; };

            // The code a new ledger of this head gets: new ledgers above it in the same group take theirs first.
            const prefix = String($role.attr('data-prefix') || '');
            const serial = (parseInt($role.attr('data-serial'), 10) || 1) + (creating[prefix] || 0);
            const newCode = prefix + String(serial).padStart(10 - prefix.length, '0');
            const newName = $role.attr('data-new-name');
            const newText = newName ? newCode + ' – ' + newName : '';
            $role.attr('data-new-text', newText);

            if (value === 'new') {
                creating[prefix] = (creating[prefix] || 0) + 1;
                status = ['fa-plus', 'text-primary-emphasis', 'Not in the chart of accounts yet. Saving creates it.'];

                // Select2 keeps the first text of an option, so a changed code needs a new option.
                const $option = $ledger.find('option[value="new"]');
                if ($option.text() !== newText) {
                    $option.replaceWith(new Option(newText, 'new', true, true));
                    $ledger.trigger('change.select2');
                }
            } else if (value && isCurrent && state === 'saved') {
                status = $role.attr('data-inactive-ledger') === '1'
                    ? warn('This ledger is inactive, so nothing can be posted to it.')
                    : ['fa-circle-check', 'text-success-emphasis', 'Saved ledger.'];
            } else if (value && isCurrent) {
                status[2] = 'Found in the chart of accounts. Saving attaches it.';
            } else if (!value && state === 'ambiguous') {
                status = warn(esc($role.attr('data-matches')) + ' ledgers have this name. Pick one.');
            } else if (!value && state === 'inactive') {
                status = warn('Ledger ' + code + ' has this name but is inactive. Activate it in Chart of Accounts, or pick another.');
            } else if (!value && state === 'match') {
                status[2] = 'The chart already has this ledger (' + code + '). Saving attaches it.';
            } else if (!value && state === 'missing') {
                // Only without the head's standard group: otherwise the new ledger is picked already.
                isNew = true;

                if (!prefix) {
                    status = warn('Pick a group for the new ledger.');
                } else {
                    creating[prefix] = (creating[prefix] || 0) + 1;
                    status = ['fa-plus', 'text-primary-emphasis', 'Not in the chart. Saving creates <code>' + esc(newCode) + '</code>'];
                }
            }

            $role.find('.job-cost-new').toggleClass('d-none', !isNew);
            $role.find('.job-cost-status').attr('class', 'small mt-2 job-cost-status ' + status[1])
                .html('<i class="fa ' + status[0] + ' me-1" aria-hidden="true"></i>' + status[2]);
        });
    }

    $('.job-cost-card').each(function () {
        const $card = $(this);
        const canEdit = $card.attr('data-can-edit') === '1';
        renderJobCost($card);

        if (!canEdit) { return; }

        $card.find('.job-cost-ledger:not(:disabled)').each(function () {
            const $select = $(this);

            const $role = $select.closest('.job-cost-role');

            $select.select2({
                theme: 'bootstrap-5',
                placeholder: 'Search ledger code or name…',
                // Clearing a suggested new ledger would not stop Save from creating it.
                allowClear: $role.attr('data-state') !== 'saved' && !$role.attr('data-new-name'),
                ajax: {
                    url: '{{ route('admin.accounting.accounts.ledgers') }}',
                    delay: 300,
                    data: function (params) { return { q: params.term, type: $select.data('type') }; },
                    processResults: function (data) {
                        // The suggested new ledger stays on offer after another one was picked.
                        const newText = $role.attr('data-new-text');
                        if (newText) { data.results.unshift({ id: 'new', text: newText }); }

                        return data;
                    },
                },
            }).on('change', function () {
                clearErrors($card);
                renderJobCost($card);
            });
        });

        $card.find('.job-cost-group:not(:disabled)').select2({
            theme: 'bootstrap-5',
            placeholder: 'Search group code or name…',
            ajax: {
                url: '{{ route('admin.accounting.accounts.parents') }}',
                delay: 300,
                data: function (params) { return { q: params.term, level: 3, type: $(this).data('type') }; },
                processResults: function (data) { return data; },
            },
        }).on('select2:select', function (e) {
            const $role = $(this).closest('.job-cost-role');
            $role.attr('data-prefix', e.params.data.code).attr('data-serial', 1);
            clearErrors($card);
            renderJobCost($card);

            $.get('{{ route('admin.accounting.accounts.next-code') }}', { parent_id: e.params.data.id }).done(function (r) {
                if (!r.code.startsWith(e.params.data.code)) { return; }

                $role.attr('data-serial', parseInt(r.code.slice(e.params.data.code.length), 10));
                renderJobCost($card);
            });
        });
    });

    $('.btn-job-cost-save').on('click', function () {
        const $card = $(this).closest('.job-cost-card');
        const $btn = $(this);
        const data = { _token: partyCsrf, company: $card.data('company'), business: $card.data('business'), party_type: 'job_cost', heads: {} };
        clearErrors($card);

        $card.find('.job-cost-role').each(function () {
            const $role = $(this);
            const ledger = $role.find('.job-cost-ledger').val() || '';

            data.heads[$role.data('role')] = {
                // "new" is the suggested ledger: the server creates it under the head's group.
                account_id: ledger === 'new' ? '' : ledger,
                group_account_id: $role.find('.job-cost-group').val() || $role.attr('data-group') || '',
            };
        });

        $btn.prop('disabled', true);
        $.post(saveUrl, data)
            .done(function (r) {
                Swal.fire({ icon: 'success', title: r.message, timer: 1500, showConfirmButton: false }).then(function () { location.reload(); });
            })
            .fail(function (xhr) {
                const errors = xhr.status === 422 && xhr.responseJSON ? xhr.responseJSON.errors : null;
                let shown = false;

                $.each(errors || {}, function (field, messages) {
                    const parts = field.split('.');
                    const $role = $card.find('.job-cost-role[data-role="' + parts[1] + '"]');
                    if (!$role.length) { return; }

                    const isGroup = parts[2] === 'group_account_id';
                    if (isGroup) { $role.find('.job-cost-new').removeClass('d-none'); }

                    // A head with its standard group has no group field, so the message goes under the ledger.
                    const $el = $role.find(isGroup && $role.find('.job-cost-group').length ? '.job-cost-group' : '.job-cost-ledger');
                    const $anchor = $el.hasClass('select2-hidden-accessible') ? $el.next('.select2') : $el;
                    $el.addClass('is-invalid');
                    $anchor.after('<div class="invalid-feedback d-block" role="alert">' + esc(messages[0]) + '</div>');
                    shown = true;
                });

                if (!shown) {
                    Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Something went wrong.' });
                }
            })
            .always(function () { $btn.prop('disabled', false); });
    });
});
</script>
@endpush
