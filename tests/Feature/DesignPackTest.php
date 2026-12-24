<?php

namespace Tests\Feature;

use App\Models\Journey;
use App\Models\JourneyStep;
use App\Models\Screen;
use App\Models\SequenceDiagram;
use App\Support\EntityStatus;
use Database\Seeders\StatusPrioritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

/**
 * The Design pack: screen flows, screens and sequence diagrams, and nothing else.
 */
class DesignPackTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSpineProject;

    /** @var array<string, mixed> */
    protected array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(StatusPrioritySeeder::class);
        EntityStatus::forgetCache();

        $this->a = $this->seedSpineProject('Alpha');
        $this->actAsTenantAdmin($this->a['tenant'], $this->a['workspace']);
    }

    protected function open()
    {
        return $this->get(route('projects.babok.show', [$this->a['project'], 'design-pack']))->assertOk();
    }

    protected function sequence(string $title): SequenceDiagram
    {
        return SequenceDiagram::query()->create([
            'project_id' => $this->a['project']->id,
            'title' => $title,
            'participants' => ['Dealer app', 'Gateway'],
            'messages' => [['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hold funds', 'kind' => 'call', 'note' => '']],
        ]);
    }

    public function test_the_pack_is_offered_with_the_other_documents(): void
    {
        $this->get(route('projects.babok.index', $this->a['project']))->assertOk()
            ->assertSee('Design Pack')
            ->assertSee(route('projects.babok.show', [$this->a['project'], 'design-pack']), false);
    }

    public function test_flows_screens_and_sequences_are_printed_in_that_order(): void
    {
        $projectId = $this->a['project']->id;
        $screen = Screen::query()->create(['title' => 'Bid screen', 'project_id' => $projectId]);
        $journey = Journey::query()->create(['title' => 'Place a bid', 'project_id' => $projectId]);
        $step = new JourneyStep(['project_id' => $projectId, 'position' => 1]);
        $step->journey_id = $journey->id;
        $step->screen_id = $screen->id;
        $step->save();
        $this->sequence('Hold funds on bid');

        $this->open()->assertSeeInOrder(['Screen Flows and Screens', 'Place a bid', 'Bid screen', 'Sequence Diagrams', 'Hold funds on bid']);
    }

    public function test_a_section_with_nothing_in_it_is_left_out(): void
    {
        $this->sequence('Hold funds on bid');

        $this->open()->assertSee('Hold funds on bid')->assertDontSee('Screen Flows and Screens');
    }

    public function test_deprecated_sequence_diagrams_are_left_out(): void
    {
        $this->sequence('Live one');
        $old = $this->sequence('Retired one');
        $old->update(['status_id' => EntityStatus::id(EntityStatus::DEPRECATED)]);

        $this->open()->assertSee('Live one')->assertDontSee('Retired one');
    }

    public function test_sequence_diagrams_have_a_pack_of_their_own(): void
    {
        $this->sequence('Hold funds on bid');
        $old = $this->sequence('Retired one');
        $old->update(['status_id' => EntityStatus::id(EntityStatus::DEPRECATED)]);

        $this->get(route('projects.babok.index', $this->a['project']))->assertOk()->assertSee('Sequence Diagrams Pack');
        $this->get(route('projects.babok.show', [$this->a['project'], 'sequence-diagrams']))->assertOk()
            ->assertSee('Hold funds on bid')->assertDontSee('Retired one')->assertDontSee('Screen Flows and Screens');
    }

    public function test_journeys_have_a_pack_of_their_own(): void
    {
        $projectId = $this->a['project']->id;
        $screen = Screen::query()->create(['title' => 'Bid screen', 'project_id' => $projectId]);
        $journey = Journey::query()->create(['title' => 'Place a bid', 'goal' => 'Win the part', 'project_id' => $projectId]);
        $step = new JourneyStep(['project_id' => $projectId, 'position' => 1]);
        $step->journey_id = $journey->id;
        $step->screen_id = $screen->id;
        $step->save();
        $this->sequence('Hold funds on bid');

        $this->get(route('projects.babok.index', $this->a['project']))->assertOk()->assertSee('Journeys Pack');
        $this->get(route('projects.babok.show', [$this->a['project'], 'journeys']))->assertOk()
            ->assertSee('Place a bid')->assertSee('Win the part')->assertSee('Bid screen')
            ->assertDontSee('Hold funds on bid')->assertDontSee('data-salt-draw', false);
    }
}
