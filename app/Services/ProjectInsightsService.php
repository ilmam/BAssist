<?php

namespace App\Services;

use App\Models\Feature;
use App\Models\FunctionalRequirement;
use App\Models\Project;
use App\Models\StakeholderNeed;
use App\Models\SwimlaneFlow;
use App\Services\SpineCheckout\SpineCheckoutService;
use App\Support\CrudEntityRegistry;
use App\Support\EntityAccess;
use App\Support\EntityStatus;
use App\Support\ProjectContext;
use App\Support\Tenancy;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The derived, read-only views of a project, for callers outside the web UI
 * (JSON API controllers and MCP tools share this class, so they cannot differ).
 *
 * Nothing is computed here. Each method authorizes like the matching web page,
 * pins the project, calls the service that page uses and returns plain arrays.
 * See docs/api-platform.md.
 */
class ProjectInsightsService
{
    public function __construct(
        protected ProjectReadinessService $readiness,
        protected TraceabilityMatrixService $matrix,
        protected TraceabilityGraphService $graph,
        protected AcceptancePlanBuilder $acceptance,
        protected GherkinFeatureAssembler $assembler,
        protected SpineCascadeService $cascade,
        protected CommentService $comments,
        protected SwimlaneMermaidGenerator $swimlane,
        protected ProjectContext $projectContext,
        protected SpineCheckoutService $checkout,
    ) {
    }

    /**
     * Has anything the spine checkout reads changed? The fast check: compare change_token with the
     * one stored when the checkout was taken. The exact check is checkoutManifest().
     *
     * @return array{project_id: int, server_time: string, latest_change_at: string|null, change_token: string}
     */
    public function checkoutStatus(Project $project): array
    {
        $this->authorizeCheckout($project);
        $state = $this->checkout->changeState($project);

        return [
            'project_id' => (int) $project->id,
            'server_time' => now()->utc()->toIso8601String(),
            'latest_change_at' => $state['latest_change_at'],
            'change_token' => $state['token'],
        ];
    }

    /**
     * Every file of the spine checkout with its hash. The change token is read first, so a change
     * made while the files render shows up as stale on the next fast check, never as current.
     *
     * @return array<string, mixed>
     */
    public function checkoutManifest(Project $project): array
    {
        $this->authorizeCheckout($project);
        $state = $this->checkout->changeState($project);
        $serverTime = now()->utc()->toIso8601String();

        return [
            'project' => ['id' => (int) $project->id, 'name' => (string) $project->name],
            'server_time' => $serverTime,
            'latest_change_at' => $state['latest_change_at'],
            'change_token' => $state['token'],
        ] + array_diff_key($this->checkout->manifest($project), ['project' => true]);
    }

    /**
     * One file of the spine checkout. An unknown path is a 404 that names the valid ones.
     *
     * @return array{path: string, hash: string, content: string}
     */
    public function checkoutFile(Project $project, string $path): array
    {
        $this->authorizeCheckout($project);

        $content = $this->checkout->file($project, $path);
        if ($content === null) {
            throw new NotFoundHttpException('Unknown checkout file. Valid paths: '.implode(', ', array_keys($this->checkout->files($project))));
        }

        return ['path' => $path, 'hash' => SpineCheckoutService::hash($content), 'content' => $content];
    }

    protected function authorizeCheckout(Project $project): void
    {
        EntityAccess::authorize(auth()->user(), 'Project', EntityAccess::VIEW);
        $this->pin($project);
    }

    /**
     * Find a project by id inside the caller's tenant, or fail with 404.
     */
    public function project(int $id): Project
    {
        // TenantScope confines the lookup; a foreign id is simply not found.
        return Project::query()->findOrFail($id);
    }

    /**
     * Gap summary and spine progress (the project dashboard panel).
     *
     * @return array<string, mixed>
     */
    public function readiness(Project $project): array
    {
        EntityAccess::authorize(auth()->user(), 'Project', EntityAccess::VIEW);
        $this->pin($project);

        return ['project' => $this->projectSummary($project)] + $this->readiness->forProject($project);
    }

    /**
     * @param  array{orphans_only?: mixed, gap?: mixed}  $filters
     * @return array<string, mixed>
     */
    public function traceability(Project $project, array $filters = []): array
    {
        $this->authorizeAnyView(['BusinessNeed', 'BusinessObjective', 'StakeholderNeed', 'Feature', 'FunctionalRequirement']);
        $this->pin($project);

        $result = $this->matrix->build(
            ['project_id' => $project->id] + array_intersect_key($filters, array_flip(['orphans_only', 'gap']))
        );

        return [
            'project' => $this->projectSummary($project),
            'summary' => $result['summary'],
            'gap_counts' => $result['gap_counts'] ?? [],
            'coverage' => $this->graph->coverage($result['rows']),
            'rows' => $result['rows'],
        ];
    }

    /**
     * @param  array{feature_id?: mixed, stakeholder_need_id?: mixed, type?: mixed}  $filters
     * @return array<string, mixed>
     */
    public function acceptancePlan(Project $project, array $filters = []): array
    {
        $this->authorizeAnyView(['Feature', 'Scenario', 'FunctionalRequirement']);
        $this->pin($project);

        $plan = $this->acceptance->build(
            ['project_id' => $project->id]
            + array_intersect_key($filters, array_flip(['feature_id', 'stakeholder_need_id', 'type']))
        );

        return [
            'project' => $this->projectSummary($project),
            'summary' => $plan['summary'],
            'rows' => $plan['rows'],
        ];
    }

    /**
     * Every live feature of the project as an assembled .feature document. Deprecated
     * features are left out. A project with no live feature gets its live functional
     * requirements instead (source: functional_requirements), so there is still
     * something to build from.
     *
     * @return array<string, mixed>
     */
    public function projectGherkin(Project $project): array
    {
        EntityAccess::authorize(auth()->user(), 'Feature', EntityAccess::VIEW);
        $this->pin($project);

        $repository = CrudEntityRegistry::repository('Feature');

        $features = $this->notDeprecated(Feature::query()->where('project_id', $project->id))
            ->orderBy('number')
            ->pluck('id')
            ->map(fn ($id) => $this->featureDocument($repository->findForDocument((int) $id)))
            ->all();

        $result = [
            'project' => $this->projectSummary($project),
            'source' => 'features',
            'features' => $features,
        ];

        if ($features === [] && EntityAccess::can(auth()->user(), 'FunctionalRequirement', EntityAccess::VIEW)) {
            $result['source'] = 'functional_requirements';
            $result['note'] = 'This project has no live feature (none, or all deprecated). Build from these functional requirements and their acceptance criteria instead.';
            $result['functional_requirements'] = $this->notDeprecated(FunctionalRequirement::query()->where('project_id', $project->id))
                ->orderBy('number')
                ->get()
                ->map(fn (FunctionalRequirement $requirement): array => [
                    'id' => (int) $requirement->id,
                    'code' => $requirement->getAttribute('code'),
                    'title' => $requirement->title,
                    'status' => EntityStatus::code($requirement->status_id) ?? EntityStatus::DRAFT,
                    'stakeholder_need_id' => $requirement->stakeholder_need_id !== null ? (int) $requirement->stakeholder_need_id : null,
                    'statement' => $requirement->statement,
                    'trigger' => $requirement->trigger,
                    'acceptance_criteria' => $requirement->acceptance_criteria,
                ])
                ->values()
                ->all();
        }

        return $result;
    }

    /**
     * One feature as an assembled .feature document.
     *
     * @return array{id: int, code: string|null, title: string|null, stakeholder_need_id: int|null, scenarios_count: int, filename: string, gherkin: string}
     */
    public function featureGherkin(int $featureId): array
    {
        EntityAccess::authorize(auth()->user(), 'Feature', EntityAccess::VIEW);

        $feature = CrudEntityRegistry::repository('Feature')->findForDocument($featureId);

        if ($feature->isDeprecated()) {
            throw new NotFoundHttpException('This feature is deprecated and is not to be built. Use its stakeholder need and the live features or functional requirements instead.');
        }

        return $this->featureDocument($feature);
    }

    /**
     * Where one record sits on the Need Spine: parents, children, local gaps
     * and the five-level lineage rail. 404 for entities with no place on it.
     *
     * @param  string  $entity  model name (Feature) or resource name (features)
     * @return array<string, mixed>
     */
    public function lineage(string $entity, int $id): array
    {
        $model = CrudEntityRegistry::modelFromResource($entity)
            ?? (array_key_exists($entity, CrudEntityRegistry::all()) ? $entity : null);

        if ($model === null) {
            throw new NotFoundHttpException('Unknown entity.');
        }

        EntityAccess::authorize(auth()->user(), $model, EntityAccess::VIEW);

        // Tenant isolation: the repository lookup inside runs under TenantScope.
        $result = $this->cascade->for($model, $id);
        if ($result === null) {
            throw new NotFoundHttpException('Lineage is not available for this entity.');
        }

        // Comment threads on the record, by status. open_comments counts the ones
        // that block its build gate: open (no answer) and answered (not yet
        // applied). Implemented threads only wait for a person to verify.
        $comments = CommentService::supports($model)
            ? $this->comments->statusCounts(null, CrudEntityRegistry::repository($model)->findModel($id))
            : ['open' => 0, 'answered' => 0, 'implemented' => 0];

        return [
            'entity' => $model,
            'id' => $id,
            'open_comments' => $comments['open'] + $comments['answered'],
            'comments' => $comments,
        ] + $result;
    }

    /**
     * One BPD as Mermaid swimlane text whose node ids are the process-step codes
     * (PS_2), plus what each step links to. The Mermaid is the same text the
     * flow page offers for copy-paste.
     *
     * @return array{id: int, title: string, project_id: int, direction: string, mermaid: string, trace: list<string>}
     */
    public function processFlow(int $id): array
    {
        EntityAccess::authorize(auth()->user(), 'SwimlaneFlow', EntityAccess::VIEW);

        /** @var SwimlaneFlow $flow */
        $flow = CrudEntityRegistry::repository('SwimlaneFlow')->findModel($id);
        $this->pin($flow->project);

        $elements = $flow->normalizedElements();
        $stepIds = array_values(array_filter(array_column($elements, 'id')));
        $needs = StakeholderNeed::query()
            ->whereIn('id', array_filter(array_column($elements, 'stakeholder_need_id')))
            ->get()->keyBy('id');
        $requirements = $this->notDeprecated(FunctionalRequirement::query())
            ->whereIn('swimlane_flow_step_id', $stepIds)->get()->groupBy('swimlane_flow_step_id');
        $features = $this->notDeprecated(Feature::query())
            ->whereIn('swimlane_flow_step_id', $stepIds)->get()->groupBy('swimlane_flow_step_id');

        $trace = [];
        foreach ($elements as $row) {
            if (! in_array($row['type'], SwimlaneMermaidGenerator::SATISFIABLE_TYPES, true)) {
                continue;
            }

            $codes = array_filter([
                $needs->get($row['stakeholder_need_id'])?->code,
                ...($requirements->get($row['id']) ?? collect())->map->code->all(),
                ...($features->get($row['id']) ?? collect())->map->code->all(),
            ]);
            $trace[] = $row['code'].' '.($codes === [] ? 'none' : implode(', ', $codes));
        }

        return [
            'id' => (int) $flow->id,
            'title' => (string) $flow->title,
            'project_id' => (int) $flow->project_id,
            'direction' => (string) $flow->direction,
            'mermaid' => $this->swimlane->generate($flow->title, $elements, (string) $flow->direction, $flow->color_mode, stepCodeIds: true),
            'trace' => $trace,
        ];
    }

    /**
     * Route-model binding and project() are already tenant-scoped; assertProject
     * is the same second check the web dashboard makes. Pinning keeps the
     * services' workspace/project filters on this project for token requests,
     * which carry no sticky session context.
     */
    protected function pin(Project $project): void
    {
        Tenancy::assertProject($project);
        $this->projectContext->set((int) $project->id);
    }

    /**
     * @param  list<string>  $entities
     */
    protected function authorizeAnyView(array $entities): void
    {
        $user = auth()->user();

        foreach ($entities as $entity) {
            if (EntityAccess::can($user, $entity, EntityAccess::VIEW)) {
                return;
            }
        }

        EntityAccess::authorize($user, $entities[0], EntityAccess::VIEW);
    }

    /**
     * @return array{id: int, code: string|null, name: string|null, workspace_id: int}
     */
    public function projectSummary(Project $project): array
    {
        return [
            'id' => (int) $project->id,
            'code' => $project->code,
            'name' => $project->name,
            'workspace_id' => (int) $project->workspace_id,
        ];
    }

    /**
     * Keep only records that are not deprecated (no status counts as live).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    protected function notDeprecated($query)
    {
        $deprecatedId = EntityStatus::id(EntityStatus::DEPRECATED);

        return $deprecatedId === null
            ? $query
            : $query->where(fn ($q) => $q->whereNull('status_id')->orWhere('status_id', '!=', $deprecatedId));
    }

    /**
     * @return array{id: int, code: string|null, title: string|null, stakeholder_need_id: int|null, scenarios_count: int, filename: string, gherkin: string}
     */
    protected function featureDocument(Feature $feature): array
    {
        $gherkin = $this->assembler->assembleFeature($feature);

        return [
            'id' => (int) $feature->id,
            'code' => $feature->getAttribute('code'),
            'title' => $feature->title,
            'status' => EntityStatus::code($feature->status_id) ?? EntityStatus::DRAFT,
            // Hash of the exported file, so a pulled copy can be compared in one step.
            'rev' => $this->assembler->shortHash($gherkin),
            'stakeholder_need_id' => $feature->stakeholder_need_id !== null ? (int) $feature->stakeholder_need_id : null,
            'scenarios_count' => $feature->scenarios->count(),
            'scenarios' => $feature->scenarios->map(fn ($scenario): array => [
                'id' => (int) $scenario->id,
                'code' => $scenario->code,
                'title' => $scenario->title,
                'status' => $this->assembler->scenarioStatus($scenario),
                'rev' => $this->assembler->scenarioRevision($scenario),
            ])->values()->all(),
            'filename' => $this->assembler->downloadFilename($feature),
            'gherkin' => $gherkin,
        ];
    }
}
