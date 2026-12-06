@php
    $modelName = class_basename($model);
@endphp

<div class="space-y-8">
    <section class="space-y-3">
        <h4 class="text-sm font-semibold text-foreground">{{ __('ui.metadata') }}</h4>
        <x-details-view
            model="{{ $modelName }}"
            :dto="$dto"
            :fields="$fields"
        />
    </section>

    <section class="space-y-3">
        <h4 class="text-sm font-semibold text-foreground">Table</h4>
        <div class="overflow-x-auto border border-border rounded-lg bg-white">
            <table class="table w-full text-sm">
                <thead>
                    <tr>
                        <th class="w-10">#</th>
                        @foreach ($table['conditions'] as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                        @foreach ($table['outcomes'] as $label)
                            <th class="bg-muted/40">=> {{ $label }}</th>
                        @endforeach
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($table['rows'] as $r => $row)
                        <tr>
                            <td class="text-muted-foreground">{{ $r + 1 }}</td>
                            @foreach ($row['when'] as $value)
                                <td>{{ $value }}</td>
                            @endforeach
                            @foreach ($row['then'] as $value)
                                <td class="bg-muted/40">{{ $value }}</td>
                            @endforeach
                            <td>{{ $row['note'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
