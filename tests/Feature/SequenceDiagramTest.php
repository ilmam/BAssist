<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\SequenceDiagram;
use App\Services\EntityRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

class SequenceDiagramTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSpineProject;

    /** @var array<string, mixed> */
    protected array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->a = $this->seedSpineProject('Alpha');
        $this->actAsTenantAdmin($this->a['tenant'], $this->a['workspace']);
    }

    /** @return array<string, mixed> */
    protected function input(array $override = []): array
    {
        return array_merge([
            'project_id' => $this->a['project']->id,
            'title' => 'Hold funds on bid',
            'participants' => ['Dealer app', 'Gateway'],
            'messages' => [
                ['from' => 'dealer app', 'to' => 'Gateway', 'text' => 'Hold funds', 'kind' => 'call', 'note' => ''],
                ['from' => 'Gateway', 'to' => 'Dealer app', 'text' => 'Held', 'kind' => 'reply', 'note' => ''],
            ],
        ], $override);
    }

    protected function service(): EntityRecordService
    {
        return app(EntityRecordService::class);
    }

    public function test_a_valid_diagram_is_saved_and_normalised(): void
    {
        $created = $this->service()->create('SequenceDiagram', $this->input());

        $diagram = SequenceDiagram::query()->findOrFail($created['id']);
        $this->assertSame(['Dealer app', 'Gateway'], $diagram->participants);
        $this->assertSame('Dealer app', $diagram->messages[0]['from'], 'stored with the listed spelling');
    }

    public function test_validation_refuses_unknown_participant_one_participant_no_messages_open_group(): void
    {
        $bad = [
            'unknown participant' => ['messages' => [['from' => 'Dealer app', 'to' => 'Ghost', 'text' => 'Hi']]],
            'one participant' => ['participants' => ['Dealer app']],
            'no messages' => ['messages' => []],
            'open group' => ['messages' => [['group' => ['type' => 'opt', 'label' => 'x']], ['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hi']]],
            'repeated name' => ['participants' => ['Gateway', 'gateway']],
        ];

        foreach ($bad as $label => $override) {
            try {
                $this->service()->create('SequenceDiagram', $this->input(['title' => $label] + $override));
                $this->fail('a diagram was saved with: '.$label);
            } catch (ValidationException) {
                $this->assertSame(0, SequenceDiagram::query()->where('title', $label)->count(), $label);
            }
        }
    }

    public function test_a_diagram_survives_deleting_its_feature(): void
    {
        $created = $this->service()->create('SequenceDiagram', $this->input(['feature_id' => $this->a['feature']->id]));

        Feature::query()->findOrFail($this->a['feature']->id)->forceDelete();

        $this->assertNull(SequenceDiagram::query()->findOrFail($created['id'])->feature_id);
    }

    public function test_a_feature_can_have_two_diagrams(): void
    {
        $this->service()->create('SequenceDiagram', $this->input(['feature_id' => $this->a['feature']->id, 'title' => 'One']));
        $this->service()->create('SequenceDiagram', $this->input(['feature_id' => $this->a['feature']->id, 'title' => 'Two']));

        $this->assertSame(2, $this->a['feature']->fresh()->sequenceDiagrams()->count());
    }

    public function test_mermaid_comes_from_the_stored_data(): void
    {
        $created = $this->service()->create('SequenceDiagram', $this->input());

        $mermaid = SequenceDiagram::query()->findOrFail($created['id'])->mermaid();

        $this->assertStringStartsWith('sequenceDiagram', $mermaid);
        $this->assertStringContainsString('P1->>P2: Hold funds', $mermaid);
        $this->assertStringContainsString('P2-->>P1: Held', $mermaid);
    }

    public function test_the_pages_render(): void
    {
        $created = $this->service()->create('SequenceDiagram', $this->input());

        $this->get(route('sequence_diagrams.create', ['project_id' => $this->a['project']->id]))->assertOk()->assertSee('data-sequence-editor', false);
        $this->get(route('sequence_diagrams.edit', $created['id']))->assertOk()->assertSee('Dealer app', false);
        $this->get(route('sequence_diagrams.show', $created['id']))->assertOk()->assertSee('data-sequence-diagram', false)->assertSee('Hold funds', false);
    }

    public function test_the_design_folder_lists_sequence_diagrams(): void
    {
        $folders = collect(config('navigation.hierarchy.project_folders'))->keyBy('key');
        $keys = array_map(fn ($child) => $child['entity'] ?? $child['route'] ?? null, $folders['design']['children']);

        $this->assertSame('SequenceDiagram', end($keys));
    }

    public function test_the_export_pack_carries_sequence_diagrams_sorted_by_title(): void
    {
        $this->service()->create('SequenceDiagram', $this->input(['title' => 'beta']));
        $this->service()->create('SequenceDiagram', $this->input(['title' => 'Alpha']));

        $pack = app(\App\Services\ProjectExportService::class)->build($this->a['project']->fresh());

        $this->assertSame(['Alpha', 'beta'], array_map(fn (array $item) => $item['model']->title, $pack['sequence_diagrams']));
        $this->assertStringStartsWith('sequenceDiagram', $pack['sequence_diagrams'][0]['mermaid']);
    }
}
