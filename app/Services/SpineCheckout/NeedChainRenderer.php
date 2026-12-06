<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;
use App\Support\EntityStatus;

/**
 * need-chain.md: the ask and strategy, then business need -> objective -> stakeholder need
 * with every link written as a code, then stakeholders and RACI.
 */
final class NeedChainRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $codes = [];

        $context = [];
        foreach ($pack['briefs'] ?? [] as $brief) {
            $context[] = SpineMarkdown::record('Brief', (string) $brief->title, [
                'status' => $brief->status,
                'source' => $brief->source_type,
                'ask' => $brief->ask,
                'stated constraints' => $brief->stated_constraints,
                'stated success measures' => $brief->stated_success_measures,
                'open questions' => $brief->open_questions,
            ]);
        }
        if ($baseline = $pack['strategic_baseline'] ?? null) {
            $context[] = SpineMarkdown::record('Strategy', 'baseline', [
                'status' => $baseline->status,
                'current state' => $baseline->current_state,
                'future state' => $baseline->future_state,
                'change strategy' => $baseline->change_strategy,
            ]);
        }

        $needs = [];
        foreach ($pack['needs'] as $need) {
            $codes[] = $need->code;
            $needs[] = SpineMarkdown::record($need->code, $need->title, [
                'type' => $need->need_type,
                'description' => $need->description,
                'rationale' => $need->rationale,
                'impact' => $need->impact,
                'if nothing done' => $need->do_nothing_consequence,
            ]);
        }

        $objectives = [];
        foreach ($pack['objectives'] as $objective) {
            $codes[] = $objective->code;
            $objectives[] = SpineMarkdown::record($objective->code, $objective->title, [
                'needs' => $objective->businessNeeds->pluck('code')->all(),
                'success measure' => $objective->success_measure,
                'potential value' => $objective->potential_value,
                'description' => $objective->description,
            ]);
        }

        $features = collect($pack['features'])->pluck('model')->groupBy('stakeholder_need_id');
        $requirements = collect($pack['functional_requirements'])
            ->concat($pack['non_functional_requirements'])
            ->groupBy('stakeholder_need_id');

        $stakeholderNeeds = [];
        foreach ($pack['stakeholder_needs'] as $need) {
            if ($need->isDeprecated()) {
                continue;
            }
            $codes[] = $need->code;
            $stakeholderNeeds[] = SpineMarkdown::record($need->code, $need->title, [
                'status' => EntityStatus::code($need->status_id),
                'priority' => $need->priority?->name,
                'objectives' => $need->businessObjectives->pluck('code')->all(),
                'stakeholders' => $need->stakeholders->pluck('name')->all(),
                'features' => ($features[$need->id] ?? collect())->pluck('code')->all(),
                'requirements' => ($requirements[$need->id] ?? collect())->pluck('code')->all(),
                'description' => $need->description,
            ]);
        }

        $stakeholders = [];
        foreach ($pack['stakeholders'] as $stakeholder) {
            $stakeholders[] = SpineMarkdown::record('Stakeholder', $stakeholder->name, [
                'type' => $stakeholder->type,
                'influence' => $stakeholder->influence,
                'interest' => $stakeholder->interest,
                'notes' => $stakeholder->notes,
            ]);
        }

        $names = collect($pack['stakeholders'])->pluck('name', 'id');
        $raci = [];
        foreach ($pack['raci_items'] as $item) {
            $raci[] = SpineMarkdown::record('RACI', $item->title, [
                'description' => $item->description,
                'assignments' => $item->assignments
                    ->map(fn ($a) => ($names[$a->stakeholder_id] ?? '#'.$a->stakeholder_id).': '.$a->role)
                    ->all(),
            ]);
        }

        $document = SpineMarkdown::document($codes, [
            SpineMarkdown::section('Context', $context),
            SpineMarkdown::section('Business needs', $needs),
            SpineMarkdown::section('Business objectives', $objectives),
            SpineMarkdown::section('Stakeholder needs', $stakeholderNeeds),
            SpineMarkdown::section('Stakeholders', $stakeholders),
            SpineMarkdown::section('RACI', $raci),
        ]);

        return $document === null ? [] : ['need-chain.md' => $document];
    }
}
