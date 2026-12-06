<?php

namespace App\Data;

use App\Attributes\Hide;
use App\Attributes\InList;

class DecisionTableViewData extends BaseData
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
        public ?int $business_rule_id = null,
        #[InList]
        public ?BusinessRuleViewData $business_rule = null,
        #[InList]
        public string $hit_policy = '',
        /** @var list<string> */
        #[Hide]
        public array $conditions = [],
        /** @var list<string> */
        #[Hide]
        public array $outcomes = [],
        /** @var list<array<string, mixed>> */
        #[Hide]
        public array $rows = [],
        #[InList]
        public string $status = '',
    ) {
    }
}
