<?php

namespace App\Services;

/**
 * Converts a normalised sequence diagram (see SequenceDiagramNormalizer) into Mermaid
 * sequenceDiagram text. Participants get ids P1..Pn so names with spaces, quotes or non-Latin
 * text are safe. Same data, same text.
 */
class SequenceMermaidGenerator
{
    protected const ARROWS = ['call' => '->>', 'reply' => '-->>', 'async' => '-)'];

    /**
     * @param  list<string>  $participants
     * @param  list<array<string, mixed>>  $messages
     */
    public function generate(array $participants, array $messages): string
    {
        $ids = [];
        $lines = ['sequenceDiagram'];
        foreach (array_values($participants) as $i => $name) {
            $ids[mb_strtolower($name)] = 'P'.($i + 1);
            $lines[] = '    participant P'.($i + 1).' as '.$this->safe($name);
        }

        $depth = 0;
        $pad = function () use (&$depth): string {
            return str_repeat('  ', $depth + 2);
        };

        foreach ($messages as $item) {
            if (isset($item['group'])) {
                $lines[] = rtrim($pad().$item['group']['type'].' '.$this->safe((string) $item['group']['label']));
                $depth++;
            } elseif (array_key_exists('else', $item)) {
                $depth = max(0, $depth - 1);
                $lines[] = rtrim($pad().'else '.$this->safe((string) $item['else']));
                $depth++;
            } elseif (isset($item['end'])) {
                $depth = max(0, $depth - 1);
                $lines[] = $pad().'end';
            } else {
                $from = $ids[mb_strtolower((string) $item['from'])] ?? null;
                $to = $ids[mb_strtolower((string) $item['to'])] ?? null;
                if ($from === null || $to === null) {
                    continue;
                }

                $arrow = self::ARROWS[$item['kind'] ?? 'call'] ?? self::ARROWS['call'];
                $lines[] = $pad().$from.$arrow.$to.': '.$this->safe((string) $item['text']);
                if (($item['note'] ?? '') !== '') {
                    $lines[] = $pad().'Note over '.$to.': '.$this->safe((string) $item['note']);
                }
            }
        }

        return implode("\n", $lines);
    }

    /** One line, with the characters Mermaid reads as syntax written as entity codes. */
    protected function safe(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return strtr($text, ['#' => '#35;', ';' => '#59;', '"' => '#quot;']);
    }
}
