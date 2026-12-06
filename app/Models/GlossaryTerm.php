<?php

namespace App\Models;

use App\Attributes\Commentable;
use App\Attributes\Relation;
use App\Attributes\RoutableAttribute;
use App\Attributes\Tracked;
use App\Models\Concerns\BelongsToTenant;
use App\Support\BusinessRuleStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One agreed name for a concept, with the other names people use and the names to avoid.
 * Optional: a project may have none.
 */
#[RoutableAttribute]
#[Commentable]
#[Tracked]
class GlossaryTerm extends BaseModel
{
    use BelongsToTenant;
    use HasFactory;

    protected $displayField = 'term';

    protected $fillable = [
        'project_id',
        'term',
        'definition',
        'aliases',
        'avoid',
        'status',
    ];

    protected static function booted(): void
    {
        parent::booted();

        static::creating(function (self $model): void {
            if (blank($model->status)) {
                $model->status = BusinessRuleStatus::default();
            }
        });
    }

    #[Relation('BelongsTo')]
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function statusLabel(): string
    {
        return BusinessRuleStatus::label((string) $this->status);
    }
}
