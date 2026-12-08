{{-- Data dictionaries, architecture and sequence diagrams. --}}
@foreach ($data_dictionaries as $item)
    @php $dictionary = $item['model']; @endphp
    <article class="artifact artifact--diagram">
        @include('pages.projects.partials.print-item-comments', ['item' => $dictionary])
        <h3 class="item-title">{{ $dictionary->title }}</h3>
        @if (filled($dictionary->description))
            <p class="prose">{{ $dictionary->description }}</p>
        @endif
        @if (count($item['entities']) > 1 && trim($item['design']) !== 'erDiagram')
            <div class="diagram diagram--full" data-export-diagram data-mermaid="{{ base64_encode(trim($item['design'])) }}"></div>
        @endif
        @foreach ($item['entities'] as $entity)
            <h4 class="item-title">{{ $entity['name'] }}</h4>
            @if ($entity['meaning'] !== '')
                <p class="prose">{{ $entity['meaning'] }}</p>
            @endif
            @if ($entity['fields'] !== [])
                <table class="matrix">
                    <thead>
                        <tr>
                            <th>{{ __('ui.dd_field') }}</th>
                            <th>{{ __('ui.dd_type') }}</th>
                            <th>{{ __('ui.dd_key') }}</th>
                            <th>{{ __('ui.dd_references') }}</th>
                            <th>{{ __('ui.dd_meaning') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entity['fields'] as $field)
                            <tr>
                                <td>{{ $field['name'] }}</td>
                                <td>{{ $field['type'] ?? '—' }}</td>
                                <td>{{ $field['is_pk'] ? 'PK' : '' }}</td>
                                <td>{{ $field['references'] ?? '—' }}</td>
                                <td>{{ $field['meaning'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endforeach
    </article>
@endforeach

@include('pages.projects.babok.partials.architecture-c4', ['architecture' => $architecture])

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
            @if ($sequence->description)
                <p class="prose">{{ $sequence->description }}</p>
            @endif
            @if ($sequence->normalized()['messages'] !== [])
                <div class="diagram" data-export-diagram data-mermaid="{{ base64_encode($mermaidBody) }}"></div>
            @else
                <p class="empty">{{ __('ui.no_messages') }}</p>
            @endif
        </article>
    @endforeach
@endif
