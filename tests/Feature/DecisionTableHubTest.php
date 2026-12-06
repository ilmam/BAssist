<?php

namespace Tests\Feature;

use App\Models\DecisionTable;
use App\Models\GlossaryTerm;
use App\Services\ProjectExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

class DecisionTableHubTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSpineProject;

    protected function table(array $a, string $title): DecisionTable
    {
        return DecisionTable::query()->create([
            'project_id' => $a['project']->id,
            'title' => $title,
            'conditions' => ['A'],
            'outcomes' => ['B'],
            'rows' => [['when' => ['x'], 'then' => ['y'], 'note' => '']],
        ]);
    }

    public function test_rules_hub_lists_decision_tables_for_a_user_who_can_view_them(): void
    {
        $a = $this->seedSpineProject('Hub');
        $this->actAsTenantAdmin($a['tenant'], $a['workspace']);
        $this->table($a, 'Bid acceptance table');

        $this->get(route('guardrails.index', ['project_id' => $a['project']->id]))
            ->assertOk()
            ->assertSee('Decision Tables')
            ->assertSee('decision_tables', false);
    }

    public function test_the_export_pack_carries_glossary_and_decision_tables(): void
    {
        $a = $this->seedSpineProject('Pack');
        $this->actAsTenantAdmin($a['tenant'], $a['workspace']);
        GlossaryTerm::query()->create(['project_id' => $a['project']->id, 'term' => 'zebra', 'definition' => 'd', 'status' => 'active']);
        GlossaryTerm::query()->create(['project_id' => $a['project']->id, 'term' => 'Apple', 'definition' => 'd', 'status' => 'retired']);
        $this->table($a, 'Beta');
        $this->table($a, 'alpha');

        $pack = app(ProjectExportService::class)->build($a['project']);

        $this->assertSame(['Apple', 'zebra'], $pack['glossary']->pluck('term')->all());
        $this->assertSame(['alpha', 'Beta'], $pack['decision_tables']->pluck('title')->all());
    }
}
