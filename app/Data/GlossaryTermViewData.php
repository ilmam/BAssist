<?php

namespace App\Data;

use App\Attributes\Hide;
use App\Attributes\InList;

class GlossaryTermViewData extends BaseData
{
    public function __construct(
        #[Hide]
        public ?int $id = null,
        #[InList]
        public string $term = '',
        public int $project_id = 0,
        #[InList]
        public ?ProjectViewData $project = null,
        public string $definition = '',
        public ?string $aliases = null,
        public ?string $avoid = null,
        #[InList]
        public string $status = '',
    ) {
    }
}
