@extends(ui_layout())

@section('main')
    @php
        $modelName = class_basename($model);
    @endphp

    <x-record-view :model="$model" :dto="$dto" :page-only="true">
        @include('pages.sequence_diagrams.partials.view-content', [
            'dto' => $dto,
            'model' => $model,
            'fields' => $fields,
            'diagram' => $diagram, 'mermaid' => $mermaid ?? '',
        ])
    </x-record-view>
@endsection
