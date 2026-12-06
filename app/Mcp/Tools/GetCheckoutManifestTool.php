<?php

namespace App\Mcp\Tools;

use App\Services\ProjectInsightsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetCheckoutManifestTool extends BAssistTool
{
    protected string $name = 'get-checkout-manifest';

    protected string $title = 'Spine checkout: file list with hashes';

    protected string $description = 'Every file of a project\'s spine checkout with a hash of its content (the first 16 hex characters of the sha256), plus server_time and change_token to save as checked_out_at and change_token in the local MANIFEST.json. Compare the hashes with the local files to learn exactly which files are stale; fetch each with get-checkout-file. Used by /spine-checkout.';

    public function handle(Request $request, ProjectInsightsService $insights): Response|ResponseFactory
    {
        $validated = $request->validate(['project_id' => ['required', 'integer']]);

        return $this->respond(
            fn (): array => $insights->checkoutManifest($insights->project((int) $validated['project_id']))
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->integer()->description('Project id from list-projects.')->required(),
        ];
    }
}
