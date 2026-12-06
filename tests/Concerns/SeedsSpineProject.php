<?php

namespace Tests\Concerns;

use App\Models\BusinessNeed;
use App\Models\BusinessObjective;
use App\Models\Feature;
use App\Models\FunctionalRequirement;
use App\Models\Project;
use App\Models\Role;
use App\Models\Scenario;
use App\Models\StakeholderNeed;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\EntityAccess;

/**
 * A tenant with one project holding a complete lineage (need, objective, stakeholder need,
 * requirement, feature, scenario), plus a super-admin of that tenant.
 */
trait SeedsSpineProject
{
    /**
     * @return array{tenant: Tenant, workspace: Workspace, project: Project, businessNeed: BusinessNeed, objective: BusinessObjective, need: StakeholderNeed, fr: FunctionalRequirement, feature: Feature, scenario: Scenario}
     */
    protected function seedSpineProject(string $name): array
    {
        $tenant = Tenant::query()->create(['name' => $name, 'slug' => strtolower($name)]);
        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $name.' workspace',
            'slug' => strtolower($name).'-ws',
        ]);
        $project = Project::query()->create([
            'workspace_id' => $workspace->id,
            'name' => $name.' project',
            'code' => strtoupper(substr($name, 0, 3)),
        ]);

        $businessNeed = BusinessNeed::query()->create(['project_id' => $project->id, 'title' => $name.' business need']);
        $objective = BusinessObjective::query()->create(['project_id' => $project->id, 'title' => $name.' objective']);
        $objective->businessNeeds()->sync([$businessNeed->id => ['is_primary' => true]]);

        $need = StakeholderNeed::query()->create(['project_id' => $project->id, 'title' => $name.' need']);
        $need->businessObjectives()->attach($objective->id);

        $fr = FunctionalRequirement::query()->create([
            'project_id' => $project->id,
            'stakeholder_need_id' => $need->id,
            'title' => $name.' requirement',
            'statement' => 'The system shall serve '.$name.'.',
            'acceptance_criteria' => 'Served within two seconds.',
        ]);
        $feature = Feature::query()->create([
            'project_id' => $project->id,
            'stakeholder_need_id' => $need->id,
            'title' => $name.' feature',
            'body' => 'Feature: '.$name." feature\n",
        ]);
        $scenario = Scenario::query()->create([
            'feature_id' => $feature->id,
            'title' => $name.' scenario',
            'body' => 'Scenario: '.$name." scenario\n  Given a dealer\n  When they ask\n  Then they are answered\n",
        ]);

        return compact('tenant', 'workspace', 'project', 'businessNeed', 'objective', 'need', 'fr', 'feature', 'scenario');
    }

    /** A super-admin confined to the tenant, signed in for the test. */
    protected function actAsTenantAdmin(Tenant $tenant, Workspace $workspace): User
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => EntityAccess::SUPER_ADMIN_SLUG],
            ['name' => 'Super Admin']
        );
        $user = User::factory()->create([
            'role_id' => $role->id,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
        ]);
        $this->actingAs($user);

        return $user;
    }
}
