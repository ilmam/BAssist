<?php

namespace Tests\Feature;

use App\Models\Assumption;
use App\Models\BusinessRule;
use App\Models\DataDictionary;
use App\Models\FunctionalRequirement;
use App\Services\EntityRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

/**
 * The two reader packages: one for stakeholders to validate, one for developers to build from.
 */
class ReaderPackagesTest extends TestCase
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

        $projectId = $this->a['project']->id;
        $records = app(EntityRecordService::class);

        BusinessRule::query()->create(['project_id' => $projectId, 'title' => 'Highest bid wins', 'status' => 'active']);
        BusinessRule::query()->create(['project_id' => $projectId, 'title' => 'Old paper process', 'status' => 'retired']);
        Assumption::query()->create(['project_id' => $projectId, 'title' => 'Dealers have phones', 'status' => 'open']);
        Assumption::query()->create(['project_id' => $projectId, 'title' => 'Dealers want fax', 'status' => 'invalidated']);
        $records->create('GlossaryTerm', [
            'project_id' => $projectId, 'term' => 'Patch', 'definition' => 'A batch of vehicles.', 'status' => 'draft',
        ]);
        $records->create('SequenceDiagram', [
            'project_id' => $projectId,
            'title' => 'Hold funds on bid',
            'participants' => ['Dealer app', 'Gateway'],
            'messages' => [['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hold the funds', 'kind' => 'call']],
        ]);
        DataDictionary::query()->create([
            'project_id' => $projectId, 'title' => 'Auction data',
            'entities' => [['name' => 'Dealer', 'meaning' => 'A buyer', 'fields' => [
                ['name' => 'id', 'type' => 'int', 'is_pk' => true, 'meaning' => 'Key'],
            ]]],
        ]);
    }

    protected function open(string $key)
    {
        return $this->get(route('projects.babok.show', [$this->a['project'], $key]))->assertOk();
    }

    public function test_both_packages_are_offered_beside_the_existing_ones(): void
    {
        $this->get(route('projects.babok.index', $this->a['project']))->assertOk()
            ->assertSee('Requirements Validation Package')
            ->assertSee('Solution Requirements &amp; Designs Package', false)
            ->assertSee('Package 1');
    }

    public function test_validation_package_reads_why_then_what_by_stakeholder_need(): void
    {
        $this->open('requirements-validation')
            ->assertSeeInOrder([
                'Alpha business need',
                'Alpha need',
                'The system shall serve Alpha.',
                'Alpha scenario',
                'Highest bid wins',
                'A batch of vehicles.',
                'Dealers have phones',
            ]);
    }

    public function test_validation_package_leaves_out_what_only_a_builder_needs(): void
    {
        $this->open('requirements-validation')
            ->assertDontSee('When they ask')
            ->assertDontSee('Served within two seconds.')
            ->assertDontSee('Hold funds on bid')
            ->assertDontSee('Auction data');
    }

    public function test_design_package_carries_what_is_needed_to_build(): void
    {
        $this->open('solution-requirements-designs')
            ->assertSee('Alpha business need')
            ->assertSee('The system shall serve Alpha.')
            ->assertSee('Served within two seconds.')
            ->assertSee('When they ask')
            ->assertSee('Highest bid wins')
            ->assertSee('Dealers have phones')
            ->assertSee('Auction data')
            ->assertSee('Hold funds on bid')
            ->assertSee('A batch of vehicles.');
    }

    public function test_retired_and_invalidated_records_are_left_out_of_both(): void
    {
        foreach (['requirements-validation', 'solution-requirements-designs'] as $key) {
            $this->open($key)
                ->assertDontSee('Old paper process')
                ->assertDontSee('Dealers want fax');
        }
    }

    public function test_a_requirement_with_no_stakeholder_need_is_still_printed(): void
    {
        FunctionalRequirement::query()->create([
            'project_id' => $this->a['project']->id, 'title' => 'Loose requirement', 'statement' => 'It floats.',
        ]);

        foreach (['requirements-validation', 'solution-requirements-designs'] as $key) {
            $this->open($key)->assertSeeInOrder([__('ui.pack_unlinked'), 'It floats.']);
        }
    }

    public function test_a_section_with_nothing_in_it_is_not_printed(): void
    {
        // No screens and no process or state diagrams are seeded.
        $this->open('requirements-validation')
            ->assertSee('id="section-capabilities"', false)
            ->assertDontSee('section-how-it-works', false)
            ->assertDontSee('section-screens', false);
    }
}
