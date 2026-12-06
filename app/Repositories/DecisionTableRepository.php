<?php

namespace App\Repositories;

use App\Data\DecisionTableData;
use App\Data\DecisionTableViewData;
use App\Models\DecisionTable;
use Illuminate\Database\Eloquent\Model;

class DecisionTableRepository extends BaseRepository
{
    public Model $model;
    public $editDto = DecisionTableData::class;
    public $viewDto = DecisionTableViewData::class;

    protected array $listFilters = [
        'project_id',
        'status',
        'business_rule_id',
    ];

    protected array $listContextFilters = [
        'workspace_id' => ['project', 'workspace_id'],
    ];

    protected string|array|null $listTenantScope = ['project.workspace', 'tenant_id'];

    protected array $listContextRelations = [
        'project.workspace',
        'businessRule',
    ];

    public function __construct()
    {
        $this->model = new DecisionTable();
    }
}
