<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;

/**
 * decision-tables.md: each decision table as a Markdown table under its hit policy and the rule it
 * makes exact. Row notes follow the table, one line each, so the table itself stays narrow.
 */
final class DecisionTablesRenderer implements SpineFileRenderer
{
    public function render(array $pack, Project $project): array
    {
        $records = [];
        foreach ($pack['decision_tables'] ?? [] as $table) {
            $rule = $table->businessRule;

            $lines = [SpineMarkdown::record(SpineMarkdown::ref(null, (int) $table->id, (string) $table->title), '', [
                'status' => $table->status,
                'hit policy' => $table->hit_policy,
                'rule' => $rule === null ? null : SpineMarkdown::ref(null, (int) $rule->id, (string) $rule->title),
                'description' => $table->description,
            ])];
            $lines[] = '';
            $lines[] = $table->markdown();

            foreach ($table->normalized()['rows'] as $number => $row) {
                if ($row['note'] !== '') {
                    $lines[] = '';
                    $lines[] = 'Row '.($number + 1).': '.SpineMarkdown::oneLine($row['note']);
                }
            }

            $records[] = implode("\n", $lines);
        }

        $document = SpineMarkdown::document([], [SpineMarkdown::section('Decision tables', $records)]);

        return $document === null ? [] : ['decision-tables.md' => $document];
    }
}
