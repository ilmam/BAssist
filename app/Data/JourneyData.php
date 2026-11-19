<?php

namespace App\Data;

use App\Attributes\Form;
use App\Attributes\ListForm;

class JourneyData extends BaseData
{
    public function __construct(
        public ?int $id = null,

        #[ListForm('text')]
        public string $title = '',

        #[Form('select', 'Project', hideQuick: true)]
        public int $project_id = 0,

        #[ListForm('text', help: 'Who walks this path, for example Sales advisor.')]
        public ?string $actor = null,

        #[Form('textarea', help: 'What the actor wants to achieve by the end of the path.', hideQuick: true)]
        public ?string $goal = null,

        #[ListForm('select', 'Status', hideQuick: true)]
        public ?int $status_id = null,
    ) {
    }
}
