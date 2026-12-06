<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;
use App\Services\ProjectInsightsService;
use App\Support\EntityStatus;

/**
 * The design/ files: screens (Salt) and journeys, process and state flows, the data
 * dictionary and the C4 architecture views. A file with nothing to say is not produced.
 */
final class DesignRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        return array_filter([
            'design/screens.md' => $this->screens($pack),
            'design/flows.md' => $this->flows($pack),
            'design/data-dictionary.md' => $this->dataDictionaries($pack),
            'design/architecture.md' => $this->architecture($pack),
        ], fn (?string $content) => $content !== null);
    }

    protected function screens(array $pack): ?string
    {
        $codes = [];
        $screens = [];
        foreach ($pack['screens'] ?? [] as $item) {
            $screen = $item['model'];
            $codes[] = 'S'.$item['number'];

            $text = SpineMarkdown::record('S'.$item['number'], (string) $screen->title, [
                'status' => EntityStatus::code($screen->status_id),
                'requirements' => $screen->functionalRequirements->pluck('code')->all(),
                'description' => $screen->description,
            ]);
            $salt = trim((string) $item['salt']);
            $screens[] = $salt === '' ? $text : $text."\n\n".SpineMarkdown::fence($salt, 'salt');
        }

        $journeys = [];
        foreach ($pack['journeys'] ?? [] as $item) {
            $journey = $item['model'];
            $steps = array_map(
                fn (array $step) => $step['step'].' S'.$step['screen_number'].' '.SpineMarkdown::oneLine($step['screen_title'])
                    .($step['via'] ? ' via "'.SpineMarkdown::oneLine($step['via']).'"' : '')
                    .($step['phase'] ? ' ['.SpineMarkdown::oneLine($step['phase']).']' : ''),
                $item['steps']
            );
            $journeys[] = SpineMarkdown::record('Journey', (string) $journey->title, [
                'status' => EntityStatus::code($journey->status_id),
                'actor' => $journey->actor,
                'goal' => $journey->goal,
                'steps' => $steps === [] ? null : "\n  ".implode("\n  ", $steps),
                'issues' => $item['issues'],
            ]);
        }

        return SpineMarkdown::document($codes, [
            SpineMarkdown::section('Screens', $screens),
            SpineMarkdown::section('Journeys', $journeys),
        ]);
    }

    protected function flows(array $pack): ?string
    {
        $titles = [];
        $process = [];
        foreach ($pack['swimlane_flows'] ?? [] as $item) {
            $flow = $item['model'];
            $titles[] = SpineMarkdown::oneLine((string) $flow->title);

            // The compact form the get-process-flow tool returns: step codes as node ids, plus the
            // need, requirements and features each step satisfies.
            $compact = app(ProjectInsightsService::class)->processFlow((int) $flow->id);
            $text = SpineMarkdown::record('', (string) $flow->title, [
                'status' => EntityStatus::code($flow->status_id),
                'direction' => $compact['direction'],
                'description' => $flow->description,
            ])."\n\n".SpineMarkdown::fence(trim($compact['mermaid']), 'mermaid');
            if ($compact['trace'] !== []) {
                $text .= "\n\ntrace (step, then the need, requirements and features it satisfies):\n- ".implode("\n- ", $compact['trace']);
            }
            $process[] = $text;
        }

        $states = [];
        foreach ($pack['state_flows'] ?? [] as $item) {
            $flow = $item['model'];
            $titles[] = SpineMarkdown::oneLine((string) $flow->title);

            $transitions = array_map(
                fn (array $t) => SpineMarkdown::oneLine($t['from']).' -> '.SpineMarkdown::oneLine($t['to'])
                    .(($t['trigger'] ?? '') !== '' ? ': '.SpineMarkdown::oneLine($t['trigger']) : ''),
                $flow->normalizedTransitions()
            );
            $states[] = SpineMarkdown::record('', (string) $flow->title, [
                'status' => EntityStatus::code($flow->status_id),
                'description' => $flow->description,
            ]).($transitions === [] ? '' : "\ntransitions:\n- ".implode("\n- ", $transitions));
        }

        return SpineMarkdown::document($titles, [
            SpineMarkdown::section('Process flows', $process),
            SpineMarkdown::section('State flows', $states),
        ]);
    }

    protected function dataDictionaries(array $pack): ?string
    {
        $titles = [];
        $dictionaries = [];
        foreach ($pack['data_dictionaries'] ?? [] as $item) {
            $dictionary = $item['model'];
            $titles[] = SpineMarkdown::oneLine((string) $dictionary->title);

            $lines = [SpineMarkdown::record('', (string) $dictionary->title, [
                'status' => EntityStatus::code($dictionary->status_id),
                'description' => $dictionary->description,
            ])];
            foreach ($item['entities'] as $entity) {
                $lines[] = '### '.SpineMarkdown::oneLine($entity['name'].(($entity['meaning'] ?? '') !== '' ? ': '.$entity['meaning'] : ''));
                foreach ($entity['fields'] as $field) {
                    $detail = array_filter([
                        $field['type'] ?? null,
                        ! empty($field['is_pk']) ? 'PK' : null,
                        ! empty($field['references']) ? 'ref '.$field['references'] : null,
                    ]);
                    $lines[] = '- '.SpineMarkdown::oneLine($field['name'])
                        .($detail === [] ? '' : ' ('.SpineMarkdown::oneLine(implode(', ', $detail)).')')
                        .(($field['meaning'] ?? '') !== '' ? ': '.SpineMarkdown::oneLine($field['meaning']) : '');
                }
            }
            $dictionaries[] = implode("\n", $lines);
        }

        return SpineMarkdown::document($titles, [SpineMarkdown::section('Data dictionaries', $dictionaries)]);
    }

    protected function architecture(array $pack): ?string
    {
        $architecture = $pack['architecture'] ?? null;
        if ($architecture === null) {
            return null;
        }

        $lines = [SpineMarkdown::record('', (string) $architecture['model']->title, [
            'status' => EntityStatus::code($architecture['model']->status_id),
            'description' => $architecture['model']->description,
        ])];
        foreach ($architecture['views'] as $view) {
            $lines[] = '### '.SpineMarkdown::oneLine($view['level'].': '.$view['title']);
            $lines[] = SpineMarkdown::fence(trim($view['mermaid']), 'mermaid');
        }

        return SpineMarkdown::document(
            [SpineMarkdown::oneLine((string) $architecture['model']->title)],
            [SpineMarkdown::section('Architecture', [implode("\n\n", $lines)])]
        );
    }
}
