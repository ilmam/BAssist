<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ListUi;
use App\Http\Controllers\Concerns\ResolvesListFilters;
use Illuminate\Http\Request;
use App\Support\CollectionFlattener;
use Yajra\DataTables\Facades\DataTables;

class BaseApiController extends \App\Http\Controllers\Controller
{
    use ResolvesListFilters;

    public $modelName = '';
    public $modelRepository;

    public function index(Request $request)
    {
        $filters = $this->resolveListFilters($request);
        $page = $this->databasePage($request, $filters);

        $result = $page !== null ? $page['rows'] : $this->modelRepository->getAll($filters);
        $result = app(CollectionFlattener::class)->flatten($result);

        $datatable = DataTables::of($result);

        if ($page !== null) {
            // The rows are already the requested page; the totals come from the database.
            $datatable->skipPaging()->setTotalRecords($page['total'])->setFilteredRecords($page['total']);
        }

        $rawColumns = ListUi::rawHtmlColumns($result);
        if ($rawColumns !== []) {
            $datatable->rawColumns($rawColumns);
        }

        return $datatable->make(true);
    }

    /**
     * The requested page straight from the database, when the request can be
     * answered there: it asks for a page, has no search text, and is ordered
     * by a stored column (or not at all). Searching and ordering by computed
     * fields still need every row, so those requests return null and take the
     * in-memory path. See docs/lists.md.
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, rows: mixed}|null
     */
    protected function databasePage(Request $request, array $filters): ?array
    {
        $length = (int) $request->input('length', 0);

        if ($length < 1 || trim((string) $request->input('search.value', '')) !== '') {
            return null;
        }

        $columns = (array) $request->input('columns', []);

        foreach ($columns as $column) {
            if (trim((string) data_get($column, 'search.value', '')) !== '') {
                return null;
            }
        }

        $orders = array_values((array) $request->input('order', []));

        if (count($orders) > 1) {
            return null;
        }

        $orderBy = null;
        $direction = 'asc';

        if ($orders !== []) {
            $field = data_get($columns, data_get($orders[0], 'column').'.data');
            $orderBy = is_string($field) && $field !== '' ? $this->modelRepository->sortableColumn($field) : null;

            if ($orderBy === null) {
                return null;
            }

            $direction = (string) data_get($orders[0], 'dir', 'asc');
        }

        return $this->modelRepository->getPage($filters, (int) $request->input('start', 0), $length, $orderBy, $direction);
    }

    public function store(Request $request)
    {
        $newModel = $this->modelRepository->createFromInput($request->all());

        return response()->json($newModel, 201);
    }

    public function show($id)
    {
        $result = $this->modelRepository->getById($id);

        return response()->json($result);
    }

    public function update(Request $request, $id)
    {
        $this->modelRepository->updateFromInput($id, $request->all());

        return response()->json(['success' => true]);
    }

    public function destroy($id)
    {
        $this->modelRepository->delete($id);

        return response()->json(['success' => true]);
    }

}
