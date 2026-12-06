<?php

namespace App\Services\SpineCheckout;

use App\Models\Project;

/**
 * Renders some of the spine checkout files from the project's export data.
 */
interface SpineFileRenderer
{
    /**
     * @param  array<string, mixed>  $pack  the array ProjectExportService::build() returns
     * @return array<string, string> path (relative to the checkout folder) => file content
     */
    public function render(array $pack, Project $project): array;
}
