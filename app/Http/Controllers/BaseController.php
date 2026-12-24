<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesListFilters;
use App\Http\Controllers\Concerns\RespondsWithModal;
use App\Services\SpineCascadeService;
use Illuminate\Http\Request;
use App\Models\Concerns\HasEntityNumber;
use App\Support\DtoMetadata;
use App\Support\EntityFormBuilder;
use App\Support\RepositoryResolver;
use App\Support\Validation\EntityValidator;
use App\Http\Controllers\Concerns\ManagesAttachments;
use App\Http\Controllers\Concerns\RespondsAfterMutation;
use App\Support\StickyContext;

/**
 * The CRUD actions every entity shares. A controller that differs overrides one
 * of the hooks, not the action:
 *
 *  - formViewData()   what a create / edit form receives
 *  - cascadeFor()     the lineage shown on a details view
 *  - detailsExtras()  anything else a details view receives
 *  - $queryOverrides  query-string values that pre-fill a create form
 */
class BaseController extends Controller
{
    use ManagesAttachments;
    use ResolvesListFilters;
    use RespondsAfterMutation;
    use RespondsWithModal;

    /** Query-string keys that fill a blank field of a create form. */
    private const QUERY_PREFILL = [
        'stakeholder_need_id',
        'business_objective_id',
        'primary_business_need_id',
        'feature_id',
        'screen_id',
        'change_request_id',
    ];

    public $modelName = '';

    public $modelRepository;

    /**
     * Query-string keys that replace a create form's value, even a filled one.
     *
     * @var list<string>
     */
    protected array $queryOverrides = [];

    public function index(Request $request)
    {
        $result = $this->modelRepository->getFirst();
        $columns = DtoMetadata::for($this->modelRepository->viewDto)->listColumns(withPrefix: true);
        $allowedFilters = $this->allowedListFilters();

        return view(model_page_view($this->modelName, 'list'), [
            'dto' => $result,
            'model' => $this->modelName,
            'columns' => $columns,
            'listFilters' => $this->resolveListFilters($request),
            'allowedListFilters' => $allowedFilters,
        ]);
    }

    public function create()
    {
        return view(
            model_page_view($this->modelName, 'form'),
            $this->formViewData($this->buildCreateForm(), 'create')
        );
    }

    public function modalCreate()
    {
        return $this->respondFormModal($this->formViewData($this->buildCreateForm(), 'create'));
    }

    public function modalQuickCreate()
    {
        $form = $this->buildCreateForm(forQuickCreate: true);
        $data = [
            'dto' => $form['dto'],
            'model' => $this->modelName,
            'formFields' => $form['formFields'],
            'hiddenDefaults' => $form['hiddenDefaults'],
            'operation' => 'create',
            'labelField' => $this->quickCreateLabelField($form['formFields']),
            'sessionColumns' => $this->quickCreateSessionColumns(),
        ];

        return $this->respondModalOrPage(
            model_modal_view($this->modelName, 'quick-create'),
            $data,
            model_page_view($this->modelName, 'form'),
            $this->formViewData($form, 'create')
        );
    }

    public function store(Request $request)
    {
        $this->mergeStickyContextIntoRequest($request);
        $created = $this->modelRepository->save($this->getData($request)->toArray());
        $this->syncAttachments($request, $created);

        return $this->respondAfterMutation($request, $created);
    }

    public function show($id)
    {
        return view(model_page_view($this->modelName, 'details'), $this->detailsViewData($id));
    }

    public function modalView($id)
    {
        $data = $this->detailsViewData($id);

        return $this->respondModalOrPage(
            model_modal_view($this->modelName, 'view'),
            $data,
            model_page_view($this->modelName, 'details'),
            $data
        );
    }

    /**
     * Shared payload for details pages and view modals.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function detailsViewData($id, array $extra = []): array
    {
        $dto = $this->modelRepository->getById($id);
        $fields = $dto->getFields(onlyHeaders: false, withPrefix: false, object: $dto);

        return array_merge([
            'dto' => $dto,
            'model' => $this->modelName,
            'fields' => $fields,
            'cascade' => $this->cascadeFor((int) $id),
        ], $this->detailsExtras($id), $extra);
    }

    protected function cascadeFor(int $id): mixed
    {
        return app(SpineCascadeService::class)->for($this->modelName, $id);
    }

    /** @return array<string, mixed> */
    protected function detailsExtras($id): array
    {
        return [];
    }

    public function modalShow($id)
    {
        return $this->modalDelete($id);
    }

    public function modalDelete($id)
    {
        $dto = $this->modelRepository->getById($id);
        $fields = $dto->getFields(onlyHeaders: false, withPrefix: false, object: $dto);
        $data = ['dto' => $dto, 'model' => $this->modelName, 'fields' => $fields];

        return $this->respondModalOrPage(
            model_modal_view($this->modelName, 'delete'),
            $data,
            model_page_view($this->modelName, 'details'),
            $data
        );
    }

    public function modalEdit($id)
    {
        return $this->respondFormModal($this->formViewData($this->buildEditForm($id), 'edit', (int) $id));
    }

    public function edit($id)
    {
        return view(
            model_page_view($this->modelName, 'form'),
            $this->formViewData($this->buildEditForm($id), 'edit', (int) $id)
        );
    }

    /**
     * @param  array{dto: object, formFields: array<string, mixed>}  $form
     * @param  int|null  $id  The record being edited; null on create.
     * @return array<string, mixed>
     */
    protected function formViewData(array $form, string $operation, ?int $id = null): array
    {
        return [
            'dto' => $form['dto'],
            'model' => $this->modelName,
            'formFields' => $form['formFields'],
            'operation' => $operation,
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function respondFormModal(array $data)
    {
        return $this->respondModalOrPage(
            model_modal_view($this->modelName, 'form'),
            $data,
            model_page_view($this->modelName, 'form'),
            $data
        );
    }

    public function update(Request $request, $id)
    {
        $this->mergeStickyContextIntoRequest($request);
        $updated = $this->modelRepository->save($this->getData($request)->toArray(), $id);

        $this->syncAttachments($request, $updated, (int) $id);

        return $this->respondAfterMutation($request, $updated);
    }

    public function destroy($id)
    {
        $this->modelRepository->delete($id);

        return $this->respondAfterMutation(request());
    }

    /**
     * @param  array<string, mixed>  $formFields
     */
    protected function quickCreateLabelField(array $formFields): string
    {
        foreach (['title', 'name', 'code'] as $candidate) {
            if (array_key_exists($candidate, $formFields)) {
                return $candidate;
            }
        }

        $keys = array_keys($formFields);

        return $keys[0] ?? 'id';
    }

    /**
     * Column keys for the Quick Create session table — same visible fields as
     * the Quick Create form (edit DTO, hideQuick = false), in form order.
     * Prefers entity `code` (BO-1 / BN-1 / …) over raw `id` when available.
     *
     * @return list<string>
     */
    protected function quickCreateSessionColumns(): array
    {
        $columns = array_keys(
            DtoMetadata::for($this->modelRepository->editDto)->quickCreateVisibleFormFields()
        );

        $model = $this->modelRepository->model;
        $usesEntityNumber = in_array(HasEntityNumber::class, class_uses_recursive($model), true);

        if ($usesEntityNumber && ! in_array('code', $columns, true)) {
            array_unshift($columns, 'code');
        }

        if ($columns === []) {
            $columns = $usesEntityNumber ? ['code'] : ['title'];
        }

        return array_values(array_unique($columns));
    }

    /**
     * Validate the submitted form against the entity's edit DTO and build it.
     * All levels of validation live on the DTO (docs/validation.md).
     */
    protected function getData(Request $request)
    {
        return EntityValidator::validate(
            $this->modelRepository->editDto,
            $request->except($this->attachmentRequestKeys())
        );
    }

    protected function buildCreateForm(bool $forQuickCreate = false): array
    {
        $dtoClass = $this->modelRepository->editDto;
        $dto = $dtoClass::from($dtoClass::empty());
        $dto = $this->applyStickyContextDefaults($dto);
        $builder = $this->formBuilder();

        return [
            'dto' => $dto,
            'formFields' => $builder->fields($dtoClass, forQuickCreate: $forQuickCreate),
            'hiddenDefaults' => $forQuickCreate
                ? $builder->quickCreateHiddenDefaults($dtoClass, $dto)
                : [],
        ];
    }

    /**
     * Prefill create forms from sticky workspace/project when those fields exist,
     * then from the query string.
     */
    protected function applyStickyContextDefaults(object $dto): object
    {
        $payload = method_exists($dto, 'toArray') ? $dto->toArray() : [];

        foreach (app(StickyContext::class)->values() as $key => $id) {
            if (array_key_exists($key, $payload) && empty($payload[$key])) {
                $payload[$key] = $id;
            }
        }

        foreach (self::QUERY_PREFILL as $key) {
            $value = (int) request()->query($key, 0);
            if ($value > 0 && array_key_exists($key, $payload) && empty($payload[$key])) {
                $payload[$key] = $value;
            }
        }

        foreach ($this->queryOverrides as $key) {
            $value = (int) request()->query($key, 0);
            if ($value > 0 && array_key_exists($key, $payload)) {
                $payload[$key] = $value;
            }
        }

        return $dto::from($payload);
    }

    /**
     * Inject sticky project/workspace into the request when the submitted
     * payload omitted them (project is no longer a visible form control).
     */
    protected function mergeStickyContextIntoRequest(Request $request): void
    {
        foreach (app(StickyContext::class)->values() as $key => $id) {
            if (! $request->filled($key)) {
                $request->merge([$key => $id]);
            }
        }
    }

    protected function buildEditForm($id): array
    {
        return [
            'dto' => $this->modelRepository->editById($id),
            'formFields' => $this->formBuilder()->fields($this->modelRepository->editDto),
        ];
    }

    protected function formBuilder(): EntityFormBuilder
    {
        return app(EntityFormBuilder::class);
    }

    protected function initiateModelRepository($modelName)
    {
        return RepositoryResolver::make($modelName);
    }
}
