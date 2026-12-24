<?php

namespace App\Http\Controllers;

use App\Services\GherkinFeatureAssembler;

class ScenarioController extends CrudController
{
    protected array $queryOverrides = ['feature_id'];

    public function __construct(
        protected GherkinFeatureAssembler $assembler,
    ) {
    }

    protected function detailsExtras($id): array
    {
        $scenario = $this->modelRepository->findForDocument((int) $id);

        return [
            'scenario' => $scenario,
            'gherkin' => $this->assembler->assembleScenario($scenario),
            'tagList' => $this->assembler->scenarioDisplayTags($scenario),
        ];
    }
}
