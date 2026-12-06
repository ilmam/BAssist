<?php

namespace App\Data;

use App\Attributes\Form;
use App\Attributes\ListForm;
use App\Support\BusinessRuleStatus;
use App\Models\GlossaryTerm;
use Illuminate\Validation\Validator;

class GlossaryTermData extends BaseData
{
    public function __construct(
        public ?int $id = null,
        #[ListForm('text')]
        public string $term = '',
        #[Form('select', 'Project', hideQuick: true)]
        public int $project_id = 0,
        #[Form('textarea')]
        public string $definition = '',
        #[Form('textarea', hideQuick: true)]
        public ?string $aliases = null,
        #[Form('textarea', hideQuick: true)]
        public ?string $avoid = null,
        #[ListForm('select', 'BusinessRuleStatus')]
        public string $status = BusinessRuleStatus::DRAFT,
    ) {
    }

    /** A term is unique within its project, ignoring case; editing a term never trips over itself. */
    public static function after(Validator $validator, array $input): void
    {
        $duplicate = GlossaryTerm::query()
            ->where('project_id', (int) ($input['project_id'] ?? 0))
            ->whereRaw('lower(term) = ?', [mb_strtolower(trim((string) ($input['term'] ?? '')))])
            ->when(! empty($input['id']), fn ($query) => $query->where('id', '!=', (int) $input['id']))
            ->exists();

        if ($duplicate) {
            $validator->errors()->add('term', 'This term already exists in the project. Add the other name to its aliases instead.');
        }
    }
}
