{{-- One row of the messages list: a message, or a group marker (open group, else, end). --}}
@php
    $kind = isset($item['group']) ? 'group' : (array_key_exists('else', $item) ? 'else' : (isset($item['end']) ? 'end' : 'message'));
    $participants = $participants ?? [];
@endphp
<tr data-row data-kind="{{ $kind }}">
    <td class="text-muted-foreground align-top" data-number></td>
    @if ($kind === 'message')
        <td class="align-top"><select class="kt-select" data-field="from">@foreach ($participants as $name)<option value="{{ $name }}" @selected(($item['from'] ?? '') === $name)>{{ $name }}</option>@endforeach</select></td>
        <td class="align-top"><select class="kt-select" data-field="to">@foreach ($participants as $name)<option value="{{ $name }}" @selected(($item['to'] ?? '') === $name)>{{ $name }}</option>@endforeach</select></td>
        <td class="align-top">
            <input type="text" class="kt-input" data-field="text" value="{{ $item['text'] ?? '' }}" placeholder="Message">
            <select class="kt-select mt-1" data-field="kind">
                @foreach (['call' => 'Call', 'reply' => 'Reply', 'async' => 'Async'] as $value => $label)
                    <option value="{{ $value }}" @selected(($item['kind'] ?? 'call') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </td>
        <td class="align-top"><input type="text" class="kt-input" data-field="note" value="{{ $item['note'] ?? '' }}" placeholder="Note (optional)"></td>
    @elseif ($kind === 'group')
        <td colspan="2" class="align-top">
            <select class="kt-select" data-field="group-type">
                @foreach (['alt', 'opt', 'loop'] as $type)
                    <option value="{{ $type }}" @selected(($item['group']['type'] ?? '') === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </td>
        <td colspan="2" class="align-top"><input type="text" class="kt-input" data-field="group-label" value="{{ $item['group']['label'] ?? '' }}" placeholder="Group label (when ...)"></td>
    @elseif ($kind === 'else')
        <td colspan="2" class="align-top text-muted-foreground">else</td>
        <td colspan="2" class="align-top"><input type="text" class="kt-input" data-field="else" value="{{ $item['else'] ?? '' }}" placeholder="Other branch label"></td>
    @else
        <td colspan="4" class="align-top text-muted-foreground">end of group</td>
    @endif
    <td class="align-top"><button type="button" class="kt-btn kt-btn-xs kt-btn-outline" data-remove-row title="Remove">×</button></td>
</tr>
