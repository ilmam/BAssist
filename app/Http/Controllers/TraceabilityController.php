<?php

namespace App\Http\Controllers;

use App\Services\TraceabilityGraphService;

use App\Services\TraceabilityMatrixService;
use App\Support\EntityAccess;
use App\Support\DataVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TraceabilityController extends Controller
{
    public function __construct(protected TraceabilityMatrixService $matrix)
    {
    }

    public function index(Request $request): View
    {
        $this->authorizeView();

        $matrix = $this->cachedMatrix($request);

        $graphService = app(TraceabilityGraphService::class);
        $viewMode = $request->query('view') === 'graph' ? 'graph' : 'table';

        return view('pages.traceability.matrix', [
            'viewMode' => $viewMode,
            'coverage' => $graphService->coverage($matrix['rows']),
            'graph' => $viewMode === 'graph' ? $graphService->graph($matrix['rows']) : null,
            'rows' => $matrix['rows'],
            'summary' => $matrix['summary'],
            'gap_counts' => $matrix['gap_counts'] ?? [],
            'projects' => $matrix['projects'],
            'filters' => $matrix['filters'],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizeView();

        $matrix = $this->cachedMatrix($request);
        $filename = 'traceability-matrix-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($matrix): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Project',
                'Project Code',
                'Need Code',
                'Business Need',
                'Objective Code',
                'Business Objective',
                'Stakeholder Need Code',
                'Stakeholder Need',
                'Feature Code',
                'Feature',
                'Scenarios',
                'Covering Scenario',
                'Functional Requirement Code',
                'Functional Requirement',
                'Process Step Code',
                'Process Step',
                'Swimlane Flow',
                'Stakeholders',
                'Gaps',
            ]);

            foreach ($matrix['rows'] as $row) {
                fputcsv($handle, [
                    $row['project_name'] ?? '',
                    $row['project_code'] ?? '',
                    $row['need_code'] ?? '',
                    $row['need_title'] ?? '',
                    $row['objective_code'] ?? '',
                    $row['objective_title'] ?? '',
                    $row['stakeholder_need_code'] ?? '',
                    $row['stakeholder_need_title'] ?? '',
                    $row['feature_code'] ?? '',
                    $row['feature_title'] ?? (! empty($row['deferred_this_release']) ? __('ui.matrix_deferred_this_release') : ''),
                    $row['scenarios_count'] ?? '',
                    $row['scenario_title'] ?? '',
                    $row['functional_requirement_code'] ?? '',
                    $row['functional_requirement_title'] ?? '',
                    $row['process_step_code'] ?? $row['design_artifact_code'] ?? '',
                    $row['process_step_label'] ?? $row['design_artifact_label'] ?? '',
                    $row['process_step_flow_title'] ?? $row['design_artifact_flow_title'] ?? '',
                    implode('; ', $row['stakeholder_names'] ?? []),
                    implode('; ', $row['gaps'] ?? []),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Building the matrix walks the whole spine, so a result is reused per user and filter set
     * until a tracked record changes (DataVersion) or the TTL passes.
     *
     * @return array<string, mixed>
     */
    protected function cachedMatrix(Request $request): array
    {
        $filters = $request->only(['project_id', 'orphans_only', 'gap']);
        // The matrix falls back to the sticky project and workspace, so they are part of the key.
        $filters['_sticky_project'] = app(\App\Support\ProjectContext::class)->id();
        $filters['_sticky_workspace'] = app(\App\Support\WorkspaceContext::class)->id();
        ksort($filters);
        $key = 'traceability.matrix.u'.(auth()->id() ?? 0).'.v'.DataVersion::current().'.'.md5(json_encode($filters));

        return Cache::remember($key, 300, fn () => $this->matrix->build($request->only(['project_id', 'orphans_only', 'gap'])));
    }

    protected function authorizeView(): void
    {
        $user = auth()->user();

        $canView = EntityAccess::can($user, 'BusinessNeed', EntityAccess::VIEW)
            || EntityAccess::can($user, 'BusinessObjective', EntityAccess::VIEW)
            || EntityAccess::can($user, 'StakeholderNeed', EntityAccess::VIEW)
            || EntityAccess::can($user, 'Feature', EntityAccess::VIEW)
            || EntityAccess::can($user, 'FunctionalRequirement', EntityAccess::VIEW);

        if (! $canView) {
            EntityAccess::authorize($user, 'BusinessNeed', EntityAccess::VIEW);
        }
    }
}
