<?php

namespace App\Data;

use App\Attributes\Hide;
use App\Attributes\InList;

class SequenceDiagramViewData extends BaseData
{
    public function __construct(
        #[Hide]
        public ?int $id = null,
        #[InList]
        public string $title = '',
        public int $project_id = 0,
        #[InList]
        public ?ProjectViewData $project = null,
        public ?string $description = null,
        public ?int $feature_id = null,
        #[InList]
        public ?FeatureViewData $feature = null,
        /** @var list<string> */
        #[Hide]
        public array $participants = [],
        /** @var list<array<string, mixed>> */
        #[Hide]
        public array $messages = [],
        public ?int $status_id = null,
        #[InList]
        public ?StatusViewData $status = null,
    ) {
    }
}
