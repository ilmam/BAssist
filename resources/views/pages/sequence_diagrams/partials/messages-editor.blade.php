{{-- Participants (names) and the ordered messages between them, with optional alt / opt / loop groups. --}}
@php
    $participants = $diagram['participants'];
    $messages = $diagram['messages'];
@endphp

<div class="space-y-4" data-sequence-editor>
    <div class="space-y-2">
        <div>
            <h4 class="text-sm font-semibold text-foreground mb-1">Participants</h4>
            <p class="text-xs text-muted-foreground m-0">Who or what takes part, left to right (a system, a service, an actor). At least two. Messages choose from this list.</p>
        </div>
        <div class="flex flex-wrap gap-2" data-participants>
            @foreach ($participants as $i => $name)
                <span class="inline-flex items-center gap-1" data-participant>
                    <input type="text" class="kt-input" name="participants[{{ $i }}]" value="{{ $name }}" placeholder="Participant" data-participant-input>
                    <button type="button" class="kt-btn kt-btn-xs kt-btn-outline" data-remove-participant title="Remove participant">×</button>
                </span>
            @endforeach
        </div>
        <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add-participant>Add participant</button>
    </div>

    <div class="space-y-2">
        <div>
            <h4 class="text-sm font-semibold text-foreground mb-1">Messages</h4>
            <p class="text-xs text-muted-foreground m-0">In the order they happen. A group (alt, opt, loop) wraps the messages up to its end; an alt can have one else. No groups inside groups.</p>
        </div>
        <div class="overflow-x-auto border border-border rounded-lg bg-white">
            <table class="table w-full text-sm" data-messages>
                <thead>
                    <tr><th class="w-10">#</th><th class="min-w-36">From</th><th class="min-w-36">To</th><th class="min-w-56">Message</th><th class="min-w-40">Note</th><th class="w-10"></th></tr>
                </thead>
                <tbody data-rows>
                    @foreach ($messages as $item)
                        @include('pages.sequence_diagrams.partials.message-row', ['item' => $item, 'participants' => array_values(array_filter($participants, fn ($p) => $p !== ''))])
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add="message">Add message</button>
            <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add="group">Start group</button>
            <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add="else">Add else</button>
            <button type="button" class="kt-btn kt-btn-sm kt-btn-outline" data-add="end">End group</button>
        </div>
    </div>

    <template data-templates>
        <table><tbody>
            @include('pages.sequence_diagrams.partials.message-row', ['item' => ['from' => '', 'to' => '', 'text' => '', 'kind' => 'call', 'note' => ''], 'participants' => []])
            @include('pages.sequence_diagrams.partials.message-row', ['item' => ['group' => ['type' => 'alt', 'label' => '']], 'participants' => []])
            @include('pages.sequence_diagrams.partials.message-row', ['item' => ['else' => ''], 'participants' => []])
            @include('pages.sequence_diagrams.partials.message-row', ['item' => ['end' => true], 'participants' => []])
        </tbody></table>
    </template>
</div>

@once
    <script>
        (function () {
            // The server receives plain lists: participants[i] and messages[k][from|to|text|kind|note],
            // plus group markers messages[k][group][type|label], messages[k][else], messages[k][end].
            function names(root) {
                return Array.prototype.map.call(root.querySelectorAll('[data-participant-input]'), function (i) { return i.value.trim(); })
                    .filter(function (n) { return n !== ''; });
            }

            function fillSelects(root) {
                var list = names(root);
                root.querySelectorAll('select[data-field="from"], select[data-field="to"]').forEach(function (select) {
                    var current = select.value;
                    select.innerHTML = '';
                    list.forEach(function (name) {
                        var option = document.createElement('option');
                        option.value = name;
                        option.textContent = name;
                        select.appendChild(option);
                    });
                    if (list.indexOf(current) !== -1) { select.value = current; }
                });
            }

            function renumber(root) {
                root.querySelectorAll('[data-participant-input]').forEach(function (input, i) { input.name = 'participants[' + i + ']'; });
                var number = 0;
                root.querySelectorAll('[data-rows] > tr').forEach(function (tr, k) {
                    var prefix = 'messages[' + k + ']';
                    var kind = tr.dataset.kind;
                    var cell = tr.querySelector('[data-number]');
                    cell.textContent = kind === 'message' ? ++number : '';
                    tr.querySelectorAll('[data-field]').forEach(function (field) {
                        var map = { 'group-type': '[group][type]', 'group-label': '[group][label]', 'else': '[else]' };
                        field.name = prefix + (map[field.dataset.field] || '[' + field.dataset.field + ']');
                    });
                    var marker = tr.querySelector('[data-end-flag]');
                    if (kind === 'end' && !marker) {
                        marker = document.createElement('input');
                        marker.type = 'hidden';
                        marker.value = '1';
                        marker.setAttribute('data-end-flag', '');
                        tr.querySelector('td').appendChild(marker);
                    }
                    if (marker) { marker.name = prefix + '[end]'; }
                });
            }

            document.addEventListener('input', function (event) {
                var root = event.target.closest('[data-sequence-editor]');
                if (root && event.target.matches('[data-participant-input]')) { fillSelects(root); }
            });

            document.addEventListener('click', function (event) {
                var root = event.target.closest('[data-sequence-editor]');
                if (!root) { return; }

                if (event.target.closest('[data-add-participant]')) {
                    var holder = root.querySelector('[data-participants]');
                    var span = holder.querySelector('[data-participant]').cloneNode(true);
                    span.querySelector('input').value = '';
                    holder.appendChild(span);
                    renumber(root);
                }

                var removeParticipant = event.target.closest('[data-remove-participant]');
                if (removeParticipant && root.querySelectorAll('[data-participant]').length > 2) {
                    removeParticipant.closest('[data-participant]').remove();
                    renumber(root);
                    fillSelects(root);
                }

                var add = event.target.closest('[data-add]');
                if (add) {
                    var kinds = { message: 0, group: 1, else: 2, end: 3 };
                    var rows = root.querySelectorAll('template[data-templates]')[0].content.querySelectorAll('tr');
                    root.querySelector('[data-rows]').appendChild(rows[kinds[add.dataset.add]].cloneNode(true));
                    renumber(root);
                    fillSelects(root);
                }

                var remove = event.target.closest('[data-remove-row]');
                if (remove && root.querySelectorAll('[data-rows] > tr').length > 1) {
                    remove.closest('tr').remove();
                    renumber(root);
                }
            });

            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('[data-sequence-editor]').forEach(function (root) { renumber(root); fillSelects(root); });
            });
        })();
    </script>
@endonce
