@push('scripts')
<script>
$(function () {
    const partyCsrf = $('meta[name="csrf-token"]').attr('content');
    const saveUrl = '{{ route('admin.accounting.mappings.party-heads.save') }}';
    const esc = function (text) { return $('<div>').text(text).html(); };

    function renderPreview($role) {
        const prefix = String($role.attr('data-prefix') || '');
        const serial = parseInt($role.attr('data-serial'), 10) || 1;
        const label = $role.data('locked') == 1 ? 'Next ledger' : 'First ledger';
        const $out = $role.find('.party-preview');

        if (!prefix) { $out.text('Pick a group to see the ledger code.'); return; }

        const width = 10 - prefix.length;
        $out.html(label + ' <code>' + prefix + String(serial).padStart(width, '0') + '</code>');
    }

    $('.party-role').each(function () { renderPreview($(this)); });

    $('.party-group:not(:disabled)').select2({
        theme: 'bootstrap-5',
        placeholder: 'Search group code or name…',
        ajax: {
            url: '{{ route('admin.accounting.accounts.parents') }}',
            delay: 300,
            data: function (params) { return { q: params.term, level: 3, type: $(this).data('type') }; },
            processResults: function (data) { return data; },
        },
    }).on('select2:select', function (e) {
        const $role = $(this).closest('.party-role');
        $role.attr('data-prefix', e.params.data.code).attr('data-serial', 1);
        $(this).removeClass('is-invalid').siblings('.invalid-feedback').remove();
        renderPreview($role);
    });

    function clearErrors($card) {
        $card.find('.is-invalid').removeClass('is-invalid');
        $card.find('.invalid-feedback').remove();
    }

    $('.btn-party-save').on('click', function () {
        const $card = $(this).closest('.party-card');
        const $btn = $(this);
        const data = { _token: partyCsrf, company: $card.data('company'), party_type: $card.data('party-type'), heads: {} };
        clearErrors($card);

        $card.find('.party-role').each(function () {
            const role = $(this).data('role');
            data.heads[role] = { group_account_id: $(this).find('.party-group').val() };
        });

        $btn.prop('disabled', true);
        $.post(saveUrl, data)
            .done(function (r) {
                Swal.fire({ icon: 'success', title: r.message, timer: 1200, showConfirmButton: false }).then(function () { location.reload(); });
            })
            .fail(function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                    $.each(xhr.responseJSON.errors, function (field, messages) {
                        const parts = field.split('.');
                        const $role = $card.find('.party-role[data-role="' + parts[1] + '"]');
                        const $el = $role.find('.party-group');
                        const $anchor = $el.hasClass('select2-hidden-accessible') ? $el.next('.select2') : $el;
                        $el.addClass('is-invalid');
                        $anchor.after('<div class="invalid-feedback d-block">' + esc(messages[0]) + '</div>');
                    });
                } else {
                    Swal.fire({ icon: 'error', title: xhr.responseJSON?.message || 'Something went wrong.' });
                }
            })
            .always(function () { $btn.prop('disabled', false); });
    });
});
</script>
@endpush
