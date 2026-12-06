<?php

namespace App\Repositories;

use App\Data\SequenceDiagramData;
use App\Data\SequenceDiagramViewData;
use App\Models\SequenceDiagram;
use Illuminate\Database\Eloquent\Model;

class SequenceDiagramRepository extends BaseRepository
{
    public Model $model;
    public $editDto = SequenceDiagramData::class;
    public $viewDto = SequenceDiagramViewData::class;

    protected array $listFilters = [
        'project_id',
        'status_id',
        'feature_id',
    ];

    protected array $listContextFilters = [
        'workspace_id' => ['project', 'workspace_id'],
    ];

    protected string|array|null $listTenantScope = ['project.workspace', 'tenant_id'];

    protected array $listContextRelations = [
        'project.workspace',
        'feature',
        'status',
    ];

    public function __construct()
    {
        $this->model = new SequenceDiagram();
    }
}
