<?php

namespace App\Repositories;

use App\Helpers\ListUi;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasEntityNumber;
use App\Models\Project;
use App\Models\Workspace;
use App\Support\ProjectContext;
use App\Support\TenantPayloadGuard;
use App\Support\Validation\EntityValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Base data access layer for entities. HTTP routes must never touch models
 * directly; controllers resolve a repository and call methods on it.
 */
class BaseRepository
{
    public Model $model;

    /** @var array<string, list<string>> column names per table, read once per process */
    protected static array $tableColumns = [];
    public $editDto;
    public $viewDto;

    /**
     * Direct column filters accepted on list/index requests (e.g. project_id).
     *
     * @var list<string>
     */
    protected array $listFilters = [];

    /**
     * BelongsToMany / relation filters: request key => relation method name.
     *
     * @var array<string, string>
     */
    protected array $listRelationFilters = [];

    /**
     * Ancestor context filters applied via whereHas when the model has no column.
     * Example: 'workspace_id' => ['project', 'workspace_id']
     *
     * @var array<string, array{0: string, 1: string}>
     */
    protected array $listContextFilters = [];

    /**
     * Implicit tenant scope for list queries (never from request/URL).
     * null = no tenant scope; string = direct column (e.g. 'tenant_id');
     * [relation, column] = whereHas path (e.g. ['workspace', 'tenant_id']).
     *
     * @var string|array{0: string, 1: string}|null
     */
    protected string|array|null $listTenantScope = null;

    /**
     * Relations to withCount() on list queries (exposed as {relation}_count).
     *
     * @var list<string>
     */
    protected array $listWithCounts = [];

    /**
     * Nested BelongsTo paths to eager-load so parent context IDs can be copied onto rows.
     *
     * @var list<string>
     */
    protected array $listContextRelations = [];

    public function getSelectOptions($fields = null)
    {
        if ($fields == null) {
            $fields = $this->model->getListFields();
        }

        if ($this->selectOptionsRequireStickyProject() && app(ProjectContext::class)->id() === null) {
            return collect();
        }

        $query = $this->model::query();
        $this->applyStickyProjectScope($query);

        return $query->pluck(...$fields);
    }

    /**
     * Whether form select options for this repository must be confined to the
     * sticky project (direct project_id ownership).
     */
    protected function selectOptionsRequireStickyProject(): bool
    {
        return in_array('project_id', $this->listFilters, true);
    }

    /**
     * Constrain queries to the sticky project when this repository owns a
     * project_id column filter. Fail-closed: no sticky project → no rows, so
     * form parent selects never leak entities from other projects.
     */
    protected function applyStickyProjectScope(Builder $query): Builder
    {
        if (! $this->selectOptionsRequireStickyProject()) {
            return $query;
        }

        $projectId = app(ProjectContext::class)->id();
        if ($projectId === null) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(
            $query->getModel()->getTable().'.project_id',
            $projectId
        );
    }

    /**
     * @param  array<string, mixed>|null  $filters
     */
    public function getAll(?array $filters = null)
    {
        return $this->toViewCollection($this->listModels($filters));
    }

    /**
     * One page of a list, filtered, ordered and cut in the database, so only
     * the rows of that page are loaded and turned into DTOs. getAll() loads
     * every row; use this whenever the caller shows a page. See docs/lists.md.
     *
     * @param  array<string, mixed>|null  $filters
     * @param  string|null  $orderBy  a column from sortableColumn(), or null for the default order
     * @param  \Closure(Builder): void|null  $constrain  extra conditions (counted in the total)
     * @return array{total: int, rows: mixed}
     */
    public function getPage(?array $filters, int $offset, int $limit, ?string $orderBy = null, string $direction = 'asc', ?\Closure $constrain = null): array
    {
        $query = $this->newListQuery($filters);

        if ($constrain !== null) {
            $constrain($query);
        }

        $total = (clone $query)->count();

        if ($orderBy !== null) {
            $query->orderBy($this->model->qualifyColumn($orderBy), strtolower($direction) === 'desc' ? 'desc' : 'asc');
        }

        $models = $query
            ->orderBy($this->model->getQualifiedKeyName())
            ->skip(max(0, $offset))
            ->take(max(1, $limit))
            ->get();

        return ['total' => $total, 'rows' => $this->toViewCollection($this->prepareListModels($models))];
    }

    /**
     * The database column a list field can be ordered by, or null when the
     * field is computed (a relation label, an HTML cell, a DTO value) and can
     * only be sorted in memory. `code` (BN-3) sorts by its stored number.
     */
    public function sortableColumn(string $field): ?string
    {
        $table = $this->model->getTable();
        self::$tableColumns[$table] ??= $this->model->getConnection()->getSchemaBuilder()->getColumnListing($table);
        $columns = self::$tableColumns[$table];

        if ($field === 'code' && ! in_array('code', $columns, true)
            && in_array(HasEntityNumber::class, class_uses_recursive($this->model), true)) {
            $field = 'number';
        }

        return in_array($field, $columns, true) ? $field : null;
    }

    /**
     * List models as the view DTO collection. A repository with its own
     * mapping overrides this, so getAll() and getPage() stay in step.
     *
     * @param  Collection<int, Model>  $models
     */
    protected function toViewCollection(Collection $models): mixed
    {
        return $this->viewDto::collect($models);
    }

    public function getFirst()
    {
        return $this->viewDto::from($this->viewDto::empty());
    }

    public function getById($Id)
    {
        return $this->viewDto::from(
            $this->findWithRelations($Id)
        );
    }

    /**
     * Load the Eloquent model for HTTP actions that need relations or domain methods.
     *
     * @param  list<string|array<string, mixed>>|\Closure  $with
     */
    public function findModel($id, array $with = []): Model
    {
        $query = $this->model::query();

        if ($with !== []) {
            $query->with($with);
        }

        return $query->findOrFail($id);
    }

    public function editById($Id)
    {
        return $this->editDto::from(
            $this->model::findOrFail($Id)
        );
    }

    /**
     * Soft-delete one record. Goes through the tenant-scoped model lookup, so a
     * record outside the current tenant is a 404 rather than a silent no-op.
     */
    public function delete($Id)
    {
        $this->findModel($Id)->delete();
    }

    public function create(array $data)
    {
        return $this->model::create($this->filterFillable($data));
    }

    /**
     * Update one record through Eloquent (tenant scope, model events, casts).
     * Returns the affected row count (1) to keep the historical contract;
     * BaseController reloads the edit DTO when it receives a non-object.
     */
    public function update($id, array $newData)
    {
        $this->findModel($id)->update($this->filterFillable($newData));

        return 1;
    }

    /**
     * The one write path for input that comes from outside (web form, Livewire
     * form, API, MCP): validate against the edit DTO, refuse references to
     * another tenant, then create. Callers pass raw input and never repeat
     * these steps themselves. See docs/write-path.md.
     *
     * @param  array<string, mixed>  $input
     * @return mixed what create() returns (the new model)
     */
    public function createFromInput(array $input): mixed
    {
        return $this->create($this->validatedPayload($input));
    }

    /**
     * Same as createFromInput() for an existing record. Returns the record
     * after the change: the model when update() hands one back, else the edit DTO.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateFromInput($id, array $input): mixed
    {
        $updated = $this->update($id, $this->validatedPayload($input));

        return is_object($updated) ? $updated : $this->editById($id);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function validatedPayload(array $input): array
    {
        $payload = EntityValidator::validate($this->editDto, $input)->toArray();
        $this->assertPayloadInTenant($payload);

        return $payload;
    }

    /**
     * Reject a write payload that references records in another tenant
     * (project_id, parent ids, pivot ids, ids inside editor rows).
     *
     * @param  array<string, mixed>  $data
     */
    public function assertPayloadInTenant(array $data): void
    {
        TenantPayloadGuard::assertOwned($this->model, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function filterFillable(array $data): array
    {
        return array_intersect_key($data, array_flip($this->model->getFillable()));
    }

    /**
     * @return list<string>
     */
    public function allowedListFilters(): array
    {
        return array_values(array_unique(array_merge(
            $this->listFilters,
            array_keys($this->listRelationFilters),
            array_keys($this->listContextFilters),
            ListUi::CONTEXT_KEYS,
            ['orphans']
        )));
    }

    /**
     * Whether list queries honor workspace_id (direct column or ancestor context).
     */
    public function usesWorkspaceListScope(): bool
    {
        return in_array('workspace_id', $this->listFilters, true)
            || array_key_exists('workspace_id', $this->listContextFilters);
    }

    /**
     * Whether list queries honor project_id (direct column or ancestor context).
     */
    public function usesProjectListScope(): bool
    {
        return in_array('project_id', $this->listFilters, true)
            || array_key_exists('project_id', $this->listContextFilters);
    }

    /**
     * Rows for a list: filtered, with BelongsTo relations loaded and the list
     * extras (parent ids, orphan flag) attached.
     *
     * @param  array<string, mixed>|null  $filters
     * @return Collection<int, Model>
     */
    protected function listModels(?array $filters = null): Collection
    {
        return $this->prepareListModels($this->newListQuery($filters)->get());
    }

    /**
     * Load the relations a list row shows and attach the list extras.
     *
     * @param  Collection<int, Model>  $models
     * @return Collection<int, Model>
     */
    protected function prepareListModels(Collection $models): Collection
    {
        $eager = $this->eagerRelations();
        if ($eager !== []) {
            $models->load($eager);
        }

        $this->enrichListCollection($models);

        return $models;
    }

    /**
     * One record with its BelongsTo relations loaded (details page).
     */
    protected function findWithRelations($id): Model
    {
        $model = $this->model::findOrFail($id);

        $eager = $this->eagerRelations();
        if ($eager !== []) {
            $model->load($eager);
        }

        return $model;
    }

    /**
     * @return list<string>
     */
    protected function eagerRelations(): array
    {
        $belongsTo = $this->model->getAllRelations()['BelongsTo'] ?? [];

        return array_values(array_unique(array_merge($belongsTo, $this->listContextRelations)));
    }

    /**
     * @param  array<string, mixed>|null  $filters
     */
    protected function newListQuery(?array $filters = null): Builder
    {
        $query = $this->model::query();

        if ($this->listWithCounts !== []) {
            $query->withCount($this->listWithCounts);
        }

        $this->applyImplicitTenantScope($query);

        $filters = $filters ?? [];

        foreach ($this->listFilters as $column) {
            if (! array_key_exists($column, $filters) || $filters[$column] === null || $filters[$column] === '') {
                continue;
            }

            $query->where($column, $filters[$column]);
        }

        foreach ($this->listRelationFilters as $param => $relation) {
            if (! array_key_exists($param, $filters) || $filters[$param] === null || $filters[$param] === '') {
                continue;
            }

            $value = $filters[$param];
            $query->whereHas($relation, function (Builder $relationQuery) use ($value) {
                $relationQuery->where(
                    $relationQuery->getModel()->getQualifiedKeyName(),
                    $value
                );
            });
        }

        foreach ($this->listContextFilters as $param => $path) {
            if (! array_key_exists($param, $filters) || $filters[$param] === null || $filters[$param] === '') {
                continue;
            }

            // Skip when the same key is already applied as a direct column filter.
            if (in_array($param, $this->listFilters, true)) {
                continue;
            }

            [$relation, $column] = $path;
            $value = $filters[$param];
            $query->whereHas($relation, function (Builder $relationQuery) use ($column, $value) {
                $relationQuery->where($column, $value);
            });
        }

        if ($this->wantsOrphansOnly($filters)) {
            $this->applyOrphanConstraint($query);
        }

        return $query;
    }

    /**
     * Scope list queries to the authenticated user's tenant.
     * Tenant is fixed by auth/provisioning — never taken from request filters.
     */
    protected function applyImplicitTenantScope(Builder $query): void
    {
        // Tenant-owned models are already confined by TenantScope on every
        // query (not just lists); only apply this for models without it.
        if ($this->listTenantScope === null
            || in_array(BelongsToTenant::class, class_uses_recursive($this->model), true)) {
            return;
        }

        $tenantId = auth()->user()?->tenant_id;
        if ($tenantId === null) {
            $query->whereRaw('0 = 1');

            return;
        }

        if (is_string($this->listTenantScope)) {
            $query->where($this->listTenantScope, $tenantId);

            return;
        }

        [$relation, $column] = $this->listTenantScope;
        $query->whereHas($relation, function (Builder $relationQuery) use ($column, $tenantId) {
            $relationQuery->where($column, $tenantId);
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function wantsOrphansOnly(array $filters): bool
    {
        if (! array_key_exists('orphans', $filters)) {
            return false;
        }

        $value = $filters['orphans'];

        return $value === true
            || $value === 1
            || $value === '1'
            || $value === 'true';
    }

    /**
     * Override in entity repositories that support orphan highlighting.
     */
    protected function applyOrphanConstraint(Builder $query): void
    {
        //
    }

    /**
     * @param  Collection<int, Model>  $collection
     */
    protected function enrichListCollection(Collection $collection): void
    {
        $collection->each(function (Model $model): void {
            $this->attachParentContextIds($model);
            $model->setAttribute('is_orphan', $this->isOrphan($model));
        });
    }

    /**
     * Copy workspace/project ids onto the row for sticky child-link URLs.
     * Tenant is not attached — it is implicit from the authenticated user.
     */
    protected function attachParentContextIds(Model $model): void
    {
        if ($model instanceof Project || $model instanceof Workspace) {
            return;
        }

        if ($model->relationLoaded('project') && $model->project) {
            /** @var Project $project */
            $project = $model->project;
            $model->setAttribute('project_id', $project->id);
            $model->setAttribute('workspace_id', $project->workspace_id);
        }
    }

    protected function isOrphan(Model $model): bool
    {
        return false;
    }
}
