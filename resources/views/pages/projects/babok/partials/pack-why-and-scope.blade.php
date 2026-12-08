{{-- Stakeholders read the whole case; builders ($detailed) get the needs and objectives in a few lines. --}}
@php
    $baseline = $strategic_baseline;
    $scopeIn = $scope_items->where('direction', \App\Support\ScopeItemDirection::IN)->values();
    $scopeOut = $scope_items->where('direction', \App\Support\ScopeItemDirection::OUT)->values();
@endphp

@if (! $detailed && $baseline)
    @foreach (['current_state' => 'ui.current_state', 'future_state' => 'ui.future_state', 'change_strategy' => 'ui.change_strategy'] as $field => $label)
        @if (filled($baseline->{$field}))
            <h3 class="item-title">{{ __($label) }}</h3>
            <p class="prose" style="white-space: pre-line;">{{ $baseline->{$field} }}</p>
        @endif
    @endforeach
@endif

@foreach (['ui.business_needs' => $needs, 'ui.business_objectives' => $objectives] as $label => $records)
    @if ($records->isNotEmpty())
        <h3 class="item-title">{{ __($label) }}</h3>
        @foreach ($records as $record)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $record])
                <h4 class="item-title">
                    @if ($record->code)<span class="artifact__code">{{ $record->code }}</span>@endif
                    {{ $record->title }}
                </h4>
                @unless ($detailed)
                    @if ($record->description)
                        <p class="prose">{{ $record->description }}</p>
                    @endif
                @endunless
                @if ($record instanceof \App\Models\BusinessObjective && filled($record->success_measure))
                    <dl class="kv">
                        <dt>{{ __('ui.success_measure') }}</dt>
                        <dd>{{ $record->success_measure }}</dd>
                    </dl>
                @endif
            </article>
        @endforeach
    @endif
@endforeach

@if ($scope_items->isNotEmpty())
    <h3 class="item-title">{{ __('ui.scope_items') }}</h3>
    <table class="matrix scope-columns">
        <thead>
            <tr>
                <th>{{ __('ui.scope_item_direction_in') }}</th>
                <th>{{ __('ui.scope_item_direction_out') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                @foreach ([$scopeIn, $scopeOut] as $column)
                    <td>
                        @foreach ($column as $item)
                            <div style="margin-bottom: 0.6rem;">
                                @include('pages.projects.partials.print-item-comments', ['item' => $item])
                                <strong>{{ $item->title }}</strong>
                                @if (! $detailed && $item->description)
                                    <div>{{ $item->description }}</div>
                                @endif
                            </div>
                        @endforeach
                    </td>
                @endforeach
            </tr>
        </tbody>
    </table>
@endif
