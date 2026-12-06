<?php

namespace App\Services\SpineCheckout;

use App\Models\FunctionalRequirement;
use App\Models\NonFunctionalRequirement;
use App\Support\EntityStatus;

/**
 * How a functional or non-functional requirement is written in the checkout, shared by the
 * feature files and requirements.md so the two cannot drift apart.
 */
final class RequirementMarkdown
{
    /**
     * What a requirement needs from the rest of the pack: stakeholder needs by id, and the
     * screens each functional requirement is realised by.
     *
     * @param  array<string, mixed>  $pack
     * @return array{needs: \Illuminate\Support\Collection, screens: array<int, array<int, string>>}
     */
    public static function context(array $pack): array
    {
        $screens = [];
        foreach ($pack['screens'] ?? [] as $item) {
            foreach ($item['model']->functionalRequirements as $requirement) {
                $screens[(int) $requirement->id][] = 'S'.$item['number'].' '.SpineMarkdown::oneLine((string) $item['model']->title).' (design/screens.md)';
            }
        }

        return ['needs' => collect($pack['stakeholder_needs'])->keyBy('id'), 'screens' => $screens];
    }

    /** "PS-4 Flow title (design/flows.md)" for the process step a record links to, or null. */
    public static function stepRef(object $record): ?string
    {
        // Features and functional requirements link to a process step; non-functional ones do not.
        if (! method_exists($record, 'swimlaneFlowStep')) {
            return null;
        }

        $record->loadMissing('swimlaneFlowStep.swimlaneFlow');
        $step = $record->swimlaneFlowStep;

        return $step === null
            ? null
            : trim($step->code.' '.SpineMarkdown::oneLine((string) $step->swimlaneFlow?->title)).' (design/flows.md)';
    }

    /**
     * @param  array{needs: \Illuminate\Support\Collection, screens: array<int, array<int, string>>}  $context
     */
    public static function record(FunctionalRequirement|NonFunctionalRequirement $requirement, array $context): string
    {
        $need = $requirement->stakeholder_need_id === null ? null : $context['needs'][$requirement->stakeholder_need_id] ?? null;
        $functional = $requirement instanceof FunctionalRequirement;

        $text = SpineMarkdown::record($requirement->code, $requirement->title, [
            'status' => EntityStatus::code($requirement->status_id),
            'priority' => $requirement->priority?->name,
            'stakeholder need' => $need?->code,
            'flow step' => self::stepRef($requirement),
            'screens' => $functional ? ($context['screens'][(int) $requirement->id] ?? []) : [],
            'category' => $functional ? null : $requirement->category,
            'statement' => $functional ? $requirement->statement : null,
            'trigger' => $functional ? $requirement->trigger : null,
            'description' => $functional ? null : $requirement->description,
        ]);

        $criteria = SpineMarkdown::block('acceptance criteria', $requirement->acceptance_criteria);

        return $criteria === '' ? $text : $text."\n".$criteria;
    }
}
