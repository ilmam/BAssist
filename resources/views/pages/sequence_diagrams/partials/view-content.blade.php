@php
    $modelName = class_basename($model);
    $messageNumber = 0;
@endphp

<div class="space-y-8">
    <section class="space-y-3">
        <h4 class="text-sm font-semibold text-foreground">{{ __('ui.metadata') }}</h4>
        <x-details-view
            model="{{ $modelName }}"
            :dto="$dto"
            :fields="$fields"
        />
    </section>

    <section class="space-y-3">
        <h4 class="text-sm font-semibold text-foreground">Diagram</h4>
        <pre class="mermaid bassist-mermaid" data-sequence-diagram>{{ $mermaid }}</pre>
    </section>

    <section class="space-y-3">
        <h4 class="text-sm font-semibold text-foreground">Messages</h4>
        <div class="overflow-x-auto border border-border rounded-lg bg-white">
            <table class="table w-full text-sm">
                <thead>
                    <tr><th class="w-10">#</th><th>From</th><th>To</th><th>Message</th><th>Note</th></tr>
                </thead>
                <tbody>
                    @foreach ($diagram['messages'] as $item)
                        @if (isset($item['group']))
                            <tr class="bg-muted/40"><td></td><td colspan="4" class="font-medium">{{ $item['group']['type'] }} {{ $item['group']['label'] }}</td></tr>
                        @elseif (array_key_exists('else', $item))
                            <tr class="bg-muted/40"><td></td><td colspan="4" class="font-medium">else {{ $item['else'] }}</td></tr>
                        @elseif (isset($item['end']))
                            <tr class="bg-muted/40"><td></td><td colspan="4" class="text-muted-foreground">end</td></tr>
                        @else
                            @php $messageNumber++; @endphp
                            <tr>
                                <td class="text-muted-foreground">{{ $messageNumber }}</td>
                                <td>{{ $item['from'] }}</td>
                                <td>{{ $item['to'] }}</td>
                                <td>{{ $item['text'] }} <span class="text-xs text-muted-foreground">({{ $item['kind'] }})</span></td>
                                <td>{{ $item['note'] }}</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>

@vite(['resources/js/sequence-diagram.js'])
