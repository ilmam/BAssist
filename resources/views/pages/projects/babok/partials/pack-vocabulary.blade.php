<table class="matrix">
    <thead>
        <tr>
            <th style="width: 20%;">{{ __('ui.glossary_term') }}</th>
            <th>{{ __('ui.glossary_definition') }}</th>
            <th style="width: 18%;">{{ __('ui.glossary_aliases') }}</th>
            <th style="width: 16%;">{{ __('ui.glossary_avoid') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($glossary as $item)
            <tr>
                <td>
                    @include('pages.projects.partials.print-item-comments', ['item' => $item])
                    <strong>{{ $item->term }}</strong>
                </td>
                <td style="white-space: pre-line;">{{ $item->definition }}</td>
                <td>{{ $item->aliases ?: '—' }}</td>
                <td>{{ $item->avoid ?: '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
