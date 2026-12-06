<?php

namespace App\Services;

use App\Models\Attachment;
use App\Support\AttachableSupport;
use App\Support\CrudEntityRegistry;
use App\Support\DtoMetadata;
use App\Support\EntityAccess;
use App\Support\Validation\EntityValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Entity CRUD for callers that address an entity by name at runtime (the MCP
 * tools). It follows the same path as Api\CrudController: role permission,
 * the entity's edit DTO for validation, the tenant payload guard, then the
 * repository. See docs/mcp.md.
 */
class EntityRecordService
{
    /** Never offered through this service, whatever the caller's role. */
    public const HIDDEN = ['Tenant'];

    public const DEFAULT_LIMIT = 50;

    public const MAX_LIMIT = 200;

    /** Long text is cut in list results; get one record for the full value. */
    protected const LIST_TEXT_LIMIT = 300;

    /**
     * Entities the caller may at least view, with what they may do to each.
     *
     * @return list<array{entity: string, resource: string, can: list<string>}>
     */
    public function entities(): array
    {
        $user = auth()->user();
        $result = [];

        foreach (array_keys(CrudEntityRegistry::all()) as $model) {
            if (in_array($model, self::HIDDEN, true) || ! EntityAccess::can($user, $model, EntityAccess::VIEW)) {
                continue;
            }

            $result[] = [
                'entity' => $model,
                'resource' => CrudEntityRegistry::resourceName($model),
                'can' => array_values(array_filter(
                    [EntityAccess::VIEW, EntityAccess::CREATE, EntityAccess::UPDATE, EntityAccess::DELETE],
                    fn (string $ability) => EntityAccess::can($user, $model, $ability),
                )),
            ];
        }

        return $result;
    }

    /**
     * Fields a create / update accepts, with their validation rules, and the
     * filters a list accepts.
     *
     * @return array<string, mixed>
     */
    public function describe(string $entity): array
    {
        $model = $this->resolve($entity);
        EntityAccess::authorize(auth()->user(), $model, EntityAccess::VIEW);

        $repository = CrudEntityRegistry::repository($model);
        $rules = EntityValidator::rulesFor($repository->editDto);
        $fields = [];

        foreach (DtoMetadata::for($repository->editDto)->formFields() as $name => $args) {
            if (! empty($args['readonly']) || ($args[0] ?? null) === 'attachments') {
                continue;
            }

            $fields[] = array_filter([
                'name' => $name,
                'type' => $args[0] ?? 'text',
                'references' => isset($args[1]) && is_string($args[1]) ? $args[1] : null,
                'help' => $args['help'] ?? null,
                'rules' => array_map(EntityValidator::describeRule(...), $rules[$name] ?? []),
            ], fn ($value) => $value !== null);
        }

        // The entity list of a data dictionary is edited in a custom editor, so it is not a form field.
        if ($model === 'DataDictionary') {
            $fields[] = [
                'name' => 'entities',
                'type' => 'list',
                'help' => 'The whole list of entities, sent in full (it replaces the stored list; read the record first and send it back with your changes). Each item: {name, meaning, fields: [{name, meaning, type, is_pk, references}]}. type is one of int, string, text, datetime, decimal, bool, or empty to guess from the name. references is the name of another entity in the same list. The ERDs are drawn from this list.',
                'rules' => array_map(EntityValidator::describeRule(...), array_merge(...array_values(array_filter(
                    $rules,
                    fn ($key) => str_starts_with((string) $key, 'entities'),
                    ARRAY_FILTER_USE_KEY,
                )))),
            ];
        }

        // The lists of a sequence diagram are edited in a custom editor, so they are not form fields.
        if ($model === 'SequenceDiagram') {
            $fields[] = [
                'name' => 'participants',
                'type' => 'list',
                'help' => 'The participants, left to right: a list of names (at least two, none blank, none repeated), for example ["Dealer app", "Payment gateway"].',
            ];
            $fields[] = [
                'name' => 'messages',
                'type' => 'list',
                'help' => 'The messages in the order they happen, sent in full (it replaces the stored list; read the record first and send it back with your changes; at least one). A message: {from, to, text, kind, note}: from and to must each be one of the participants; kind is call (default), reply or async; note is optional. A group wraps the messages between its markers: {group: {type: alt|opt|loop, label}} opens one, {else: label} starts the second branch of an alt, {end: true} closes it. No groups inside groups; an empty group is refused.',
            ];
        }

        // The grid of a decision table is edited in a custom editor, so these are not form fields.
        if ($model === 'DecisionTable') {
            $fields[] = [
                'name' => 'conditions',
                'type' => 'list',
                'help' => 'The condition column labels, in order: a list of text (at least one, no blanks, no repeats), for example ["Starting bid set?", "Bid above current?"].',
            ];
            $fields[] = [
                'name' => 'outcomes',
                'type' => 'list',
                'help' => 'The outcome column labels, in order: a list of text (at least one, no blanks, no repeats), for example ["Result"].',
            ];
            $fields[] = [
                'name' => 'rows',
                'type' => 'list',
                'help' => 'The rows, sent in full (it replaces the stored rows; read the record first and send it back with your changes; at least one). Each row: {when: [one text per condition, in order], then: [one text per outcome, in order], note: optional text}. A missing cell becomes empty text, extra cells are cut, a fully blank row is dropped. Positions matter: the cell at index i belongs to the label at index i.',
            ];
        }

        return [
            'entity' => $model,
            'resource' => CrudEntityRegistry::resourceName($model),
            'fields' => $fields,
            'list_filters' => $repository->allowedListFilters(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  only the entity's allowed list filters are used
     * @return array{entity: string, total: int, returned: int, records: list<array<string, mixed>>}
     */
    public function list(string $entity, array $filters = [], ?string $search = null, ?int $limit = null, bool $includeDeprecated = false): array
    {
        $model = $this->resolve($entity);
        EntityAccess::authorize(auth()->user(), $model, EntityAccess::VIEW);

        $repository = CrudEntityRegistry::repository($model);
        $filters = array_filter(
            array_intersect_key($filters, array_flip($repository->allowedListFilters())),
            fn ($value) => $value !== null && $value !== '',
        );

        $limit = max(1, min($limit ?? self::DEFAULT_LIMIT, self::MAX_LIMIT));
        $deprecatedId = \App\Support\EntityStatus::id(\App\Support\EntityStatus::DEPRECATED);

        // Without a search text the database cuts the list, so only the rows
        // that are returned get loaded. A search looks at computed values
        // (the code), so it still reads every row.
        if ($search === null || trim($search) === '') {
            $hideDeprecated = ! $includeDeprecated && $deprecatedId !== null && $repository->sortableColumn('status_id') !== null;
            $page = $repository->getPage($filters, 0, $limit, null, 'asc', $hideDeprecated
                ? fn ($query) => $query->where(fn ($w) => $w
                    ->whereNull($query->getModel()->qualifyColumn('status_id'))
                    ->orWhere($query->getModel()->qualifyColumn('status_id'), '!=', $deprecatedId))
                : null);
            $records = collect($page['rows'])->map(fn ($row) => $this->compact($this->toArray($row)));

            return [
                'entity' => $model,
                'total' => $page['total'],
                'returned' => $records->count(),
                'records' => $records->values()->all(),
            ];
        }

        $records = collect($repository->getAll($filters))
            ->map(fn ($row) => $this->compact($this->toArray($row)));

        // Deprecated records are retired, so they are left out unless asked for.
        if (! $includeDeprecated && $deprecatedId !== null) {
            $records = $records->reject(fn (array $row) => (int) ($row['status_id'] ?? 0) === (int) $deprecatedId);
        }

        if ($search !== null && trim($search) !== '') {
            $needle = Str::lower(trim($search));
            $records = $records->filter(function (array $row) use ($needle): bool {
                foreach (['code', 'title', 'name'] as $key) {
                    if (isset($row[$key]) && is_string($row[$key]) && str_contains(Str::lower($row[$key]), $needle)) {
                        return true;
                    }
                }

                return false;
            });
        }

        return [
            'entity' => $model,
            'total' => $records->count(),
            'returned' => min($records->count(), $limit),
            'records' => $records->take($limit)->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $entity, int $id): array
    {
        $model = $this->resolve($entity);
        EntityAccess::authorize(auth()->user(), $model, EntityAccess::VIEW);

        $record = ['entity' => $model] + $this->toArray(CrudEntityRegistry::repository($model)->getById($id));

        if (AttachableSupport::enabled($model)) {
            $record['attachments'] = collect(app(AttachmentService::class)->list($model, $id))
                ->map(fn (Attachment $a) => [
                    'id' => (int) $a->id,
                    'name' => $a->original_name,
                    'mime' => $a->mime,
                    'size' => (int) $a->size,
                ])
                ->values()
                ->all();
        }

        if ($model === 'DecisionTable') {
            // The grid as a Markdown table, the form an assistant reads best.
            $record['markdown'] = \App\Models\DecisionTable::query()->find($id)?->markdown();
        }

        if ($model === 'SequenceDiagram') {
            // The diagram as Mermaid text, the form an assistant reads best.
            $record['mermaid'] = \App\Models\SequenceDiagram::query()->find($id)?->mermaid();
        }

        if ($model === 'Brief') {
            $record['projects'] = \App\Models\Brief::query()->with('projects:id,name,code')->find($id)
                ?->projects
                ->map(fn ($project) => [
                    'id' => (int) $project->id,
                    'name' => $project->name,
                    'code' => $project->code,
                    'scope_note' => $project->pivot->scope_note,
                ])
                ->values()
                ->all() ?? [];
        }

        return $record;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(string $entity, array $data): array
    {
        $model = $this->resolve($entity);
        EntityAccess::authorize(auth()->user(), $model, EntityAccess::CREATE);

        $repository = CrudEntityRegistry::repository($model);
        $created = $repository->createFromInput($data);

        return $this->reference($model, $created);
    }

    /**
     * Partial update: fields that are not sent keep their current value.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(string $entity, int $id, array $data): array
    {
        $model = $this->resolve($entity);
        EntityAccess::authorize(auth()->user(), $model, EntityAccess::UPDATE);

        $repository = CrudEntityRegistry::repository($model);
        $current = $this->toArray($repository->editById($id));
        unset($data['id']);

        $repository->updateFromInput($id, array_merge($current, $data));

        return $this->reference($model, $repository->findModel($id));
    }

    /**
     * @return array<string, mixed>
     */
    public function delete(string $entity, int $id): array
    {
        $model = $this->resolve($entity);
        EntityAccess::authorize(auth()->user(), $model, EntityAccess::DELETE);

        $repository = CrudEntityRegistry::repository($model);
        $reference = $this->reference($model, $repository->findModel($id));
        $repository->delete($id);

        return $reference + ['deleted' => true];
    }

    /**
     * Accepts the model name (StakeholderNeed) or the resource name (stakeholder_needs).
     */
    public function resolve(string $entity): string
    {
        $entity = trim($entity);
        $model = array_key_exists($entity, CrudEntityRegistry::all())
            ? $entity
            : CrudEntityRegistry::modelFromResource(Str::snake($entity));

        if ($model === null || in_array($model, self::HIDDEN, true)) {
            throw new NotFoundHttpException("Unknown entity [{$entity}].");
        }

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    protected function reference(string $model, mixed $record): array
    {
        $id = $record instanceof Model ? $record->getKey() : ($record->id ?? null);
        $code = $record instanceof Model ? $record->getAttribute('code') : ($record->code ?? null);
        $title = $record instanceof Model
            ? ($record->getAttribute('title') ?? $record->getAttribute('name') ?? $record->getAttribute('term'))
            : ($record->title ?? $record->name ?? $record->term ?? null);

        return array_filter([
            'entity' => $model,
            'id' => $id !== null ? (int) $id : null,
            'code' => $code,
            'title' => $title,
            'url' => $id !== null ? model_route($model, 'show', $id) : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function toArray(mixed $row): array
    {
        return match (true) {
            is_array($row) => $row,
            is_object($row) && method_exists($row, 'toArray') => $row->toArray(),
            default => (array) $row,
        };
    }

    /**
     * Keep a list row small: scalar fields only, long text shortened.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function compact(array $row): array
    {
        $result = [];

        foreach ($row as $key => $value) {
            if (is_string($value)) {
                $result[$key] = Str::limit($value, self::LIST_TEXT_LIMIT);
            } elseif ($value === null || is_scalar($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
