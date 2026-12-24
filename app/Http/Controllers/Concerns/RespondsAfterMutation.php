<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * The response after a create, update or delete: JSON for modal and
 * save-in-place requests, a redirect for full-page forms.
 *
 * Expects `$modelName` on the controller.
 */
trait RespondsAfterMutation
{
    protected function respondAfterMutation(Request $request, mixed $record = null)
    {
        if ($request->ajax() || $request->wantsJson()) {
            $payload = ['success' => true];

            if ($record !== null) {
                $payload['record'] = $this->mutationRecordPayload($record);
            }

            return response()->json($payload);
        }

        $id = $this->mutationRecordId($record);

        // Full-page create/update: stay on the edit form for continued work.
        // Modal saves use AJAX above and keep their close/reload flow.
        // Destroy (no record) falls through to the list.
        if ($id !== null) {
            return redirect()
                ->route(model_route_name($this->modelName, 'edit'), $id)
                ->with('status', __('ui.record_saved'));
        }

        return redirect()->route(model_route_name($this->modelName, 'index'));
    }

    protected function mutationRecordId(mixed $record): ?int
    {
        if (is_object($record) && isset($record->id) && is_numeric($record->id)) {
            $id = (int) $record->id;

            return $id > 0 ? $id : null;
        }

        if (is_array($record) && isset($record['id']) && is_numeric($record['id'])) {
            $id = (int) $record['id'];

            return $id > 0 ? $id : null;
        }

        return null;
    }

    /**
     * @return array{id: mixed, label: string, values: array<string, mixed>}
     */
    protected function mutationRecordPayload(mixed $record): array
    {
        // Save-in-place (Alt+S) needs these so a create form can turn itself
        // into an edit form instead of inserting again on the next save.
        if (is_object($record) && method_exists($record, 'toArray')) {
            $values = $record->toArray();
        } elseif (is_array($record)) {
            $values = $record;
        } else {
            $values = ['id' => $record];
        }

        $label = $values['title']
            ?? $values['name']
            ?? $values['code']
            ?? ('#'.($values['id'] ?? ''));

        if (! empty($values['code']) && ! empty($values['title'])) {
            $label = $values['code'].' — '.$values['title'];
        } elseif (! empty($values['code']) && empty($values['title']) && empty($values['name'])) {
            $label = (string) $values['code'];
        }

        return array_merge([
            'id' => $values['id'] ?? null,
            'label' => (string) $label,
            'values' => $values,
        ], $this->mutationRecordUrls($values['id'] ?? null));
    }

    /**
     * @return array<string, string>
     */
    protected function mutationRecordUrls(mixed $id): array
    {
        if ($id === null || $id === '' || $this->modelName === '') {
            return [];
        }

        $urls = [];

        foreach (['update', 'edit'] as $action) {
            $name = model_route_name($this->modelName, $action);

            if (Route::has($name)) {
                $urls[$action.'_url'] = route($name, $id);
            }
        }

        return $urls;
    }
}
