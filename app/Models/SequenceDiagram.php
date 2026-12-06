<?php

namespace App\Models;

use App\Attributes\Commentable;
use App\Attributes\Relation;
use App\Attributes\RoutableAttribute;
use App\Attributes\Tracked;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasEntityStatus;
use App\Services\SequenceDiagramNormalizer;
use App\Services\SequenceMermaidGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The order of calls between systems or actors for one interaction. Design, not analysis: it only
 * makes sense once a solution is chosen. Stored as data; the Mermaid text is generated.
 */
#[RoutableAttribute]
#[Commentable]
#[Tracked]
class SequenceDiagram extends BaseModel
{
    use BelongsToTenant;
    use HasEntityStatus;
    use HasFactory;

    protected $displayField = 'title';

    protected $fillable = [
        'project_id',
        'title',
        'description',
        'feature_id',
        'participants',
        'messages',
        'status_id',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'participants' => 'array',
            'messages' => 'array',
        ]);
    }

    protected static function booted(): void
    {
        parent::booted();

        // Always stored in one shape, whoever wrote it (form, MCP, import).
        static::saving(function (self $model): void {
            $normalized = app(SequenceDiagramNormalizer::class)->normalize($model->participants, $model->messages);
            $model->participants = $normalized['participants'];
            $model->messages = $normalized['messages'];
        });
    }

    #[Relation('BelongsTo')]
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    #[Relation('BelongsTo')]
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    #[Relation('BelongsTo')]
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    /**
     * @return array{participants: list<string>, messages: list<array<string, mixed>>}
     */
    public function normalized(): array
    {
        return app(SequenceDiagramNormalizer::class)->normalize($this->participants, $this->messages);
    }

    public function mermaid(): string
    {
        $diagram = $this->normalized();

        return app(SequenceMermaidGenerator::class)->generate($diagram['participants'], $diagram['messages']);
    }
}
