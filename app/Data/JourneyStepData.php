<?php

namespace App\Data;

use App\Attributes\Form;
use App\Attributes\ListForm;

class JourneyStepData extends BaseData
{
    public function __construct(
        public ?int $id = null,

        #[Form('select', 'Project', hideQuick: true)]
        public int $project_id = 0,

        #[ListForm('select', 'Journey')]
        public int $journey_id = 0,

        #[ListForm('number', help: 'Order within the journey. Left at 0, the step goes to the end.')]
        public int $position = 0,

        #[ListForm('select', 'Screen', help: 'The screen the user is on at this step. The diagram label comes from it.')]
        public int $screen_id = 0,

        #[Form('select', 'ScreenElement', help: 'The click on the previous step\'s screen that led here. Checked against that element\'s target screen.', hideQuick: true)]
        public ?int $via_element_id = null,

        #[ListForm('text', help: 'Groups steps in the journey map, for example Pick the rival.')]
        public ?string $phase = null,

        #[Form('textarea', hideQuick: true)]
        public ?string $note = null,
    ) {
    }
}
