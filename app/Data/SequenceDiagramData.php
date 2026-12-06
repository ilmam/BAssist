<?php

namespace App\Data;

use App\Attributes\Form;
use App\Attributes\Hide;
use App\Attributes\ListForm;
use App\Services\SequenceDiagramNormalizer;
use Illuminate\Validation\Validator;

class SequenceDiagramData extends BaseData
{
    public function __construct(
        public ?int $id = null,

        #[ListForm('text')]
        public string $title = '',

        #[Form('select', 'Project', hideQuick: true)]
        public int $project_id = 0,

        #[Form('textarea', hideQuick: true)]
        public ?string $description = null,

        #[Form('select?', 'Feature', hideQuick: true)]
        public ?int $feature_id = null,

        /** @var list<string> */
        #[Hide]
        public array $participants = [],

        /** @var list<array<string, mixed>> */
        #[Hide]
        public array $messages = [],

        #[ListForm('select', 'Status', hideQuick: true)]
        public ?int $status_id = null,
    ) {
    }

    /** The lists are edited in a custom editor: their shape is checked here, their meaning in after(). */
    public static function rules()
    {
        return [
            'participants' => ['required', 'array', 'min:2'],
            'participants.*' => ['nullable', 'string', 'max:255'],
            'messages' => ['required', 'array', 'min:1'],
            'messages.*' => ['array'],
            'messages.*.from' => ['nullable', 'string', 'max:255'],
            'messages.*.to' => ['nullable', 'string', 'max:255'],
            'messages.*.text' => ['nullable', 'string', 'max:2000'],
            'messages.*.kind' => ['nullable', 'string', 'max:20'],
            'messages.*.note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** What would draw a broken diagram (unknown participants, open groups, blank names) is refused. */
    public static function after(Validator $validator, array $input): void
    {
        $normalizer = app(SequenceDiagramNormalizer::class);
        $normalized = $normalizer->normalize($input['participants'] ?? [], $input['messages'] ?? []);

        foreach ($normalizer->problems($normalized) as $problem) {
            $validator->errors()->add(str_contains($problem, 'articipant') && ! str_contains($problem, 'Message') ? 'participants' : 'messages', $problem);
        }
    }
}
