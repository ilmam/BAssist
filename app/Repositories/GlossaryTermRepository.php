<?php

namespace App\Repositories;

use App\Data\GlossaryTermData;
use App\Data\GlossaryTermViewData;
use App\Models\GlossaryTerm;
use Illuminate\Database\Eloquent\Model;

class GlossaryTermRepository extends BaseRepository
{
    public Model $model;
    public $editDto = GlossaryTermData::class;
    public $viewDto = GlossaryTermViewData::class;

    protected array $listFilters = [
        'project_id',
        'status',
    ];

    protected array $listContextFilters = [
        'workspace_id' => ['project', 'workspace_id'],
    ];

    protected string|array|null $listTenantScope = ['project.workspace', 'tenant_id'];

    protected array $listContextRelations = [
        'project.workspace',
    ];

    public function __construct()
    {
        $this->model = new GlossaryTerm();
    }
}
