<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;

/**
 * glossary.md: the agreed name of each concept, the other names people use and the names to avoid.
 * Retired terms never reach it (SpineCheckoutService drops them); a retired name lives in the
 * `avoid` field of the term that replaced it.
 */
final class GlossaryRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $records = [];
        foreach ($pack['glossary'] ?? [] as $term) {
            $records[] = SpineMarkdown::record(SpineMarkdown::ref(null, (int) $term->id, (string) $term->term), '', [
                'status' => $term->status,
                'definition' => $term->definition,
                'also called' => $term->aliases,
                'avoid' => $term->avoid,
            ]);
        }

        $document = SpineMarkdown::document([], [SpineMarkdown::section('Glossary', $records)]);

        return $document === null ? [] : ['glossary.md' => $document];
    }
}
