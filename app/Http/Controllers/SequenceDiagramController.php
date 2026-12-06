<?php

namespace App\Http\Controllers;

use App\Models\SequenceDiagram;

/** Sequence diagrams are edited in a list editor on a full page, so every pop-up route goes to the page. */
class SequenceDiagramController extends CrudController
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
        return redirect()->route('sequence_diagrams.create');
    }

    public function modalEdit($id)
    {
        return redirect()->route('sequence_diagrams.edit', $id);
    }

    public function modalView($id)
    {
        return redirect()->route('sequence_diagrams.show', $id);
    }

    public function modalQuickCreate()
    {
        return redirect()->route('sequence_diagrams.create');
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
            'diagram' => $this->grid($dto),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function viewData(object $dto, array $fields, int $id): array
    {
        /** @var SequenceDiagram $diagram */
        $diagram = $this->modelRepository->findModel($id);

        return [
            'dto' => $dto,
            'model' => $this->modelName,
            'fields' => $fields,
            'diagram' => $diagram->normalized(),
            'mermaid' => $diagram->mermaid(),
        ];
    }

    /**
     * The lists as the editor needs them: at least two participants and one message to type into.
     *
     * @return array{participants: list<string>, messages: list<array<string, mixed>>}
     */
    protected function grid(object $dto): array
    {
        $diagram = (new SequenceDiagram([
            'participants' => $dto->participants ?? [],
            'messages' => $dto->messages ?? [],
        ]))->normalized();

        while (count($diagram['participants']) < 2) {
            $diagram['participants'][] = '';
        }
        $diagram['messages'] = $diagram['messages'] ?: [['from' => '', 'to' => '', 'text' => '', 'kind' => 'call', 'note' => '']];

        return $diagram;
    }
}
