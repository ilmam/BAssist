{{--
    Journeys of the Design section. For each journey: its goal, the journey map and the screen flow
    (only where Mermaid is drawn, $diagrams), and what does not match the designs.

    With $screensById (the export pack) the journey is followed by the screens it introduces, in step
    order: a screen is shown in full only at the first step that points at it, and nothing is shown for
    a step whose screen was already shown above (the journey map names it). In the long version each
    new screen is preceded by its phase (where it changes) and the click that led there; the short
    version lists only the new screens. Without $screensById (the printable UI designs pack, which
    lists its screens itself) the steps are a table.
--}}
<h3 class="item-title">{{ __('ui.journeys') }}</h3>

@foreach ($journeys as $item)
    @php $journey = $item['model']; @endphp
    <article class="artifact artifact--journey">
        <h4 class="item-title">{{ $journey->title }}</h4>
        <div class="artifact__panel">
            <div class="artifact__meta">
                <span><strong>{{ __('ui.status') }}</strong>{{ $journey->status?->name ?: '—' }}</span>
                @if (filled($journey->actor))
                    <span><strong>Actor</strong>{{ $journey->actor }}</span>
                @endif
            </div>
        </div>
        @if (filled($journey->goal))
            <p class="prose">{{ $journey->goal }}</p>
        @endif

        @if ($diagrams)
            <div class="diagram diagram--full" data-export-diagram data-mermaid="{{ base64_encode(trim($item['mermaid'])) }}"></div>
            <p class="prose">● {{ filled($journey->actor) ? $journey->actor : __('ui.journey_actor_default') }}</p>
            @if ($flow ?? true)
                <div class="diagram diagram--full" data-export-diagram data-mermaid="{{ base64_encode(trim($item['flow'])) }}"></div>
            @endif
        @endif

        @if ($item['issues'] !== [])
            <p class="prose"><strong>{{ __('ui.journey_issues') }}</strong></p>
            <ul class="prose">
                @foreach ($item['issues'] as $issue)
                    <li>{{ $issue }}</li>
                @endforeach
            </ul>
        @endif

        @if (! isset($screensById))
            <table class="matrix">
                <thead>
                    <tr>
                        <th>{{ __('ui.journey_step') }}</th>
                        <th>{{ __('ui.journey_screen') }}</th>
                        <th>{{ __('ui.journey_phase') }}</th>
                        <th>{{ __('ui.journey_click') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($item['steps'] as $step)
                        <tr>
                            <td>{{ $step['step'] }}</td>
                            <td>
                                @if ($step['screen_number'] !== null)
                                    {{ $step['screen_number'] }}. {{ $step['screen_title'] }}
                                @else
                                    {{ $step['screen_title'] }}
                                @endif
                            </td>
                            <td>{{ $step['phase'] ?: '—' }}</td>
                            <td>{{ $step['via'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </article>

    @isset($screensById)
        @php $lastPhase = null; @endphp
        @foreach ($item['steps'] as $step)
            {{-- A step whose screen was already shown adds nothing: the journey map above names it. --}}
            @continue(! $step['first'] || ! isset($screensById[$step['screen_id']]))

            @unless ($short ?? false)
                {{-- Long version only: the phase, named where it changes, and the click that led here. --}}
                @if (filled($step['phase']) && $step['phase'] !== $lastPhase)
                    <h4 class="item-title journey-phase">{{ $step['phase'] }}</h4>
                @endif
                @php $lastPhase = $step['phase'] ?: $lastPhase; @endphp
                @if (filled($step['via']))
                    <p class="prose journey-step">{{ __('ui.journey_click') }}: {{ $step['via'] }}</p>
                @endif
            @endunless

            @include('pages.projects.partials.screen-artifact', ['item' => $screensById[$step['screen_id']], 'short' => $short ?? false])
        @endforeach
    @endisset
@endforeach
