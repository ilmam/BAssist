<?php

namespace App\Data;

use App\Attributes\Hide;
use App\Attributes\InList;

class JourneyViewData extends BaseData
{
    public function __construct(
        #[Hide]
        public ?int $id = null,
        #[InList]
        public string $title = '',
        public int $project_id = 0,
        #[Hide]
        public ?int $workspace_id = null,
        #[Hide]
        public ?int $tenant_id = null,
        #[InList]
        public ?ProjectViewData $project = null,
        #[InList]
        public ?string $actor = null,
        public ?string $goal = null,
        public ?int $status_id = null,
        #[InList]
        public ?StatusViewData $status = null,
        /** The journey as Mermaid text, drawn from its steps. The page draws it itself; MCP reads it here. */
        #[Hide]
        public ?string $mermaid = null,
        /** Problems found in the steps (a click that does not lead to the next screen, and so on). */
        #[Hide]
        public ?array $issues = null,
    ) {
    }
}
