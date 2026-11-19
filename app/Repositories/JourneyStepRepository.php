<?php

namespace App\Repositories;

use App\Data\JourneyStepData;
use App\Data\JourneyStepViewData;
use App\Models\Journey;
use App\Models\JourneyStep;
use App\Models\Screen;
use App\Models\ScreenElement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class JourneyStepRepository extends BaseRepository
{
    public Model $model;

    public $editDto = JourneyStepData::class;

    public $viewDto = JourneyStepViewData::class;

    protected array $listFilters = [
        'project_id',
        'journey_id',
        'screen_id',
    ];

    protected array $listContextFilters = [
        'workspace_id' => ['project', 'workspace_id'],
    ];

    protected string|array|null $listTenantScope = ['project.workspace', 'tenant_id'];

    protected array $listContextRelations = [
        'project.workspace',
        'journey',
        'screen',
    ];

    public function __construct()
    {
        $this->model = new JourneyStep;
    }

    public function create(array $data)
    {
        $this->assertValid($data);

        // Left at 0, a new step goes to the end of its journey.
        if ((int) ($data['position'] ?? 0) <= 0) {
            $data['position'] = 1 + (int) JourneyStep::query()
                ->where('journey_id', (int) $data['journey_id'])
                ->max('position');
        }

        return parent::create($data);
    }

    public function update($id, array $newData)
    {
        $existing = $this->findModel($id);
        $this->assertValid(
            array_merge($existing->only(['project_id', 'journey_id', 'screen_id', 'via_element_id']), $newData)
        );

        return parent::update($id, $newData);
    }

    /**
     * The journey, the screen and the click must belong to the step's project, and a click must
     * lead to this step's screen (when it has a target at all).
     *
     * @param  array<string, mixed>  $data
     */
    protected function assertValid(array $data): void
    {
        $projectId = (int) ($data['project_id'] ?? 0);
        $errors = [];

        if (! Journey::query()->whereKey((int) ($data['journey_id'] ?? 0))->where('project_id', $projectId)->exists()) {
            $errors['journey_id'] = 'The journey must belong to the same project.';
        }

        if (! Screen::query()->whereKey((int) ($data['screen_id'] ?? 0))->where('project_id', $projectId)->exists()) {
            $errors['screen_id'] = 'The screen must belong to the same project.';
        }

        $viaId = (int) ($data['via_element_id'] ?? 0);

        if ($errors === [] && $viaId > 0) {
            $via = ScreenElement::query()->whereKey($viaId)->where('project_id', $projectId)->first();

            if ($via === null) {
                $errors['via_element_id'] = 'The click must be an element of this project.';
            } elseif ($via->target_screen_id !== null && (int) $via->target_screen_id !== (int) $data['screen_id']) {
                $errors['via_element_id'] = 'That click leads to a different screen than this step\'s screen.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
