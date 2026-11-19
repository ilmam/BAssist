<?php

namespace App\Data;

use App\Attributes\Hide;
use App\Attributes\InList;

class JourneyStepViewData extends BaseData
{
    public function __construct(
        #[Hide]
        public ?int $id = null,
        public int $project_id = 0,
        #[Hide]
        public ?int $workspace_id = null,
        #[Hide]
        public ?int $tenant_id = null,
        public int $journey_id = 0,
        #[InList]
        public ?JourneyViewData $journey = null,
        #[InList]
        public int $position = 0,
        public int $screen_id = 0,
        #[InList]
        public ?ScreenViewData $screen = null,
        public ?int $via_element_id = null,
        #[InList]
        public ?string $phase = null,
        public ?string $note = null,
    ) {
    }
}
