<?php

namespace App\Http\Controllers;

use App\Support\CrudEntityRegistry;
use App\Support\EntityAccess;
use Illuminate\Support\Str;

class CrudController extends BaseController
{
    public function callAction($method, $parameters)
    {
        $this->modelName = $this->resolveModelName();
        $this->modelRepository = CrudEntityRegistry::repository($this->modelName);

        EntityAccess::authorize(
            auth()->user(),
            $this->modelName,
            EntityAccess::requireUpdateForWrites(
                EntityAccess::abilityForControllerMethod($method),
                [request()->method()]
            )
        );

        return parent::callAction($method, $parameters);
    }

    protected function resolveModelName(): string
    {
        $name = request()->route()?->getName();

        if (! is_string($name) || $name === '') {
            abort(404);
        }

        if (str_starts_with($name, 'api.')) {
            $resource = explode('.', $name, 3)[1] ?? '';
            $model = Str::studly($resource);
        } else {
            $resource = explode('.', $name, 2)[0] ?? '';
            $model = Str::studly(Str::singular($resource));
        }

        if (! array_key_exists($model, CrudEntityRegistry::all())) {
            abort(404);
        }

        return $model;
    }
}
