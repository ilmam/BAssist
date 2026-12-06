<?php

namespace App\Data;

use App\Attributes\Form;
use App\Attributes\Hide;
use App\Attributes\ListForm;
use App\Support\BusinessRuleStatus;
use App\Support\DecisionHitPolicy;

class DecisionTableData extends BaseData
{
    public function __construct(
        public ?int $id = null,

        #[ListForm('text')]
        public string $title = '',

        #[Form('select', 'Project', hideQuick: true)]
        public int $project_id = 0,

        #[Form('textarea', hideQuick: true)]
        public ?string $description = null,

        #[Form('select?', 'BusinessRule', hideQuick: true)]
        public ?int $business_rule_id = null,

        #[Form('select', 'DecisionHitPolicy', hideQuick: true)]
        public string $hit_policy = DecisionHitPolicy::UNIQUE,

        /** @var list<string> */
        #[Hide]
        public array $conditions = [],

        /** @var list<string> */
        #[Hide]
        public array $outcomes = [],

        /** @var list<array<string, mixed>> */
        #[Hide]
        public array $rows = [],

        #[ListForm('select', 'BusinessRuleStatus')]
        public string $status = BusinessRuleStatus::DRAFT,
    ) {
    }

    /** The grid is edited in a custom editor: at least one condition, one outcome and one row; labels not blank or repeated. */
    public static function rules()
    {
        return [
            'conditions' => ['required', 'array', 'min:1'],
            'conditions.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'outcomes' => ['required', 'array', 'min:1'],
            'outcomes.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.when' => ['nullable', 'array'],
            'rows.*.when.*' => ['nullable', 'string', 'max:2000'],
            'rows.*.then' => ['nullable', 'array'],
            'rows.*.then.*' => ['nullable', 'string', 'max:2000'],
            'rows.*.note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
