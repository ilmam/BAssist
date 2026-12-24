{{-- Data dictionaries, architecture and sequence diagrams. --}}
@foreach ($data_dictionaries as $item)
    @php $dictionary = $item['model']; @endphp
    <article class="artifact artifact--diagram">
        @include('pages.projects.partials.print-item-comments', ['item' => $dictionary])
        <h3 class="item-title">{{ $dictionary->title }}</h3>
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

@include('pages.projects.babok.partials.pack-sequences')
