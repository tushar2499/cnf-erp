{{-- "Add new expense head" for the head dropdowns of the bill and job expense forms (context/plans/082).
    Needs $categories and $storeUrl. Include it outside the page's form. --}}
<div class="modal fade" id="quickHeadModal" tabindex="-1" aria-labelledby="quickHeadTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="quickHeadForm" novalidate>
            <div class="modal-header py-2">
                <h6 class="modal-title" id="quickHeadTitle">Add new expense head</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="quickHeadCategory">Category <code>*</code></label>
                    <select id="quickHeadCategory" class="form-select">
                        <option value=""></option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                    <div class="invalid-feedback d-block" data-error="expense_category_id" role="alert"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="quickHeadName">Expense Head <code>*</code></label>
                    <input type="text" id="quickHeadName" class="form-control" maxlength="255" autocomplete="off"
                        placeholder="e.g. Port Handling Charge">
                    <div class="invalid-feedback d-block" data-error="name" role="alert"></div>
                </div>
                <div>
                    <label class="form-label" for="quickHeadAmount">Default Amount</label>
                    <input type="number" id="quickHeadAmount" class="form-control" step="0.01" min="0"
                        placeholder="e.g. 500.00">
                    <div class="invalid-feedback d-block" data-error="amount" role="alert"></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-success" id="quickHeadSave">Save &amp; use</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        var QuickExpenseHead = (function($) {
            var ADD_NEW = '__add_new__';
            var LABEL = 'Add new expense head…';
            var storeUrl = @json($storeUrl);
            var target = null; // the dropdown the popup was opened from

            function searchText() {
                return $.trim($('.select2-container--open .select2-search__field').val() || '');
            }

            // Select2 on a head dropdown, with the "Add new" row at its top
            function init($select, options, categoryId, onSaved) {
                if (!$select.children('option[value="' + ADD_NEW + '"]').length) {
                    $select.children('option').first().after(new Option(LABEL, ADD_NEW));
                }

                var label = options.templateResult || function(item) {
                    return item.text;
                };

                $select.select2($.extend({}, options, {
                    templateResult: function(item) {
                        if (item.id !== ADD_NEW) return label(item);

                        return $('<span class="text-success fw-semibold">')
                            .append('<i class="fa fa-plus me-1" aria-hidden="true"></i>', LABEL);
                    },
                    matcher: function(params, item) {
                        var term = $.trim(params.term || '').toUpperCase();

                        return item.id === ADD_NEW || term === '' || item.text.toUpperCase().indexOf(term) > -1 ? item : null;
                    },
                    // While searching, "Add new" goes last, so Enter picks a matching head
                    sorter: function(items) {
                        if (searchText() === '') return items;

                        return items.slice().sort(function(a, b) {
                            return (a.id === ADD_NEW) - (b.id === ADD_NEW);
                        });
                    }
                }));

                $select.off('select2:selecting.quickHead').on('select2:selecting.quickHead', function(e) {
                    if (e.params.args.data.id !== ADD_NEW) return;

                    e.preventDefault(); // never the selected value, so never submitted
                    var name = searchText();
                    $select.select2('close');
                    open($select, name, categoryId(), onSaved);
                });
            }

            function clearErrors() {
                $('#quickHeadForm [data-error]').text('');
                $('#quickHeadForm .is-invalid').removeClass('is-invalid');
            }

            function showError(field, message) {
                $('#quickHeadForm [data-error="' + field + '"]').text(message);
                var inputs = { name: '#quickHeadName', amount: '#quickHeadAmount', expense_category_id: '#quickHeadCategory' };
                $(inputs[field]).addClass('is-invalid');
            }

            function open($select, name, categoryId, onSaved) {
                target = { $select: $select, onSaved: onSaved };
                clearErrors();
                $('#quickHeadName').val(name);
                $('#quickHeadAmount').val('');

                var $category = $('#quickHeadCategory');
                var general = $category.children('option').filter(function() {
                    return $.trim(this.text).toLowerCase() === 'general';
                }).val() || '';

                $category.val(categoryId || general);
                if (!$category.val()) $category.val(general);
                $category.trigger('change');

                $('#quickHeadModal').modal('show');
            }

            $(function() {
                var $modal = $('#quickHeadModal');

                $('#quickHeadCategory').select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    placeholder: 'Select category',
                    dropdownParent: $modal
                });

                $modal.on('shown.bs.modal', function() {
                    $('#quickHeadName').trigger('focus');
                }).on('hidden.bs.modal', function() {
                    if (target) target.$select.next('.select2').find('.select2-selection').trigger('focus');
                });

                $('#quickHeadForm').on('submit', function(e) {
                    e.preventDefault();

                    var $save = $('#quickHeadSave').prop('disabled', true);
                    var current = target;
                    clearErrors();

                    $.ajax({
                        url: storeUrl,
                        method: 'POST',
                        dataType: 'json',
                        data: {
                            _token: $('meta[name="csrf-token"]').attr('content'),
                            name: $('#quickHeadName').val(),
                            amount: $('#quickHeadAmount').val(),
                            expense_category_id: $('#quickHeadCategory').val()
                        }
                    }).done(function(head) {
                        current.onSaved(head, current.$select);
                        $modal.modal('hide');
                        Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: head.message, showConfirmButton: false, timer: 3000 });
                    }).fail(function(xhr) {
                        var response = xhr.responseJSON || {};

                        if (!response.errors) {
                            showError('name', response.message || 'Could not save the expense head.');
                            return;
                        }

                        $.each(response.errors, function(field, messages) {
                            showError(field, messages[0]);
                        });
                    }).always(function() {
                        $save.prop('disabled', false);
                    });
                });
            });

            return { ADD_NEW: ADD_NEW, LABEL: LABEL, init: init };
        })(jQuery);
    </script>
@endpush
