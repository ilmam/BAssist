<?php

namespace App\Models;

use App\Attributes\Commentable;
use App\Attributes\Relation;
use App\Attributes\RoutableAttribute;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasEntityStatus;
use App\Services\SystemStakeholderSeeder;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[RoutableAttribute]
#[Commentable]
class Project extends BaseModel
{
    use BelongsToTenant;
    use HasEntityStatus;
    use HasFactory;

    protected $displayField = 'name';

    protected $fillable = [
        'name',
        'code',
        'workspace_id',
        'description',
        'status_id',
    ];

    protected static function booted(): void
    {
        parent::booted();

        static::created(function (self $project): void {
            app(SystemStakeholderSeeder::class)->seedForProject($project);
        });
    }

    #[Relation('BelongsTo')]
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    #[Relation('BelongsTo')]
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    /** Briefs this project came from. Empty is normal: many projects start without one. */
    #[Relation('BelongsToMany')]
    public function briefs(): BelongsToMany
    {
        return $this->belongsToMany(Brief::class)
            ->withPivot('scope_note')
            ->withTimestamps();
    }

    #[Relation('HasMany')]
    public function businessObjectives(): HasMany
    {
        return $this->hasMany(BusinessObjective::class);
    }

    #[Relation('HasMany')]
    public function businessNeeds(): HasMany
    {
        return $this->hasMany(BusinessNeed::class);
    }

    #[Relation('HasMany')]
    public function stakeholders(): HasMany
    {
        return $this->hasMany(Stakeholder::class);
    }

    #[Relation('HasMany')]
    public function raciItems(): HasMany
    {
        return $this->hasMany(RaciItem::class);
    }

    #[Relation('HasMany')]
    public function stakeholderNeeds(): HasMany
    {
        return $this->hasMany(StakeholderNeed::class);
    }

    #[Relation('HasMany')]
    public function features(): HasMany
    {
        return $this->hasMany(Feature::class);
    }

    #[Relation('HasMany')]
    public function functionalRequirements(): HasMany
    {
        return $this->hasMany(FunctionalRequirement::class);
    }

    #[Relation('HasMany')]
    public function nonFunctionalRequirements(): HasMany
    {
        return $this->hasMany(NonFunctionalRequirement::class);
    }

    #[Relation('HasMany')]
    public function changeRequests(): HasMany
    {
        return $this->hasMany(ChangeRequest::class);
    }

    #[Relation('HasMany')]
    public function risks(): HasMany
    {
        return $this->hasMany(Risk::class);
    }

    #[Relation('HasMany')]
    public function sequenceDiagrams(): HasMany
    {
        return $this->hasMany(SequenceDiagram::class);
    }

    #[Relation('HasMany')]
    public function stateFlows(): HasMany
    {
        return $this->hasMany(StateFlow::class);
    }

    #[Relation('HasMany')]
    public function swimlaneFlows(): HasMany
    {
        return $this->hasMany(SwimlaneFlow::class);
    }

    #[Relation('HasMany')]
    public function dataDictionaries(): HasMany
    {
        return $this->hasMany(DataDictionary::class);
    }

    #[Relation('HasMany')]
    public function screens(): HasMany
    {
        return $this->hasMany(Screen::class);
    }

    #[Relation('HasMany')]
    public function assumptions(): HasMany
    {
        return $this->hasMany(Assumption::class);
    }

    #[Relation('HasMany')]
    public function constraints(): HasMany
    {
        return $this->hasMany(Constraint::class);
    }

    #[Relation('HasMany')]
    public function businessRules(): HasMany
    {
        return $this->hasMany(BusinessRule::class);
    }

    #[Relation('HasMany')]
    public function decisionTables(): HasMany
    {
        return $this->hasMany(DecisionTable::class);
    }

    #[Relation('HasMany')]
    public function glossaryTerms(): HasMany
    {
        return $this->hasMany(GlossaryTerm::class);
    }

    #[Relation('HasOne')]
    public function architecture(): HasOne
    {
        return $this->hasOne(Architecture::class);
    }

    #[Relation('HasOne')]
    public function strategicBaseline(): HasOne
    {
        return $this->hasOne(StrategicBaseline::class);
    }

    #[Relation('HasMany')]
    public function scopeItems(): HasMany
    {
        return $this->hasMany(ScopeItem::class);
    }

    /**
     * The tenants of the workspace this project is in now and was in before,
     * so it can be neither moved out of nor planted into another tenant.
     *
     * @return list<int>
     */
    public function owningTenantIds(): array
    {
        $workspaceIds = array_values(array_unique(array_filter([
            $this->getAttribute('workspace_id'),
            $this->getOriginal('workspace_id'),
        ])));

        return \Illuminate\Support\Facades\DB::table('workspaces')
            ->whereIn('id', $workspaceIds)
            ->pluck('tenant_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<int> */
    public function owningProjectIds(): array
    {
        return $this->exists ? [(int) $this->getKey()] : [];
    }

    public function applyTenantConstraint(Builder $query, int $tenantId): void
    {
        $query->where(function (Builder $q) use ($tenantId): void {
            $q->whereIn($this->qualifyColumn('workspace_id'), Tenancy::workspaceIdsQuery($tenantId))
                ->orWhereIn($this->qualifyColumn('id'), Tenancy::grantedProjectIdsQuery());
        });
    }
}
