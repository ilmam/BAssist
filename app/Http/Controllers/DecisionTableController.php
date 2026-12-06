<?php

namespace App\Http\Controllers;

use App\Models\DecisionTable;

/** Decision tables are edited in a grid on a full page, so every pop-up route goes to the page. */
class DecisionTableController extends CrudController
{
    public function create()
    {
        $form = $this->buildCreateForm();

        return view(model_page_view($this->modelName, 'form'), $this->formViewData($form, 'create'));
    }

    public function edit($id)
    {
        $form = $this->buildEditForm($id);

        return view(model_page_view($this->modelName, 'form'), $this->formViewData($form, 'edit'));
    }

    public function modalCreate()
    {
        return redirect()->route('decision_tables.create');
    }

    public function modalEdit($id)
    {
        return redirect()->route('decision_tables.edit', $id);
    }

    public function modalView($id)
    {
        return redirect()->route('decision_tables.show', $id);
    }

    public function modalQuickCreate()
    {
        return redirect()->route('decision_tables.create');
    }

    public function show($id)
    {
        $dto = $this->modelRepository->getById($id);
        $fields = $dto->getFields(onlyHeaders: false, withPrefix: false, object: $dto);

        return view(model_page_view($this->modelName, 'details'), $this->viewData($dto, $fields, (int) $id));
    }

    /**
     * @param  array{dto: object, formFields: array<string, mixed>}  $form
     * @return array<string, mixed>
     */
    protected function formViewData(array $form, string $operation): array
    {
        $dto = $form['dto'];

        return [
            'dto' => $dto,
            'model' => $this->modelName,
            'formFields' => $form['formFields'],
            'operation' => $operation,
            'table' => $this->grid($dto),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function viewData(object $dto, array $fields, int $id): array
    {
        /** @var DecisionTable $table */
        $table = $this->modelRepository->findModel($id);

        return [
            'dto' => $dto,
            'model' => $this->modelName,
            'fields' => $fields,
            'table' => $table->normalized(),
            'markdown' => $table->markdown(),
        ];
    }

    /**
     * The grid as the editor needs it: at least one condition, one outcome and one row to type into.
     *
     * @return array{conditions: list<string>, outcomes: list<string>, rows: list<array{when: list<string>, then: list<string>, note: string}>}
     */
    protected function grid(object $dto): array
    {
        $table = (new DecisionTable([
            'conditions' => $dto->conditions ?? [],
            'outcomes' => $dto->outcomes ?? [],
            'rows' => $dto->rows ?? [],
        ]))->normalized();

        $table['conditions'] = $table['conditions'] ?: [''];
        $table['outcomes'] = $table['outcomes'] ?: [''];
        $table['rows'] = $table['rows'] ?: [['when' => array_fill(0, count($table['conditions']), ''), 'then' => array_fill(0, count($table['outcomes']), ''), 'note' => '']];

        return $table;
    }
}
