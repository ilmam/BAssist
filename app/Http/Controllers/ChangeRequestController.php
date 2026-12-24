<?php

namespace App\Http\Controllers;

use App\Models\ChangeRequest;
use App\Services\ChangeRequestAffectedService;
use App\Services\ChangeRequestTaintService;
use App\Support\ChangeRequestStatus;
use App\Support\EntityAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ChangeRequestController extends CrudController
{
    /** "Request change" on a Stakeholder Need passes both in the query string. */
    protected array $queryOverrides = ['project_id', 'stakeholder_need_id'];

    public function __construct(
        protected ChangeRequestAffectedService $affected,
        protected ChangeRequestTaintService $taint,
    ) {
    }

    /**
     * The "Approved" status option only exists in the select list so that an
     * already-approved CR can still render its current value. Draft/under-review
     * CRs must go through the dedicated Approve & mark for revision flow, so
     * strip "Approved" from the dropdown for them — otherwise picking it here
     * and saving is rejected by ChangeRequestRepository::assertNoDirectApprove()
     * with a confusing "Save failed" error.
     */
    protected function buildEditForm($id): array
    {
        $form = parent::buildEditForm($id);

        $status = (string) ($form['dto']->status ?? ChangeRequestStatus::DRAFT);
        if (! in_array($status, [ChangeRequestStatus::APPROVED, ChangeRequestStatus::IMPLEMENTED], true)) {
            unset($form['formFields']['status']['list'][ChangeRequestStatus::APPROVED]);
        }

        return $form;
    }

    public function approveTaintForm($id)
    {
        EntityAccess::authorize(auth()->user(), 'ChangeRequest', EntityAccess::UPDATE);

        $changeRequest = $this->modelRepository->findModel((int) $id, ['stakeholderNeed']);
        if (! $this->canApprove($changeRequest)) {
            throw ValidationException::withMessages([
                'status' => __('ui.change_request_cannot_approve'),
            ]);
        }

        $data = [
            'changeRequest' => $changeRequest,
            'candidates' => $this->taint->candidatesFor($changeRequest),
            'submitUrl' => route('change_requests.approve-taint.store', $changeRequest),
        ];

        return $this->respondModalOrPage(
            'pages.change_requests.modals.approve-taint',
            $data,
            'pages.change_requests.approve-taint',
            $data
        );
    }

    public function approveTaintStore(Request $request, $id)
    {
        EntityAccess::authorize(auth()->user(), 'ChangeRequest', EntityAccess::UPDATE);

        $changeRequest = $this->modelRepository->findModel((int) $id);
        $selected = $request->input('taint_items', []);
        if (! is_array($selected)) {
            $selected = [];
        }

        $this->taint->approveAndTaint($changeRequest, $selected);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'message' => __('ui.change_request_approved'),
                'redirect' => model_route('ChangeRequest', 'show', $changeRequest->id),
            ]);
        }

        return redirect()
            ->to(model_route('ChangeRequest', 'show', $changeRequest->id))
            ->with('status', __('ui.change_request_approved'));
    }

    protected function cascadeFor(int $id): mixed
    {
        return $this->affected->cascadeFor($this->modelRepository->findModel($id));
    }

    protected function detailsExtras($id): array
    {
        $changeRequest = $this->modelRepository->findModel((int) $id);

        return [
            'canApprove' => $this->canApprove($changeRequest),
            'approveUrl' => route('change_requests.approve-taint', $changeRequest),
        ];
    }

    protected function canApprove(ChangeRequest $changeRequest): bool
    {
        if (! entity_can('ChangeRequest', EntityAccess::UPDATE)) {
            return false;
        }

        if (! $changeRequest->hasStakeholderNeed()) {
            return false;
        }

        $status = (string) $changeRequest->status;

        return in_array($status, [
            ChangeRequestStatus::DRAFT,
            ChangeRequestStatus::UNDER_REVIEW,
        ], true);
    }
}
