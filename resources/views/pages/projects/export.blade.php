@extends('layouts.print')

@section('title', ($project->name ?? __('ui.project')).' — '.__('ui.project_export_pack'))

@section('pack-class', app(\App\Support\PrintComments::class)->hasAny() ? 'has-comment-margin' : '')

@section('toolbar')
    <div class="print-toolbar no-print">
        <p class="print-toolbar__hint">{{ __('ui.project_export_print_hint') }}</p>
        <div class="print-toolbar__actions">
            <a class="print-btn" href="{{ model_route('Project', 'index') }}">{{ __('ui.back_to_projects') }}</a>
            <span class="print-switch__label">{{ __('ui.comments_print_switch') }}:</span>
            <div class="print-switch" role="group" aria-label="{{ __('ui.comments_print_switch') }}" title="{{ __('ui.comments_print_toggle_help') }}">
                @foreach (['all' => ['1', 'comments_print_shown'], 'replied' => ['replied', 'comments_print_no_replied'], 'none' => ['0', 'comments_print_hidden']] as $mode => [$query, $label])
                    <a class="print-btn {{ ($commentsMode ?? 'replied') === $mode ? 'print-btn--on' : '' }}"
                       href="{{ request()->fullUrlWithQuery(['comments' => $query]) }}"
                       aria-pressed="{{ ($commentsMode ?? 'replied') === $mode ? 'true' : 'false' }}">{{ __('ui.'.$label) }}</a>
                @endforeach
            </div>
            <span class="print-switch__label">{{ __('ui.export_version_switch') }}:</span>
            <div class="print-switch" role="group" aria-label="{{ __('ui.export_version_switch') }}" title="{{ __('ui.export_version_help') }}">
                @foreach (['long' => 'export_version_long', 'short' => 'export_version_short'] as $mode => $label)
                    <a class="print-btn {{ ($version ?? 'long') === $mode ? 'print-btn--on' : '' }}"
                       href="{{ request()->fullUrlWithQuery(['version' => $mode]) }}"
                       aria-pressed="{{ ($version ?? 'long') === $mode ? 'true' : 'false' }}">{{ __('ui.'.$label) }}</a>
                @endforeach
            </div>
            <button type="button" class="print-btn print-btn--primary" data-print-pack>
                {{ __('ui.print_to_pdf') }}
            </button>
        </div>
    </div>
@endsection

@section('content')
    @php
        // Short version: no screen descriptions, no screen-flow charts, no traceability matrix.
        $short = ($version ?? 'long') === 'short';
        $briefs = $briefs ?? collect();
        $hasBriefs = $briefs->isNotEmpty();
        $hasObjectives = $objectives->isNotEmpty();
        $hasNeeds = $needs->isNotEmpty();
        $hasStakeholders = $stakeholders->isNotEmpty();
        $hasStakeholderNeeds = $stakeholder_needs->isNotEmpty();
        $hasStateFlows = $state_flows !== [];
        $hasSwimlaneFlows = $swimlane_flows !== [];
        $glossary = $glossary ?? collect();
        $hasGlossary = $glossary->isNotEmpty() && entity_can('GlossaryTerm', 'view');
        $sequence_diagrams = $sequence_diagrams ?? [];
        $hasSequenceDiagrams = $sequence_diagrams !== [] && entity_can('SequenceDiagram', 'view');
        $decision_tables = $decision_tables ?? collect();
        $hasDecisionTables = $decision_tables->isNotEmpty() && entity_can('DecisionTable', 'view');
        $architecture = $architecture ?? null;
        $hasArchitecture = is_array($architecture) && ($architecture['views'] ?? []) !== [];
        $hasAssumptions = $assumptions->isNotEmpty();
        $risks = $risks ?? collect();
        $hasRisks = $risks->isNotEmpty();
        $hasConstraints = $constraints->isNotEmpty();
        $hasBusinessRules = $business_rules->isNotEmpty();
        $hasStrategicBaseline = $strategic_baseline !== null;
        $hasScopeItems = $scope_items->isNotEmpty();
        $hasFunctionalRequirements = $functional_requirements->isNotEmpty();
        $non_functional_requirements = $non_functional_requirements ?? collect();
        $hasNonFunctionalRequirements = $non_functional_requirements->isNotEmpty();
        $hasFeatures = $features !== [];
        // UI designs are a section of their own ("Design"), shown to people who may view screens.
        $screens = $screens ?? [];
        $hasScreens = $screens !== [] && entity_can('Screen', 'view');
        $journeys = $journeys ?? [];
        $hasJourneys = $hasScreens && $journeys !== [] && entity_can('Journey', 'view');
        $data_dictionaries = $data_dictionaries ?? [];
        $hasDictionaries = $data_dictionaries !== [] && entity_can('DataDictionary', 'view');
        $hasDesign = $hasScreens || $hasDictionaries;
        $matrixRows = $matrix['rows'] ?? [];
        $hasMatrix = $matrixRows !== [] && ! $short;
        $readinessItems = $readiness['items'] ?? [];
        $readinessTotal = (int) ($readiness['total_gaps'] ?? 0);
        $hasAnyArtifacts = $hasBriefs
            || $hasObjectives
            || $hasNeeds
            || $hasStakeholders
            || $hasStakeholderNeeds
            || $hasStateFlows
            || $hasSwimlaneFlows
            || $hasGlossary
            || $hasSequenceDiagrams
            || $hasDecisionTables
            || $hasArchitecture
            || $hasAssumptions
            || $hasRisks
            || $hasConstraints
            || $hasBusinessRules
            || $hasStrategicBaseline
            || $hasScopeItems
            || $hasFunctionalRequirements
            || $hasNonFunctionalRequirements
            || $hasFeatures
            || $hasDesign
            || $hasMatrix
            || $readinessItems !== [];

        // Open comments on the project itself are margin notes beside the title.
        $hasProjectComments = app(\App\Support\PrintComments::class)->for($project) !== [];

        $tocSections = array_values(array_filter([
            $hasBriefs ? ['id' => 'section-briefs', 'label' => $briefs->count() > 1 ? __('ui.briefs') : __('ui.brief')] : null,
            $hasStrategicBaseline ? ['id' => 'section-strategic-baseline', 'label' => __('ui.strategic_baseline')] : null,
            $hasScopeItems ? ['id' => 'section-scope-items', 'label' => __('ui.scope_items')] : null,
            $hasGlossary ? ['id' => 'section-glossary', 'label' => __('ui.glossary')] : null,
            $hasNeeds ? ['id' => 'section-business-needs', 'label' => __('ui.business_needs')] : null,
            $hasObjectives ? ['id' => 'section-business-objectives', 'label' => __('ui.business_objectives')] : null,
            $hasStakeholders ? ['id' => 'section-stakeholders', 'label' => __('ui.stakeholders')] : null,
            $hasStakeholderNeeds ? ['id' => 'section-stakeholder-needs', 'label' => __('ui.stakeholder_needs')] : null,
            $hasArchitecture ? ['id' => 'section-architecture', 'label' => __('ui.architecture_c4')] : null,
            $hasStateFlows ? ['id' => 'section-state-flows', 'label' => __('ui.state_flows')] : null,
            $hasSwimlaneFlows ? ['id' => 'section-swimlane-flows', 'label' => __('ui.swimlane_flows')] : null,
            $hasSequenceDiagrams ? ['id' => 'section-sequence-diagrams', 'label' => __('ui.sequence_diagrams')] : null,
            $hasAssumptions ? ['id' => 'section-assumptions', 'label' => __('ui.assumptions')] : null,
            $hasRisks ? ['id' => 'section-risks', 'label' => __('ui.risk_assessment')] : null,
            $hasConstraints ? ['id' => 'section-constraints', 'label' => __('ui.constraints')] : null,
            $hasBusinessRules ? ['id' => 'section-business-rules', 'label' => __('ui.business_rules')] : null,
            $hasDecisionTables ? ['id' => 'section-decision-tables', 'label' => __('ui.decision_tables')] : null,
            $hasFunctionalRequirements ? ['id' => 'section-functional-requirements', 'label' => __('ui.functional_requirements')] : null,
            $hasNonFunctionalRequirements ? ['id' => 'section-non-functional-requirements', 'label' => __('ui.non_functional_requirements')] : null,
            $hasFeatures ? ['id' => 'section-features', 'label' => __('ui.features')] : null,
            $hasDesign ? ['id' => 'section-design', 'label' => __('ui.design')] : null,
            $hasMatrix ? ['id' => 'section-traceability-matrix', 'label' => __('ui.traceability_matrix')] : null,
        ]));
    @endphp

    {{-- With margin notes beside the title the cover may run past one page, so let it break. --}}
    <header class="cover" @if ($hasProjectComments) style="break-inside: auto; page-break-inside: auto; break-after: auto; page-break-after: auto;" @endif>
        <p class="cover__eyebrow">{{ __('ui.project_export_pack') }}</p>
        @include('pages.projects.partials.print-project-comments', ['project' => $project])
        {{-- Highlighted like an item title that carries comments. --}}
        <h1>@if ($hasProjectComments)<span style="background: #fff3c4; -webkit-print-color-adjust: exact; print-color-adjust: exact;">{{ $project->name }}</span>@else{{ $project->name }}@endif</h1>
        @if ($project->description)
            <p class="cover__description">{{ $project->description }}</p>
        @endif
        <div class="cover__meta">
            <div>
                <strong>{{ __('ui.code') }}</strong>
                {{ $project->code ?: '—' }}
            </div>
            <div>
                <strong>{{ __('ui.workspace') }}</strong>
                {{ $project->workspace?->name ?: '—' }}
            </div>
            <div>
                <strong>{{ __('ui.status') }}</strong>
                {{ $project->status?->name ?: '—' }}
            </div>
            <div>
                <strong>{{ __('ui.generated_at') }}</strong>
                {{ $generated_at->timezone(config('app.timezone'))->format('Y-m-d H:i') }}
            </div>
        </div>
        @unless ($hasAnyArtifacts)
            <p class="empty" style="margin-top: 1.25rem;">{{ __('ui.export_no_artifacts') }}</p>
        @endunless
    </header>

    @if ($tocSections !== [])
        <nav class="export-toc" aria-label="{{ __('ui.table_of_contents') }}">
            <h2 class="section-title">{{ __('ui.table_of_contents') }}</h2>
            <ol class="export-toc__list">
                @foreach ($tocSections as $entry)
                    <li>
                        <a href="#{{ $entry['id'] }}">{{ $entry['label'] }}</a>
                    </li>
                @endforeach
            </ol>
        </nav>
    @endif

    {{-- The ask the project came from. First item of the pack; absent when there is no brief. --}}
    @if ($hasBriefs)
        <h2 id="section-briefs" class="section-title">{{ $briefs->count() > 1 ? __('ui.briefs') : __('ui.brief') }}</h2>
        @foreach ($briefs as $brief)
            <article class="artifact">
                <h3 class="item-title">{{ $brief->title }}</h3>
                <div class="artifact__meta">
                    <span><strong>{{ __('ui.brief_version') }}</strong>{{ $brief->version }}</span>
                    <span><strong>{{ __('ui.status') }}</strong>{{ $brief->statusLabel() }}</span>
                    @if ($brief->received_at)
                        <span><strong>{{ __('ui.brief_received_at') }}</strong>{{ $brief->received_at->format('Y-m-d') }}</span>
                    @endif
                    @if ($brief->source_type)
                        <span><strong>{{ __('ui.brief_source') }}</strong>{{ \App\Support\BriefSourceType::label($brief->source_type) }}@if ($brief->source_note) — {{ $brief->source_note }}@endif</span>
                    @endif
                </div>
                <dl class="kv">
                    @if ($brief->pivot?->scope_note)
                        <dt>{{ __('ui.brief_scope_taken') }}</dt>
                        <dd class="prose">{{ $brief->pivot->scope_note }}</dd>
                    @endif
                    @if ($brief->ask)
                        <dt>{{ __('ui.brief_ask') }}</dt>
                        <dd class="prose">{{ $brief->ask }}</dd>
                    @endif
                    @if ($brief->stated_constraints)
                        <dt>{{ __('ui.brief_stated_constraints') }}</dt>
                        <dd class="prose">{{ $brief->stated_constraints }}</dd>
                    @endif
                    @if ($brief->stated_success_measures)
                        <dt>{{ __('ui.brief_stated_success_measures') }}</dt>
                        <dd class="prose">{{ $brief->stated_success_measures }}</dd>
                    @endif
                    @if ($brief->open_questions)
                        <dt>{{ __('ui.brief_open_questions') }}</dt>
                        <dd class="prose">{{ $brief->open_questions }}</dd>
                    @endif
                    @if (! empty($brief->attachment_names))
                        <dt>{{ __('ui.attachments') }}</dt>
                        <dd class="prose">{{ implode(', ', $brief->attachment_names) }}</dd>
                    @endif
                </dl>
            </article>
        @endforeach
    @endif

    <h2 class="section-title">{{ __('ui.project_readiness') }}</h2>
    <div class="summary">
        <span>{{ __('ui.readiness_gap_count', ['count' => $readinessTotal]) }}</span>
    </div>
    <p class="muted" style="margin: 0 0 0.75rem; font: 13px/1.45 system-ui, sans-serif;">
        {{ __('ui.project_readiness_help') }}
    </p>
    @if ($readinessItems === [])
        <p class="empty">{{ __('ui.readiness_all_clear') }}</p>
    @else
        <table class="matrix">
            <thead>
                <tr>
                    <th>{{ __('ui.readiness_gap') }}</th>
                    <th style="width: 6rem;">{{ __('ui.count') }}</th>
                    <th style="width: 7rem;">{{ __('ui.status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($readinessItems as $gap)
                    <tr>
                        <td>{{ $gap['label'] }}</td>
                        <td>{{ $gap['count'] }}</td>
                        <td>
                            @if (($gap['severity'] ?? '') === 'critical')
                                {{ __('ui.readiness_severity_critical') }}
                            @elseif (($gap['severity'] ?? '') === 'warn')
                                {{ __('ui.readiness_severity_warn') }}
                            @else
                                {{ __('ui.readiness_severity_info') }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($hasStrategicBaseline)
        <h2 id="section-strategic-baseline" class="section-title section-title--break">{{ __('ui.strategic_baseline') }}</h2>
        <article class="artifact strategic-baseline">
            <h3 class="item-title">{{ $strategic_baseline->project?->name ?? __('ui.strategic_baseline') }}</h3>
            <div class="artifact__meta">
                <span><strong>{{ __('ui.status') }}</strong>{{ $strategic_baseline->statusLabel() }}</span>
            </div>
            <dl class="kv">
                @if ($strategic_baseline->current_state)
                    <dt>{{ __('ui.current_state') }}</dt>
                    <dd class="prose">{{ $strategic_baseline->current_state }}</dd>
                @endif
                @if ($strategic_baseline->future_state)
                    <dt>{{ __('ui.future_state') }}</dt>
                    <dd class="prose">{{ $strategic_baseline->future_state }}</dd>
                @endif
                @if ($strategic_baseline->change_strategy)
                    <dt>{{ __('ui.change_strategy') }}</dt>
                    <dd class="prose">{{ $strategic_baseline->change_strategy }}</dd>
                @endif
            </dl>
        </article>
    @endif

    @if ($hasScopeItems)
        <h2 id="section-scope-items" class="section-title">{{ __('ui.scope_items') }}</h2>
        @php
            $inScopeItems = $scope_items->where('direction', \App\Support\ScopeItemDirection::IN)->values();
            $outScopeItems = $scope_items->where('direction', \App\Support\ScopeItemDirection::OUT)->values();
        @endphp
        <table class="matrix scope-columns">
            <thead>
                <tr>
                    <th>{{ __('ui.scope_item_direction_in') }}</th>
                    <th>{{ __('ui.scope_item_direction_out') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        @foreach ($inScopeItems as $item)
                            <article class="artifact">
                                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                                <h3 class="item-title">{{ $item->title }}</h3>
                                @if ($item->description)
                                    <p class="prose">{{ $item->description }}</p>
                                @endif
                            </article>
                        @endforeach
                    </td>
                    <td>
                        @foreach ($outScopeItems as $item)
                            <article class="artifact">
                                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                                <h3 class="item-title">{{ $item->title }}</h3>
                                @if ($item->description)
                                    <p class="prose">{{ $item->description }}</p>
                                @endif
                            </article>
                        @endforeach
                    </td>
                </tr>
            </tbody>
        </table>
    @endif

    @if ($hasGlossary)
        <h2 id="section-glossary" class="section-title">{{ __('ui.glossary') }}</h2>
        <table class="matrix">
            <thead>
                <tr>
                    <th style="width: 20%;">{{ __('ui.glossary_term') }}</th>
                    <th>{{ __('ui.glossary_definition') }}</th>
                    <th style="width: 16%;">{{ __('ui.glossary_aliases') }}</th>
                    <th style="width: 14%;">{{ __('ui.glossary_avoid') }}</th>
                    <th style="width: 9%;">{{ __('ui.status') }}</th>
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
                        <td>{{ $item->statusLabel() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($hasNeeds)
        <h2 id="section-business-needs" class="section-title">{{ __('ui.business_needs') }}</h2>
        @foreach ($needs as $need)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $need])
                <h3 class="item-title">
                    @if ($need->code)
                        <span class="artifact__code">{{ $need->code }}</span>
                    @endif
                    {{ $need->title }}
                </h3>
                <div class="artifact__panel">
                    <dl class="kv">
                        @if ($need->need_type)
                            <dt>{{ __('ui.need_type') }}</dt>
                            <dd>{{ \App\Support\NeedType::label((string) $need->need_type) }}</dd>
                        @endif
                        <dt>{{ __('ui.business_objectives') }}</dt>
                        <dd>
                            @php
                                $linkedObjectives = $need->businessObjectives->pluck('title')->filter()->values();
                            @endphp
                            {{ $linkedObjectives->isNotEmpty() ? $linkedObjectives->implode('; ') : '—' }}
                        </dd>
                    </dl>
                </div>
                @if ($need->description)
                    <p class="prose">{{ $need->description }}</p>
                @endif
                @if ($need->rationale)
                    <dl class="kv">
                        <dt>{{ __('ui.rationale') }}</dt>
                        <dd>{{ $need->rationale }}</dd>
                    </dl>
                @endif
                @if ($need->impact)
                    <dl class="kv">
                        <dt>{{ __('ui.impact') }}</dt>
                        <dd>{{ $need->impact }}</dd>
                    </dl>
                @endif
                @if ($need->do_nothing_consequence)
                    <dl class="kv">
                        <dt>{{ __('ui.do_nothing_consequence') }}</dt>
                        <dd>{{ $need->do_nothing_consequence }}</dd>
                    </dl>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasObjectives)
        <h2 id="section-business-objectives" class="section-title">{{ __('ui.business_objectives') }}</h2>
        @foreach ($objectives as $objective)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $objective])
                <h3 class="item-title">
                    @if ($objective->code)
                        <span class="artifact__code">{{ $objective->code }}</span>
                    @endif
                    {{ $objective->title }}
                </h3>
                <div class="artifact__panel">
                    <dl class="kv">
                        <dt>{{ __('ui.business_needs') }}</dt>
                        <dd>
                            @php
                                $linkedNeeds = $objective->businessNeeds->pluck('title')->filter()->values();
                            @endphp
                            {{ $linkedNeeds->isNotEmpty() ? $linkedNeeds->implode('; ') : '—' }}
                        </dd>
                        @if ($objective->success_measure)
                            <dt>{{ __('ui.success_measure') }}</dt>
                            <dd>{{ $objective->success_measure }}</dd>
                        @endif
                        @if ($objective->potential_value)
                            <dt>{{ __('ui.potential_value') }}</dt>
                            <dd>{{ $objective->potential_value }}</dd>
                        @endif
                    </dl>
                </div>
                @if ($objective->description)
                    <p class="prose">{{ $objective->description }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasStakeholders)
        <h2 id="section-stakeholders" class="section-title">{{ __('ui.stakeholders') }}</h2>
        <table class="matrix">
            <thead>
                <tr>
                    <th>{{ __('ui.stakeholder') }}</th>
                    <th>{{ __('ui.type') }}</th>
                    <th>{{ __('ui.influence') }}</th>
                    <th>{{ __('ui.interest') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($stakeholders as $stakeholder)
                    <tr>
                        <td>{{ $stakeholder->name ?: '—' }}</td>
                        <td>{{ \App\Support\StakeholderType::label($stakeholder->type) }}</td>
                        <td>{{ \App\Support\StakeholderLevel::label($stakeholder->influence) }}</td>
                        <td>{{ \App\Support\StakeholderLevel::label($stakeholder->interest) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($hasStakeholderNeeds)
        <h2 id="section-stakeholder-needs" class="section-title">{{ __('ui.stakeholder_needs') }}</h2>
        @foreach ($stakeholder_needs as $sn)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $sn])
                <h3 class="item-title">
                    @if ($sn->code)
                        <span class="artifact__code">{{ $sn->code }}</span>
                    @endif
                    {{ $sn->title }}
                </h3>
                <div class="artifact__panel">
                    <div class="artifact__meta">
                        <span><strong>{{ __('ui.status') }}</strong>{{ $sn->status?->name ?: '—' }}</span>
                        <span><strong>{{ __('ui.priority') }}</strong>{{ $sn->priority?->name ?: '—' }}</span>
                    </div>
                    <dl class="kv">
                        <dt>{{ __('ui.stakeholders') }}</dt>
                        <dd>
                            @php
                                $linkedStakeholders = $sn->stakeholders->pluck('name')->filter()->values();
                            @endphp
                            {{ $linkedStakeholders->isNotEmpty() ? $linkedStakeholders->implode('; ') : '—' }}
                        </dd>
                        <dt>{{ __('ui.business_objectives') }}</dt>
                        <dd>
                            @php
                                $linkedObjectives = $sn->businessObjectives->pluck('title')->filter()->values();
                            @endphp
                            {{ $linkedObjectives->isNotEmpty() ? $linkedObjectives->implode('; ') : '—' }}
                        </dd>
                    </dl>
                </div>
                @if ($sn->description)
                    <p class="prose">{{ $sn->description }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasArchitecture)
        @include('pages.projects.babok.partials.architecture-c4', [
            'architecture' => $architecture,
            'sectionId' => 'section-architecture',
            'sectionBreak' => true,
        ])
    @endif

    @if ($hasStateFlows)
        <h2 id="section-state-flows" class="section-title">{{ __('ui.state_flows') }}</h2>
        @foreach ($state_flows as $item)
            @php
                $flow = $item['model'];
                $mermaidBody = trim($item['mermaid'] ?? '');
                $hasDiagram = $mermaidBody !== '';
            @endphp
            <article class="artifact{{ $hasDiagram ? ' artifact--diagram' : '' }}">
                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                <h3 class="item-title">{{ $flow->title }}</h3>
                <div class="artifact__panel">
                    <div class="artifact__meta">
                        <span><strong>{{ __('ui.status') }}</strong>{{ $flow->status?->name ?: '—' }}</span>
                    </div>
                </div>
                @if ($flow->description)
                    <p class="prose">{{ $flow->description }}</p>
                @endif
                @if ($hasDiagram)
                    <div
                        class="diagram"
                        data-export-diagram
                        data-mermaid="{{ base64_encode($mermaidBody) }}"
                    ></div>
                @else
                    <p class="empty">{{ __('ui.no_transitions') }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasSwimlaneFlows)
        <h2 id="section-swimlane-flows" class="section-title">{{ __('ui.swimlane_flows') }}</h2>
        @foreach ($swimlane_flows as $item)
            @php
                $flow = $item['model'];
                $mermaidBody = trim($item['mermaid'] ?? '');
                $hasDiagram = $mermaidBody !== '';
            @endphp
            <article class="artifact{{ $hasDiagram ? ' artifact--diagram' : '' }}">
                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                <h3 class="item-title">{{ $flow->title }}</h3>
                <div class="artifact__panel">
                    <div class="artifact__meta">
                        <span><strong>{{ __('ui.status') }}</strong>{{ $flow->status?->name ?: '—' }}</span>
                    </div>
                </div>
                @if ($flow->description)
                    <p class="prose">{{ $flow->description }}</p>
                @endif
                @if ($hasDiagram)
                    <div
                        class="diagram"
                        data-export-diagram
                        data-mermaid="{{ base64_encode($mermaidBody) }}"
                    ></div>
                @else
                    <p class="empty">{{ __('ui.no_elements') }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasSequenceDiagrams)
        <h2 id="section-sequence-diagrams" class="section-title">{{ __('ui.sequence_diagrams') }}</h2>
        @foreach ($sequence_diagrams as $item)
            @php
                $sequence = $item['model'];
                $mermaidBody = trim($item['mermaid'] ?? '');
                $hasDiagram = $sequence->normalized()['messages'] !== [];
            @endphp
            <article class="artifact{{ $hasDiagram ? ' artifact--diagram' : '' }}">
                @include('pages.projects.partials.print-item-comments', ['item' => $sequence])
                <h3 class="item-title">{{ $sequence->title }}</h3>
                <div class="artifact__panel">
                    <div class="artifact__meta">
                        <span><strong>{{ __('ui.status') }}</strong>{{ $sequence->status?->name ?: '—' }}</span>
                        @if ($sequence->feature)
                            <span><strong>{{ __('ui.feature') }}</strong>{{ $sequence->feature->title }}</span>
                        @endif
                    </div>
                </div>
                @if ($sequence->description)
                    <p class="prose">{{ $sequence->description }}</p>
                @endif
                @if ($hasDiagram)
                    <div
                        class="diagram"
                        data-export-diagram
                        data-mermaid="{{ base64_encode($mermaidBody) }}"
                    ></div>
                @else
                    <p class="empty">{{ __('ui.no_messages') }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasAssumptions)
        <h2 id="section-assumptions" class="section-title">{{ __('ui.assumptions') }}</h2>
        @foreach ($assumptions as $item)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                <h3 class="item-title">{{ $item->title }}</h3>
                <div class="artifact__meta">
                    <span><strong>{{ __('ui.status') }}</strong>{{ $item->statusLabel() }}</span>
                </div>
                @if ($item->source)
                    <dl class="kv">
                        <dt>{{ __('ui.source') }}</dt>
                        <dd>{{ $item->source }}</dd>
                    </dl>
                @endif
                @if ($item->description)
                    <p class="prose">{{ $item->description }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasRisks)
        <h2 id="section-risks" class="section-title">{{ __('ui.risk_assessment') }}</h2>
        @include('pages.projects.babok.partials.risk-assessment', ['risks' => $risks])
    @endif

    @if ($hasConstraints)
        <h2 id="section-constraints" class="section-title">{{ __('ui.constraints') }}</h2>
        @foreach ($constraints as $item)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                <h3 class="item-title">{{ $item->title }}</h3>
                <div class="artifact__meta">
                    <span><strong>{{ __('ui.status') }}</strong>{{ $item->statusLabel() }}</span>
                </div>
                @if ($item->source)
                    <dl class="kv">
                        <dt>{{ __('ui.source') }}</dt>
                        <dd>{{ $item->source }}</dd>
                    </dl>
                @endif
                @if ($item->description)
                    <p class="prose">{{ $item->description }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasBusinessRules)
        <h2 id="section-business-rules" class="section-title">{{ __('ui.business_rules') }}</h2>
        @foreach ($business_rules as $item)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                <h3 class="item-title">{{ $item->title }}</h3>
                <div class="artifact__meta">
                    <span><strong>{{ __('ui.status') }}</strong>{{ $item->statusLabel() }}</span>
                </div>
                @if ($item->source)
                    <dl class="kv">
                        <dt>{{ __('ui.source') }}</dt>
                        <dd>{{ $item->source }}</dd>
                    </dl>
                @endif
                @if ($item->description)
                    <p class="prose">{{ $item->description }}</p>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasDecisionTables)
        <h2 id="section-decision-tables" class="section-title">{{ __('ui.decision_tables') }}</h2>
        @foreach ($decision_tables as $item)
            @php
                $table = $item->normalized();
            @endphp
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                <h3 class="item-title">{{ $item->title }}</h3>
                <div class="artifact__meta">
                    <span><strong>{{ __('ui.status') }}</strong>{{ $item->statusLabel() }}</span>
                    <span><strong>{{ __('ui.hit_policy') }}</strong>{{ \App\Support\DecisionHitPolicy::label((string) $item->hit_policy) }}</span>
                </div>
                @if ($item->businessRule)
                    <dl class="kv">
                        <dt>{{ __('ui.business_rule') }}</dt>
                        <dd>{{ $item->businessRule->title }}</dd>
                    </dl>
                @endif
                @if ($item->description)
                    <p class="prose">{{ $item->description }}</p>
                @endif
                <table class="matrix">
                    <thead>
                        <tr>
                            <th>#</th>
                            @foreach ($table['conditions'] as $label)
                                <th>{{ $label }}</th>
                            @endforeach
                            @foreach ($table['outcomes'] as $label)
                                <th>⇒ {{ $label }}</th>
                            @endforeach
                            <th>{{ __('ui.note') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($table['rows'] as $number => $row)
                            <tr>
                                <td>{{ $number + 1 }}</td>
                                @foreach ($row['when'] as $value)
                                    <td>{{ $value }}</td>
                                @endforeach
                                @foreach ($row['then'] as $value)
                                    <td><strong>{{ $value }}</strong></td>
                                @endforeach
                                <td>{{ $row['note'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </article>
        @endforeach
    @endif

    @if ($hasFunctionalRequirements)
        <h2 id="section-functional-requirements" class="section-title section-title--break">{{ __('ui.functional_requirements') }}</h2>
        @foreach ($functional_requirements as $requirement)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $requirement])
                <h3 class="item-title">
                    @if ($requirement->code)
                        <span class="artifact__code">{{ $requirement->code }}</span>
                    @endif
                    {{ $requirement->title }}
                </h3>
                <div class="artifact__panel">
                    <div class="artifact__meta">
                        <span><strong>{{ __('ui.status') }}</strong>{{ $requirement->status?->name ?: '—' }}</span>
                        <span><strong>{{ __('ui.priority') }}</strong>{{ $requirement->priority?->name ?: '—' }}</span>
                    </div>
                    <dl class="kv">
                        <dt>{{ __('ui.stakeholder_need') }}</dt>
                        <dd>
                            @if ($requirement->stakeholderNeed)
                                @if ($requirement->stakeholderNeed->code)
                                    <span class="artifact__code">{{ $requirement->stakeholderNeed->code }}</span>
                                @endif
                                {{ $requirement->stakeholderNeed->title }}
                            @else
                                —
                            @endif
                        </dd>
                        <dt>{{ __('ui.statement') }}</dt>
                        <dd>{{ $requirement->statement ?: '—' }}</dd>
                        @if (filled($requirement->trigger))
                            <dt>{{ __('ui.trigger') }}</dt>
                            <dd>{{ $requirement->trigger }}</dd>
                        @endif
                        @if (filled($requirement->acceptance_criteria))
                            <dt>{{ __('ui.acceptance_criteria') }}</dt>
                            <dd>{{ $requirement->acceptance_criteria }}</dd>
                        @endif
                    </dl>
                </div>
            </article>
        @endforeach
    @endif

    @if ($hasNonFunctionalRequirements)
        <h2 id="section-non-functional-requirements" class="section-title section-title--break">{{ __('ui.non_functional_requirements') }}</h2>
        @foreach ($non_functional_requirements as $requirement)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $requirement])
                <h3 class="item-title">
                    @if ($requirement->code)
                        <span class="artifact__code">{{ $requirement->code }}</span>
                    @endif
                    {{ $requirement->title }}
                </h3>
                <div class="artifact__panel">
                    <div class="artifact__meta">
                        <span><strong>{{ __('ui.status') }}</strong>{{ $requirement->status?->name ?: '—' }}</span>
                        <span><strong>{{ __('ui.priority') }}</strong>{{ $requirement->priority?->name ?: '—' }}</span>
                        <span><strong>{{ __('ui.nfr_category') }}</strong>{{ $requirement->categoryLabel() }}</span>
                    </div>
                    <dl class="kv">
                        <dt>{{ __('ui.stakeholder_need') }}</dt>
                        <dd>
                            @if ($requirement->stakeholderNeed)
                                @if ($requirement->stakeholderNeed->code)
                                    <span class="artifact__code">{{ $requirement->stakeholderNeed->code }}</span>
                                @endif
                                {{ $requirement->stakeholderNeed->title }}
                            @else
                                —
                            @endif
                        </dd>
                        <dt>{{ __('ui.description') }}</dt>
                        <dd>{{ $requirement->description ?: '—' }}</dd>
                        @if (filled($requirement->acceptance_criteria))
                            <dt>{{ __('ui.acceptance_criteria') }}</dt>
                            <dd>{{ $requirement->acceptance_criteria }}</dd>
                        @endif
                    </dl>
                </div>
            </article>
        @endforeach
    @endif

    @if ($hasFeatures)
        <h2 id="section-features" class="section-title section-title--break">{{ __('ui.features') }}</h2>
        @foreach ($features as $item)
            @php
                $feature = $item['model'];
                $gherkinBody = trim($item['gherkin'] ?? '');
            @endphp
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $feature])
                <h3 class="item-title">
                    @if ($feature->code)
                        <span class="artifact__code">{{ $feature->code }}</span>
                    @endif
                    {{ $feature->title }}
                </h3>
                <div class="artifact__panel">
                    <div class="artifact__meta">
                        <span><strong>{{ __('ui.status') }}</strong>{{ $feature->status?->name ?: '—' }}</span>
                        <span><strong>{{ __('ui.priority') }}</strong>{{ $feature->priority?->name ?: '—' }}</span>
                    </div>
                    <dl class="kv">
                        <dt>{{ __('ui.stakeholder_need') }}</dt>
                        <dd>
                            @if ($feature->stakeholderNeed)
                                @if ($feature->stakeholderNeed->code)
                                    <span class="artifact__code">{{ $feature->stakeholderNeed->code }}</span>
                                @endif
                                {{ $feature->stakeholderNeed->title }}
                            @else
                                —
                            @endif
                        </dd>
                    </dl>
                </div>
                @if ($gherkinBody !== '')
                    <pre class="gherkin-print">{{ $gherkinBody }}</pre>
                @endif
            </article>
        @endforeach
    @endif

    @if ($hasDesign)
        <h2 id="section-design" class="section-title section-title--break">{{ __('ui.design') }}</h2>
        @if ($hasScreens)
        <p class="prose">{{ __('ui.export_design_intro') }}</p>
        @php
            $screensById = collect($screens)->keyBy(fn ($item) => $item['model']->id)->all();
            $visited = collect($journeys)->flatMap(fn ($j) => collect($j['steps'])->pluck('screen_id'))->unique()->all();
            $otherScreens = $hasJourneys ? array_filter($screens, fn ($item) => ! in_array($item['model']->id, $visited, true)) : $screens;
        @endphp
        @if ($hasJourneys)
            {{-- Each journey, then its steps in order: the first step that points at a screen shows the screen in full. --}}
            @include('pages.projects.partials.journeys-pack', ['journeys' => $journeys, 'diagrams' => true, 'flow' => ! $short, 'screensById' => $screensById, 'short' => $short])
        @endif
        @if ($otherScreens !== [])
            @if ($hasJourneys)
                <h3 class="item-title">{{ __('ui.export_other_screens') }}</h3>
            @endif
            @foreach ($otherScreens as $item)
                @include('pages.projects.partials.screen-artifact', ['item' => $item, 'short' => $short])
            @endforeach
        @endif
        @endif

        @if ($hasDictionaries)
            <p class="prose">{{ __('ui.export_data_dictionary_intro') }}</p>
            @foreach ($data_dictionaries as $item)
                @php $dictionary = $item['model']; @endphp
                <article class="artifact">
                    @include('pages.projects.partials.print-item-comments', ['item' => $dictionary])
                    <h3 class="item-title">{{ $dictionary->title }}</h3>
                    <div class="artifact__panel">
                        <div class="artifact__meta">
                            <span><strong>{{ __('ui.status') }}</strong>{{ $dictionary->status?->name ?: '—' }}</span>
                        </div>
                    </div>
                    @if (filled($dictionary->description))
                        <p class="prose">{{ $dictionary->description }}</p>
                    @endif
                    {{-- Only the design ERD (with fields); the conceptual one adds nothing in print. --}}
                    {{-- A single entity has no relationships to draw; its field table below says it all. --}}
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
        @endif
    @endif

    @if ($hasMatrix)
        <h2 id="section-traceability-matrix" class="section-title section-title--break">{{ __('ui.traceability_matrix') }}</h2>
        <div class="summary">
            <span>{{ __('ui.matrix_total') }}: <strong>{{ $matrix['summary']['total'] ?? 0 }}</strong></span>
            <span>{{ __('ui.matrix_gaps') }}: <strong>{{ $matrix['summary']['gaps'] ?? 0 }}</strong></span>
        </div>
        <table class="matrix">
            <thead>
                <tr>
                    <th>{{ __('ui.business_need') }}</th>
                    <th>{{ __('ui.business_objective') }}</th>
                    <th>{{ __('ui.stakeholder_need') }}</th>
                    <th>{{ __('ui.solution_requirement') }}</th>
                    <th>{{ __('ui.process_step') }}</th>
                    <th>{{ __('ui.stakeholders') }}</th>
                    <th>{{ __('ui.gaps') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($matrixRows as $row)
                    <tr @class(['has-gap' => ! empty($row['has_gap'])])>
                        <td>
                            @if (! empty($row['need_code']) || ! empty($row['need_title']))
                                @if (! empty($row['need_code']))
                                    <span class="artifact__code">{{ $row['need_code'] }}</span>
                                @endif
                                {{ $row['need_title'] ?? '' }}
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if (! empty($row['objective_code']) || ! empty($row['objective_title']))
                                @if (! empty($row['objective_code']))
                                    <span class="artifact__code">{{ $row['objective_code'] }}</span>
                                @endif
                                {{ $row['objective_title'] ?? '' }}
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if (! empty($row['stakeholder_need_code']) || ! empty($row['stakeholder_need_title']))
                                @if (! empty($row['stakeholder_need_code']))
                                    <span class="artifact__code">{{ $row['stakeholder_need_code'] }}</span>
                                @endif
                                {{ $row['stakeholder_need_title'] ?? '' }}
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if (! empty($row['feature_code']) || ! empty($row['feature_title']))
                                @if (! empty($row['feature_code']))
                                    <span class="artifact__code">{{ $row['feature_code'] }}</span>
                                @endif
                                {{ $row['feature_title'] ?? '' }}
                                @if (! empty($row['scenario_title']))
                                    <div class="text-muted">{{ __('ui.scenario_covers_need') }}: {{ $row['scenario_title'] }}</div>
                                @endif
                            @elseif (! empty($row['functional_requirement_code']) || ! empty($row['functional_requirement_title']))
                                @if (! empty($row['functional_requirement_code']))
                                    <span class="artifact__code">{{ $row['functional_requirement_code'] }}</span>
                                @endif
                                {{ $row['functional_requirement_title'] ?? '' }}
                            @elseif (! empty($row['non_functional_requirement_code']) || ! empty($row['non_functional_requirement_title']))
                                @if (! empty($row['non_functional_requirement_code']))
                                    <span class="artifact__code">{{ $row['non_functional_requirement_code'] }}</span>
                                @endif
                                {{ $row['non_functional_requirement_title'] ?? '' }}
                            @elseif (! empty($row['deferred_this_release']))
                                {{ __('ui.matrix_deferred_this_release') }}
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if (! empty($row['design_artifact_code']) || ! empty($row['design_artifact_label']))
                                @if (! empty($row['design_artifact_code']))
                                    <span class="artifact__code">{{ $row['design_artifact_code'] }}</span>
                                @endif
                                {{ $row['design_artifact_label'] ?? '' }}
                                @if (! empty($row['design_artifact_flow_title']))
                                    <div class="text-muted">{{ $row['design_artifact_flow_title'] }}</div>
                                @endif
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ ! empty($row['stakeholder_names']) ? implode('; ', $row['stakeholder_names']) : '—' }}</td>
                        <td>
                            @php
                                $gapLabels = collect($row['gaps'] ?? [])->map(function ($gap) {
                                    return match ($gap) {
                                        'missing_objective' => __('ui.gap_missing_objective'),
                                        'missing_need' => __('ui.gap_missing_need'),
                                        'missing_stakeholder_need' => __('ui.gap_missing_stakeholder_need'),
                                        'missing_feature' => __('ui.gap_missing_feature'),
                                        'missing_scenarios' => __('ui.gap_missing_scenarios'),
                                        'missing_satisfy' => __('ui.gap_missing_satisfy'),
                                        'missing_step_stakeholder_need' => __('ui.gap_missing_step_stakeholder_need'),
                                        'uncovered_process_step' => __('ui.gap_uncovered_process_step'),
                                        'orphan_objective' => __('ui.gap_orphan_objective'),
                                        'orphan_stakeholder_need' => __('ui.gap_orphan_stakeholder_need'),
                                        'orphan_feature' => __('ui.gap_orphan_feature'),
                                        'orphan_functional_requirement' => __('ui.gap_orphan_functional_requirement'),
                                        'orphan_non_functional_requirement' => __('ui.gap_orphan_non_functional_requirement'),
                                        default => $gap,
                                    };
                                })->all();
                            @endphp
                            {{ $gapLabels !== [] ? implode('; ', $gapLabels) : '—' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @include('pages.projects.partials.print-comments-appendix', ['all' => true])
@endsection

@push('styles')
    <style>
        .print-switch { display: inline-flex; }
        .print-switch__label { align-self: center; color: var(--muted); font: 600 13px/1.2 system-ui, sans-serif; }
        .print-switch .print-btn { border-radius: 0; margin-left: -1px; }
        .print-switch .print-btn:first-child { border-radius: 6px 0 0 6px; margin-left: 0; }
        .print-switch .print-btn:last-child { border-radius: 0 6px 6px 0; }

        .export-toc {
            margin: 0 0 0.5rem;
        }

        .export-toc__list {
            margin: 0;
            padding: 0 0 0 1.25rem;
            font: 14px/1.55 system-ui, sans-serif;
            color: var(--ink);
        }

        .export-toc__list li {
            margin: 0.2rem 0;
        }

        .export-toc__list a {
            color: var(--ink);
            text-decoration: underline;
            text-underline-offset: 0.15em;
        }

        .export-toc__list a:hover {
            color: #000;
        }

        .gherkin-print {
            margin: 0.75rem 0 0;
            padding: 1rem 1.1rem;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 8px;
            font: 12px/1.55 ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
            white-space: pre-wrap;
            word-break: break-word;
            color: #111;
            page-break-inside: auto;
        }

        /* Narrative blocks: looser than dense .kv / matrix rows, still print-friendly */
        .strategic-baseline .artifact__meta {
            margin-bottom: 1.1rem;
        }

        .strategic-baseline .kv {
            display: flex;
            flex-direction: column;
            gap: 0;
            margin: 0;
            grid-template-columns: unset;
        }

        .strategic-baseline .kv dt {
            margin: 1.35rem 0 0;
            padding-top: 1.1rem;
            border-top: 1px solid #ececec;
            font-weight: 600;
            color: var(--muted);
        }

        .strategic-baseline .kv dt:first-child {
            margin-top: 0;
            padding-top: 0;
            border-top: 0;
        }

        .strategic-baseline .kv dd {
            margin: 0.45rem 0 0;
        }

        .strategic-baseline .kv dd.prose {
            margin-top: 0.45rem;
            line-height: 1.55;
        }

        table.scope-columns th,
        table.scope-columns td {
            width: 50%;
        }

        table.scope-columns .artifact {
            margin-bottom: 0.85rem;
            padding-bottom: 0.75rem;
        }

        table.scope-columns .artifact:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: 0;
        }

        table.scope-columns h3.item-title {
            margin-top: 0;
            font-size: 0.95rem;
        }

        .doc-note {
            margin: 0 0 1.25rem;
            padding: 0.75rem 1rem;
            background: var(--surface);
            border-left: 3px solid var(--accent);
            font: 13px/1.45 system-ui, sans-serif;
            color: var(--muted);
        }

        .risk-score-chip {
            display: inline-block;
            margin-left: 0.5rem;
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
            font: 600 11px/1.3 system-ui, sans-serif;
            vertical-align: middle;
            background: #eef2f6;
            color: #4b5675;
        }

        .risk-score-chip--high {
            background: #fff3e0;
            color: #b54708;
        }

        .risk-score-chip--critical {
            background: #ffe4e2;
            color: #b42318;
        }

        .artifact--risk-critical {
            border-left: 3px solid #f04438;
            padding-left: 0.75rem;
            background: #fffbfa;
        }

        .artifact--coverage-gap {
            outline: 1px dashed #f04438;
            outline-offset: 2px;
        }

        .risk-gap-flag {
            margin: 0.75rem 0 0;
            font: 600 12px/1.4 system-ui, sans-serif;
            color: #b42318;
        }

        @media print {
            .export-toc__list {
                font-size: 11pt;
            }

            .export-toc__list a {
                text-decoration: none;
            }

            .gherkin-print {
                border: 0;
                border-radius: 0;
                padding: 0;
                font-size: 10.5pt;
                break-inside: auto;
                page-break-inside: auto;
            }

            /* Heavy sections: start on a fresh page */
            h2.section-title.section-title--break {
                break-before: page;
                page-break-before: always;
            }

            /* Long baseline: allow split between narrative fields, keep each field together */
            .artifact.strategic-baseline {
                break-inside: auto;
                page-break-inside: auto;
            }

            .strategic-baseline .kv {
                break-inside: auto;
                page-break-inside: auto;
            }

            .strategic-baseline .kv dt {
                margin-top: 1.1rem;
                padding-top: 0.9rem;
                break-after: avoid;
                page-break-after: avoid;
            }

            .strategic-baseline .kv dt:first-child {
                margin-top: 0;
                padding-top: 0;
            }

            .strategic-baseline .kv dd {
                break-before: avoid;
                page-break-before: avoid;
                break-inside: avoid;
                page-break-inside: avoid;
            }

            /* Scope table may span pages; keep each item card intact */
            table.scope-columns {
                break-inside: auto;
                page-break-inside: auto;
            }

            table.scope-columns th,
            table.scope-columns td {
                width: 50%;
            }

            table.scope-columns .artifact {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            /* Keep matrix heading + summary with the table header row */
            h2.section-title.section-title--break + .summary {
                break-after: avoid;
                page-break-after: avoid;
            }

            .artifact--risk-critical,
            .risk-score-chip--critical {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
@endpush

@if ($hasDesign ?? false)
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/salt-wireframe.css').'?v='.@filemtime(public_path('css/salt-wireframe.css')) }}">
        <style>
            .ui-screen__draw { border: 1px solid var(--line); border-radius: 6px; padding: 1.25rem; background: #fff; margin: 1rem 0; break-inside: avoid; page-break-inside: avoid; }
            .ui-screen__draw .salt-frame { width: 100%; margin: 0; }
            .artifact--screen { break-inside: avoid; page-break-inside: avoid; }
            /* A design spans the full page, over the comment margin; its comments sit in the margin just below it, never beside it. */
            .artifact--screen { display: flow-root; }
            .has-comment-margin .artifact--screen .ui-screen__draw { margin-right: -290px; }
            @media print {
                .has-comment-margin .artifact--screen .ui-screen__draw { margin-right: -62mm; }
            }
        </style>
    @endpush
@endif

@push('scripts')
    @vite(['resources/js/project-export-print.js'])
    @if ($hasDesign ?? false)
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
            // A wide design is scaled to the page: fit again when the width changes or before printing.
            function fitAll() { document.querySelectorAll('.artifact--screen [data-salt-draw]').forEach(function (d) { window.SaltWireframe.fit(d); }); }
            window.addEventListener('resize', fitAll);
            window.addEventListener('beforeprint', fitAll);
            window.addEventListener('afterprint', fitAll);
        </script>
    @endif
@endpush
