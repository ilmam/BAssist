<?php

namespace App\Http\Controllers\Concerns;

use App\Services\AttachmentService;
use App\Support\AttachableSupport;
use App\Support\DtoMetadata;
use Illuminate\Http\Request;

/**
 * File attachments of a CRUD entity: the upload / download / delete routes and
 * the sync of attachment fields submitted with a form.
 *
 * Expects `$modelName` and `$modelRepository` on the controller.
 */
trait ManagesAttachments
{
    public function storeAttachment(Request $request, $id)
    {
        $this->assertAttachable();
        $validated = $request->validate([
            'file' => ['required', 'file'],
        ]);

        app(AttachmentService::class)->store($this->modelName, (int) $id, $validated['file']);

        return redirect()
            ->route(model_route_name($this->modelName, 'show'), $id)
            ->with('status', __('ui.attachments_saved'));
    }

    public function showAttachment($id, $attachment)
    {
        $this->assertAttachable();

        return app(AttachmentService::class)->download($this->modelName, (int) $id, (int) $attachment);
    }

    public function destroyAttachment($id, $attachment)
    {
        $this->assertAttachable();
        app(AttachmentService::class)->destroy($this->modelName, (int) $id, (int) $attachment);

        return redirect()
            ->route(model_route_name($this->modelName, 'show'), $id)
            ->with('status', __('ui.attachments_deleted'));
    }

    protected function assertAttachable(): void
    {
        if (! AttachableSupport::enabled($this->modelName)) {
            abort(404);
        }
    }

    /**
     * Request keys that belong to attachment fields, not to the entity's DTO.
     *
     * @return list<string>
     */
    protected function attachmentRequestKeys(): array
    {
        $keys = [];

        foreach ($this->attachmentFieldNames() as $name) {
            $keys[] = $name;
            $keys[] = 'remove_'.$name;
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    protected function attachmentFieldNames(): array
    {
        $names = [];
        $dtoClass = $this->modelRepository->editDto ?? '';
        if (! is_string($dtoClass) || $dtoClass === '' || ! class_exists($dtoClass)) {
            return $names;
        }

        foreach (DtoMetadata::for($dtoClass)->formFields() as $name => $args) {
            if (($args[0] ?? '') === 'attachments') {
                $names[] = $name;
            }
        }

        return $names;
    }

    protected function syncAttachments(Request $request, mixed $record, ?int $id = null): void
    {
        if (! AttachableSupport::enabled($this->modelName)) {
            return;
        }

        $id ??= $this->mutationRecordId($record);
        if ($id === null) {
            return;
        }

        $service = app(AttachmentService::class);
        foreach ($this->attachmentFieldNames() as $field) {
            $service->syncFromRequest($this->modelName, $id, $request, $field);
        }
    }
}
