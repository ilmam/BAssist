<?php

namespace Tests\Unit;

use App\Services\SequenceMermaidGenerator;
use PHPUnit\Framework\TestCase;

class SequenceMermaidGeneratorTest extends TestCase
{
    protected function generate(array $participants, array $messages): string
    {
        return (new SequenceMermaidGenerator)->generate($participants, $messages);
    }

    public function test_it_declares_participants_with_safe_ids_then_messages_in_order(): void
    {
        $text = $this->generate(
            ['Dealer app', 'Payment "gateway"', 'خدمة'],
            [
                ['from' => 'Dealer app', 'to' => 'Payment "gateway"', 'text' => 'Hold funds', 'kind' => 'call', 'note' => ''],
                ['from' => 'Payment "gateway"', 'to' => 'Dealer app', 'text' => 'Held', 'kind' => 'reply', 'note' => ''],
                ['from' => 'Dealer app', 'to' => 'خدمة', 'text' => 'Notify', 'kind' => 'async', 'note' => ''],
            ]
        );

        $lines = array_map('trim', explode("\n", $text));
        $this->assertSame('sequenceDiagram', $lines[0]);
        $this->assertSame('participant P1 as Dealer app', $lines[1]);
        $this->assertSame('participant P2 as Payment #quot;gateway#quot;', $lines[2]);
        $this->assertSame('participant P3 as خدمة', $lines[3]);
        $this->assertSame(['P1->>P2: Hold funds', 'P2-->>P1: Held', 'P1-)P3: Notify'], array_slice($lines, 4));
    }

    public function test_a_note_goes_over_the_receiver(): void
    {
        $text = $this->generate(['A', 'B'], [['from' => 'A', 'to' => 'B', 'text' => 'Hi', 'kind' => 'call', 'note' => 'Only if open']]);

        $this->assertStringContainsString("    A->>B", str_replace(['P1', 'P2'], ['A', 'B'], $text));
        $this->assertStringContainsString('Note over P2: Only if open', $text);
    }

    public function test_groups_render_alt_else_end_opt_and_loop(): void
    {
        $m = fn (string $t) => ['from' => 'A', 'to' => 'B', 'text' => $t, 'kind' => 'call', 'note' => ''];
        $text = $this->generate(['A', 'B'], [
            ['group' => ['type' => 'alt', 'label' => 'funds ok']], $m('one'),
            ['else' => 'no funds'], $m('two'), ['end' => true],
            ['group' => ['type' => 'opt', 'label' => 'later']], $m('three'), ['end' => true],
            ['group' => ['type' => 'loop', 'label' => 'each lot']], $m('four'), ['end' => true],
        ]);

        $lines = array_map('rtrim', explode("\n", $text));
        $expected = ['    alt funds ok', '      P1->>P2: one', '    else no funds', '      P1->>P2: two', '    end', '    opt later', '      P1->>P2: three', '    end', '    loop each lot', '      P1->>P2: four', '    end'];
        $this->assertSame($expected, array_slice($lines, 3));
    }

    public function test_text_is_made_single_line_and_safe(): void
    {
        $text = $this->generate(['A', 'B'], [['from' => 'A', 'to' => 'B', 'text' => "Line one\nline two; #3", 'kind' => 'call', 'note' => '']]);

        $this->assertStringContainsString('P1->>P2: Line one line two#59; #35;3', $text);
    }

    public function test_output_is_deterministic(): void
    {
        $args = [['A', 'B'], [['from' => 'A', 'to' => 'B', 'text' => 'Hi', 'kind' => 'call', 'note' => '']]];

        $this->assertSame($this->generate(...$args), $this->generate(...$args));
    }
}
