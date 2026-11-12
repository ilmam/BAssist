<?php

namespace Tests\Unit;

use App\Models\BusinessNeed;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Two creates at the same moment can read the same next number. The unique
 * index refuses the second; the save then repeats with a fresh number.
 */
class EntityNumberCollisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_create_that_collides_on_the_number_is_repeated_with_a_fresh_one(): void
    {
        $tenant = Tenant::query()->create(['name' => 'Numbers', 'slug' => 'numbers']);
        $workspace = Workspace::query()->create(['tenant_id' => $tenant->id, 'name' => 'Numbers ws', 'slug' => 'numbers-ws']);
        $project = Project::query()->create(['workspace_id' => $workspace->id, 'name' => 'Numbers', 'code' => 'NUM']);

        $first = BusinessNeed::query()->create(['project_id' => $project->id, 'title' => 'First']);

        // Stand in for the other request: the first attempt ends up with a taken number.
        $collided = false;
        BusinessNeed::creating(function (BusinessNeed $need) use (&$collided, $first): void {
            if (! $collided) {
                $collided = true;
                $need->number = $first->number;
            }
        });

        $second = BusinessNeed::query()->create(['project_id' => $project->id, 'title' => 'Second']);

        $this->assertTrue($collided);
        $this->assertSame($first->number + 1, $second->number);
    }
}
