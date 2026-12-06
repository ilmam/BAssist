<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;

/**
 * requirements.md: the live functional and non-functional requirements that no feature file
 * already carries (all of them in a project with no features).
 */
final class RequirementsRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $context = RequirementMarkdown::context($pack);

        $carried = collect($pack['features'])
            ->map(fn (array $item) => $item['model']->stakeholder_need_id)
            ->filter()
            ->unique()
            ->all();
        $loose = fn ($requirement) => ! in_array($requirement->stakeholder_need_id, $carried, true);

        $codes = [];
        $functional = [];
        foreach (collect($pack['functional_requirements'])->filter($loose) as $requirement) {
            $codes[] = $requirement->code;
            $functional[] = RequirementMarkdown::record($requirement, $context);
        }
        $nonFunctional = [];
        foreach (collect($pack['non_functional_requirements'])->filter($loose) as $requirement) {
            $codes[] = $requirement->code;
            $nonFunctional[] = RequirementMarkdown::record($requirement, $context);
        }

        $document = SpineMarkdown::document($codes, [
            SpineMarkdown::section('Functional requirements', $functional),
            SpineMarkdown::section('Non-functional requirements', $nonFunctional),
        ]);

        return $document === null ? [] : ['requirements.md' => $document];
    }
}
