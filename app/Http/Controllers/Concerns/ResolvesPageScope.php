<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Which project / workspace an overview page is showing: the query string wins,
 * otherwise the sticky context.
 *
 * Expects `$projectContext` and `$workspaceContext` on the controller.
 */
trait ResolvesPageScope
{
    protected function resolveProjectId(Request $request): ?int
    {
        $raw = $request->query('project_id');

        return $raw !== null && $raw !== '' ? (int) $raw : $this->projectContext->id();
    }

    protected function resolveWorkspaceId(Request $request): ?int
    {
        $raw = $request->query('workspace_id');

        return $raw !== null && $raw !== '' ? (int) $raw : $this->workspaceContext->id();
    }
}
