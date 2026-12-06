<?php

namespace App\Mcp\Tools;

use App\Services\ProjectInsightsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetCheckoutFileTool extends BAssistTool
{
    protected string $name = 'get-checkout-file';

    protected string $title = 'Spine checkout: one file';

    protected string $description = 'The content of one file of a project\'s spine checkout, with its hash. path is one of the paths get-checkout-manifest lists (for example index.md or features/FE-4.md); an unknown path is an error that lists the valid ones. Write the content exactly as returned. Used by /spine-checkout.';

    public function handle(Request $request, ProjectInsightsService $insights): Response|ResponseFactory
    {
        $validated = $request->validate([
            'project_id' => ['required', 'integer'],
            'path' => ['required', 'string'],
        ]);

        return $this->respond(
            fn (): array => $insights->checkoutFile($insights->project((int) $validated['project_id']), $validated['path'])
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->integer()->description('Project id from list-projects.')->required(),
            'path' => $schema->string()->description('A path from get-checkout-manifest, for example index.md or features/FE-4.md.')->required(),
        ];
    }
}
