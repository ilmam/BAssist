<?php

namespace App\Http\Controllers\Concerns;

/**
 * For entities whose editor is too large for a modal (diagrams, dictionaries,
 * baselines): every modal route opens the full page instead.
 *
 * Expects `$modelName` on the controller.
 */
trait RedirectsModalsToPages
{
    public function modalCreate()
    {
        return redirect()->route(model_route_name($this->modelName, 'create'));
    }

    public function modalQuickCreate()
    {
        return redirect()->route(model_route_name($this->modelName, 'create'));
    }

    public function modalEdit($id)
    {
        return redirect()->route(model_route_name($this->modelName, 'edit'), $id);
    }

    public function modalView($id)
    {
        return redirect()->route(model_route_name($this->modelName, 'show'), $id);
    }
}
