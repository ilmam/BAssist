<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;
use App\Support\EntityStatus;

/**
 * features/FE-<n>.md: everything needed to build one feature in one read. Its fields, the chain
 * above it, the requirements of its stakeholder need with acceptance criteria, its Gherkin, and
 * where its screens and process steps live. Project-wide guardrails are not copied here.
 */
final class FeatureFileRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $context = RequirementMarkdown::context($pack);
        $objectives = collect($pack['objectives'])->keyBy('id');
        $requirements = collect($pack['functional_requirements'])
            ->concat($pack['non_functional_requirements'])
            ->groupBy('stakeholder_need_id');

        $files = [];
        foreach ($pack['features'] as $item) {
            $feature = $item['model'];
            $need = $feature->stakeholder_need_id === null ? null : $context['needs'][$feature->stakeholder_need_id] ?? null;
            $codes = [$feature->code];

            $chain = [];
            if ($need !== null) {
                $codes[] = $need->code;
                $chain[] = SpineMarkdown::oneLine($need->code.' '.$need->title).($need->isDeprecated() ? ' (retired)' : '');
                $needs = [];
                foreach ($need->businessObjectives as $link) {
                    $objective = $objectives[$link->id] ?? $link;
                    $codes[] = $objective->code;
                    $chain[] = SpineMarkdown::oneLine($objective->code.' '.$objective->title);
                    foreach ($objective->businessNeeds as $businessNeed) {
                        $needs[$businessNeed->id] = $businessNeed;
                    }
                }
                foreach ($needs as $businessNeed) {
                    $codes[] = $businessNeed->code;
                    $chain[] = SpineMarkdown::oneLine($businessNeed->code.' '.$businessNeed->title);
                }
            }

            $records = [];
            foreach ($need === null ? [] : ($requirements[$need->id] ?? []) as $requirement) {
                $codes[] = $requirement->code;
                $records[] = RequirementMarkdown::record($requirement, $context);
            }

            $gherkin = trim((string) $item['gherkin']);

            $document = SpineMarkdown::document($codes, [
                SpineMarkdown::record($feature->code, $feature->title, [
                    'status' => EntityStatus::code($feature->status_id),
                    'priority' => $feature->priority?->name,
                    'stakeholder need' => $need?->code,
                    'flow step' => RequirementMarkdown::stepRef($feature),
                ]),
                $chain === [] ? '' : "# Chain\n\n".implode("\n", $chain),
                SpineMarkdown::section('Requirements', $records),
                $gherkin === '' ? '' : "# Gherkin\n\n".SpineMarkdown::fence($gherkin, 'gherkin'),
                'Project-wide rules and constraints: guardrails.md',
            ]);

            $files['features/'.$feature->code.'.md'] = $document;
        }

        return $files;
    }
}
