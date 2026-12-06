<?php

namespace App\Models;

use App\Attributes\Commentable;
use App\Attributes\Relation;
use App\Attributes\RoutableAttribute;
use App\Attributes\Tracked;
use App\Models\Concerns\BelongsToTenant;
use App\Services\DecisionTableNormalizer;
use App\Support\BusinessRuleStatus;
use App\Support\DecisionHitPolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rule made exact: condition columns, outcome columns and rows. Optional; usually one per
 * business rule, but a rule that needs two is not blocked.
 */
#[RoutableAttribute]
#[Commentable]
#[Tracked]
class DecisionTable extends BaseModel
{
    use BelongsToTenant;
    use HasFactory;

    protected $displayField = 'title';

    protected $fillable = [
        'project_id',
        'title',
        'description',
        'business_rule_id',
        'hit_policy',
        'conditions',
        'outcomes',
        'rows',
        'status',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'conditions' => 'array',
            'outcomes' => 'array',
            'rows' => 'array',
        ]);
    }

    protected static function booted(): void
    {
        parent::booted();

        static::creating(function (self $model): void {
            if (blank($model->status)) {
                $model->status = BusinessRuleStatus::default();
            }
            if (blank($model->hit_policy)) {
                $model->hit_policy = DecisionHitPolicy::default();
            }
        });

        // Always stored in one shape, whoever wrote it (form, MCP, import).
        static::saving(function (self $model): void {
            $normalized = app(DecisionTableNormalizer::class)->normalize($model->conditions, $model->outcomes, $model->rows);
            $model->conditions = $normalized['conditions'];
            $model->outcomes = $normalized['outcomes'];
            $model->rows = $normalized['rows'];
        });
    }

    #[Relation('BelongsTo')]
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    #[Relation('BelongsTo')]
    public function businessRule(): BelongsTo
    {
        return $this->belongsTo(BusinessRule::class);
    }

    public function statusLabel(): string
    {
        return BusinessRuleStatus::label((string) $this->status);
    }

    /**
     * @return array{conditions: list<string>, outcomes: list<string>, rows: list<array{when: list<string>, then: list<string>, note: string}>}
     */
    public function normalized(): array
    {
        return app(DecisionTableNormalizer::class)->normalize($this->conditions, $this->outcomes, $this->rows);
    }

    /** The table as GitHub Markdown: "#", the conditions, "=> " outcomes, and a Note column only when a row has one. */
    public function markdown(): string
    {
        $table = $this->normalized();
        $hasNotes = collect($table['rows'])->contains(fn (array $row): bool => $row['note'] !== '');

        // One line per cell, and a pipe must not end the cell.
        $cell = fn (string $text): string => str_replace('|', '\\|', trim(preg_replace('/\s*\R\s*/u', ' ', $text) ?? $text));

        $header = array_merge(
            ['#'],
            array_map($cell, $table['conditions']),
            array_map(fn (string $label): string => '=> '.$cell($label), $table['outcomes']),
            $hasNotes ? ['Note'] : [],
        );
        $lines = ['| '.implode(' | ', $header).' |', '|'.str_repeat('---|', count($header))];

        foreach ($table['rows'] as $number => $row) {
            $cells = array_merge(
                [(string) ($number + 1)],
                array_map($cell, $row['when']),
                array_map($cell, $row['then']),
                $hasNotes ? [$cell($row['note'])] : [],
            );
            $lines[] = '| '.implode(' | ', $cells).' |';
        }

        return implode("\n", $lines);
    }
}
