<?php

namespace App\Models\Concerns;

use App\Models\Project;
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Per-project sequential integer (`number`) with a conventional display prefix.
 * Display as BO-1 / BN-1 / SN-1 via the `code` accessor — prefix is not stored.
 */
trait HasEntityNumber
{
    abstract protected static function entityNumberPrefix(): string;

    public function initializeHasEntityNumber(): void
    {
        $this->mergeFillable(['number']);
        $this->mergeCasts(['number' => 'integer']);
        $this->append('code');
    }

    protected static function bootHasEntityNumber(): void
    {
        static::creating(function (self $model): void {
            if (! blank($model->number)) {
                return;
            }

            $projectId = (int) $model->project_id;

            if ($projectId < 1) {
                return;
            }

            $model->number = static::nextEntityNumber($projectId);
        });

        static::updating(function (self $model): void {
            if (! $model->isDirty('project_id')) {
                return;
            }

            $projectId = (int) $model->project_id;

            if ($projectId < 1) {
                return;
            }

            $model->number = static::nextEntityNumber($projectId);
        });
    }

    /**
     * The number is read just before the insert, so two creates at the same
     * moment can pick the same one; the unique index (project_id, number) then
     * refuses the second. That save is repeated with a fresh number instead of
     * failing. A number the caller set by hand is never changed.
     */
    public function save(array $options = [])
    {
        if ($this->exists || ! blank($this->number)) {
            return parent::save($options);
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return parent::save($options);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3 || ! str_contains($e->getMessage(), 'number')) {
                    throw $e;
                }

                $this->number = null;
            }
        }
    }

    protected static function nextEntityNumber(int $projectId): int
    {
        return (int) DB::transaction(function () use ($projectId) {
            // Serialize numbering within a project when concurrent creates race.
            Project::withoutGlobalScope(TenantScope::class)->whereKey($projectId)->lockForUpdate()->first();

            // Numbers are unique per project across ALL rows, so this must not be
            // narrowed by the tenant scope (project_id is tenant-checked upstream).
            return (int) static::withoutGlobalScope(TenantScope::class)
                ->withTrashed()
                ->where('project_id', $projectId)
                ->max('number') + 1;
        });
    }

    protected function code(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->number === null) {
                return null;
            }

            return static::entityNumberPrefix().'-'.$this->number;
        });
    }
}
