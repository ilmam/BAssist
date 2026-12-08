{{-- What the stakeholder is asked to confirm or correct. Open comments follow in the appendix. --}}
@php $openAssumptions = $assumptions->where('status', \App\Support\AssumptionStatus::OPEN); @endphp

<p class="prose">{{ __('ui.pack_to_confirm_intro') }}</p>

@foreach ($briefs->filter(fn ($brief) => filled($brief->open_questions)) as $brief)
    <h3 class="item-title">{{ __('ui.brief_open_questions') }} — {{ $brief->title }}</h3>
    <p class="prose" style="white-space: pre-line;">{{ $brief->open_questions }}</p>
@endforeach

@if ($openAssumptions->isNotEmpty())
    <h3 class="item-title">{{ __('ui.pack_open_assumptions') }}</h3>
    @foreach ($openAssumptions as $record)
        <article class="artifact">
            @include('pages.projects.partials.print-item-comments', ['item' => $record])
            <h4 class="item-title">{{ $record->title }}</h4>
            @if ($record->description)
                <p class="prose">{{ $record->description }}</p>
            @endif
        </article>
    @endforeach
@endif

@if ($risks->isNotEmpty())
    <h3 class="item-title">{{ __('ui.risks') }}</h3>
    @include('pages.projects.babok.partials.risk-assessment', ['risks' => $risks])
@endif
