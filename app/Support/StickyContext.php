<?php

namespace App\Support;

/**
 * The project and workspace the person is currently working in, as the form
 * values they stand in for. These are not visible controls, so every write path
 * (controllers, Livewire forms) fills them from here.
 */
class StickyContext
{
    public function __construct(
        protected ProjectContext $project,
        protected WorkspaceContext $workspace,
    ) {
    }

    /**
     * Only the keys that currently have a value.
     *
     * @return array<string, int>
     */
    public function values(): array
    {
        return array_filter([
            'project_id' => $this->project->id(),
            'workspace_id' => $this->workspace->id(),
        ], fn (?int $id) => $id !== null);
    }
}
