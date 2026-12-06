<?php

namespace App\Models;

use App\Attributes\Commentable;
use App\Attributes\Tracked;
use App\Attributes\Approvable;
use App\Attributes\Attachable;
use App\Attributes\Relation;
use App\Attributes\RoutableAttribute;
use App\Models\Concerns\AppliesDefaultPriority;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasEntityNumber;
use App\Models\Concerns\HasEntityStatus;
use App\Services\GherkinDocumentParser;
use App\Support\EntityStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[RoutableAttribute]
#[Attachable]
#[Commentable]
#[Tracked]
#[Approvable]
class Feature extends BaseModel
{
    use AppliesDefaultPriority;
    use BelongsToTenant;
    use HasAttachments;
    use HasEntityNumber;
    use HasEntityStatus;
    use HasFactory;

    protected $displayField = 'title';

    protected $fillable = [
        'title',
        'project_id',
        'stakeholder_need_id',
        'change_request_id',
        'swimlane_flow_step_id',
        'body',
        'priority_id',
        'status_id',
    ];

    protected static function entityNumberPrefix(): string
    {
        return 'FE';
    }

    #[Relation('BelongsTo')]
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    #[Relation('BelongsTo')]
    public function stakeholderNeed(): BelongsTo
    {
        return $this->belongsTo(StakeholderNeed::class);
    }

    #[Relation('BelongsTo')]
    public function changeRequest(): BelongsTo
    {
        return $this->belongsTo(ChangeRequest::class);
    }

    #[Relation('BelongsTo')]
    public function swimlaneFlowStep(): BelongsTo
    {
        return $this->belongsTo(SwimlaneFlowStep::class);
    }

    #[Relation('BelongsTo')]
    public function priority(): BelongsTo
    {
        return $this->belongsTo(Priority::class);
    }

    #[Relation('BelongsTo')]
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    #[Relation('HasMany')]
    public function sequenceDiagrams(): HasMany
    {
        return $this->hasMany(SequenceDiagram::class);
    }

    #[Relation('HasMany')]
    public function scenarios(): HasMany
    {
        return $this->hasMany(Scenario::class);
    }

    /** A feature is only agreed once at least one live scenario describes how it is accepted. */
    public function agreementBlockers(): array
    {
        $deprecatedId = EntityStatus::id(EntityStatus::DEPRECATED);

        $live = $this->scenarios()
            ->when($deprecatedId !== null, fn ($query) => $query->where(fn ($q) => $q->whereNull('status_id')->orWhere('status_id', '!=', $deprecatedId)))
            ->exists();

        return $live ? [] : [__('ui.agree_blocked_no_scenario')];
    }

    /**
     * Sync list title from Feature: line, normalize the header, and keep @need:{code} in body.
     */
    public function syncDocumentFields(?GherkinDocumentParser $parser = null): void
    {
        $parser ??= app(GherkinDocumentParser::class);
        $fallback = trim((string) ($this->title ?? '')) !== ''
            ? (string) $this->title
            : 'Untitled';

        $this->body = $parser->ensureFeatureHeader($this->body, $fallback);

        $needCode = null;
        if ($this->stakeholder_need_id) {
            $this->loadMissing('stakeholderNeed');
            $needCode = $this->stakeholderNeed?->code;
        } elseif ($this->change_request_id) {
            $this->loadMissing('changeRequest.stakeholderNeed');
            $needCode = $this->changeRequest?->stakeholderNeed?->code;
        }
        $this->body = $parser->syncNeedTraceabilityTag($this->body, $needCode);

        $fromBody = $parser->extractFeatureTitle($this->body);
        if ($fromBody !== null) {
            $this->title = $fromBody;
        }
    }
}
