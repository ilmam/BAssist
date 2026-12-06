@php
    $modelName = class_basename($model);
@endphp

<x-record-view :model="$model" :dto="$dto" :in-modal="true" size="fullscreen">
    @include('pages.sequence_diagrams.partials.view-content', [
        'dto' => $dto,
        'model' => $model,
        'fields' => $fields,
        'diagram' => $diagram, 'mermaid' => $mermaid ?? '',
    ])
</x-record-view>
