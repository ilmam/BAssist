<?php

namespace App\Services\SpineCheckout;

use App\Models\Feature;
use App\Models\FunctionalRequirement;
use App\Models\NonFunctionalRequirement;
use App\Models\Project;
use App\Models\Scenario;
use App\Models\StakeholderNeed;
use App\Support\EntityAccess;
use App\Support\EntityStatus;

/**
 * retired.md: deprecated records, the only place they appear. Never build, test or document
 * from them. Not produced when nothing is deprecated.
 */
final class RetiredRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $deprecatedId = EntityStatus::id(EntityStatus::DEPRECATED);
        if ($deprecatedId === null) {
            return [];
        }

        $user = auth()->user();
        $may = fn (string $model): bool => $user === null || EntityAccess::can($user, class_basename($model), EntityAccess::VIEW);

        $forProject = fn (string $model) => ! $may($model) ? collect() : $model::query()
            ->where('project_id', $project->id)
            ->where('status_id', $deprecatedId)
            ->orderBy('number')
            ->get();

        $codes = [];
        $sections = [];
        $add = function (string $title, iterable $records, ?callable $suffix = null) use (&$codes, &$sections): void {
            $lines = [];
            foreach ($records as $record) {
                $codes[] = $record->code;
                $lines[] = '- '.SpineMarkdown::oneLine($record->code.' '.$record->title).($suffix ? $suffix($record) : '');
            }
            if ($lines !== []) {
                $sections[] = '## '.$title."\n".implode("\n", $lines);
            }
        };

        $add('Stakeholder needs', $forProject(StakeholderNeed::class));
        $add('Features', $forProject(Feature::class));
        $add('Functional requirements', $forProject(FunctionalRequirement::class));
        $add('Non-functional requirements', $forProject(NonFunctionalRequirement::class));
        $add(
            'Scenarios',
            ! $may(Scenario::class) ? collect() : Scenario::query()
                ->with('feature')
                ->whereIn('feature_id', Feature::query()->where('project_id', $project->id)->select('id'))
                ->where('status_id', $deprecatedId)
                ->orderBy('id')
                ->get(),
            fn (Scenario $scenario) => $scenario->feature?->code ? ' ('.$scenario->feature->code.')' : ''
        );

        $document = SpineMarkdown::document(
            $codes,
            $sections === [] ? [] : ["# Retired: do not build, test or document from these\n\n".implode("\n\n", $sections)]
        );

        return $document === null ? [] : ['retired.md' => $document];
    }
}
