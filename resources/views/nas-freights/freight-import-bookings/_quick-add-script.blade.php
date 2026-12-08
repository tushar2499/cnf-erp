<script>
    // "Quick add": save the record, pick it in the dropdown the "+" button belongs to, close the modal.
    $(function() {
        var $modals = $('.quick-add');

        $modals.each(function() {
            var $content = $(this).find('.modal-content');
            var closesDropdown = false;

            initChoices($content, $content);

            // Esc on an open dropdown closes the dropdown only, not the whole modal with what was typed.
            $content[0].addEventListener('keydown', function(event) {
                closesDropdown = event.key === 'Escape' && $content.find('.select2-container--open').length > 0;
            }, true);
            $content.on('keydown', function(event) {
                if (closesDropdown) {
                    event.stopPropagation();
                }
            });
        });

        $modals.on('show.bs.modal', function(event) {
            var $modal = $(this);
            var $button = $(event.relatedTarget);

            $modal.find('form')[0].reset();
            $modal.find('select').trigger('change.select2');
            clearQuickErrors($modal);
            $modal.data('select', $button.data('select'));

            if ($button.data('title')) {
                $modal.find('.modal-title').text($button.data('title'));
            }
        });

        $modals.on('shown.bs.modal', function() {
            $(this).find('input:visible').first().trigger('focus');
        });

        // The modal stays open until the save has answered, so a result is never lost.
        $modals.on('hide.bs.modal', function(event) {
            if ($(this).data('saving')) {
                event.preventDefault();
            }
        });

        $modals.on('submit', 'form', function(event) {
            event.preventDefault();

            var $form = $(this);
            var $modal = $form.closest('.quick-add');

            if ($modal.data('saving')) {
                return;
            }

            clearQuickErrors($modal);

            // The customer route does not check the address format, so it is checked here for every modal.
            var email = $form.find('input[type="email"]')[0];

            if (email && !email.validity.valid) {
                markQuickError($(email), 'Enter a valid email address.');
                $(email).trigger('focus');

                return;
            }

            setQuickSaving($modal, true);

            $.ajax({ url: $form.attr('action'), method: 'POST', data: $form.serialize(), dataType: 'json' })
                .done(function(record) {
                    setQuickSaving($modal, false);
                    selectNewRecord($($modal.data('select')), record);
                    bootstrap.Modal.getInstance($modal[0]).hide();
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: record.message, showConfirmButton: false, timer: 2500 });
                })
                .fail(function(xhr) {
                    setQuickSaving($modal, false);
                    showQuickErrors($form, xhr);
                });
        });
    });

    function selectNewRecord($select, record) {
        $select.append(new Option(record.text, record.id, true, true)).trigger('change');

        // The last save attempt of the booking may have marked this field.
        var $pick = $select.closest('.fb-pick');
        $select.removeClass('is-invalid').removeAttr('aria-invalid aria-describedby');
        $pick.find('.select2-container').removeClass('is-invalid').find('.select2-selection').removeAttr('aria-describedby');
        $pick.find('.invalid-feedback').remove();
    }

    function setQuickSaving($modal, saving) {
        $modal.data('saving', saving);
        $modal.find('button').prop('disabled', saving);
        $modal.find('[type="submit"] .fa').toggleClass('fa-save', !saving).toggleClass('fa-spinner fa-spin', saving);
    }

    function clearQuickErrors($modal) {
        $modal.find('.quick-add-error').addClass('d-none').text('');
        $modal.find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid aria-describedby');
        $modal.find('.invalid-feedback').remove();
    }

    function markQuickError($input, message) {
        var id = $input.attr('id') + 'Error';

        $input.addClass('is-invalid').attr({ 'aria-invalid': 'true', 'aria-describedby': id });
        $('<div class="invalid-feedback d-block"></div>').attr('id', id).text(message)
            .insertAfter($input.is('select') ? $input.next('.select2-container') : $input);
    }

    // A validation error goes under its field; anything else is one message at the top of the modal.
    function showQuickErrors($form, xhr) {
        var errors = xhr.status === 422 && xhr.responseJSON ? xhr.responseJSON.errors : {};
        var $first = null;

        Object.keys(errors).forEach(function(field) {
            var $input = $form.find('[name="' + field + '"]').not('[type="hidden"]');

            if (!$input.length) {
                return;
            }

            markQuickError($input, errors[field][0]);
            $first = $first || $input;
        });

        if ($first) {
            $first.trigger('focus');

            return;
        }

        var messages = {
            403: 'You are not allowed to add this.',
            419: 'Your session has expired. Reload the page and try again.'
        };

        $form.find('.quick-add-error').text(messages[xhr.status] || 'Could not save. Check your connection and try again.').removeClass('d-none');
    }
</script>
