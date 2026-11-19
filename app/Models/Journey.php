<?php

namespace App\Models;

use App\Attributes\Commentable;
use App\Attributes\Relation;
use App\Attributes\RoutableAttribute;
use App\Attributes\Tracked;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasEntityStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named path a user takes through the screens (docs/screen-flow.md). Its steps point at
 * screens; the order, not typed text, says "step 3 of 5".
 */
#[RoutableAttribute]
#[Commentable]
#[Tracked]
class Journey extends BaseModel
{
    use BelongsToTenant;
    use HasEntityStatus;
    use HasFactory;

    protected $displayField = 'title';

    protected $fillable = [
        'title',
        'project_id',
        'actor',
        'goal',
        'status_id',
    ];

    protected static function booted(): void
    {
        parent::booted();

        static::deleting(function (self $journey): void {
            // Soft delete does not cascade; the steps go with their journey.
            $journey->steps()->each(static fn (JourneyStep $step) => $step->delete());
        });
    }

    #[Relation('BelongsTo')]
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    #[Relation('BelongsTo')]
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    #[Relation('HasMany')]
    public function steps(): HasMany
    {
        return $this->hasMany(JourneyStep::class)->orderBy('position')->orderBy('id');
    }
}
