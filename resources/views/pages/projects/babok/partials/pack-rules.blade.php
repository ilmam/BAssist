{{-- Business rules, decision tables and constraints; builders also see the assumptions still unconfirmed. --}}
@foreach (['ui.business_rules' => $business_rules, 'ui.constraints' => $constraints] as $label => $records)
    @if ($records->isNotEmpty())
        <h3 class="item-title">{{ __($label) }}</h3>
        @foreach ($records as $record)
            <article class="artifact">
                @include('pages.projects.partials.print-item-comments', ['item' => $record])
                <h4 class="item-title">{{ $record->title }}</h4>
                <div class="artifact__meta">
                    <span><strong>{{ __('ui.status') }}</strong>{{ $record->statusLabel() }}</span>
                </div>
                @if ($record->description)
                    <p class="prose" style="white-space: pre-line;">{{ $record->description }}</p>
                @endif
            </article>
        @endforeach
    @endif
@endforeach

@if ($decision_tables->isNotEmpty())
    <h3 class="item-title">{{ __('ui.decision_tables') }}</h3>
    @foreach ($decision_tables as $item)
        @php $table = $item->normalized(); @endphp
        <article class="artifact">
            @include('pages.projects.partials.print-item-comments', ['item' => $item])
            <h4 class="item-title">{{ $item->title }}</h4>
            <div class="artifact__meta">
                <span><strong>{{ __('ui.hit_policy') }}</strong>{{ \App\Support\DecisionHitPolicy::label((string) $item->hit_policy) }}</span>
            </div>
            @if ($item->description)
                <p class="prose">{{ $item->description }}</p>
            @endif
            <table class="matrix">
                <thead>
                    <tr>
                        <th>#</th>
                        @foreach ($table['conditions'] as $column)<th>{{ $column }}</th>@endforeach
                        @foreach ($table['outcomes'] as $column)<th>⇒ {{ $column }}</th>@endforeach
                        <th>{{ __('ui.note') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($table['rows'] as $number => $row)
                        <tr>
                            <td>{{ $number + 1 }}</td>
                            @foreach ($row['when'] as $value)<td>{{ $value }}</td>@endforeach
                            @foreach ($row['then'] as $value)<td><strong>{{ $value }}</strong></td>@endforeach
                            <td>{{ $row['note'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </article>
    @endforeach
@endif

@if ($detailed)
    @php $openAssumptions = $assumptions->where('status', \App\Support\AssumptionStatus::OPEN); @endphp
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
@endif
