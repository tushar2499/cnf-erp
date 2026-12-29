{{-- The Bill Format Guide (context/plans/111): a print filled with sample data beside the list of where each value
     is typed. A row finds its value in the print and marks it; a click on a value of the print selects its row, and
     the search box filters the rows (context/plans/115). --}}
@extends('chevron.layouts.app')

@section('title', 'Bill Format Guide')

@push('styles')
    <style>
        .guide-pane {
            height: calc(100vh - 200px);
            min-height: 520px;
        }

        .guide-frame {
            width: 100%;
            height: 100%;
            border: 0;
            background: #fff;
        }

        .guide-list {
            min-height: 0;
            overflow: auto;
        }

        .guide-table th,
        .guide-table td {
            white-space: nowrap;
            font-size: 13px;
            vertical-align: middle;
        }

        .guide-table thead th {
            position: sticky;
            top: 0;
            z-index: 1;
            background: #d4e8ff;
        }

        .guide-table tbody tr[data-values] {
            cursor: pointer;
        }

        .guide-row {
            padding: 4px 0;
            font-size: 13px;
            text-align: left;
            text-decoration: none;
        }
    </style>
@endpush

@section('content')
    <div class="page-header">
        <h4><i class="fa fa-book-open me-2 text-success" aria-hidden="true"></i> Bill Format Guide</h4>
        <a href="{{ route('chevron.cnf.bills.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Bills
        </a>
    </div>

    <form method="get" action="{{ route('chevron.cnf.bills.format-guide') }}" class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <label for="guideFormat" class="form-label mb-0 fw-semibold">Print format</label>
        <div style="width: 290px">
            <select id="guideFormat" name="format" class="form-select form-select-sm" data-placeholder="Select a print format">
                @foreach ($formats as $code => $name)
                    <option value="{{ $code }}" @selected($code === $format)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <noscript><button type="submit" class="btn btn-sm btn-primary">Show</button></noscript>
    </form>

    <div class="row g-3">
        <div class="col-12 col-xl-7">
            <div class="card guide-pane">
                <iframe id="sampleFrame" class="guide-frame" title="Sample bill in the {{ $formats[$format] }} format"
                    src="{{ route('chevron.cnf.bills.format-guide.sample', $format) }}"></iframe>
            </div>
        </div>
        <div class="col-12 col-xl-5">
            <div class="card guide-pane d-flex flex-column">
                <div class="p-2 border-bottom">
                    <label for="guideSearch" class="visually-hidden">Search a field by name</label>
                    <input type="search" id="guideSearch" class="form-control form-control-sm" placeholder="Search a name, e.g. LC No"
                        autocomplete="off">
                </div>
                <div class="guide-list flex-grow-1" tabindex="0" role="region" aria-label="Where each value of the bill is typed">
                    <table class="table table-sm table-hover mb-0 guide-table">
                        <thead>
                            <tr>
                                <th scope="col">Data on bill</th>
                                <th scope="col">Filled in</th>
                                <th scope="col">Field</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr @if ($row['values']) data-values="{{ json_encode($row['values']) }}" @endif>
                                    <td>
                                        @if ($row['values'])
                                            <button type="button" class="btn btn-link guide-row" aria-pressed="false">{{ $row['label'] }}</button>
                                        @else
                                            {{ $row['label'] }}
                                        @endif
                                    </td>
                                    <td>{{ $row['form'] }}</td>
                                    <td>{{ $row['field'] }}</td>
                                </tr>
                            @endforeach
                            <tr id="guideNoMatch" class="d-none">
                                <td colspan="3" class="text-center text-muted">No field matches</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            $('#guideFormat').select2({ theme: 'bootstrap-5', width: '100%' }).on('change', function() {
                this.form.submit();
            });

            var frame = document.getElementById('sampleFrame');
            var $list = $('.guide-list');
            var $rows = $('.guide-table tbody tr').not('#guideNoMatch');

            function normalized(text) {
                return String(text).replace(/\s+/g, ' ').trim().toLowerCase();
            }

            // The toolbar of the print is not part of the sample: a printed sample could pass for a real bill.
            function sheet() {
                var doc = frame.contentDocument;
                if (!doc || doc.readyState !== 'complete' || !doc.body || !doc.querySelector('.on-pad, body > *')) {
                    return null;
                }
                if (!doc.getElementById('guideStyle')) {
                    var style = doc.createElement('style');
                    style.id = 'guideStyle';
                    style.textContent = '.no-print{display:none!important}' +
                        'span.guide-hit{cursor:pointer}' +
                        'mark.guide-mark{background:#ffe066;color:inherit;outline:2px solid #b45309}';
                    doc.head.appendChild(style);
                    linkValues(doc);
                }
                return doc;
            }

            function clearMarks(doc) {
                doc.querySelectorAll('mark.guide-mark').forEach(function(mark) {
                    var parent = mark.parentNode;
                    parent.replaceChild(doc.createTextNode(mark.textContent), mark);
                    parent.normalize();
                });
            }

            // Each value as a whole word or number, the longest first: the same rule as BillSample::found().
            function wrapValues(doc, values, tag, className) {
                var escaped = values.slice().sort(function(a, b) {
                    return b.length - a.length;
                }).map(function(value) {
                    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/ /g, '\\s+');
                });
                var rule = new RegExp('(?<![0-9a-z])(?<![0-9][.,])(?:' + escaped.join('|') + ')(?![0-9a-z])(?![.,][0-9])', 'gi');
                var walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
                var nodes = [];

                while (walker.nextNode()) {
                    if (!walker.currentNode.parentElement.closest('style, script, .no-print')) {
                        nodes.push(walker.currentNode);
                    }
                }

                nodes.forEach(function(node) {
                    Array.from(node.nodeValue.matchAll(rule)).reverse().forEach(function(match) {
                        var part = node.splitText(match.index);
                        part.splitText(match[0].length);
                        var wrapper = doc.createElement(tag);
                        wrapper.className = className;
                        part.parentNode.replaceChild(wrapper, part);
                        wrapper.appendChild(part);
                    });
                });
            }

            // Every value a row explains becomes clickable on the print and leads back to its row, or rows.
            function linkValues(doc) {
                var rowsByValue = new Map();

                $rows.filter('[data-values]').each(function() {
                    var row = this;
                    $(row).data('values').map(String).forEach(function(value) {
                        var key = normalized(value);
                        var owners = rowsByValue.get(key) || [];
                        if (owners.indexOf(row) === -1) {
                            owners.push(row);
                        }
                        rowsByValue.set(key, owners);
                    });
                });

                if (!rowsByValue.size) {
                    return;
                }

                wrapValues(doc, Array.from(rowsByValue.keys()), 'span', 'guide-hit');

                doc.addEventListener('click', function(event) {
                    var hit = event.target.closest('span.guide-hit');
                    var owners = hit && rowsByValue.get(normalized(hit.textContent));
                    if (!owners) {
                        return;
                    }

                    clearMarks(doc);
                    var mark = doc.createElement('mark');
                    mark.className = 'guide-mark';
                    while (hit.firstChild) {
                        mark.appendChild(hit.firstChild);
                    }
                    hit.appendChild(mark);

                    select($(owners));
                    showRow(owners[0]);
                });
            }

            function select($selected) {
                $rows.removeClass('table-active').find('.guide-row').attr('aria-pressed', 'false');
                $selected.addClass('table-active').find('.guide-row').attr('aria-pressed', 'true');
            }

            // Only the list scrolls, so the print stays where the user clicked.
            function showRow(row) {
                if ($(row).hasClass('d-none')) {
                    $('#guideSearch').val('').trigger('input');
                }
                $list.scrollTop($list.scrollTop() + $(row).offset().top - $list.offset().top - ($list.height() - $(row).height()) / 2);
            }

            $('#guideSearch').on('input', function() {
                var term = normalized(this.value);
                var found = 0;

                $rows.each(function() {
                    var cells = $(this).children('td').map(function() {
                        return this.textContent;
                    }).get();
                    var matches = normalized(cells.join(' ')).indexOf(term) !== -1;
                    $(this).toggleClass('d-none', !matches);
                    found += matches ? 1 : 0;
                });

                $('#guideNoMatch').toggleClass('d-none', found > 0);
            });

            frame.addEventListener('load', sheet);
            sheet();

            $('.guide-table').on('click', 'tr[data-values]', function() {
                var doc = sheet();
                if (!doc) {
                    return;
                }

                select($(this));

                clearMarks(doc);
                wrapValues(doc, $(this).data('values').map(String), 'mark', 'guide-mark');
                var first = doc.querySelector('mark.guide-mark');

                // Only the frame scrolls, so the table stays where the user clicked.
                if (first) {
                    var view = frame.contentWindow;
                    var box = first.getBoundingClientRect();
                    view.scrollTo({
                        top: view.scrollY + box.top - view.innerHeight / 2,
                        left: view.scrollX + box.left - view.innerWidth / 2
                    });
                }
            });
        });
    </script>
@endpush
