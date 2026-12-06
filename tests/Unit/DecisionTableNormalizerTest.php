<?php

namespace Tests\Unit;

use App\Services\DecisionTableNormalizer;
use PHPUnit\Framework\TestCase;

class DecisionTableNormalizerTest extends TestCase
{
    public function test_it_drops_blank_rows_and_pads_missing_cells(): void
    {
        $result = (new DecisionTableNormalizer)->normalize(
            ['Starting bid set?', 'Existing bids?'],
            ['Outcome'],
            [
                ['when' => ['yes'], 'then' => []],
                ['when' => ['', ''], 'then' => [''], 'note' => ''],
                ['when' => ['no', 'no', 'extra'], 'then' => ['accept', 'ignored'], 'note' => ' first bid '],
            ]
        );

        $this->assertSame(['Starting bid set?', 'Existing bids?'], $result['conditions']);
        $this->assertSame([
            ['when' => ['yes', ''], 'then' => [''], 'note' => ''],
            ['when' => ['no', 'no'], 'then' => ['accept'], 'note' => 'first bid'],
        ], $result['rows'], 'blank rows go, short rows are padded, long rows are cut to the column count');
    }

    public function test_it_keeps_order_trims_text_and_turns_non_arrays_into_empty_lists(): void
    {
        $result = (new DecisionTableNormalizer)->normalize(['  B ', 'A'], ['  Out  '], 'not an array');

        $this->assertSame(['B', 'A'], $result['conditions']);
        $this->assertSame(['Out'], $result['outcomes']);
        $this->assertSame([], $result['rows']);
    }
}
