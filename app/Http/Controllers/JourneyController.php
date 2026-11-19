<?php

namespace App\Http\Controllers;

use App\Models\Screen;
use App\Services\ScreenFlowService;

/**
 * Journey details page: metadata, the journey map, the screen flow of its screens, and the
 * steps as links to their screens (docs/screen-flow.md). Create/edit use the shared CRUD forms.
 */
class JourneyController extends CrudController
{
    public function show($id)
    {
        $journey = $this->modelRepository->findModel($id, ['steps.screen', 'steps.viaElement']);
        $flow = app(ScreenFlowService::class);

        $screens = Screen::query()
            ->whereIn('id', $journey->steps->pluck('screen_id')->unique())
            ->with('screenElements')
            ->orderBy('id')
            ->get();

        return view(model_page_view($this->modelName, 'details'), $this->detailsViewData($id, [
            'journey' => $journey,
            'journeyMermaid' => $journey->steps->isEmpty() ? null : $flow->journeyMermaid($journey),
            'flowMermaid' => $screens->isEmpty() ? null : $flow->flowchartMermaid($screens),
            'issues' => $flow->journeyIssues($journey),
        ]));
    }

    public function modalView($id)
    {
        return redirect()->route('journeys.show', $id);
    }
}
