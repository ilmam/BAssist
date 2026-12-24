<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * For records that hang off a workspace (projects, briefs): their tenant is the
 * workspace's, now and before the change, so they can be neither moved out of
 * nor planted into another tenant. See EnforcesProjectAccess.
 */
trait OwnedThroughWorkspace
{
    /** @return list<int> */
    public function owningTenantIds(): array
    {
        $workspaceIds = array_values(array_unique(array_filter([
            $this->getAttribute('workspace_id'),
            $this->getOriginal('workspace_id'),
        ])));

        return DB::table('workspaces')
            ->whereIn('id', $workspaceIds)
            ->pluck('tenant_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
