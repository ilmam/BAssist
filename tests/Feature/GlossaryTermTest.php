<?php

namespace Tests\Feature;

use App\Models\GlossaryTerm;
use App\Models\Project;
use App\Services\EntityRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

/** The glossary: one agreed name per concept (docs/superpowers/specs/2026-12-06-glossary-and-decision-tables-design.md). */
class GlossaryTermTest extends TestCase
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

    protected function service(): EntityRecordService
    {
        return app(EntityRecordService::class);
    }

    public function test_a_term_is_created_listed_and_updated_through_the_entity_service(): void
    {
        $created = $this->service()->create('GlossaryTerm', [
            'project_id' => $this->a['project']->id,
            'term' => 'Patch',
            'definition' => 'A batch of vehicles auctioned together.',
            'aliases' => 'batch, session',
            'avoid' => 'sitting',
            'status' => 'active',
        ]);

        $term = GlossaryTerm::query()->findOrFail($created['id']);
        $this->assertSame('active', $term->status);

        $list = $this->service()->list('GlossaryTerm', ['project_id' => $this->a['project']->id]);
        $this->assertSame(1, $list['total']);
        $this->assertSame('Patch', $list['records'][0]['term']);

        $this->service()->update('GlossaryTerm', $term->id, ['definition' => 'Vehicles scheduled together.']);
        $this->assertSame('Vehicles scheduled together.', $term->fresh()->definition);
        $this->assertSame('Patch', $term->fresh()->term, 'a partial update keeps the other fields');
    }

    public function test_the_same_term_is_refused_twice_in_a_project_but_allowed_in_another(): void
    {
        $this->service()->create('GlossaryTerm', ['project_id' => $this->a['project']->id, 'term' => 'Patch', 'definition' => 'One.', 'status' => 'draft']);

        try {
            $this->service()->create('GlossaryTerm', ['project_id' => $this->a['project']->id, 'term' => 'patch', 'definition' => 'Two.', 'status' => 'draft']);
            $this->fail('A second "patch" in the same project must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('term', $e->errors());
        }

        $other = Project::query()->create(['workspace_id' => $this->a['workspace']->id, 'name' => 'Bravo', 'code' => 'BRA']);
        $created = $this->service()->create('GlossaryTerm', ['project_id' => $other->id, 'term' => 'Patch', 'definition' => 'Three.', 'status' => 'draft']);
        $this->assertNotNull($created['id']);
    }

    public function test_editing_a_term_does_not_trip_the_uniqueness_rule_on_itself(): void
    {
        $created = $this->service()->create('GlossaryTerm', ['project_id' => $this->a['project']->id, 'term' => 'Patch', 'definition' => 'One.', 'status' => 'draft']);

        $this->service()->update('GlossaryTerm', $created['id'], ['definition' => 'Edited.']);

        $this->assertSame('Edited.', GlossaryTerm::query()->find($created['id'])->definition);
    }

    public function test_a_term_created_without_a_status_is_a_draft(): void
    {
        $term = GlossaryTerm::query()->create(['project_id' => $this->a['project']->id, 'term' => 'Lot', 'definition' => 'One vehicle on offer.']);

        $this->assertSame('draft', $term->fresh()->status);
    }

    public function test_describe_entity_lists_the_glossary_fields(): void
    {
        $names = array_column($this->service()->describe('GlossaryTerm')['fields'], 'name');

        foreach (['project_id', 'term', 'definition', 'aliases', 'avoid', 'status'] as $field) {
            $this->assertContains($field, $names);
        }
    }

    public function test_the_navigation_has_a_glossary_leaf_after_stakeholder_in_requirements_modeling(): void
    {
        $folder = collect(config('navigation.hierarchy.project_folders'))->firstWhere('key', 'radd');
        $entities = collect($folder['children'])->pluck('entity')->filter()->values()->all();

        $this->assertSame(array_search('Stakeholder', $entities) + 1, array_search('GlossaryTerm', $entities));
    }
}
