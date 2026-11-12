<?php

namespace Tests\Feature;

use App\Models\BusinessNeed;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Repositories\BusinessNeedRepository;
use App\Services\EntityRecordService;
use App\Services\TenancyProvisioner;
use App\Support\EntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lists are cut in the database when the request allows it (docs/lists.md):
 * a page, no search text, ordered by a stored column. Anything else still
 * goes through the in-memory path and must give the same answer.
 */
class ListPagingTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->create(['name' => 'Super Admin', 'slug' => EntityAccess::SUPER_ADMIN_SLUG]);
        $provisioner = app(TenancyProvisioner::class);
        $tenant = $provisioner->ensureSharedTenant();
        $workspace = $provisioner->ensureSharedWorkspace($tenant);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'tenant_id' => $tenant->id, 'workspace_id' => $workspace->id]));

        $this->project = Project::query()->create(['workspace_id' => $workspace->id, 'name' => 'Paging', 'code' => 'PAG']);

        foreach (range(1, 15) as $n) {
            BusinessNeed::query()->create(['project_id' => $this->project->id, 'title' => sprintf('Need %02d', $n)]);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function table(array $extra = []): array
    {
        return $extra + [
            'project_id' => $this->project->id,
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'columns' => [['data' => 'title'], ['data' => 'code']],
            'order' => [['column' => 0, 'dir' => 'asc']],
        ];
    }

    public function test_a_page_ordered_by_a_stored_column_comes_from_the_database(): void
    {
        $json = $this->getJson(route('api.business_need.index', $this->table(['start' => 10, 'order' => [['column' => 0, 'dir' => 'desc']]])))
            ->assertOk()->json();

        $this->assertSame(15, $json['recordsTotal']);
        $this->assertSame(15, $json['recordsFiltered']);
        $this->assertSame(['Need 05', 'Need 04', 'Need 03', 'Need 02', 'Need 01'], array_column($json['data'], 'title'));
    }

    public function test_code_orders_by_its_number(): void
    {
        $json = $this->getJson(route('api.business_need.index', $this->table(['order' => [['column' => 1, 'dir' => 'desc']], 'length' => 3])))
            ->assertOk()->json();

        $this->assertSame(['Need 15', 'Need 14', 'Need 13'], array_column($json['data'], 'title'));
    }

    public function test_search_still_finds_rows_and_counts_them(): void
    {
        $json = $this->getJson(route('api.business_need.index', $this->table(['search' => ['value' => 'Need 03']])))
            ->assertOk()->json();

        $this->assertSame(15, $json['recordsTotal']);
        $this->assertSame(1, $json['recordsFiltered']);
        $this->assertSame(['Need 03'], array_column($json['data'], 'title'));
    }

    public function test_repository_page_loads_only_the_rows_of_the_page(): void
    {
        $repository = new BusinessNeedRepository;

        $this->assertSame('title', $repository->sortableColumn('title'));
        $this->assertSame('number', $repository->sortableColumn('code'));
        $this->assertNull($repository->sortableColumn('project.name'));

        $page = $repository->getPage(['project_id' => $this->project->id], 5, 4, 'title');

        $this->assertSame(15, $page['total']);
        $this->assertSame(['Need 06', 'Need 07', 'Need 08', 'Need 09'], collect($page['rows'])->map(fn ($row) => $row->title)->all());
    }

    public function test_mcp_list_is_cut_in_the_database_and_reports_the_full_total(): void
    {
        $result = app(EntityRecordService::class)->list('BusinessNeed', ['project_id' => $this->project->id], null, 4);

        $this->assertSame(15, $result['total']);
        $this->assertSame(4, $result['returned']);
        $this->assertCount(4, $result['records']);

        $found = app(EntityRecordService::class)->list('BusinessNeed', ['project_id' => $this->project->id], 'need 07');
        $this->assertSame(1, $found['total']);
    }
}
