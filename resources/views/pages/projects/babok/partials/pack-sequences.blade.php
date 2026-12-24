{{-- Sequence diagrams: how the parts of the system talk to each other. --}}
@if ($sequence_diagrams !== [])
    <h3 class="item-title">{{ __('ui.sequence_diagrams') }}</h3>
    @foreach ($sequence_diagrams as $item)
        @php
            $sequence = $item['model'];
            $mermaidBody = trim($item['mermaid'] ?? '');
        @endphp
        <article class="artifact artifact--diagram">
            @include('pages.projects.partials.print-item-comments', ['item' => $sequence])
            <h4 class="item-title">{{ $sequence->title }}</h4>
            @if ($sequence->feature)
                <p class="muted">{{ __('ui.feature') }}: {{ $sequence->feature->title }}</p>
            @endif
            @if ($sequence->normalized()['messages'] !== [])
                <div class="diagram" data-export-diagram data-mermaid="{{ base64_encode($mermaidBody) }}"></div>
            @else
                <p class="empty">{{ __('ui.no_messages') }}</p>
            @endif
        </article>
    @endforeach
@endif
