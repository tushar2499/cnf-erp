{{-- "Add new…" inside a dropdown marked with data-lookup. Include before the form's own script,
     so the row templates have the option before the first row is cloned. --}}
<style>
    /* "Add new…" is green, like the other quick add buttons. Select2 ends the row's id with the option's value. */
    .select2-results__option[id$="-__add_new__"],
    select[data-lookup] option[value="__add_new__"] {
        background-color: #198754 !important;
        color: #fff !important;
        font-weight: 600;
    }

    .select2-results__option--highlighted[id$="-__add_new__"] {
        background-color: #157347 !important;
    }
</style>
<script>
    // Picks a saved value, also one that is no longer in the settings list.
    function setLookupValue($select, value) {
        if (value && !$select.find('option').filter(function() { return this.value === value; }).length) {
            $select.append(new Option(value, value));
        }

        $select.val(value || '');
    }

    $(function() {
        var ADD_NEW = '__add_new__';
        var lookups = {
            // No permission of its own: whoever may open the form may add. The route checks it.
            'cargo': {
                can: true,
                url: '{{ route('nas-freights.settings.cargo-service-types.store') }}',
                title: 'New Cargo Service Type', label: 'Cargo service type', max: 20, placeholder: 'e.g. REEFER'
            },
            'container': {
                can: @json((bool) auth()->user()?->hasPermission('freight.container-type.create')),
                url: '{{ route('nas-freights.settings.container-types.store') }}',
                title: 'New Container Size', label: 'Container size', max: 50, placeholder: "e.g. 40' HC"
            },
            'package': {
                can: @json((bool) auth()->user()?->hasPermission('freight.package-type.create')),
                url: '{{ route('nas-freights.settings.package-types.store') }}',
                title: 'New Package Type', label: 'Package type', max: 100, placeholder: 'e.g. Drum'
            },
            // Export booking only. No permission of its own: whoever may create or edit one may add.
            'incoterm': {
                can: @json((bool) (auth()->user()?->hasPermission('freight.export-booking.create') || auth()->user()?->hasPermission('freight.export-booking.edit'))),
                url: '{{ route('nas-freights.freight-export-bookings.quick-store-incoterm') }}',
                title: 'New Incoterm', label: 'Incoterm', max: 20, placeholder: 'e.g. DAT'
            },
            'pol': {
                can: @json((bool) (auth()->user()?->hasPermission('freight.export-booking.create') || auth()->user()?->hasPermission('freight.export-booking.edit'))),
                url: '{{ route('nas-freights.freight-export-bookings.quick-store-port', 'pol') }}',
                title: 'New Port of Loading', label: 'Port of loading', max: 100, placeholder: 'e.g. CHITTAGONG'
            },
            'pod': {
                can: @json((bool) (auth()->user()?->hasPermission('freight.export-booking.create') || auth()->user()?->hasPermission('freight.export-booking.edit'))),
                url: '{{ route('nas-freights.freight-export-bookings.quick-store-port', 'pod') }}',
                title: 'New Port of Discharge', label: 'Port of discharge', max: 100, placeholder: 'e.g. HAMBURG'
            }
        };

        // Every dropdown of one list, including those inside the row templates.
        function selectsOf(kind) {
            var selector = 'select[data-lookup="' + kind + '"]';
            var $selects = $(selector);

            $('template').each(function() {
                $selects = $selects.add($(this.content.querySelectorAll(selector)));
            });

            return $selects;
        }

        $.each(lookups, function(kind, lookup) {
            if (!lookup.can) {
                return;
            }

            selectsOf(kind).each(function() {
                var $option = $(new Option('+ Add new…', ADD_NEW));
                var $empty = $(this).children('option[value=""]');

                if ($empty.length) {
                    $option.insertAfter($empty);
                } else {
                    $option.prependTo(this);
                }
            });
        });

        // What was selected before "Add new", to put back.
        $(document).on('focus mousedown select2:opening', 'select[data-lookup]', function() {
            if (this.value !== ADD_NEW) {
                $(this).data('previous', this.value);
            }
        });

        $(document).on('change', 'select[data-lookup]', function() {
            var $select = $(this);

            if ($select.val() !== ADD_NEW) {
                $select.data('previous', $select.val());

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
                inputAttributes: { maxlength: lookup.max, autocomplete: 'off' },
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
                        url: lookup.url,
                        method: 'POST',
                        dataType: 'json',
                        data: { _token: $('meta[name="csrf-token"]').attr('content'), name: name }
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
                    var $box = $select.next('.select2-container').find('.select2-selection');
                    ($box.length ? $box : $select).trigger('focus');
                }
            }).then(function(result) {
                if (!result.isConfirmed || !result.value) {
                    return;
                }

                var name = result.value.name;

                selectsOf(kind).each(function() {
                    if (!$(this).find('option').filter(function() { return this.value === name; }).length) {
                        $(this).append(new Option(name, name));
                    }
                });

                $select.val(name).data('previous', name).trigger('change');
            });
        }
    });
</script>
