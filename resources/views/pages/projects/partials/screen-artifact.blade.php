{{-- One screen of the Design section: title, status, requirements, description, mockup (drawn in the browser from the Salt text) and comments. --}}
@php
    $screen = $item['model'];
    // The heading above already names the screen, so the drawn frame does not repeat it as its own title line.
    $drawnSalt = preg_replace('/^(\{\+\R)\s*<b>[^\r\n]*\R\s*--\R/m', '$1', (string) $item['salt'], 1);
@endphp
<article class="artifact artifact--screen" id="screen-{{ $screen->id }}">
    <h3 class="item-title">{{ $screen->title }}</h3>
    <div class="artifact__panel">
        <div class="artifact__meta">
            <span><strong>{{ __('ui.status') }}</strong>{{ $screen->status?->name ?: '—' }}</span>
            <span><strong>{{ __('ui.screen_realizes') }}</strong>{{ $item['requirements'] === [] ? __('ui.screen_realizes_none') : implode('; ', $item['requirements']) }}</span>
        </div>
    </div>
    @if (filled($screen->description) && ! ($short ?? false))
        <p class="prose">{{ $screen->description }}</p>
    @endif
    <div class="ui-screen__draw" data-salt-draw></div>
    <pre hidden data-salt-source>{{ $drawnSalt }}</pre>
    {{-- Comments of a design sit below it, never beside it: the design uses the whole page width. --}}
    @include('pages.projects.partials.print-item-comments', ['item' => $screen])
</article>
