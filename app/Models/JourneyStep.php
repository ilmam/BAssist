<?php

namespace App\Models;

use App\Attributes\Relation;
use App\Attributes\RoutableAttribute;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a journey: a screen, and the click on the previous step's screen that led here.
 */
#[RoutableAttribute]
class JourneyStep extends BaseModel
{
    use BelongsToTenant;
    use HasFactory;

    protected $displayField = 'phase';

    protected $fillable = [
        'project_id',
        'journey_id',
        'position',
        'screen_id',
        'via_element_id',
        'phase',
        'note',
    ];

    #[Relation('BelongsTo')]
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    #[Relation('BelongsTo')]
    public function journey(): BelongsTo
    {
        return $this->belongsTo(Journey::class);
    }

    #[Relation('BelongsTo')]
    public function screen(): BelongsTo
    {
        return $this->belongsTo(Screen::class);
    }

    #[Relation('BelongsTo')]
    public function viaElement(): BelongsTo
    {
        return $this->belongsTo(ScreenElement::class, 'via_element_id');
    }
}
