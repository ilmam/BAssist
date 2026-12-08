<?php

namespace Tests\Feature;

use App\Services\EntityRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

/** The printable export pack carries the glossary, the sequence diagrams and the decision tables. */
class ProjectExportNewEntitiesTest extends TestCase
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

    public function test_the_export_pack_prints_glossary_sequence_diagrams_and_decision_tables(): void
    {
        $project = $this->a['project'];
        $service = app(EntityRecordService::class);

        $service->create('GlossaryTerm', [
            'project_id' => $project->id,
            'term' => 'Patch',
            'definition' => 'A batch of vehicles auctioned in one sitting.',
            'aliases' => 'Auction sitting',
            'avoid' => 'Session',
            'status' => 'draft',
        ]);
        $service->create('SequenceDiagram', [
            'project_id' => $project->id,
            'title' => 'Hold funds on bid',
            'participants' => ['Dealer app', 'Gateway'],
            'messages' => [
                ['group' => ['type' => 'opt', 'label' => 'Card on file']],
                ['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hold the funds', 'kind' => 'call', 'note' => 'Once per bid'],
                ['end' => true],
            ],
        ]);
        $service->create('DecisionTable', [
            'project_id' => $project->id,
            'title' => 'Buy Now offered',
            'hit_policy' => 'unique',
            'conditions' => ['Customer price set'],
            'outcomes' => ['Show Buy Now'],
            'rows' => [['when' => ['Yes'], 'then' => ['Offered'], 'note' => 'While below the price']],
            'status' => 'draft',
        ]);

        $page = $this->get(route('projects.export', $project))->assertOk()
            // Listed in the table of contents and headed in the body.
            ->assertSee('href="#section-glossary"', false)
            ->assertSee('<h2 id="section-glossary"', false)
            ->assertSee('A batch of vehicles auctioned in one sitting.')
            ->assertSee('Auction sitting')
            ->assertSee('href="#section-sequence-diagrams"', false)
            ->assertSee('<h2 id="section-sequence-diagrams"', false)
            ->assertSee('Hold funds on bid')
            ->assertSee('href="#section-decision-tables"', false)
            ->assertSee('<h2 id="section-decision-tables"', false)
            ->assertSee('Buy Now offered')
            ->assertSee('Customer price set')
            ->assertSee('While below the price');

        // The diagram travels as encoded Mermaid and is drawn in the browser before printing.
        preg_match('/data-export-diagram\s+data-mermaid="([^"]+)"/', $page->getContent(), $found);
        $mermaid = base64_decode($found[1] ?? '');
        $this->assertStringContainsString('Hold the funds', $mermaid);
        $this->assertStringContainsString('Once per bid', $mermaid);
    }

    public function test_the_export_pack_has_no_empty_sections_for_them(): void
    {
        $this->get(route('projects.export', $this->a['project']))->assertOk()
            ->assertDontSee('section-glossary', false)
            ->assertDontSee('section-sequence-diagrams', false)
            ->assertDontSee('section-decision-tables', false);
    }
}
