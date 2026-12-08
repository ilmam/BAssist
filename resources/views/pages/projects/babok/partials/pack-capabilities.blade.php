{{--
    Everything about one stakeholder need in one place. Stakeholders see what the solution must do and the
    scenario names; builders ($detailed) also see acceptance criteria, full scenarios and which designs apply.
--}}
@php
    $needIds = $stakeholder_needs->pluck('id')->all();
    $featureItems = collect($features);
    $groupFor = fn (callable $belongs, $need) => [
        'need' => $need,
        'requirements' => $functional_requirements->filter(fn ($r) => $belongs($r->stakeholder_need_id))->values(),
        'qualities' => $non_functional_requirements->filter(fn ($r) => $belongs($r->stakeholder_need_id))->values(),
        'features' => $featureItems->filter(fn ($i) => $belongs($i['model']->stakeholder_need_id))->values(),
    ];
    $groups = $stakeholder_needs->map(fn ($sn) => $groupFor(fn ($id) => (int) $id === (int) $sn->id, $sn))->values();
    $unlinked = $groupFor(fn ($id) => ! in_array((int) $id, array_map('intval', $needIds), true), null);
    if ($unlinked['requirements']->isNotEmpty() || $unlinked['qualities']->isNotEmpty() || $unlinked['features']->isNotEmpty()) {
        $groups->push($unlinked);
    }
@endphp

@foreach ($groups as $group)
    @php $sn = $group['need']; @endphp
    <div class="pack-need">
        @if ($sn)
            @include('pages.projects.partials.print-item-comments', ['item' => $sn])
            <h3 class="pack-need__title">
                @if ($sn->code)<span class="artifact__code">{{ $sn->code }}</span>@endif
                {{ $sn->title }}
            </h3>
            @php $who = $sn->stakeholders->pluck('name')->filter()->implode('; '); @endphp
            @if ($who !== '')
                <p class="muted">{{ __('ui.stakeholders') }}: {{ $who }}</p>
            @endif
            @if ($sn->description)
                <p class="prose">{{ $sn->description }}</p>
            @endif
        @else
            <h3 class="pack-need__title">{{ __('ui.pack_unlinked') }}</h3>
        @endif

        @foreach ($group['requirements']->concat($group['qualities']) as $requirement)
            @php $isQuality = $requirement instanceof \App\Models\NonFunctionalRequirement; @endphp
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $requirement])
                <h4 class="item-title">
                    @if ($requirement->code)<span class="artifact__code">{{ $requirement->code }}</span>@endif
                    {{ $requirement->title }}
                </h4>
                <div class="artifact__meta">
                    @if ($isQuality)<span><strong>{{ __('ui.nfr_category') }}</strong>{{ $requirement->categoryLabel() }}</span>@endif
                    @if ($requirement->priority)<span><strong>{{ __('ui.priority') }}</strong>{{ $requirement->priority->name }}</span>@endif
                    @if ($detailed && $requirement->status)<span><strong>{{ __('ui.status') }}</strong>{{ $requirement->status->name }}</span>@endif
                </div>
                <p class="prose" style="white-space: pre-line;">{{ $isQuality ? $requirement->description : $requirement->statement }}</p>
                @if (! $isQuality && filled($requirement->trigger))
                    <dl class="kv"><dt>{{ __('ui.trigger') }}</dt><dd>{{ $requirement->trigger }}</dd></dl>
                @endif
                @if ($detailed)
                    @if (filled($requirement->acceptance_criteria))
                        <dl class="kv"><dt>{{ __('ui.acceptance_criteria') }}</dt><dd style="white-space: pre-line;">{{ $requirement->acceptance_criteria }}</dd></dl>
                    @endif
                    @if (! $isQuality)
                        @php
                            $onScreens = collect($screens)
                                ->filter(fn ($i) => $i['model']->functionalRequirements->contains('id', $requirement->id))
                                ->map(fn ($i) => $i['model']->title)->implode('; ');
                        @endphp
                        @if ($onScreens !== '')
                            <dl class="kv"><dt>{{ __('ui.pack_screens') }}</dt><dd>{{ $onScreens }}</dd></dl>
                        @endif
                    @endif
                @endif
            </article>
        @endforeach

        @foreach ($group['features'] as $item)
            @php
                $feature = $item['model'];
                $scenarios = $feature->scenarios->reject(fn ($s) => method_exists($s, 'isDeprecated') && $s->isDeprecated());
                $gherkinBody = trim($item['gherkin'] ?? '');
                $calls = collect($sequence_diagrams)
                    ->filter(fn ($i) => (int) $i['model']->feature_id === (int) $feature->id)
                    ->map(fn ($i) => $i['model']->title)->implode('; ');
            @endphp
            <article class="artifact{{ $detailed ? ' artifact--diagram' : '' }}">
                @include('pages.projects.partials.print-item-comments', ['item' => $feature])
                <h4 class="item-title">
                    @if ($feature->code)<span class="artifact__code">{{ $feature->code }}</span>@endif
                    {{ $feature->title }}
                </h4>
                <div class="artifact__meta">
                    @if ($feature->priority)<span><strong>{{ __('ui.priority') }}</strong>{{ $feature->priority->name }}</span>@endif
                    @if ($detailed && $feature->status)<span><strong>{{ __('ui.status') }}</strong>{{ $feature->status->name }}</span>@endif
                </div>
                @if ($detailed)
                    @if ($calls !== '')
                        <dl class="kv"><dt>{{ __('ui.sequence_diagrams') }}</dt><dd>{{ $calls }}</dd></dl>
                    @endif
                    @if ($gherkinBody !== '')
                        <pre class="gherkin-print">{{ $gherkinBody }}</pre>
                    @endif
                @elseif ($scenarios->isNotEmpty())
                    <ul class="pack-scenarios">
                        @foreach ($scenarios as $scenario)
                            <li>{{ $scenario->title }}</li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @endforeach
    </div>
@endforeach

@once
    @push('styles')
        <style>
            .pack-need { margin-bottom: 2rem; }
            .pack-scenarios { margin: 0.4rem 0 0; padding-left: 1.25rem; line-height: 1.45; }
            .pack-need__title { margin: 1.5rem 0 0.4rem; padding-bottom: 0.25rem; border-bottom: 2px solid var(--line); font: 600 1.15rem/1.35 system-ui, sans-serif; break-after: avoid; page-break-after: avoid; }
        </style>
    @endpush
@endonce
