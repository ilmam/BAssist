<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;

/**
 * guardrails.md: what holds across the whole project (scope, business rules, constraints,
 * assumptions, risks). In BAssist none of these links to a feature, so they live only here.
 */
final class GuardrailsRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $codes = [];
        $needCodes = collect($pack['needs'])->pluck('code', 'id');

        $scope = [];
        foreach ($pack['scope_items'] as $item) {
            $scope[] = SpineMarkdown::record(SpineMarkdown::ref(null, (int) $item->id, (string) $item->title), '', [
                'direction' => $item->direction,
                'business need' => $item->business_need_id === null ? null : ($needCodes[$item->business_need_id] ?? null),
                'description' => $item->description,
            ]);
        }

        $rules = $this->simple($pack['business_rules']);
        $constraints = $this->simple($pack['constraints']);
        $assumptions = $this->simple($pack['assumptions']);

        $risks = [];
        foreach ($pack['risks'] as $risk) {
            $codes[] = $risk->code;
            $risks[] = SpineMarkdown::record($risk->code, $risk->title, [
                'score' => $risk->score,
                'band' => $risk->score_band,
                'likelihood' => $risk->likelihood,
                'impact' => $risk->impact,
                'status' => $risk->status,
                'category' => $risk->category,
                'owner' => $risk->owner,
                'response' => $risk->response,
                'treatment' => $risk->treatment,
                'trigger' => $risk->trigger,
                'source' => $risk->source,
                'related to' => $risk->related_to,
                'description' => $risk->description,
            ]);
        }

        $document = SpineMarkdown::document($codes, [
            SpineMarkdown::section('Scope', $scope),
            SpineMarkdown::section('Business rules', $rules),
            SpineMarkdown::section('Constraints', $constraints),
            SpineMarkdown::section('Assumptions', $assumptions),
            SpineMarkdown::section('Risks', $risks),
        ]);

        return $document === null ? [] : ['guardrails.md' => $document];
    }

    /**
     * Records with no code (business rule, constraint, assumption): id and title, status, source.
     *
     * @return array<int, string>
     */
    protected function simple(iterable $records): array
    {
        $out = [];
        foreach ($records as $record) {
            $out[] = SpineMarkdown::record(SpineMarkdown::ref(null, (int) $record->id, (string) $record->title), '', [
                'status' => $record->status,
                'source' => $record->source,
                'description' => $record->description,
            ]);
        }

        return $out;
    }
}
