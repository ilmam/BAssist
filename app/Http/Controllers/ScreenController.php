<?php

namespace App\Http\Controllers;

/**
 * Screen details page: metadata, the Salt mockup and the element rows
 * (docs/design-layer.md). Create/edit use the shared CRUD forms.
 */
class ScreenController extends CrudController
{
    protected function detailsExtras($id): array
    {
        return [
            'screen' => $this->modelRepository->findModel($id, ['functionalRequirements', 'screenElements.functionalRequirement']),
        ];
    }

    public function modalView($id)
    {
        return redirect()->route('screens.show', $id);
    }
}
