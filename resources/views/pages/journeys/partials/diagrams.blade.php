{{--
    The journey map (Mermaid journey), the screen flow of the journey's screens (Mermaid flowchart),
    and the steps as links to their screens. All of it is drawn from the steps and the elements'
    "Leads to" links; nothing here is typed text (docs/screen-flow.md).
--}}
<section class="space-y-6">
    @if ($journey->steps->isEmpty())
        <p class="text-sm text-muted-foreground">{{ __('ui.journey_no_steps') }}</p>
    @else
        @if ($issues !== [])
            <div class="rounded-lg border border-destructive/40 bg-destructive/5 p-3 space-y-1">
                <h3 class="text-sm font-semibold text-foreground">{{ __('ui.journey_issues') }}</h3>
                <ul class="list-disc ps-5 text-sm">
                    @foreach ($issues as $issue)
                        <li>{{ $issue }}</li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="text-sm text-muted-foreground">{{ __('ui.journey_consistent') }}</p>
        @endif

        <div class="space-y-2">
            <h3 class="text-base font-semibold text-foreground">{{ __('ui.journey_map') }}</h3>
            <pre class="mermaid bassist-mermaid" data-journey-diagram>{{ $journeyMermaid }}</pre>
            <p class="text-sm text-muted-foreground">● {{ filled($journey->actor) ? $journey->actor : __('ui.journey_actor_default') }}</p>
        </div>

        <div class="space-y-2">
            <h3 class="text-base font-semibold text-foreground">{{ __('ui.journey_screen_flow') }}</h3>
            <pre class="mermaid bassist-mermaid" data-journey-diagram>{{ $flowMermaid }}</pre>
        </div>

        <div class="space-y-2">
            <h3 class="text-base font-semibold text-foreground">{{ __('ui.journey_steps') }}</h3>
            <div class="overflow-x-auto border border-border rounded-lg">
                <table class="kt-table kt-table--compact w-full">
                    <thead>
                        <tr>
                            <th class="w-12">#</th>
                            <th>{{ __('ui.screen_element_label') }}</th>
                            <th>Phase</th>
                            <th>Click that led here</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($journey->steps as $index => $step)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td><a class="kt-link" href="{{ route('screens.show', $step->screen_id) }}">{{ $step->screen?->title }}</a></td>
                                <td>{{ $step->phase }}</td>
                                <td>{{ $step->viaElement?->label }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @vite(['resources/js/journey-diagram.js'])
    @endif
</section>
