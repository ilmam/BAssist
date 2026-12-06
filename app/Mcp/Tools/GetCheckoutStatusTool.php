<?php

namespace App\Mcp\Tools;

use App\Services\ProjectInsightsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetCheckoutStatusTool extends BAssistTool
{
    protected string $name = 'get-checkout-status';

    protected string $title = 'Spine checkout: fast freshness check';

    protected string $description = 'The fast check for a spine checkout (the requirements written into a code project as files under docs/spine). Returns server_time, latest_change_at and change_token. If change_token equals the one saved in the checkout\'s MANIFEST.json, nothing the checkout reads has changed and it is current; if it differs, the checkout is possibly stale (a new comment also changes it): run get-checkout-manifest for the exact answer. Use it before relying on a checkout for a decision.';

    public function handle(Request $request, ProjectInsightsService $insights): Response|ResponseFactory
    {
        $validated = $request->validate(['project_id' => ['required', 'integer']]);

        return $this->respond(
            fn (): array => $insights->checkoutStatus($insights->project((int) $validated['project_id']))
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->integer()->description('Project id from list-projects.')->required(),
        ];
    }
}
