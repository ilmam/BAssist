<?php

namespace App\Services;

/**
 * One shape for a stored decision table: condition and outcome labels as lists, rows as lists of
 * cells in the same order. Lenient on purpose (like the data dictionary normaliser): blank rows go,
 * missing cells become empty text, extra cells are cut. Whether the table makes business sense is
 * not judged here.
 */
class DecisionTableNormalizer
{
    /**
     * @return array{conditions: list<string>, outcomes: list<string>, rows: list<array{when: list<string>, then: list<string>, note: string}>}
     */
    public function normalize(mixed $conditions, mixed $outcomes, mixed $rows): array
    {
        $conditions = $this->labels($conditions);
        $outcomes = $this->labels($outcomes);

        $normalized = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $when = $this->cells($row['when'] ?? [], count($conditions));
            $then = $this->cells($row['then'] ?? [], count($outcomes));
            $note = trim((string) ($row['note'] ?? ''));

            if ($note === '' && implode('', $when) === '' && implode('', $then) === '') {
                continue;
            }

            $normalized[] = ['when' => $when, 'then' => $then, 'note' => $note];
        }

        return ['conditions' => $conditions, 'outcomes' => $outcomes, 'rows' => $normalized];
    }

    /** @return list<string> */
    protected function labels(mixed $labels): array
    {
        return array_map(fn ($label): string => trim((string) $label), is_array($labels) ? array_values($labels) : []);
    }

    /** @return list<string> */
    protected function cells(mixed $cells, int $count): array
    {
        $cells = is_array($cells) ? array_values($cells) : [];
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = trim((string) ($cells[$i] ?? ''));
        }

        return $out;
    }
}
