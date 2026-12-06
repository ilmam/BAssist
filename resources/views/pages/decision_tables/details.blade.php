@extends(ui_layout())

@section('main')
    @php
        $modelName = class_basename($model);
    @endphp

    <x-record-view :model="$model" :dto="$dto" :page-only="true">
        @include('pages.decision_tables.partials.view-content', [
            'dto' => $dto,
            'model' => $model,
            'fields' => $fields,
            'table' => $table,
        ])
    </x-record-view>
@endsection
