<?php

namespace Tests\Unit;

use App\Services\SequenceDiagramNormalizer;
use PHPUnit\Framework\TestCase;

class SequenceDiagramNormalizerTest extends TestCase
{
    protected function normalizer(): SequenceDiagramNormalizer
    {
        return new SequenceDiagramNormalizer;
    }

    /** @return array{0: list<string>, 1: list<array<string, mixed>>} */
    protected function valid(): array
    {
        return [
            ['Dealer app', 'Gateway'],
            [
                ['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hold funds', 'kind' => 'call', 'note' => ''],
                ['from' => 'Gateway', 'to' => 'Dealer app', 'text' => 'Held', 'kind' => 'reply', 'note' => ''],
            ],
        ];
    }

    public function test_it_trims_drops_blank_items_and_defaults_the_kind(): void
    {
        $result = $this->normalizer()->normalize(
            ['  Dealer app ', 'Gateway'],
            [
                ['from' => ' Dealer app', 'to' => 'Gateway ', 'text' => '  Hold funds ', 'note' => ' n '],
                ['from' => '', 'to' => '', 'text' => '', 'note' => ''],
                'not an item',
                ['from' => 'Gateway', 'to' => 'Dealer app', 'text' => 'Held', 'kind' => 'nonsense'],
            ]
        );

        $this->assertSame(['Dealer app', 'Gateway'], $result['participants']);
        $this->assertCount(2, $result['messages']);
        $this->assertSame(['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hold funds', 'kind' => 'call', 'note' => 'n'], $result['messages'][0]);
        $this->assertSame('call', $result['messages'][1]['kind']);
    }

    public function test_it_stores_participant_names_with_the_participants_spelling(): void
    {
        $result = $this->normalizer()->normalize(
            ['Dealer app', 'Gateway'],
            [['from' => 'dealer APP', 'to' => 'gateway', 'text' => 'Hi']]
        );

        $this->assertSame('Dealer app', $result['messages'][0]['from']);
        $this->assertSame('Gateway', $result['messages'][0]['to']);
    }

    public function test_it_keeps_group_markers_in_order(): void
    {
        [$participants, $messages] = $this->valid();
        $result = $this->normalizer()->normalize($participants, [
            ['group' => ['type' => 'ALT', 'label' => ' funds ok ']],
            $messages[0],
            ['else' => ' no funds '],
            $messages[1],
            ['end' => true],
        ]);

        $this->assertSame(['group' => ['type' => 'alt', 'label' => 'funds ok']], $result['messages'][0]);
        $this->assertSame(['else' => 'no funds'], $result['messages'][2]);
        $this->assertSame(['end' => true], $result['messages'][4]);
    }

    public function test_problems_refuses_fewer_than_two_participants_blank_or_repeated_names(): void
    {
        $n = $this->normalizer();
        [, $messages] = $this->valid();

        $this->assertNotEmpty($n->problems($n->normalize(['Only one'], [])));
        $this->assertStringContainsString('no name', implode(' ', $n->problems($n->normalize(['A', ' '], $messages))));
        $this->assertStringContainsString('more than once', implode(' ', $n->problems($n->normalize(['Gateway', 'gateway'], []))));
    }

    public function test_problems_refuses_unknown_participants_and_no_messages(): void
    {
        $n = $this->normalizer();

        $text = implode(' ', $n->problems($n->normalize(['A', 'B'], [['from' => 'A', 'to' => 'Ghost', 'text' => 'Hi']])));
        $this->assertStringContainsString('Message 1', $text);
        $this->assertStringContainsString('Ghost', $text);

        $this->assertStringContainsString('at least one message', implode(' ', $n->problems($n->normalize(['A', 'B'], []))));
        $this->assertStringContainsString('no text', implode(' ', $n->problems($n->normalize(['A', 'B'], [['from' => 'A', 'to' => 'B', 'text' => ' ', 'note' => 'x']]))));
    }

    public function test_problems_refuses_open_nested_empty_group_and_stray_else(): void
    {
        $n = $this->normalizer();
        [$participants, $messages] = $this->valid();
        $check = fn (array $items): string => implode(' ', $n->problems($n->normalize($participants, $items)));

        $this->assertStringContainsString('left open', $check([['group' => ['type' => 'opt', 'label' => 'x']], $messages[0]]));
        $this->assertStringContainsString('nested', $check([['group' => ['type' => 'opt', 'label' => 'x']], ['group' => ['type' => 'loop', 'label' => 'y']], $messages[0], ['end' => true], ['end' => true]]));
        $this->assertStringContainsString('no messages', $check([['group' => ['type' => 'opt', 'label' => 'x']], ['end' => true], $messages[0]]));
        $this->assertStringContainsString('else', $check([$messages[0], ['else' => 'x']]));
        $this->assertStringContainsString('else', $check([['group' => ['type' => 'opt', 'label' => 'x']], $messages[0], ['else' => 'y'], $messages[1], ['end' => true]]));
        $this->assertStringContainsString('without an open group', $check([$messages[0], ['end' => true]]));
        $this->assertStringContainsString('alt, opt or loop', $check([['group' => ['type' => 'par', 'label' => 'x']], $messages[0], ['end' => true]]));
    }

    public function test_a_valid_diagram_has_no_problems(): void
    {
        $n = $this->normalizer();
        [$participants, $messages] = $this->valid();

        $this->assertSame([], $n->problems($n->normalize($participants, $messages)));
        $this->assertSame([], $n->problems($n->normalize($participants, [
            ['group' => ['type' => 'alt', 'label' => 'funds ok']], $messages[0], ['else' => 'no funds'], $messages[1], ['end' => true],
        ])));
    }
}
