<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

class DiagramsHubTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSpineProject;

    public function test_the_diagrams_hub_no_longer_lists_architecture_and_still_lists_the_flows(): void
    {
        $a = $this->seedSpineProject('Hub');
        $this->actAsTenantAdmin($a['tenant'], $a['workspace']);

        $this->get(route('diagrams.index', ['project_id' => $a['project']->id]))
            ->assertOk()
            ->assertSee(__('ui.state_flows'))
            ->assertSee(__('ui.swimlane_flows'))
            ->assertDontSee(__('ui.architecture_c4'))
            ->assertDontSee(__('ui.c4_open_architecture'));
    }

    public function test_the_architecture_page_still_opens_from_the_design_leaf(): void
    {
        $a = $this->seedSpineProject('Arch');
        $this->actAsTenantAdmin($a['tenant'], $a['workspace']);

        $this->get(route('architectures.for-project', $a['project']->id))->assertRedirect();
    }
}
