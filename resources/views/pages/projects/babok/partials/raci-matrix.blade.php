@php
    use App\Support\RaciRole;

    $columns = $stakeholders->filter(fn ($stakeholder) => $stakeholder->raciAssignments->isNotEmpty())->values();

    // A title written "01.1 Step name > Activity" prints under a "Step name" heading as "01.1 Activity".
    $rows = $raci_items->map(function ($item) {
        [$head, $name] = array_pad(explode(' > ', $item->title, 2), 2, null);
        if ($name === null) {
            return ['item' => $item, 'step' => null, 'label' => $item->title];
        }
        preg_match('/^(\d+(?:\.\d+)*|X)\s+(.+)$/', $head, $m);

        return ['item' => $item, 'step' => $m[2] ?? $head, 'label' => trim(($m[1] ?? '').' '.$name)];
    });

    $notes = $rows->filter(fn ($row) => filled($row['item']->description));
    $missingResponsible = $raci_items->contains(
        fn ($item) => ! $item->assignments->contains('role', RaciRole::RESPONSIBLE)
    );
    $step = null;
@endphp

@if ($raci_items->isEmpty())
    <p class="empty">{{ __('ui.export_none', ['items' => __('ui.pack_raci_activities')]) }}</p>
@else
    <h3 class="item-title">{{ __('ui.pack_raci_legend') }}</h3>
    <table class="matrix raci-legend">
        <tbody>
            @foreach (RaciRole::values() as $role)
                <tr>
                    <td class="raci-cell raci-cell--{{ strtolower($role) }}">{{ $role }}</td>
                    <td><strong>{{ RaciRole::label($role) }}</strong></td>
                    <td>{{ __('ui.raci_meaning_'.strtolower($role)) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="matrix raci-grid">
        <thead>
            <tr>
                <th class="raci-grid__activity">{{ __('ui.pack_raci_activity') }}</th>
                @foreach ($columns as $stakeholder)
                    <th class="raci-cell">{{ $stakeholder->name }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                @if ($row['step'] !== null && $row['step'] !== $step)
                    <tr class="raci-grid__step">
                        <td colspan="{{ $columns->count() + 1 }}">{{ $row['step'] }}</td>
                    </tr>
                @endif
                @php $step = $row['step']; @endphp
                <tr>
                    <td class="raci-grid__{{ $row['step'] === null ? 'top' : 'sub' }}">
                        @include('pages.projects.partials.print-item-comments', ['item' => $row['item']])
                        {{ $row['label'] }}
                    </td>
                    @foreach ($columns as $stakeholder)
                        @php $role = $row['item']->assignments->firstWhere('stakeholder_id', $stakeholder->id)?->role; @endphp
                        <td class="raci-cell raci-cell--{{ strtolower($role ?? 'none') }}">{{ $role }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($missingResponsible)
        <p class="muted">{{ __('ui.pack_raci_no_r') }}</p>
    @endif

    @if ($notes->isNotEmpty())
        <h3 class="item-title">{{ __('ui.pack_raci_notes') }}</h3>
        <dl class="raci-notes">
            @foreach ($notes as $row)
                <dt>{{ $row['label'] }}</dt>
                <dd>{{ $row['item']->description }}</dd>
            @endforeach
        </dl>
    @endif
@endif

@push('styles')
    <style>
        table.matrix.raci-legend { width: auto; margin: 0.5rem 0 1.25rem; }
        table.matrix .raci-cell { text-align: center; vertical-align: middle; }
        table.matrix td.raci-cell { font-weight: 700; }
        .raci-grid__activity { width: 22%; }
        .raci-grid th.raci-cell { font-size: 10.5px; }
        .raci-grid__step td { font-weight: 700; background: #eef2f6; }
        .raci-grid td.raci-grid__top { font-weight: 600; }
        .raci-grid td.raci-grid__sub { padding-left: 1.4rem; }
        .raci-cell--a { background: #fde8c8; }
        .raci-cell--r { background: #d9ecdf; }
        .raci-notes { font: 12px/1.45 system-ui, sans-serif; }
        .raci-notes dt { font-weight: 600; margin-top: 0.6rem; break-after: avoid; }
        .raci-notes dd { margin: 0.15rem 0 0; white-space: pre-line; }
        @media print {
            .raci-legend, .raci-grid__step, .raci-cell--a, .raci-cell--r {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .raci-legend { break-inside: avoid; }
        }
    </style>
@endpush
