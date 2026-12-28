{{-- Cargo line dropdowns of the job form (context/plans/091): searchable, with "+ Add new…" for container and package
     types as on the NAS Freights import booking. Include before the form's own script, which calls
     initCargoChoices() for a new line. --}}
<style>
    /* "Add new…" is green, like the other quick add buttons. Select2 ends the row's id with the option's value. */
    .select2-results__option[id$="-__add_new__"] {
        background-color: #198754 !important;
        color: #fff !important;
        font-weight: 600;
    }

    .select2-results__option--highlighted[id$="-__add_new__"] {
        background-color: #157347 !important;
    }
</style>
<script>
    function initCargoChoices($scope) {
        $scope.find('select.cargo-choice').each(function() {
            var $select = $(this);
            var placeholder = $select.data('placeholder');

            // A type dropdown can be emptied again; a Load Type always has a value
            $select.select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: placeholder,
                allowClear: Boolean(placeholder),
                minimumResultsForSearch: placeholder ? 0 : Infinity,
            });
        });
    }

    $(function() {
        var ADD_NEW = '__add_new__';
        // Both lists are saved as cargo types; the load type tells them apart
        var storeUrl = '{{ route('chevron.settings.cargo-types.store') }}';
        var lookups = {
            container: { title: 'New Container Type', label: 'Container type', placeholder: 'e.g. 40HC' },
            lcl: { title: 'New Package Type', label: 'Package type', placeholder: 'e.g. Carton' }
        };
        var $lines = $('#cargoLines');

        initCargoChoices($lines);

        // Every dropdown of one list, including the one in the new line template.
        function selectsOf(kind) {
            var selector = 'select[data-lookup="' + kind + '"]';
            var template = document.getElementById('cargoLineTemplate');

            return $lines.find(selector).add($(template.content.querySelectorAll(selector)));
        }

        // What was selected before "Add new", to put back.
        $lines.on('select2:opening', 'select[data-lookup]', function() {
            $(this).data('previous', this.value);
        });

        $lines.on('change', 'select[data-lookup]', function() {
            var $select = $(this);

            if ($select.val() !== ADD_NEW) {
                return;
            }

            $select.val($select.data('previous') || '').trigger('change.select2');
            // Wait for Select2 to close, or it takes the focus from the dialog.
            setTimeout(function() { addNew($select); }, 0);
        });

        function addNew($select) {
            var kind = $select.data('lookup');
            var lookup = lookups[kind];

            Swal.fire({
                title: lookup.title,
                input: 'text',
                inputLabel: lookup.label,
                inputPlaceholder: lookup.placeholder,
                inputAttributes: { maxlength: 100, autocomplete: 'off' },
                showCancelButton: true,
                confirmButtonText: 'Save & Select',
                showLoaderOnConfirm: true,
                returnFocus: false,
                allowOutsideClick: function() { return !Swal.isLoading(); },
                preConfirm: function(value) {
                    var name = $.trim(value);

                    if (!name) {
                        Swal.showValidationMessage('Enter a name.');

                        return false;
                    }

                    return $.ajax({
                        url: storeUrl,
                        method: 'POST',
                        dataType: 'json',
                        data: { _token: $('meta[name="csrf-token"]').attr('content'), load_type: kind, name: name }
                    }).then(function(record) {
                        return record;
                    }, function(xhr) {
                        var response = xhr.responseJSON || {};
                        var message = response.errors && response.errors.name ? response.errors.name[0] : response.message;

                        Swal.showValidationMessage($('<span></span>').text(message || 'Could not save. Try again.').html());

                        return $.Deferred().resolve(false);
                    });
                },
                didClose: function() {
                    $select.next('.select2-container').find('.select2-selection').trigger('focus');
                }
            }).then(function(result) {
                if (!result.isConfirmed || !result.value) {
                    return;
                }

                var type = result.value;

                selectsOf(kind).each(function() {
                    $(this).append(new Option(type.name, type.id));
                });

                $select.val(String(type.id)).trigger('change');
            });
        }
    });
</script>
