<?php

namespace App\Http\Controllers;

use App\Support\EntityAccess;
use App\Support\RepositoryResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SwimlaneFlowController extends CrudController
{
    public function stakeholderNeedOptions(Request $request): JsonResponse
    {
        EntityAccess::authorize(auth()->user(), 'SwimlaneFlow', EntityAccess::VIEW);

        $projectId = $request->query('project_id');
        $projectId = is_numeric($projectId) ? (int) $projectId : null;

        return response()->json([
            'options' => $this->stakeholderNeedOptionsForProject($projectId),
        ]);
    }

    protected function formViewData(array $form, string $operation, ?int $id = null): array
    {
        return [
            ...parent::formViewData($form, $operation, $id),
            'stakeholderNeedOptions' => $this->stakeholderNeedOptionsFor($form['dto']),
            'stakeholderNeedOptionsUrl' => route('swimlane_flows.stakeholder-need-options'),
        ];
    }

    /** A flow shows its own diagram instead of the spine cascade. */
    protected function cascadeFor(int $id): mixed
    {
        return null;
    }

    protected function detailsExtras($id): array
    {
        return [
            'stakeholderNeedOptions' => $this->stakeholderNeedOptionsFor($this->modelRepository->getById($id)),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function stakeholderNeedOptionsFor(object $dto): array
    {
        $projectId = isset($dto->project_id) && (int) $dto->project_id > 0
            ? (int) $dto->project_id
            : null;

        return $this->stakeholderNeedOptionsForProject($projectId);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function stakeholderNeedOptionsForProject(?int $projectId): array
    {
        return RepositoryResolver::make('StakeholderNeed')->optionsForProject($projectId);
    }
}
