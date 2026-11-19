<?php

namespace App\Repositories;

use App\Data\JourneyData;
use App\Data\JourneyViewData;
use App\Models\Journey;
use App\Services\ScreenFlowService;
use Illuminate\Database\Eloquent\Model;

class JourneyRepository extends BaseRepository
{
    public Model $model;

    public $editDto = JourneyData::class;

    public $viewDto = JourneyViewData::class;

    protected array $listFilters = [
        'project_id',
        'status_id',
    ];

    protected array $listContextFilters = [
        'workspace_id' => ['project', 'workspace_id'],
    ];

    protected string|array|null $listTenantScope = ['project.workspace', 'tenant_id'];

    protected array $listContextRelations = [
        'project.workspace',
    ];

    public function __construct(
        protected ScreenFlowService $flow = new ScreenFlowService,
    ) {
        $this->model = new Journey;
    }

    /** The view carries the journey as Mermaid and what disagrees with the designs, so a reader (or Claude) sees both. */
    public function getById($Id)
    {
        $dto = parent::getById($Id);

        /** @var Journey $journey */
        $journey = $this->model::with(['steps.screen', 'steps.viaElement'])->findOrFail($Id);

        return $this->viewDto::from([
            ...$dto->toArray(),
            'mermaid' => $journey->steps->isEmpty() ? null : $this->flow->journeyMermaid($journey),
            'issues' => $this->flow->journeyIssues($journey),
        ]);
    }
}
