@extends(ui_layout())

@section('main')
    @php
        $modelName = class_basename($model);
    @endphp

    <x-record-view :model="$model" :dto="$dto" :page-only="true">
        <div class="space-y-6">
            <x-details-view model="{{ $modelName }}" :dto="$dto" :fields="$fields" :columns="2" />

            @include('pages.journeys.partials.diagrams', [
                'journey' => $journey,
                'journeyMermaid' => $journeyMermaid,
                'flowMermaid' => $flowMermaid,
                'issues' => $issues,
            ])
        </div>
    </x-record-view>
@endsection
