<?php

namespace Tests\Feature;

use App\Models\BusinessRule;
use App\Models\DecisionTable;
use App\Services\EntityRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

/** Decision tables: a rule made exact (docs/superpowers/specs/2026-12-06-glossary-and-decision-tables-design.md). */
class DecisionTableTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSpineProject;

    /** @var array<string, mixed> */
    protected array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->seedSpineProject('Alpha');
        $this->actAsTenantAdmin($this->a['tenant'], $this->a['workspace']);
    }

    /** @return array<string, mixed> */
    protected function input(array $override = []): array
    {
        return array_merge([
            'project_id' => $this->a['project']->id,
            'title' => 'Bid acceptance',
            'description' => 'When a bid is accepted.',
            'hit_policy' => 'unique',
            'status' => 'draft',
            'conditions' => ['Starting bid set?', 'Amount'],
            'outcomes' => ['Result'],
            'rows' => [
                ['when' => ['no', '> 0'], 'then' => ['accept']],
                ['when' => ['yes', '>= starting bid'], 'then' => ['accept']],
                ['when' => ['yes', '< starting bid'], 'then' => ['reject: below starting bid'], 'note' => 'rule #15'],
            ],
        ], $override);
    }

    protected function service(): EntityRecordService
    {
        return app(EntityRecordService::class);
    }

    public function test_a_valid_table_is_saved_and_normalised(): void
    {
        $created = $this->service()->create('DecisionTable', $this->input());

        $table = DecisionTable::query()->findOrFail($created['id']);
        $this->assertSame('unique', $table->hit_policy);
        $normalized = $table->normalized();
        $this->assertSame(['Starting bid set?', 'Amount'], $normalized['conditions']);
        $this->assertCount(3, $normalized['rows']);
        $this->assertSame('rule #15', $normalized['rows'][2]['note']);
        $this->assertSame('', $normalized['rows'][0]['note']);
    }

    public function test_validation_refuses_no_rows_no_condition_no_outcome_blank_or_duplicate_labels_and_an_unknown_hit_policy(): void
    {
        $bad = [
            'rows' => $this->input(['rows' => []]),
            'conditions' => $this->input(['conditions' => []]),
            'outcomes' => $this->input(['outcomes' => []]),
            'blank label' => $this->input(['conditions' => ['A', ' ']]),
            'duplicate label' => $this->input(['conditions' => ['A', 'a']]),
            'hit_policy' => $this->input(['hit_policy' => 'collect']),
        ];

        foreach ($bad as $why => $input) {
            try {
                $this->service()->create('DecisionTable', $input);
                $this->fail('Expected a refusal for: '.$why);
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, DecisionTable::query()->count(), 'nothing half-formed is stored');
    }

    public function test_a_row_with_a_missing_cell_is_padded_not_refused(): void
    {
        $created = $this->service()->create('DecisionTable', $this->input(['rows' => [['when' => ['yes'], 'then' => ['accept']]]]));

        $this->assertSame(['yes', ''], DecisionTable::query()->find($created['id'])->normalized()['rows'][0]['when']);
    }

    public function test_a_table_links_to_a_rule_and_survives_deleting_the_rule(): void
    {
        $rule = BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Bid rules']);
        $created = $this->service()->create('DecisionTable', $this->input(['business_rule_id' => $rule->id]));
        $table = DecisionTable::query()->find($created['id']);

        $this->assertSame($rule->id, $table->businessRule->id);
        $this->assertSame(1, $rule->decisionTables()->count(), 'a rule can carry a table');

        $rule->delete();

        $this->assertNotNull(DecisionTable::query()->find($created['id']));
        $this->assertNull($table->fresh()->businessRule, 'a deleted rule no longer shows on the table');
    }

    public function test_a_rule_can_carry_two_tables(): void
    {
        $rule = BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Bid rules']);
        $this->service()->create('DecisionTable', $this->input(['business_rule_id' => $rule->id, 'title' => 'Accept a bid']));
        $this->service()->create('DecisionTable', $this->input(['business_rule_id' => $rule->id, 'title' => 'Lower a bid']));

        $this->assertSame(2, $rule->decisionTables()->count());
    }

    public function test_markdown_renders_the_table_and_escapes_pipes_and_keeps_arabic_text(): void
    {
        $created = $this->service()->create('DecisionTable', $this->input([
            'conditions' => ['Bidder', 'Amount'],
            'outcomes' => ['Result'],
            'rows' => [
                ['when' => ['مزايد | broker', '-'], 'then' => ['accept'], 'note' => "two\nlines"],
                ['when' => ['dealer', '> 0'], 'then' => ['accept'], 'note' => ''],
            ],
        ]));

        $this->assertSame(
            "| # | Bidder | Amount | => Result | Note |\n"
            ."|---|---|---|---|---|\n"
            ."| 1 | مزايد \\| broker | - | accept | two lines |\n"
            ."| 2 | dealer | > 0 | accept |  |",
            DecisionTable::query()->find($created['id'])->markdown()
        );
    }

    public function test_markdown_has_no_note_column_when_no_row_has_a_note(): void
    {
        $created = $this->service()->create('DecisionTable', $this->input([
            'conditions' => ['A'], 'outcomes' => ['B'], 'rows' => [['when' => ['x'], 'then' => ['y']]],
        ]));

        $this->assertSame("| # | A | => B |\n|---|---|---|\n| 1 | x | y |", DecisionTable::query()->find($created['id'])->markdown());
    }

    public function test_the_pages_render(): void
    {
        $created = $this->service()->create('DecisionTable', $this->input());

        $this->get(route('decision_tables.create', ['project_id' => $this->a['project']->id]))->assertOk()->assertSee('hit_policy', false)->assertSee('data-decision-table-editor', false);
        $this->get(route('decision_tables.edit', $created['id']))->assertOk()->assertSee('Starting bid set?', false);
        $this->get(route('decision_tables.show', $created['id']))->assertOk()->assertSee('reject: below starting bid', false);
    }
}
