<?php

namespace App\Services;

/**
 * One shape for a stored sequence diagram: participants as a list of names, messages as an ordered
 * list that mixes messages ({from, to, text, kind, note}) and group markers
 * ({group: {type, label}}, {else: label}, {end: true}). normalize() is lenient (trims, drops blank
 * items, defaults the kind, spells participant names as listed); problems() is strict about what
 * would draw a broken diagram. Whether the sequence makes business sense is not judged here.
 */
class SequenceDiagramNormalizer
{
    public const KINDS = ['call', 'reply', 'async'];

    public const GROUP_TYPES = ['alt', 'opt', 'loop'];

    /**
     * @return array{participants: list<string>, messages: list<array<string, mixed>>}
     */
    public function normalize(mixed $participants, mixed $messages): array
    {
        $participants = array_map(
            fn ($name): string => trim((string) $name),
            is_array($participants) ? array_values($participants) : []
        );

        $spelling = [];
        foreach ($participants as $name) {
            $spelling[mb_strtolower($name)] ??= $name;
        }
        $spell = fn (string $name): string => $spelling[mb_strtolower($name)] ?? $name;

        $normalized = [];
        foreach (is_array($messages) ? $messages : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (isset($item['group']) && is_array($item['group'])) {
                $normalized[] = ['group' => [
                    'type' => mb_strtolower(trim((string) ($item['group']['type'] ?? ''))),
                    'label' => trim((string) ($item['group']['label'] ?? '')),
                ]];
            } elseif (array_key_exists('else', $item)) {
                $normalized[] = ['else' => trim((string) $item['else'])];
            } elseif (! empty($item['end'])) {
                $normalized[] = ['end' => true];
            } else {
                $from = trim((string) ($item['from'] ?? ''));
                $to = trim((string) ($item['to'] ?? ''));
                $text = trim((string) ($item['text'] ?? ''));
                $note = trim((string) ($item['note'] ?? ''));
                if ($from === '' && $to === '' && $text === '' && $note === '') {
                    continue;
                }

                $kind = mb_strtolower(trim((string) ($item['kind'] ?? '')));
                $normalized[] = [
                    'from' => $spell($from),
                    'to' => $spell($to),
                    'text' => $text,
                    'kind' => in_array($kind, self::KINDS, true) ? $kind : 'call',
                    'note' => $note,
                ];
            }
        }

        return ['participants' => $participants, 'messages' => $normalized];
    }

    /**
     * What would make the diagram draw wrongly, as sentences. Empty when the diagram is valid.
     *
     * @param  array{participants: list<string>, messages: list<array<string, mixed>>}  $normalized
     * @return list<string>
     */
    public function problems(array $normalized): array
    {
        $problems = [];
        $participants = $normalized['participants'];

        if (count($participants) < 2) {
            $problems[] = 'A sequence diagram needs at least two participants.';
        }
        $seen = [];
        foreach ($participants as $i => $name) {
            if ($name === '') {
                $problems[] = 'Participant '.($i + 1).' has no name.';
            } elseif (isset($seen[mb_strtolower($name)])) {
                $problems[] = 'Participant "'.$name.'" appears more than once.';
            }
            $seen[mb_strtolower($name)] = true;
        }

        $known = array_map('mb_strtolower', array_filter($participants, fn ($name) => $name !== ''));
        $count = 0;
        $open = null;
        $inBranch = 0;
        $seenElse = false;

        foreach ($normalized['messages'] as $item) {
            if (isset($item['group'])) {
                if ($open !== null) {
                    $problems[] = 'Groups cannot be nested (after message '.$count.').';
                    continue;
                }
                if (! in_array($item['group']['type'], self::GROUP_TYPES, true)) {
                    $problems[] = 'A group type must be alt, opt or loop.';
                }
                $open = $item['group']['type'];
                $inBranch = 0;
                $seenElse = false;
            } elseif (array_key_exists('else', $item)) {
                if ($open !== 'alt') {
                    $problems[] = 'An else belongs inside an alt group (after message '.$count.').';
                } elseif ($seenElse) {
                    $problems[] = 'An alt group can have only one else.';
                } else {
                    $seenElse = true;
                    if ($inBranch === 0) {
                        $problems[] = 'A group has no messages before its else.';
                    }
                    $inBranch = 0;
                }
            } elseif (isset($item['end'])) {
                if ($open === null) {
                    $problems[] = 'A group is closed without an open group (after message '.$count.').';
                } else {
                    if ($inBranch === 0) {
                        $problems[] = 'A group has no messages.';
                    }
                    $open = null;
                }
            } else {
                $count++;
                $inBranch++;
                foreach (['from', 'to'] as $side) {
                    if (! in_array(mb_strtolower((string) $item[$side]), $known, true)) {
                        $problems[] = 'Message '.$count.': "'.$item[$side].'" is not one of the participants.';
                    }
                }
                if ($item['text'] === '') {
                    $problems[] = 'Message '.$count.' has no text.';
                }
            }
        }

        if ($open !== null) {
            $problems[] = 'A group is left open: close it with an end.';
        }
        if ($count === 0) {
            $problems[] = 'Add at least one message.';
        }

        return $problems;
    }
}
