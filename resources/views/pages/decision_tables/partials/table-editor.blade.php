{{-- The grid of a decision table: condition columns, outcome columns, one row per case. Cells are plain text; "-" means any value. --}}
@php
    $conditions = $table['conditions'];
    $outcomes = $table['outcomes'];
    $rows = $table['rows'];
@endphp

<div class="space-y-3" data-decision-table-editor>
    <div>
        <h4 class="text-sm font-semibold text-foreground mb-1">Table</h4>
        <p class="text-xs text-muted-foreground m-0">Name the conditions (inputs) and outcomes (results), then write one row per case. Use "-" for "any value". The hit policy says how a row is picked.</p>
    </div>

    <div class="overflow-x-auto border border-border rounded-lg bg-white">
        <table class="table w-full text-sm" data-grid>
            <thead>
                <tr data-head-row>
                    <th class="w-10">#</th>
                    @foreach ($conditions as $i => $label)
                        <th data-kind="when" class="min-w-40 align-top">
                            <input type="text" class="kt-input" name="conditions[{{ $i }}]" value="{{ $label }}" placeholder="Condition" data-label>
                            <button type="button" class="kt-btn kt-btn-xs kt-btn-outline mt-1" data-remove-column title="Remove column">×</button>
                        </th>
                    @endforeach
                    @foreach ($outcomes as $j => $label)
                        <th data-kind="then" class="min-w-40 align-top bg-muted/40">
                            <input type="text" class="kt-input" name="outcomes[{{ $j }}]" value="{{ $label }}" placeholder="Outcome" data-label>
                            <button type="button" class="kt-btn kt-btn-xs kt-btn-outline mt-1" data-remove-column title="Remove column">×</button>
                        </th>
                    @endforeach
                    <th class="min-w-40 align-top">Note</th>
                    <th class="w-10"></th>
                </tr>
            </thead>
            <tbody data-rows>
                @foreach ($rows as $r => $row)
                    @include('pages.decision_tables.partials.table-row', ['r' => $r, 'row' => $row])
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="flex flex-wrap gap-2">
        <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add-row>Add row</button>
        <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add-column="when">Add condition</button>
        <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add-column="then">Add outcome</button>
    </div>

    <template data-row-template>
        @include('pages.decision_tables.partials.table-row', ['r' => '__R__', 'row' => ['when' => array_fill(0, count($conditions), ''), 'then' => array_fill(0, count($outcomes), ''), 'note' => '']])
    </template>
</div>

@once
    <script>
        (function () {
            // Keeps every input name in step with its position, so the server receives plain lists:
            // conditions[i], outcomes[j], rows[r][when][i], rows[r][then][j], rows[r][note].
            function renumber(root) {
                var kinds = { when: 'conditions', then: 'outcomes' };
                var heads = root.querySelectorAll('[data-head-row] th[data-kind]');
                var counters = { when: 0, then: 0 };
                heads.forEach(function (th) {
                    th.querySelector('[data-label]').name = kinds[th.dataset.kind] + '[' + counters[th.dataset.kind]++ + ']';
                });
                root.querySelectorAll('[data-rows] tr').forEach(function (tr, r) {
                    var seen = { when: 0, then: 0 };
                    tr.querySelector('[data-number]').textContent = r + 1;
                    tr.querySelectorAll('td[data-kind]').forEach(function (td) {
                        td.querySelector('input').name = 'rows[' + r + '][' + td.dataset.kind + '][' + seen[td.dataset.kind]++ + ']';
                    });
                    tr.querySelector('[data-note]').name = 'rows[' + r + '][note]';
                });
            }

            function cell(kind) {
                var td = document.createElement('td');
                td.dataset.kind = kind;
                td.innerHTML = '<input type="text" class="kt-input" value="">';
                return td;
            }

            document.addEventListener('click', function (event) {
                var root = event.target.closest('[data-decision-table-editor]');
                if (!root) { return; }

                if (event.target.closest('[data-add-row]')) {
                    var holder = document.createElement('tbody');
                    holder.innerHTML = root.querySelector('[data-row-template]').innerHTML;
                    root.querySelector('[data-rows]').appendChild(holder.firstElementChild);
                    renumber(root);
                }

                var add = event.target.closest('[data-add-column]');
                if (add) {
                    var kind = add.dataset.addColumn;
                    var heads = root.querySelectorAll('[data-head-row] th[data-kind="' + kind + '"]');
                    var last = heads[heads.length - 1];
                    var th = last.cloneNode(true);
                    th.querySelector('[data-label]').value = '';
                    last.after(th);
                    root.querySelectorAll('[data-rows] tr').forEach(function (tr) {
                        var cells = tr.querySelectorAll('td[data-kind="' + kind + '"]');
                        cells[cells.length - 1].after(cell(kind));
                    });
                    renumber(root);
                }

                var removeRow = event.target.closest('[data-remove-row]');
                if (removeRow && root.querySelectorAll('[data-rows] tr').length > 1) {
                    removeRow.closest('tr').remove();
                    renumber(root);
                }

                var removeColumn = event.target.closest('[data-remove-column]');
                if (removeColumn) {
                    var th = removeColumn.closest('th');
                    var same = root.querySelectorAll('[data-head-row] th[data-kind="' + th.dataset.kind + '"]');
                    if (same.length > 1) {
                        var index = Array.prototype.indexOf.call(same, th);
                        root.querySelectorAll('[data-rows] tr').forEach(function (tr) {
                            tr.querySelectorAll('td[data-kind="' + th.dataset.kind + '"]')[index].remove();
                        });
                        th.remove();
                        renumber(root);
                    }
                }
            });
        })();
    </script>
@endonce
