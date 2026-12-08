{{-- Screens in journey order, drawn from their Salt text. Stakeholders get the short form (no notes). --}}
@php
    $short = ! $detailed;
    $screensById = collect($screens)->keyBy(fn ($item) => $item['model']->id)->all();
    $visited = collect($journeys)->flatMap(fn ($j) => collect($j['steps'])->pluck('screen_id'))->unique()->all();
    $otherScreens = $journeys !== [] ? array_filter($screens, fn ($item) => ! in_array($item['model']->id, $visited, true)) : $screens;
@endphp

@if ($journeys !== [])
    @include('pages.projects.partials.journeys-pack', ['journeys' => $journeys, 'diagrams' => true, 'flow' => $detailed, 'screensById' => $screensById, 'short' => $short])
@endif

@if ($otherScreens !== [])
    @if ($journeys !== [])
        <h3 class="item-title">{{ __('ui.export_other_screens') }}</h3>
    @endif
    @foreach ($otherScreens as $item)
        @include('pages.projects.partials.screen-artifact', ['item' => $item, 'short' => $short])
    @endforeach
@endif

{{-- Same drawing assets as the full export pack. --}}
@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/salt-wireframe.css').'?v='.@filemtime(public_path('css/salt-wireframe.css')) }}">
        <style>
            .ui-screen__draw { border: 1px solid var(--line); border-radius: 6px; padding: 1.25rem; background: #fff; margin: 1rem 0; break-inside: avoid; page-break-inside: avoid; }
            .ui-screen__draw .salt-frame { width: 100%; margin: 0; }
            .artifact--screen { display: flow-root; break-inside: avoid; page-break-inside: avoid; }
            .has-comment-margin .artifact--screen .ui-screen__draw { margin-right: -290px; }
            @media print {
                .has-comment-margin .artifact--screen .ui-screen__draw { margin-right: -62mm; }
            }
        </style>
    @endpush
    @push('scripts')
        <script src="{{ asset('js/salt-wireframe.js').'?v='.@filemtime(public_path('js/salt-wireframe.js')) }}"></script>
        <script>
            document.querySelectorAll('.artifact--screen').forEach(function (article) {
                var draw = article.querySelector('[data-salt-draw]');
                var source = article.querySelector('[data-salt-source]');
                try {
                    window.SaltWireframe.render(source.textContent, draw);
                    window.SaltWireframe.fit(draw);
                } catch (e) {
                    draw.textContent = 'Could not draw this screen: ' + e.message;
                }
            });
            function fitAll() { document.querySelectorAll('.artifact--screen [data-salt-draw]').forEach(function (d) { window.SaltWireframe.fit(d); }); }
            window.addEventListener('resize', fitAll);
            window.addEventListener('beforeprint', fitAll);
            window.addEventListener('afterprint', fitAll);
        </script>
    @endpush
@endonce
