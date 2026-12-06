<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;
use App\Support\EntityStatus;

/**
 * design/sequences.md: the order of calls between systems or actors, one Mermaid block per diagram,
 * with the feature each one explains. Deprecated diagrams never reach it (SpineCheckoutService drops them).
 */
final class SequencesRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $titles = [];
        $records = [];
        foreach ($pack['sequence_diagrams'] ?? [] as $item) {
            $diagram = $item['model'];
            $titles[] = SpineMarkdown::oneLine((string) $diagram->title);

            $records[] = SpineMarkdown::record(SpineMarkdown::ref(null, (int) $diagram->id, (string) $diagram->title), '', [
                'status' => $diagram->status_id === null ? null : EntityStatus::code((int) $diagram->status_id),
                'feature' => $diagram->feature?->code,
                'description' => $diagram->description,
            ])."\n\n".SpineMarkdown::fence(trim($item['mermaid']), 'mermaid');
        }

        $document = SpineMarkdown::document($titles, [SpineMarkdown::section('Sequence diagrams', $records)]);

        return $document === null ? [] : ['design/sequences.md' => $document];
    }
}
