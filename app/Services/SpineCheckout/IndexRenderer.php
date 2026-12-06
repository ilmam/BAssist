<?php

namespace App\Services\SpineCheckout;

use App\Support\EntityStatus;

/**
 * index.md, the router: read it first, then only the files it points to. It says how to read
 * the checkout, shows the readiness gaps, and lists every live record with the file that holds it.
 * Holds no time, and none of the comment-driven readiness items (open-items.md has those), so it
 * only changes when records change.
 */
final class IndexRenderer
{
    /**
     * @param  array<string, mixed>  $pack
     * @param  array<string, string>  $files  every other file of the checkout, by path
     */
    public function render(array $pack, array $files): string
    {
        $has = fn (string $path): bool => array_key_exists($path, $files);
        $hasFeatures = collect(array_keys($files))->contains(fn (string $path) => str_starts_with($path, 'features/'));

        $guide = ['- This folder is a read-only snapshot of the requirements in BAssist. Change them in BAssist, then run /spine-checkout.'];
        if ($hasFeatures) {
            $guide[] = '- To build or change a feature, read features/FE-<n>.md: its chain, requirements, acceptance criteria and Gherkin are in that one file.';
        }
        if ($has('requirements.md')) {
            $guide[] = '- requirements.md holds the requirements no feature file carries.';
        }
        if ($has('guardrails.md')) {
            $guide[] = '- guardrails.md holds scope, business rules, constraints, assumptions and risks. They apply to every feature: read it once per session.';
        }
        if ($has('glossary.md')) {
            $guide[] = '- glossary.md holds the agreed name of each concept, the other names people use and the names to avoid. Use these words in code, tests and messages.';
        }
        if ($has('decision-tables.md')) {
            $guide[] = '- decision-tables.md holds rules made exact as tables: one row per case. Implement and test every row.';
        }
        if ($has('design/sequences.md')) {
            $guide[] = '- design/sequences.md holds the order of calls between systems. Follow it for integrations and messages.';
        }
        if ($has('need-chain.md')) {
            $guide[] = '- need-chain.md holds the lineage: business need -> objective -> stakeholder need, with stakeholders and RACI.';
        }
        $design = array_values(array_filter(array_keys($files), fn (string $path) => str_starts_with($path, 'design/')));
        if ($design !== []) {
            $guide[] = '- UI and process design: '.implode(', ', $design).'.';
        }
        // Always said, whether or not the file exists today: the index must not change when the first comment arrives.
        $guide[] = '- open-items.md, when present, lists the unsettled comment threads and open assumptions. Check comments live over MCP before a build decision.';
        if ($has('retired.md')) {
            $guide[] = '- retired.md lists deprecated records. Never build, test or document from them.';
        }

        // total_gaps also counts comment-driven gaps, which change daily; the total here counts only what is listed.
        $gaps = collect($pack['readiness']['items'] ?? [])
            ->filter(fn (array $item) => ($item['count'] ?? 0) > 0 && ! str_starts_with((string) $item['key'], 'comments_'))
            ->values();
        $readiness = ['gaps: '.$gaps->sum('count')];
        foreach ($gaps as $item) {
            $readiness[] = '- '.SpineMarkdown::oneLine((string) $item['label']).': '.$item['count'].' ('.$item['severity'].')';
        }

        $featureFileOfNeed = [];
        foreach ($pack['features'] as $item) {
            $featureFileOfNeed[$item['model']->stakeholder_need_id] ??= 'features/'.$item['model']->code.'.md';
        }
        $requirementFile = fn ($requirement) => $featureFileOfNeed[$requirement->stakeholder_need_id] ?? 'requirements.md';

        $records = array_filter([
            $this->group('Business needs', $pack['needs'], 'need-chain.md'),
            $this->group('Business objectives', $pack['objectives'], 'need-chain.md'),
            $this->group('Stakeholder needs', collect($pack['stakeholder_needs'])->reject->isDeprecated(), 'need-chain.md'),
            $this->group('Features', collect($pack['features'])->pluck('model'), fn ($feature) => 'features/'.$feature->code.'.md'),
            $this->group('Functional requirements', $pack['functional_requirements'], $requirementFile),
            $this->group('Non-functional requirements', $pack['non_functional_requirements'], $requirementFile),
            $this->group('Scope', $pack['scope_items'], 'guardrails.md'),
            $this->group('Business rules', $pack['business_rules'], 'guardrails.md'),
            $this->group('Glossary', $pack['glossary'] ?? [], 'glossary.md', statusText: true),
            $this->group('Decision tables', $pack['decision_tables'] ?? [], 'decision-tables.md', statusText: true),
            $this->group('Constraints', $pack['constraints'], 'guardrails.md'),
            $this->group('Assumptions', $pack['assumptions'], 'guardrails.md'),
            $this->group('Risks', $pack['risks'], 'guardrails.md'),
            $this->group('Screens', collect($pack['screens'] ?? [])->map(fn (array $item) => $item['model']->setAttribute('code', 'S'.$item['number'])), 'design/screens.md'),
            $this->group('Process flows', collect($pack['swimlane_flows'] ?? [])->pluck('model'), 'design/flows.md'),
            $this->group('State flows', collect($pack['state_flows'] ?? [])->pluck('model'), 'design/flows.md'),
            $this->group('Sequence diagrams', collect($pack['sequence_diagrams'] ?? [])->pluck('model'), 'design/sequences.md'),
            $this->group('Data dictionaries', collect($pack['data_dictionaries'] ?? [])->pluck('model'), 'design/data-dictionary.md'),
        ]);

        return SpineMarkdown::header([])."\n\n"
            ."# How to read this checkout\n\n".implode("\n", $guide)."\n\n"
            ."# Readiness\n\n".implode("\n", $readiness)."\n\n"
            ."# Records\n\nFormat: code | title | status | file\n\n".implode("\n\n", $records)."\n";
    }

    /**
     * @param  iterable<object>  $records
     * @param  string|callable  $file
     */
    protected function group(string $title, iterable $records, string|callable $file, bool $statusText = false): string
    {
        $lines = [];
        foreach ($records as $record) {
            $code = $record->getAttribute('code');
            $name = SpineMarkdown::oneLine((string) ($record->getAttribute('title') ?? $record->getAttribute('name') ?? $record->getAttribute('term')));
            $status = $statusText
                ? (string) $record->getAttribute('status')
                : ($record->getAttribute('status_id') === null ? null : EntityStatus::code((int) $record->getAttribute('status_id')));

            $lines[] = '- '.implode(' | ', [
                $code ?: '#'.$record->getKey(),
                str_replace('|', '/', $name),
                $status ?: '-',
                is_callable($file) ? $file($record) : $file,
            ]);
        }

        return $lines === [] ? '' : '## '.$title."\n".implode("\n", $lines);
    }
}
