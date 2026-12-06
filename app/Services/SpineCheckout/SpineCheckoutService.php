<?php

namespace App\Services\SpineCheckout;

use App\Models\ActivityLog;
use App\Models\Architecture;
use App\Models\Assumption;
use App\Models\BusinessNeed;
use App\Models\BusinessObjective;
use App\Models\BusinessRule;
use App\Models\Comment;
use App\Models\Constraint;
use App\Models\DataDictionary;
use App\Models\DecisionTable;
use App\Models\Feature;
use App\Models\FunctionalRequirement;
use App\Models\GlossaryTerm;
use App\Models\Journey;
use App\Models\JourneyStep;
use App\Models\NonFunctionalRequirement;
use App\Models\Project;
use App\Models\RaciAssignment;
use App\Models\RaciItem;
use App\Models\SequenceDiagram;
use App\Models\Risk;
use App\Models\Scenario;
use App\Models\ScopeItem;
use App\Models\Screen;
use App\Models\ScreenElement;
use App\Models\Stakeholder;
use App\Models\StakeholderNeed;
use App\Models\StateFlow;
use App\Models\StrategicBaseline;
use App\Models\SwimlaneFlow;
use App\Models\SwimlaneFlowStep;
use App\Services\CommentService;
use App\Services\ProjectExportService;
use App\Support\BusinessRuleStatus;
use App\Support\EntityAccess;
use App\Support\EntityStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A project's requirements as AI-readable Markdown files: a read-only snapshot the need-spine
 * plugin writes into the code project (docs/superpowers/specs/2026-12-06-spine-checkout-design.md).
 *
 * Content is deterministic: the same data renders to the same bytes, and no file holds a time.
 * BAssist stays the source of truth; nothing here is ever written back.
 */
class SpineCheckoutService
{
    /** Which entity a user must be allowed to view for each section of the export pack. */
    protected const PACK_ENTITIES = [
        'briefs' => 'Brief',
        'strategic_baseline' => 'StrategicBaseline',
        'scope_items' => 'ScopeItem',
        'objectives' => 'BusinessObjective',
        'needs' => 'BusinessNeed',
        'stakeholders' => 'Stakeholder',
        'raci_items' => 'RaciItem',
        'stakeholder_needs' => 'StakeholderNeed',
        'state_flows' => 'StateFlow',
        'swimlane_flows' => 'SwimlaneFlow',
        'architecture' => 'Architecture',
        'assumptions' => 'Assumption',
        'constraints' => 'Constraint',
        'business_rules' => 'BusinessRule',
        'glossary' => 'GlossaryTerm',
        'decision_tables' => 'DecisionTable',
        'sequence_diagrams' => 'SequenceDiagram',
        'risks' => 'Risk',
        'functional_requirements' => 'FunctionalRequirement',
        'non_functional_requirements' => 'NonFunctionalRequirement',
        'screens' => 'Screen',
        'journeys' => 'Journey',
        'data_dictionaries' => 'DataDictionary',
        'features' => 'Feature',
    ];

    /** @var array<int, SpineFileRenderer>|null */
    protected ?array $renderers;

    /**
     * @param  array<int, SpineFileRenderer>|null  $renderers  null uses the standard set
     */
    public function __construct(
        protected ProjectExportService $export,
        ?array $renderers = null,
    ) {
        $this->renderers = $renderers;
    }

    /**
     * Every file of the checkout, sorted by path.
     *
     * @return array<string, string> path => content
     */
    public function files(Project $project): array
    {
        $pack = $this->withoutRetired($this->visible($this->export->build($project)));

        $files = [];
        foreach ($this->renderers() as $renderer) {
            $files = array_merge($files, $renderer->render($pack, $project));
        }

        // The index describes the other files, so it renders last. A service built with its own
        // renderers (tests) renders only those.
        if ($this->renderers === null) {
            $files['index.md'] = (new IndexRenderer)->render($pack, $files);
        }

        // One line ending everywhere: the plugin hashes files with CRLF folded to LF, so the
        // content must not contain CRLF (Gherkin bodies saved on Windows can).
        $files = array_map(fn (string $content): string => str_replace("\r\n", "\n", $content), $files);

        ksort($files);

        return $files;
    }

    public function file(Project $project, string $path): ?string
    {
        return $this->files($project)[$path] ?? null;
    }

    /**
     * @return array{project: array{id: int, name: string}, source_hash: string, files: list<array{path: string, hash: string}>}
     */
    public function manifest(Project $project): array
    {
        $files = [];
        foreach ($this->files($project) as $path => $content) {
            $files[] = ['path' => $path, 'hash' => self::hash($content)];
        }

        return [
            'project' => ['id' => (int) $project->id, 'name' => (string) $project->name],
            'source_hash' => self::hash(implode("\n", array_map(fn (array $f) => $f['path'].':'.$f['hash'], $files))),
            'files' => $files,
        ];
    }

    /**
     * What has happened to the project's data, cheaply: a token that changes whenever anything the
     * checkout reads is added, edited, deleted or unlinked, and the time of the latest change.
     * Times alone would miss a removed link and a bulk import that leaves no history, so each
     * table also contributes its row count. A same-second second edit of one record is not seen;
     * the exact check (the manifest hashes) is.
     *
     * @return array{latest_change_at: string|null, token: string}
     */
    public function changeState(Project $project): array
    {
        $stats = [];
        $latest = null;

        foreach ($this->tracked($project) as $name => [$table, $query]) {
            $times = array_values(array_intersect(['created_at', 'updated_at', 'deleted_at'], $this->columns($table)));
            $select = ['count(*) as n'];
            foreach ($times as $i => $column) {
                $select[] = 'max('.$column.') as t'.$i;
            }
            $row = (array) $query->selectRaw(implode(', ', $select))->first();

            $stats[$name] = array_values($row);
            foreach (array_slice($row, 1) as $time) {
                if ($time !== null && ($latest === null || $time > $latest)) {
                    $latest = $time;
                }
            }
        }

        return [
            'latest_change_at' => $latest === null ? null : Carbon::parse($latest, config('app.timezone'))->utc()->toIso8601String(),
            'token' => self::hash((string) json_encode($stats)),
        ];
    }

    /**
     * The tables the checkout reads, each as a query limited to this project.
     *
     * @return array<string, array{0: string, 1: \Illuminate\Database\Query\Builder}>
     */
    protected function tracked(Project $project): array
    {
        $id = (int) $project->id;
        $tracked = [];
        $add = function (string $name, string $table, ?\Closure $scope = null) use (&$tracked, $id): void {
            $query = DB::table($table);
            $scope === null ? $query->where('project_id', $id) : $scope($query);
            $tracked[$name] = [$table, $query];
        };
        $projectIds = fn (string $table) => DB::table($table)->where('project_id', $id)->select('id');

        foreach ([
            BusinessNeed::class, BusinessObjective::class, StakeholderNeed::class, Stakeholder::class, RaciItem::class,
            RaciAssignment::class, Feature::class, FunctionalRequirement::class, NonFunctionalRequirement::class,
            ScopeItem::class, BusinessRule::class, GlossaryTerm::class, DecisionTable::class, SequenceDiagram::class, Constraint::class, Assumption::class, Risk::class, Screen::class,
            Journey::class, SwimlaneFlow::class, SwimlaneFlowStep::class, StateFlow::class, DataDictionary::class,
            Architecture::class, StrategicBaseline::class, Comment::class, ActivityLog::class,
        ] as $model) {
            $add($model, (new $model)->getTable());
        }

        // Children reached through their parent.
        foreach ([
            [Scenario::class, (new Feature)->scenarios(), Feature::class],
            [ScreenElement::class, (new Screen)->screenElements(), Screen::class],
            [JourneyStep::class, (new Journey)->steps(), Journey::class],
        ] as [$model, $relation, $parent]) {
            $parentTable = (new $parent)->getTable();
            $add($model, (new $model)->getTable(), fn ($q) => $q->whereIn($relation->getForeignKeyName(), $projectIds($parentTable)));
        }

        // Link tables: one row per link, so a removed link shows as a lower count.
        foreach ([
            [BusinessObjective::class, 'businessNeeds'], [StakeholderNeed::class, 'businessObjectives'],
            [StakeholderNeed::class, 'stakeholders'], [Screen::class, 'functionalRequirements'],
        ] as [$parent, $name]) {
            $relation = (new $parent)->$name();
            $parentTable = (new $parent)->getTable();
            $add($parent.'.'.$name, $relation->getTable(), fn ($q) => $q->whereIn($relation->getForeignPivotKeyName(), $projectIds($parentTable)));
        }
        $briefs = $project->briefs();
        $add('briefs', $briefs->getTable(), fn ($q) => $q->where($briefs->getForeignPivotKeyName(), $id));

        return $tracked;
    }

    /** @return array<int, string> */
    protected function columns(string $table): array
    {
        static $cache = [];

        return $cache[$table] ??= Schema::getColumnListing($table);
    }

    /**
     * The pack without the sections the signed-in user may not view. Nothing is hidden when no
     * one is signed in (internal use); every tool call is signed in.
     *
     * @param  array<string, mixed>  $pack
     * @return array<string, mixed>
     */
    protected function visible(array $pack): array
    {
        $user = auth()->user();
        if ($user === null) {
            return $pack;
        }

        foreach (self::PACK_ENTITIES as $key => $entity) {
            if (! EntityAccess::can($user, $entity, EntityAccess::VIEW)) {
                $pack[$key] = match (true) {
                    $pack[$key] instanceof Collection => collect(),
                    is_array($pack[$key]) => [],
                    default => null,
                };
            }
        }

        return $pack;
    }

    /**
     * Retired terms and tables are not exported to the checkout: they stay in BAssist and in the
     * export pack. (Retiring still moves the change token: it updates the record.)
     *
     * @param  array<string, mixed>  $pack
     * @return array<string, mixed>
     */
    protected function withoutRetired(array $pack): array
    {
        foreach (['glossary', 'decision_tables'] as $key) {
            if (isset($pack[$key])) {
                $pack[$key] = $pack[$key]->reject(fn ($record) => $record->status === BusinessRuleStatus::RETIRED)->values();
            }
        }

        // Deprecated sequence diagrams are left out the same way.
        $deprecatedId = EntityStatus::id(EntityStatus::DEPRECATED);
        if ($deprecatedId !== null && isset($pack['sequence_diagrams'])) {
            $pack['sequence_diagrams'] = array_values(array_filter(
                $pack['sequence_diagrams'],
                fn (array $item): bool => (int) $item['model']->status_id !== $deprecatedId
            ));
        }

        return $pack;
    }

    /** The first 16 hex characters of the sha256 of the content. */
    public static function hash(string $content): string
    {
        return substr(hash('sha256', $content), 0, 16);
    }

    /**
     * @return array<int, SpineFileRenderer>
     */
    protected function renderers(): array
    {
        return $this->renderers ?? $this->standardRenderers();
    }

    /**
     * @return array<int, SpineFileRenderer>
     */
    protected function standardRenderers(): array
    {
        return [
            new NeedChainRenderer,
            new GuardrailsRenderer,
            new GlossaryRenderer,
            new DecisionTablesRenderer,
            new FeatureFileRenderer,
            new RequirementsRenderer,
            new DesignRenderer,
            new SequencesRenderer,
            new OpenItemsRenderer(app(CommentService::class)),
            new RetiredRenderer,
        ];
    }
}
