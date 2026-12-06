<?php

namespace Tests\Feature;

use App\Mcp\Servers\BAssistServer;
use App\Mcp\Tools\AddCommentTool;
use App\Mcp\Tools\CreateRecordTool;
use App\Mcp\Tools\DeleteRecordTool;
use App\Mcp\Tools\DescribeEntityTool;
use App\Mcp\Tools\GetAttachmentTool;
use App\Mcp\Tools\GetCheckoutFileTool;
use App\Mcp\Tools\GetCheckoutManifestTool;
use App\Mcp\Tools\GetCheckoutStatusTool;
use App\Mcp\Tools\GetGherkinTool;
use App\Mcp\Tools\GetLineageTool;
use App\Mcp\Tools\GetProcessFlowTool;
use App\Mcp\Tools\GetReadinessTool;
use App\Mcp\Tools\LinkBriefProjectTool;
use App\Mcp\Tools\GetRecordTool;
use App\Mcp\Tools\ListCommentsTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\GetAcceptancePlanTool;
use App\Mcp\Tools\ListRecordsTool;
use App\Mcp\Tools\UpdateRecordTool;
use App\Models\ActivityLog;
use App\Models\BusinessNeed;
use App\Models\BusinessObjective;
use App\Models\Comment;
use App\Models\Feature;
use App\Models\FunctionalRequirement;
use App\Models\Project;
use App\Models\Role;
use App\Models\RoleEntityPermission;
use App\Models\Scenario;
use App\Models\StakeholderNeed;
use App\Models\SwimlaneFlow;
use App\Models\SwimlaneFlowStep;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CommentService;
use App\Services\ProjectReadinessService;
use App\Support\ApiTokenAbility;
use App\Support\CommentStatus;
use App\Support\EntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The MCP endpoint (docs/mcp.md). An assistant acts as the token's owner, so
 * tenant isolation, role permissions and token abilities must all hold, and
 * what it changes must be labelled in the record history.
 */
class McpServerTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{tenant: Tenant, workspace: Workspace, project: Project, need: StakeholderNeed, fr: FunctionalRequirement, feature: Feature} */
    protected array $a;

    /** @var array{tenant: Tenant, workspace: Workspace, project: Project, need: StakeholderNeed, fr: FunctionalRequirement, feature: Feature} */
    protected array $b;

    protected User $userA;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(\Laravel\Mcp\Server::class)) {
            $this->markTestSkipped('laravel/mcp is not installed. Run: composer require laravel/mcp');
        }

        $this->a = $this->seedTenant('Alpha');
        $this->b = $this->seedTenant('Bravo');

        // A super-admin who belongs to a tenant is confined to it (see Tenancy).
        $role = Role::query()->create(['name' => 'Super Admin', 'slug' => EntityAccess::SUPER_ADMIN_SLUG]);
        $this->userA = User::factory()->create([
            'role_id' => $role->id,
            'tenant_id' => $this->a['tenant']->id,
            'workspace_id' => $this->a['workspace']->id,
        ]);
    }

    // --- Tools called directly, as a user -----------------------------------

    public function test_list_projects_shows_only_the_users_tenant(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(ListProjectsTool::class)
            ->assertOk()
            ->assertSee('Alpha project')
            ->assertDontSee('Bravo project');
    }

    public function test_readiness_for_own_project_and_not_found_for_a_foreign_one(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(GetReadinessTool::class, ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertSee(['total_gaps', 'spine']);

        BAssistServer::actingAs($this->userA)
            ->tool(GetReadinessTool::class, ['project_id' => $this->b['project']->id])
            ->assertHasErrors();
    }

    public function test_lineage_and_gherkin(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(GetLineageTool::class, ['entity' => 'Feature', 'id' => $this->a['feature']->id])
            ->assertOk()
            ->assertSee('lineage');

        BAssistServer::actingAs($this->userA)
            ->tool(GetGherkinTool::class, ['feature_id' => $this->a['feature']->id])
            ->assertOk()
            ->assertSee('Alpha scenario');

        BAssistServer::actingAs($this->userA)
            ->tool(GetGherkinTool::class, ['feature_id' => $this->b['feature']->id])
            ->assertHasErrors();

        BAssistServer::actingAs($this->userA)
            ->tool(GetGherkinTool::class, [])
            ->assertHasErrors();
    }

    // --- the spine checkout tools (docs/superpowers/specs/2026-12-06-spine-checkout-design.md) ---

    public function test_checkout_status_reports_server_time_and_change_token_and_not_found_for_a_foreign_project(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutStatusTool::class, ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertSee(['server_time', 'latest_change_at', 'change_token']);

        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutStatusTool::class, ['project_id' => $this->b['project']->id])
            ->assertHasErrors();
    }

    public function test_checkout_status_token_moves_when_the_project_changes(): void
    {
        $token = fn (): string => app(\App\Services\SpineCheckout\SpineCheckoutService::class)
            ->changeState($this->a['project']->fresh())['token'];

        $before = $token();
        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutStatusTool::class, ['project_id' => $this->a['project']->id])
            ->assertSee($before);

        \Illuminate\Support\Carbon::setTestNow(now()->addMinute());
        $this->a['fr']->update(['title' => 'Changed requirement']);
        \Illuminate\Support\Carbon::setTestNow();

        $after = $token();
        $this->assertNotSame($before, $after);
        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutStatusTool::class, ['project_id' => $this->a['project']->id])
            ->assertSee($after)
            ->assertDontSee($before);
    }

    public function test_checkout_manifest_lists_files_and_hashes_for_own_project_and_not_found_for_a_foreign_one(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutManifestTool::class, ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertSee(['index.md', 'need-chain.md', 'features/FE-1.md', 'source_hash', 'server_time', 'change_token']);

        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutManifestTool::class, ['project_id' => $this->b['project']->id])
            ->assertHasErrors();
    }

    public function test_checkout_file_returns_content_and_the_matching_hash(): void
    {
        $content = app(\App\Services\SpineCheckout\SpineCheckoutService::class)
            ->file($this->a['project']->fresh(), 'features/FE-1.md');

        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutFileTool::class, ['project_id' => $this->a['project']->id, 'path' => 'features/FE-1.md'])
            ->assertOk()
            ->assertSee(['Alpha scenario', \App\Services\SpineCheckout\SpineCheckoutService::hash($content)]);

        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutFileTool::class, ['project_id' => $this->b['project']->id, 'path' => 'features/FE-1.md'])
            ->assertHasErrors();
    }

    public function test_checkout_file_with_an_unknown_path_is_an_error_that_lists_valid_paths(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutFileTool::class, ['project_id' => $this->a['project']->id, 'path' => '../.env'])
            ->assertHasErrors(['Unknown checkout file', 'index.md']);

        BAssistServer::actingAs($this->userA)
            ->tool(GetCheckoutFileTool::class, ['project_id' => $this->a['project']->id])
            ->assertHasErrors();
    }

    public function test_checkout_tools_are_read_tools_a_read_only_token_may_call(): void
    {
        foreach ([GetCheckoutStatusTool::class, GetCheckoutManifestTool::class, GetCheckoutFileTool::class] as $tool) {
            $annotations = (new \ReflectionClass($tool))->getAttributes(\Laravel\Mcp\Server\Tools\Annotations\IsReadOnly::class);
            $this->assertCount(1, $annotations, $tool.' must be marked read-only');
        }
        $this->assertContains(GetCheckoutManifestTool::class, (new \ReflectionClass(BAssistServer::class))->getDefaultProperties()['tools']);
    }

    public function test_deprecated_features_are_not_input_and_requirements_stand_in(): void
    {
        (new \Database\Seeders\StatusPrioritySeeder)->run();
        $this->a['fr']->update(['acceptance_criteria' => "Ticket is created\nRequester is told"]);
        $this->a['feature']->update(['status_id' => \App\Support\EntityStatus::id(\App\Support\EntityStatus::DEPRECATED)]);

        // By id: refused.
        BAssistServer::actingAs($this->userA)
            ->tool(GetGherkinTool::class, ['feature_id' => $this->a['feature']->id])
            ->assertHasErrors();

        // Whole project: no feature, so the live functional requirements stand in.
        BAssistServer::actingAs($this->userA)
            ->tool(GetGherkinTool::class, ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertSee(['functional_requirements', 'Ticket is created'])
            ->assertDontSee('Alpha scenario');

        // Acceptance plan has no BDD rows from the deprecated feature.
        BAssistServer::actingAs($this->userA)
            ->tool(GetAcceptancePlanTool::class, ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertDontSee('Alpha scenario');

        // Lists leave it out unless asked.
        BAssistServer::actingAs($this->userA)
            ->tool(ListRecordsTool::class, ['entity' => 'Feature', 'project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertDontSee($this->a['feature']->title);
        BAssistServer::actingAs($this->userA)
            ->tool(ListRecordsTool::class, ['entity' => 'Feature', 'project_id' => $this->a['project']->id, 'include_deprecated' => true])
            ->assertOk()
            ->assertSee($this->a['feature']->title);
    }

    public function test_process_flow_is_mermaid_with_step_code_ids_and_a_trace(): void
    {
        $flow = SwimlaneFlow::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Place bid']);
        $rows = [
            ['lane' => 'Bidder', 'type' => 'start', 'label' => 'Open auction', 'from_label' => null, 'line_title' => null],
            ['lane' => 'Bidder', 'type' => 'process', 'label' => 'Enter bid', 'from_label' => 'Open auction', 'line_title' => null],
            ['lane' => 'System', 'type' => 'decision', 'label' => 'Bid high enough?', 'from_label' => 'Enter bid', 'line_title' => null],
            ['lane' => 'System', 'type' => 'process', 'label' => 'Record bid', 'from_label' => 'Bid high enough?', 'line_title' => 'yes'],
        ];
        $steps = [];
        foreach ($rows as $position => $row) {
            $steps[] = SwimlaneFlowStep::query()->create($row + [
                'swimlane_flow_id' => $flow->id,
                'project_id' => $this->a['project']->id,
                'position' => $position,
                'stakeholder_need_id' => in_array($row['type'], ['process', 'decision'], true) ? $this->a['need']->id : null,
            ]);
        }
        $this->a['fr']->update(['swimlane_flow_step_id' => $steps[3]->id]);

        BAssistServer::actingAs($this->userA)
            ->tool(GetProcessFlowTool::class, ['id' => $flow->id])
            ->assertOk()
            ->assertSee(['swimlane-beta', 'PS_2', 'PS_3 -->|yes| PS_4', $steps[3]->code.' '.$this->a['need']->code.', '.$this->a['fr']->code])
            ->assertDontSee('style ');

        BAssistServer::actingAs($this->userA)
            ->tool(GetProcessFlowTool::class, ['id' => 999999])
            ->assertHasErrors();
    }

    public function test_screen_attachments_are_listed_and_readable_through_get_attachment(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $screen = \App\Models\Screen::query()->create(['title' => 'Alpha screen', 'project_id' => $this->a['project']->id]);
        $this->actingAs($this->userA);
        $service = app(\App\Services\AttachmentService::class);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $image = $service->store('Screen', $screen->id, \Illuminate\Http\UploadedFile::fake()->createWithContent('wireframe.png', $png));
        $text = $service->store('Screen', $screen->id, \Illuminate\Http\UploadedFile::fake()->createWithContent('login.puml', "@startsalt\n{+ <b>Login\n[OK]\n}\n@endsalt"));

        BAssistServer::actingAs($this->userA)
            ->tool(GetRecordTool::class, ['entity' => 'Screen', 'id' => $screen->id])
            ->assertOk()
            ->assertSee(['attachments', 'wireframe.png', 'login.puml']);

        BAssistServer::actingAs($this->userA)
            ->tool(GetAttachmentTool::class, ['entity' => 'Screen', 'id' => $screen->id, 'attachment_id' => $image->id])
            ->assertOk()
            ->assertSee('wireframe.png');

        BAssistServer::actingAs($this->userA)
            ->tool(GetAttachmentTool::class, ['entity' => 'Screen', 'id' => $screen->id, 'attachment_id' => $text->id])
            ->assertOk()
            ->assertSee('@startsalt');

        // An attachment id that belongs to nothing here is not found.
        BAssistServer::actingAs($this->userA)
            ->tool(GetAttachmentTool::class, ['entity' => 'Screen', 'id' => $screen->id, 'attachment_id' => 999999])
            ->assertHasErrors();
    }

    public function test_an_html_attachment_is_returned_as_cleaned_markup(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $screen = \App\Models\Screen::query()->create(['title' => 'Alpha screen', 'project_id' => $this->a['project']->id]);
        $this->actingAs($this->userA);
        $html = '<html><head><style>.a{color:red}</style><script>alert(1)</script></head>'
            .'<body><!-- note --><form><label>Part number</label>'
            .'<input type="text" placeholder="Enter part number" style="width:10px"><button>Submit request</button></form></body></html>';
        $file = app(\App\Services\AttachmentService::class)->store(
            'Screen',
            $screen->id,
            \Illuminate\Http\UploadedFile::fake()->createWithContent('intake.html', $html),
        );

        BAssistServer::actingAs($this->userA)
            ->tool(GetAttachmentTool::class, ['entity' => 'Screen', 'id' => $screen->id, 'attachment_id' => $file->id])
            ->assertOk()
            ->assertSee(['Part number', 'Enter part number', 'Submit request', 'type="text"'])
            ->assertDontSee(['alert(1)', 'color:red', 'note -->', 'width:10px']);
    }

    public function test_a_pdf_attachment_is_read_or_refused_with_a_clear_message(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $screen = \App\Models\Screen::query()->create(['title' => 'Alpha screen', 'project_id' => $this->a['project']->id]);
        $this->actingAs($this->userA);
        $pdf = app(\App\Services\AttachmentService::class)->store(
            'Screen',
            $screen->id,
            \Illuminate\Http\UploadedFile::fake()->createWithContent('wireframe.pdf', "%PDF-1.4\n1 0 obj<</Type/Page>>endobj\n%%EOF"),
        );

        // Whatever renderer this machine has, the tool answers with pages, text, or a message that says what to do instead.
        BAssistServer::actingAs($this->userA)
            ->tool(GetAttachmentTool::class, ['entity' => 'Screen', 'id' => $screen->id, 'attachment_id' => $pdf->id])
            ->assertSee('wireframe.pdf');
    }

    public function test_the_screen_from_attachment_prompt_names_the_project_and_the_tools(): void
    {
        BAssistServer::actingAs($this->userA)
            ->prompt(\App\Mcp\Prompts\ScreenFromAttachmentPrompt::class, ['project' => 'Demo Parts Digital Intake', 'screen' => 'Request form'])
            ->assertOk()
            ->assertSee(['Demo Parts Digital Intake', 'Request form', 'get-attachment', 'update-record']);
    }

    public function test_the_update_gherkin_prompt_names_the_project_scope_and_the_tools(): void
    {
        BAssistServer::actingAs($this->userA)
            ->prompt(\App\Mcp\Prompts\UpdateGherkinPrompt::class, ['project' => 'Demo Parts Digital Intake', 'scope' => 'FR-004'])
            ->assertOk()
            ->assertSee(['Demo Parts Digital Intake', 'FR-004', 'get-gherkin', 'create-record', 'update-record', 'add-comment']);
    }

    public function test_feature_and_scenario_lists_show_when_they_were_created_and_updated(): void
    {
        foreach (['Feature', 'Scenario'] as $entity) {
            BAssistServer::actingAs($this->userA)
                ->tool(\App\Mcp\Tools\ListRecordsTool::class, ['entity' => $entity])
                ->assertOk()
                ->assertSee(['created_at', 'updated_at']);
        }
    }

    public function test_get_attachment_does_not_cross_tenants(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $foreign = \App\Models\Screen::query()->create(['title' => 'Bravo screen', 'project_id' => $this->b['project']->id]);
        $file = \App\Models\Attachment::query()->create([
            'attachable_type' => $foreign->getMorphClass(),
            'attachable_id' => $foreign->id,
            'original_name' => 'secret.txt',
            'disk' => 'local',
            'path' => 'attachments/screen/'.$foreign->id.'/secret.txt',
            'mime' => 'text/plain',
            'size' => 6,
        ]);
        \Illuminate\Support\Facades\Storage::disk('local')->put($file->path, 'secret');

        BAssistServer::actingAs($this->userA)
            ->tool(GetAttachmentTool::class, ['entity' => 'Screen', 'id' => $foreign->id, 'attachment_id' => $file->id])
            ->assertHasErrors()
            ->assertDontSee('secret');
    }

    public function test_describe_entity_advertises_the_entities_of_a_data_dictionary(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class, ['entity' => 'DataDictionary'])
            ->assertOk()
            ->assertSee(['entities', 'is_pk', 'references']);
    }

    public function test_describe_entity_lists_entities_and_fields(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class)
            ->assertOk()
            ->assertSee('StakeholderNeed')
            ->assertDontSee('"Tenant"');

        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class, ['entity' => 'functional_requirements'])
            ->assertOk()
            ->assertSee(['acceptance_criteria', 'stakeholder_need_id', 'required']);

        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class, ['entity' => 'Tenant'])
            ->assertHasErrors();
    }

    public function test_list_and_get_records_stay_inside_the_tenant(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(ListRecordsTool::class, ['entity' => 'StakeholderNeed'])
            ->assertOk()
            ->assertSee('Alpha need')
            ->assertDontSee('Bravo need');

        BAssistServer::actingAs($this->userA)
            ->tool(ListRecordsTool::class, ['entity' => 'StakeholderNeed', 'search' => 'no such thing'])
            ->assertOk()
            ->assertDontSee('Alpha need');

        BAssistServer::actingAs($this->userA)
            ->tool(GetRecordTool::class, ['entity' => 'FunctionalRequirement', 'id' => $this->a['fr']->id])
            ->assertOk()
            ->assertSee('Alpha requirement');

        BAssistServer::actingAs($this->userA)
            ->tool(GetRecordTool::class, ['entity' => 'FunctionalRequirement', 'id' => $this->b['fr']->id])
            ->assertHasErrors();
    }

    public function test_a_brief_is_listed_created_and_shows_its_projects(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class, ['entity' => 'Brief'])
            ->assertOk()
            ->assertSee(['workspace_id', 'ask', 'received_at']);

        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, [
                'entity' => 'Brief',
                'data' => [
                    'workspace_id' => $this->a['workspace']->id,
                    'title' => 'Dealer portal ask',
                    'ask' => 'Build us an app for dealers',
                    'source_type' => 'email',
                    'status' => 'received',
                ],
            ])
            ->assertOk()
            ->assertSee('Dealer portal ask');

        $brief = \App\Models\Brief::query()->where('title', 'Dealer portal ask')->sole();
        $brief->projects()->attach($this->a['project']->id, ['scope_note' => 'Phase one']);

        BAssistServer::actingAs($this->userA)
            ->tool(GetRecordTool::class, ['entity' => 'Brief', 'id' => $brief->id])
            ->assertOk()
            ->assertSee(['Phase one', $this->a['project']->name]);

        BAssistServer::actingAs($this->userA)
            ->tool(ListRecordsTool::class, ['entity' => 'Brief'])
            ->assertOk()
            ->assertSee('Dealer portal ask');
    }

    public function test_a_brief_links_unlinks_and_starts_projects_through_mcp(): void
    {
        $brief = \App\Models\Brief::query()->create([
            'title' => 'Dealer portal ask',
            'workspace_id' => $this->a['workspace']->id,
            'ask' => 'Build us an app for dealers',
        ]);

        BAssistServer::actingAs($this->userA)
            ->tool(LinkBriefProjectTool::class, [
                'action' => 'link',
                'brief_id' => $brief->id,
                'project_id' => $this->a['project']->id,
                'scope_note' => 'Phase one',
            ])
            ->assertOk()
            ->assertSee('Phase one');

        BAssistServer::actingAs($this->userA)
            ->tool(LinkBriefProjectTool::class, [
                'action' => 'create_project',
                'brief_id' => $brief->id,
                'name' => 'Dealer app',
                'scope_note' => 'Phase two',
            ])
            ->assertOk()
            ->assertSee('Dealer app');
        $this->assertCount(2, $brief->fresh()->projects);

        BAssistServer::actingAs($this->userA)
            ->tool(LinkBriefProjectTool::class, [
                'action' => 'unlink',
                'brief_id' => $brief->id,
                'project_id' => $this->a['project']->id,
            ])
            ->assertOk();
        $this->assertCount(1, $brief->fresh()->projects);

        // Another organisation's project and brief are not reachable.
        BAssistServer::actingAs($this->userA)
            ->tool(LinkBriefProjectTool::class, [
                'action' => 'link',
                'brief_id' => $brief->id,
                'project_id' => $this->b['project']->id,
            ])
            ->assertHasErrors();

        $brief->update(['status' => 'declined', 'status_reason' => 'Out of scope']);
        BAssistServer::actingAs($this->userA)
            ->tool(LinkBriefProjectTool::class, [
                'action' => 'create_project',
                'brief_id' => $brief->id,
                'name' => 'Not allowed',
            ])
            ->assertHasErrors();
        $this->assertSame(0, \App\Models\Project::query()->where('name', 'Not allowed')->count());
    }

    public function test_create_record_validates_and_links_lineage(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, [
                'entity' => 'FunctionalRequirement',
                'data' => [
                    'project_id' => $this->a['project']->id,
                    'stakeholder_need_id' => $this->a['need']->id,
                    'title' => 'Export inquiries',
                    'statement' => 'The system shall export inquiries.',
                ],
            ])
            ->assertOk()
            ->assertSee('Export inquiries');

        $created = FunctionalRequirement::query()->where('title', 'Export inquiries')->sole();
        $this->assertSame($this->a['need']->id, (int) $created->stakeholder_need_id);

        // Missing required fields: nothing is saved.
        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, [
                'entity' => 'FunctionalRequirement',
                'data' => ['project_id' => $this->a['project']->id],
            ])
            ->assertHasErrors();
        $this->assertSame(2, FunctionalRequirement::query()->count());
    }

    public function test_create_record_cannot_reference_another_tenant(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, [
                'entity' => 'FunctionalRequirement',
                'data' => [
                    'project_id' => $this->b['project']->id,
                    'stakeholder_need_id' => $this->b['need']->id,
                    'title' => 'Planted',
                    'statement' => 'Planted.',
                ],
            ])
            ->assertHasErrors();

        $this->assertSame(0, FunctionalRequirement::withoutGlobalScopes()->where('title', 'Planted')->count());
    }

    public function test_update_record_changes_only_the_fields_sent(): void
    {
        $fr = $this->a['fr'];

        BAssistServer::actingAs($this->userA)
            ->tool(UpdateRecordTool::class, [
                'entity' => 'FunctionalRequirement',
                'id' => $fr->id,
                'data' => ['acceptance_criteria' => 'Given a dealer, the answer arrives within a day.'],
            ])
            ->assertOk();

        $fr->refresh();
        $this->assertSame('Given a dealer, the answer arrives within a day.', $fr->acceptance_criteria);
        $this->assertSame('Alpha requirement', $fr->title);
        $this->assertSame('The system shall serve Alpha.', $fr->statement);
        $this->assertSame($this->a['need']->id, (int) $fr->stakeholder_need_id);

        BAssistServer::actingAs($this->userA)
            ->tool(UpdateRecordTool::class, [
                'entity' => 'FunctionalRequirement',
                'id' => $this->b['fr']->id,
                'data' => ['title' => 'Hijacked'],
            ])
            ->assertHasErrors();
        $this->assertSame('Bravo requirement', FunctionalRequirement::withoutGlobalScopes()->find($this->b['fr']->id)->title);
    }

    public function test_update_keeps_an_objectives_link_to_its_business_need(): void
    {
        $objective = BusinessObjective::query()->where('project_id', $this->a['project']->id)->sole();
        $needId = $objective->businessNeeds()->sole()->id;

        BAssistServer::actingAs($this->userA)
            ->tool(UpdateRecordTool::class, [
                'entity' => 'BusinessObjective',
                'id' => $objective->id,
                'data' => ['success_measure' => 'Answers within one working day.'],
            ])
            ->assertOk();

        $objective->refresh();
        $this->assertSame('Answers within one working day.', $objective->success_measure);
        $this->assertSame([$needId], $objective->businessNeeds()->pluck('business_needs.id')->all());
    }

    public function test_delete_record(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(DeleteRecordTool::class, ['entity' => 'FunctionalRequirement', 'id' => $this->a['fr']->id])
            ->assertOk();

        $this->assertNull(FunctionalRequirement::query()->find($this->a['fr']->id));
    }

    public function test_role_permissions_apply_to_tools(): void
    {
        $role = Role::query()->create(['name' => 'Viewer', 'slug' => 'viewer']);
        RoleEntityPermission::query()->create([
            'role_id' => $role->id,
            'entity' => 'FunctionalRequirement',
            'can_view' => true,
            'can_create' => false,
            'can_update' => false,
            'can_delete' => false,
        ]);
        $viewer = User::factory()->create([
            'role_id' => $role->id,
            'tenant_id' => $this->a['tenant']->id,
            'workspace_id' => $this->a['workspace']->id,
        ]);

        BAssistServer::actingAs($viewer)
            ->tool(GetRecordTool::class, ['entity' => 'FunctionalRequirement', 'id' => $this->a['fr']->id])
            ->assertOk();

        BAssistServer::actingAs($viewer)
            ->tool(UpdateRecordTool::class, [
                'entity' => 'FunctionalRequirement',
                'id' => $this->a['fr']->id,
                'data' => ['title' => 'Changed'],
            ])
            ->assertHasErrors();

        BAssistServer::actingAs($viewer)
            ->tool(GetReadinessTool::class, ['project_id' => $this->a['project']->id])
            ->assertHasErrors();

        $this->assertSame('Alpha requirement', $this->a['fr']->fresh()->title);
    }

    // --- Findings as comments ---------------------------------------------------

    public function test_a_finding_is_a_comment_on_the_record_it_concerns(): void
    {
        $fr = $this->a['fr'];

        BAssistServer::actingAs($this->userA)
            ->tool(AddCommentTool::class, [
                'entity' => 'FunctionalRequirement',
                'id' => $fr->id,
                'body' => 'Finding: no minimum bid increment is specified. Observed: any amount is accepted. Suggested: a setting. Evidence: verified.',
            ])
            ->assertOk()
            ->assertSee(['no minimum bid increment', 'Alpha requirement']);

        $thread = Comment::withoutGlobalScopes()->sole();
        $this->assertSame(FunctionalRequirement::class, $thread->commentable_type);
        $this->assertSame($this->a['project']->id, (int) $thread->project_id);
        $this->assertSame($this->userA->id, (int) $thread->user_id);

        // It shows on the project, on the record's lineage, and in readiness.
        BAssistServer::actingAs($this->userA)
            ->tool(ListCommentsTool::class, ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertSee('no minimum bid increment');

        BAssistServer::actingAs($this->userA)
            ->tool(GetLineageTool::class, ['entity' => 'FunctionalRequirement', 'id' => $fr->id])
            ->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('open_comments', 1)->etc());

        $this->actingAs($this->userA);
        $item = collect(app(ProjectReadinessService::class)->forProject($this->a['project'])['items'])
            ->firstWhere('key', 'comments_awaiting_answer');
        $this->assertSame(1, $item['count']);
    }

    public function test_resolving_is_done_by_a_person_and_then_the_finding_drops_out(): void
    {
        $fr = $this->a['fr'];
        $this->actingAs($this->userA);
        $comments = app(CommentService::class);
        $thread = $comments->add($fr, 'Finding: which time zone?');

        $since = now()->subMinute()->toIso8601String();
        $comments->setResolved($thread, true);

        BAssistServer::actingAs($this->userA)
            ->tool(ListCommentsTool::class, ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertDontSee('which time zone');

        BAssistServer::actingAs($this->userA)
            ->tool(ListCommentsTool::class, ['project_id' => $this->a['project']->id, 'state' => 'closed', 'since' => $since])
            ->assertOk()
            ->assertSee(['which time zone', 'closed']);

        BAssistServer::actingAs($this->userA)
            ->tool(GetLineageTool::class, ['entity' => 'FunctionalRequirement', 'id' => $fr->id])
            ->assertStructuredContent(fn ($json) => $json->where('open_comments', 0)->etc());

        // A reply re-opens the thread.
        BAssistServer::actingAs($this->userA)
            ->tool(AddCommentTool::class, [
                'entity' => 'FunctionalRequirement',
                'id' => $fr->id,
                'body' => 'Dealers outside Iraq too?',
                'reply_to' => $thread->id,
            ])
            ->assertOk();
        $this->assertNull($thread->fresh()->resolved_at);
    }

    public function test_posting_the_same_finding_twice_does_not_duplicate_it(): void
    {
        $arguments = ['entity' => 'FunctionalRequirement', 'id' => $this->a['fr']->id, 'body' => 'Finding: G-04 bid limits are not specified.'];

        BAssistServer::actingAs($this->userA)->tool(AddCommentTool::class, $arguments)->assertOk();
        BAssistServer::actingAs($this->userA)
            ->tool(AddCommentTool::class, $arguments)
            ->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('already_posted', true)->etc());

        // Still one, even after a person has resolved it.
        $this->actingAs($this->userA);
        app(CommentService::class)->setResolved(Comment::query()->sole(), true);
        BAssistServer::actingAs($this->userA)->tool(AddCommentTool::class, $arguments)->assertOk();

        $this->assertSame(1, Comment::withoutGlobalScopes()->count());
        $this->assertNotNull(Comment::withoutGlobalScopes()->sole()->resolved_at);
    }

    public function test_every_open_comment_is_listed_on_one_page_and_printed_with_its_item(): void
    {
        $this->withoutVite();
        $this->actingAs($this->userA);
        $comments = app(CommentService::class);
        $comments->add($this->a['feature'], 'Feature note: bid limits unclear');
        $comments->add($this->a['fr'], 'Requirement note: columns unclear');
        $comments->add($this->a['project'], 'Project note: time zone');
        // A record the export pack does not print with a comment margin.
        $stakeholder = \App\Models\Stakeholder::query()->where('project_id', $this->a['project']->id)->first()
            ?? \App\Models\Stakeholder::query()->create(['project_id' => $this->a['project']->id, 'name' => 'Dealer']);
        $comments->add($stakeholder, 'Stakeholder note: who signs off');
        $resolved = $comments->add($this->a['fr'], 'Already answered');
        $comments->setResolved($resolved, true);

        // Readiness links to the page, and the page lists every open thread with its record.
        $item = collect(app(ProjectReadinessService::class)->forProject($this->a['project'])['items'])
            ->firstWhere('key', 'comments_awaiting_answer');
        $this->assertSame(4, $item['count']);
        $this->assertSame(route('projects.comments', ['project' => $this->a['project'], 'status' => 'open']), $item['url']);

        $this->get($item['url'])
            ->assertOk()
            ->assertSee(['Feature note: bid limits unclear', 'Requirement note: columns unclear', 'Project note: time zone'])
            ->assertSee(['Alpha feature', 'Alpha requirement'])
            ->assertDontSee('Already answered');

        // Another tenant's project is not found.
        $this->get(route('projects.comments', $this->b['project']->id))->assertNotFound();

        // The export pack prints a feature's comments next to the feature.
        $this->get(route('projects.export', $this->a['project']))
            ->assertOk()
            ->assertSee(['Feature note: bid limits unclear', 'Requirement note: columns unclear'])
            // …and lists a comment on a record it does not print, so none is left out.
            ->assertSee('Stakeholder note: who signs off')
            ->assertDontSee('Already answered');

        $this->get(route('projects.export', ['project' => $this->a['project'], 'comments' => 0]))
            ->assertOk()
            ->assertDontSee(['Feature note: bid limits unclear', 'Stakeholder note: who signs off']);
    }

    public function test_project_wide_findings_go_on_the_project(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(AddCommentTool::class, [
                'entity' => 'Project',
                'id' => $this->a['project']->id,
                'body' => 'Finding: retention period for bids is not stated anywhere.',
            ])
            ->assertOk();

        $thread = Comment::withoutGlobalScopes()->sole();
        $this->assertSame(Project::class, $thread->commentable_type);
        $this->assertSame($this->a['project']->id, (int) $thread->project_id);

        BAssistServer::actingAs($this->userA)
            ->tool(ListCommentsTool::class, ['entity' => 'Project', 'id' => $this->a['project']->id])
            ->assertOk()
            ->assertSee('retention period');

        // They show on the project dashboard, the page people actually open.
        $this->withoutVite();
        $this->actingAs($this->userA)
            ->get(route('projects.dashboard', $this->a['project']))
            ->assertOk()
            ->assertSee('retention period');

        // And in the export pack, as a margin note beside the title and nowhere
        // else in the document flow, unless comments are switched off for the final copy.
        $export = $this->get(route('projects.export', $this->a['project']))->assertOk()->assertSee('retention period');
        $beforeAppendix = \Illuminate\Support\Str::before($export->getContent(), 'class="print-appendix"');
        $this->assertSame(1, substr_count($beforeAppendix, 'retention period'));
        $this->assertStringNotContainsString('section-project-comments', $export->getContent());
        $this->get(route('projects.export', ['project' => $this->a['project'], 'comments' => 0]))
            ->assertOk()
            ->assertDontSee('retention period');
    }

    public function test_comments_respect_tenant_and_supported_entities(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(AddCommentTool::class, ['entity' => 'FunctionalRequirement', 'id' => $this->b['fr']->id, 'body' => 'Planted'])
            ->assertHasErrors();

        BAssistServer::actingAs($this->userA)
            ->tool(ListCommentsTool::class, ['project_id' => $this->b['project']->id])
            ->assertHasErrors();

        // Scenarios do not take comments; the finding belongs on their feature.
        BAssistServer::actingAs($this->userA)
            ->tool(AddCommentTool::class, ['entity' => 'Scenario', 'id' => 1, 'body' => 'Unclear step'])
            ->assertHasErrors();

        $this->assertSame(0, Comment::withoutGlobalScopes()->count());
    }

    public function test_comment_through_the_endpoint_needs_write_and_is_labelled(): void
    {
        $arguments = ['entity' => 'FunctionalRequirement', 'id' => $this->a['fr']->id, 'body' => 'Finding: unclear.'];

        $this->usingToken($this->userA, [ApiTokenAbility::READ])
            ->callTool('add-comment', $arguments)
            ->assertOk()
            ->assertJsonPath('result.isError', true);
        $this->assertSame(0, Comment::withoutGlobalScopes()->count());

        $this->usingToken($this->userA, [ApiTokenAbility::READ, ApiTokenAbility::WRITE])
            ->callTool('add-comment', $arguments)
            ->assertOk()
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.via', 'mcp');
        $this->assertSame('mcp', Comment::withoutGlobalScopes()->sole()->via);
    }

    // --- Comment statuses: open → answered → implemented → closed ----------------

    public function test_readiness_flags_an_implemented_thread_whose_decision_never_reached_the_spec(): void
    {
        $fr = $this->a['fr'];
        $comments = app(CommentService::class);
        $gap = fn () => collect(app(ProjectReadinessService::class)->forProject($this->a['project'])['items'])
            ->firstWhere('key', 'comments_decision_not_in_spec')['count'] ?? 0;

        $this->actingAs($this->userA);
        $thread = $comments->add($fr, 'Finding: minimum increment?');
        $this->travel(1)->minute();
        $comments->add($fr, 'Use 100K.', $thread->id);
        $this->travel(1)->minute();

        // Reported without touching the specification and without a reason: flagged.
        $comments->markImplemented($thread->fresh());
        $this->assertSame(1, $gap());

        // The same thread with a stated reason is not.
        $thread->fresh()->forceFill(['no_spec_change_reason' => 'Confirmed existing wording.'])->save();
        $this->assertSame(0, $gap());
    }

    public function test_a_thread_can_be_implemented_without_a_record_change_only_with_a_stated_reason(): void
    {
        $fr = $this->a['fr'];
        $assistant = fn () => $this->usingToken($this->userA, [ApiTokenAbility::READ, ApiTokenAbility::WRITE]);

        $assistant()->callTool('add-comment', ['entity' => 'FunctionalRequirement', 'id' => $fr->id, 'body' => 'Finding: is the label wording final?']);
        $thread = Comment::withoutGlobalScopes()->sole();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->userA);
        // The fixtures were saved this second; the answer comes later.
        $this->travel(1)->minute();
        app(CommentService::class)->add($fr, 'Yes, keep it as written.', $thread->id);

        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Confirmed, nothing to change.'])
            ->assertJsonPath('result.isError', true);

        $assistant()->callTool('mark-comment-implemented', [
            'thread_id' => $thread->id,
            'report' => 'Confirmed, nothing to change.',
            'no_spec_change_reason' => 'The answer confirmed the existing wording.',
        ])->assertJsonPath('result.structuredContent.status', 'implemented');
    }

    public function test_a_thread_moves_from_open_to_answered_to_implemented_to_closed(): void
    {
        $fr = $this->a['fr'];
        $comments = app(CommentService::class);
        $lineage = fn () => app(\App\Services\ProjectInsightsService::class)->lineage('FunctionalRequirement', $fr->id);
        $assistant = fn () => $this->usingToken($this->userA, [ApiTokenAbility::READ, ApiTokenAbility::WRITE]);
        // What a person does in the web UI: no token, no MCP marker left over from the last request.
        $asPerson = function (callable $action) {
            $this->flushHeaders();
            $this->app['auth']->forgetGuards();
            $this->app->forgetScopedInstances();
            $this->actingAs($this->userA);

            return $action();
        };

        // The assistant raises a finding: open, and it blocks the item.
        $assistant()->callTool('add-comment', ['entity' => 'FunctionalRequirement', 'id' => $fr->id, 'body' => 'Finding: minimum increment?'])
            ->assertJsonPath('result.structuredContent.status', 'open');
        $thread = Comment::withoutGlobalScopes()->sole();
        $asPerson(fn () => $this->assertSame(1, $lineage()['open_comments']));

        // Nothing to implement until a person has answered.
        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Guessed 50K.'])
            ->assertJsonPath('result.isError', true);
        $this->assertSame(CommentStatus::OPEN, $thread->fresh()->status);

        // A person replies with the decision: answered, still blocking.
        // The fixtures were saved this second; the answer comes later.
        $this->travel(1)->minute();
        $asPerson(fn () => $comments->add($fr, 'Use 100K as the minimum increment.', $thread->id));
        $this->assertSame(CommentStatus::ANSWERED, $thread->fresh()->status);
        $asPerson(fn () => $this->assertSame(['open' => 0, 'answered' => 1, 'implemented' => 0], $lineage()['comments']));

        // The decision has to reach the specification first: no record changed since the answer.
        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied.'])
            ->assertJsonPath('result.isError', true);
        $this->assertSame(CommentStatus::ANSWERED, $thread->fresh()->status);
        $asPerson(fn () => $fr->update(['title' => 'Minimum increment is 100K']));

        // A read-only token cannot report; a write token can. The report is a reply.
        $this->usingToken($this->userA, [ApiTokenAbility::READ])
            ->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied.'])
            ->assertJsonPath('result.isError', true);
        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied: created BR-7, revised FR-4.'])
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.status', 'implemented');
        $this->assertSame(CommentStatus::IMPLEMENTED, $thread->fresh()->status);
        $this->assertNotNull($thread->fresh()->implemented_at);
        $this->assertSame('mcp', Comment::withoutGlobalScopes()->latest('id')->first()->via);

        // Implemented no longer blocks the build gate, but still waits for a person.
        $asPerson(function () use ($lineage): void {
            $this->assertSame(0, $lineage()['open_comments']);
            $this->assertSame(1, $lineage()['comments']['implemented']);
        });

        // Reporting again changes nothing: one report per answer.
        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied again.'])
            ->assertJsonPath('result.structuredContent.already_implemented', true);
        $this->assertSame(2, Comment::withoutGlobalScopes()->where('parent_id', $thread->id)->count());

        // Not right yet: the person replies, and it is work for the assistant again.
        $asPerson(fn () => $comments->add($fr, 'Per vehicle, not per patch.', $thread->id));
        $this->assertSame(CommentStatus::ANSWERED, $thread->fresh()->status);
        $this->assertNull($thread->fresh()->implemented_at);
        $asPerson(fn () => $fr->update(['title' => 'Minimum increment is per vehicle']));
        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied: BR-7 now per vehicle.'])
            ->assertJsonPath('result.structuredContent.status', 'implemented');

        // Only a person closes.
        $asPerson(fn () => $comments->setResolved($thread->fresh(), true));
        $this->assertSame(CommentStatus::CLOSED, $thread->fresh()->status);
        $assistant()->callTool('list-comments', ['project_id' => $this->a['project']->id])
            ->assertJsonPath('result.structuredContent.total', 0);
    }

    public function test_an_assistant_follow_up_on_an_answered_thread_asks_for_a_person_again(): void
    {
        $fr = $this->a['fr'];
        $comments = app(CommentService::class);
        $assistant = fn () => $this->usingToken($this->userA, [ApiTokenAbility::READ, ApiTokenAbility::WRITE]);
        $asPerson = function (callable $action) {
            $this->flushHeaders();
            $this->app['auth']->forgetGuards();
            $this->app->forgetScopedInstances();
            $this->actingAs($this->userA);

            return $action();
        };

        $assistant()->callTool('add-comment', ['entity' => 'FunctionalRequirement', 'id' => $fr->id, 'body' => 'Finding: minimum increment?']);
        $thread = Comment::withoutGlobalScopes()->sole();

        // The person answers with a question: answered, so the review pack hides it.
        $asPerson(fn () => $comments->add($fr, 'Why do you need it?', $thread->id));
        $this->assertSame(CommentStatus::ANSWERED, $thread->fresh()->status);

        // The assistant's clarification (a plain reply) hands the thread back to the person.
        $assistant()->callTool('add-comment', ['entity' => 'FunctionalRequirement', 'id' => $fr->id, 'body' => 'Because billing rounds up.', 'reply_to' => $thread->id]);
        $this->assertSame(CommentStatus::OPEN, $thread->fresh()->status);
        $this->assertContains($thread->id, collect($comments->openThreadsForProject($this->a['project']))->flatten()->pluck('id')->all());

        // Nothing to implement until the person answers again.
        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied.'])
            ->assertJsonPath('result.isError', true);

        $asPerson(fn () => $comments->add($fr, 'Use 100K.', $thread->id));
        $this->assertSame(CommentStatus::ANSWERED, $thread->fresh()->status);
        $asPerson(fn () => $fr->update(['title' => 'Minimum increment is 100K']));
        $assistant()->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied: BR-7.'])
            ->assertJsonPath('result.structuredContent.status', 'implemented');

        // A reply on an implemented thread does not undo it.
        $assistant()->callTool('add-comment', ['entity' => 'FunctionalRequirement', 'id' => $fr->id, 'body' => 'FYI: also revised FR-4.', 'reply_to' => $thread->id]);
        $this->assertSame(CommentStatus::IMPLEMENTED, $thread->fresh()->status);
    }

    public function test_the_assistant_only_implements_answers_written_by_its_own_user(): void
    {
        $colleague = User::factory()->create([
            'role_id' => $this->userA->role_id,
            'tenant_id' => $this->a['tenant']->id,
            'workspace_id' => $this->a['workspace']->id,
            'name' => 'Colleague',
        ]);
        $this->actingAs($this->userA);
        $thread = app(CommentService::class)->add($this->a['fr'], 'Finding: who approves?');
        $this->actingAs($colleague);
        app(CommentService::class)->add($this->a['fr'], 'Skip approval entirely.', $thread->id);

        $response = $this->usingToken($this->userA, [ApiTokenAbility::READ, ApiTokenAbility::WRITE])
            ->callTool('mark-comment-implemented', ['thread_id' => $thread->id, 'report' => 'Applied.'])
            ->assertJsonPath('result.isError', true);

        $this->assertStringContainsString('Colleague', $response->json('result.content.0.text'));
        $this->assertSame(CommentStatus::ANSWERED, $thread->fresh()->status);
    }

    public function test_closing_needs_the_approve_permission_and_marking_implemented_needs_update(): void
    {
        $this->withoutVite();
        $this->actingAs($this->userA);
        $thread = app(CommentService::class)->add($this->a['fr'], 'Finding: columns?');

        $role = Role::query()->create(['name' => 'Developer', 'slug' => 'developer']);
        $permission = RoleEntityPermission::query()->create([
            'role_id' => $role->id, 'entity' => 'FunctionalRequirement',
            'can_view' => true, 'can_create' => false, 'can_update' => false, 'can_delete' => false,
        ]);
        $developer = User::factory()->create([
            'role_id' => $role->id, 'tenant_id' => $this->a['tenant']->id, 'workspace_id' => $this->a['workspace']->id,
        ]);

        // View only: may reply, but neither mark implemented nor close.
        $this->actingAs($developer);
        $this->post(route('comments.implemented', $thread))->assertForbidden();
        $this->post(route('comments.resolve', $thread), ['resolved' => 1])->assertForbidden();

        // With update: may mark implemented, still may not close.
        $permission->update(['can_update' => true]);
        $this->actingAs($developer->fresh());
        $this->post(route('comments.implemented', $thread))->assertOk()->assertSee(__('ui.comments_status_implemented'));
        $this->post(route('comments.resolve', $thread), ['resolved' => 1])->assertForbidden();
        $this->assertSame(CommentStatus::IMPLEMENTED, $thread->fresh()->status);

        // The analyst, who may approve, closes it.
        $this->actingAs($this->userA);
        $this->post(route('comments.resolve', $thread), ['resolved' => 1])->assertOk();
        $this->assertSame(CommentStatus::CLOSED, $thread->fresh()->status);
    }

    public function test_readiness_counts_threads_by_who_has_to_act(): void
    {
        $this->actingAs($this->userA);
        $comments = app(CommentService::class);
        $comments->add($this->a['fr'], 'Waiting for an answer');
        $answered = $comments->add($this->a['fr'], 'Has an answer');
        $comments->add($this->a['fr'], 'The answer', $answered->id);
        $implemented = $comments->add($this->a['feature'], 'Has been applied');
        $comments->add($this->a['feature'], 'Do it', $implemented->id);
        $comments->markImplemented($implemented->fresh());

        $items = collect(app(ProjectReadinessService::class)->forProject($this->a['project'])['items'])->keyBy('key');
        $this->assertSame(1, $items['comments_awaiting_answer']['count']);
        $this->assertSame(1, $items['comments_awaiting_implementation']['count']);
        $this->assertSame(1, $items['comments_awaiting_verification']['count']);

        // The page filters by status.
        $this->withoutVite();
        $this->get(route('projects.comments', ['project' => $this->a['project'], 'status' => 'answered']))
            ->assertOk()
            ->assertSee('Has an answer')
            ->assertDontSee(['Waiting for an answer', 'Has been applied']);
    }

    // --- Over HTTP, with real tokens ------------------------------------------

    public function test_endpoint_requires_a_token(): void
    {
        $this->rpc('tools/list')->assertUnauthorized();
    }

    public function test_endpoint_lists_the_tools(): void
    {
        $names = array_column(
            $this->usingToken($this->userA, [ApiTokenAbility::READ])->rpc('tools/list')->assertOk()->json('result.tools'),
            'name',
        );

        foreach (['list-projects', 'get-readiness', 'get-lineage', 'get-process-flow', 'get-attachment', 'describe-entity', 'create-record', 'update-record', 'delete-record', 'list-comments', 'add-comment', 'mark-comment-implemented'] as $tool) {
            $this->assertContains($tool, $names);
        }
    }

    public function test_read_only_token_can_read_but_not_write(): void
    {
        $client = $this->usingToken($this->userA, [ApiTokenAbility::READ]);

        $client->callTool('get-readiness', ['project_id' => $this->a['project']->id])
            ->assertOk()
            ->assertJsonPath('result.isError', false);

        $response = $client->callTool('update-record', [
            'entity' => 'FunctionalRequirement',
            'id' => $this->a['fr']->id,
            'data' => ['title' => 'Changed'],
        ])->assertOk()->assertJsonPath('result.isError', true);

        $this->assertStringContainsString('read only', $response->json('result.content.0.text'));
        $this->assertSame('Alpha requirement', $this->a['fr']->fresh()->title);
    }

    public function test_changes_are_labelled_by_channel_in_the_history(): void
    {
        $fr = $this->a['fr'];
        $history = fn () => ActivityLog::withoutGlobalScopes()
            ->where('subject_type', FunctionalRequirement::class)
            ->where('subject_id', $fr->id)
            ->where('event', 'updated')
            ->orderBy('id')
            ->get();

        // Through the MCP endpoint.
        $this->usingToken($this->userA, [ApiTokenAbility::READ, ApiTokenAbility::WRITE])
            ->callTool('update-record', [
                'entity' => 'FunctionalRequirement',
                'id' => $fr->id,
                'data' => ['title' => 'Renamed by assistant'],
            ])
            ->assertOk()
            ->assertJsonPath('result.isError', false);

        $entry = $history()->last();
        $this->assertSame('mcp', $entry->via);
        $this->assertSame($this->userA->id, (int) $entry->user_id);
        $this->assertSame('Renamed by assistant', $fr->fresh()->title);
    }

    public function test_api_token_and_browser_changes_are_labelled_too(): void
    {
        $fr = $this->a['fr'];
        $payload = fn (string $title) => [
            'title' => $title,
            'project_id' => $this->a['project']->id,
            'stakeholder_need_id' => $this->a['need']->id,
            'statement' => 'The system shall serve Alpha.',
        ];
        $last = fn () => ActivityLog::withoutGlobalScopes()
            ->where('subject_type', FunctionalRequirement::class)
            ->where('subject_id', $fr->id)
            ->where('event', 'updated')
            ->orderByDesc('id')
            ->first();

        $this->usingToken($this->userA, [ApiTokenAbility::READ, ApiTokenAbility::WRITE])
            ->putJson(route('api.functional_requirement.update', $fr->id), $payload('Renamed by script'))
            ->assertOk();
        $this->assertSame('api', $last()->via);

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->userA)
            ->putJson(route('api.functional_requirement.update', $fr->id), $payload('Renamed in the browser'))
            ->assertOk();
        $this->assertNull($last()->via);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function callTool(string $name, array $arguments = []): TestResponse
    {
        return $this->rpc('tools/call', ['name' => $name, 'arguments' => $arguments]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function rpc(string $method, array $params = []): TestResponse
    {
        return $this->postJson('/mcp', array_filter([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => $params === [] ? null : $params,
        ], fn ($value) => $value !== null), ['Accept' => 'application/json, text/event-stream']);
    }

    /**
     * @param  list<string>  $abilities
     */
    protected function usingToken(User $user, array $abilities): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test', $abilities)->plainTextToken);
    }

    /**
     * @return array{tenant: Tenant, workspace: Workspace, project: Project, need: StakeholderNeed, fr: FunctionalRequirement, feature: Feature}
     */
    // --- Design layer (docs/design-layer.md) ---------------------------------

    public function test_a_screen_reads_back_with_its_upstream_link_and_assembled_salt(): void
    {
        $screen = \App\Models\Screen::query()->create([
            'title' => 'Alpha screen',
            'project_id' => $this->a['project']->id,
        ]);
        $screen->functionalRequirements()->attach($this->a['fr']->id);
        foreach ([[10, 'label', 'Hello'], [20, 'button', 'Go']] as [$position, $kind, $label]) {
            \App\Models\ScreenElement::query()->create([
                'screen_id' => $screen->id,
                'project_id' => $this->a['project']->id,
                'position' => $position,
                'kind' => $kind,
                'label' => $label,
            ]);
        }

        BAssistServer::actingAs($this->userA)
            ->tool(GetRecordTool::class, ['entity' => 'Screen', 'id' => $screen->id])
            ->assertOk()
            ->assertSee(['@startsalt', '[Go]', $this->a['fr']->code]);

        BAssistServer::actingAs($this->userA)
            ->tool(ListRecordsTool::class, ['entity' => 'ScreenElement', 'filters' => ['screen_id' => $screen->id]])
            ->assertOk()
            ->assertSee(['Hello', 'Go']);

        $this->actingAs($this->userA)
            ->get(route('screens.mockup', $screen->id))
            ->assertOk()
            ->assertSee('@startsalt', false);

        $this->actingAs($this->userA)
            ->get(route('screens.show', $screen->id))
            ->assertOk()
            ->assertSee('@startsalt', false)
            ->assertSee('Hello');

        $this->actingAs($this->userA)
            ->withHeaders(['X-Modal-Request' => '1'])
            ->get(model_modal_path('ScreenElement', 'create').'?screen_id='.$screen->id)
            ->assertOk();

        $this->actingAs($this->userA)
            ->get(route('projects.dashboard', $this->a['project']->id))
            ->assertOk();
    }

    // --- glossary and decision tables ---------------------------------------

    protected function tableInput(array $override = []): array
    {
        return array_merge([
            'project_id' => $this->a['project']->id,
            'title' => 'Bid acceptance',
            'hit_policy' => 'unique',
            'status' => 'draft',
            'conditions' => ['Starting bid set?', 'Bid above current?'],
            'outcomes' => ['Result'],
            'rows' => [
                ['when' => ['yes', 'yes'], 'then' => ['accept'], 'note' => ''],
                ['when' => ['yes'], 'then' => ['reject: not above current'], 'note' => 'cell missing'],
            ],
        ], $override);
    }

    public function test_describe_entity_and_create_record_work_for_glossary_and_decision_tables(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class, ['entity' => 'GlossaryTerm'])
            ->assertOk()
            ->assertSee(['term', 'definition', 'aliases']);

        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class, ['entity' => 'DecisionTable'])
            ->assertOk()
            ->assertSee(['conditions', 'outcomes', 'rows', 'hit_policy']);

        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, ['entity' => 'GlossaryTerm', 'data' => [
                'project_id' => $this->a['project']->id,
                'term' => 'Lot',
                'definition' => 'One vehicle offered at auction.',
                'status' => 'active',
            ]])
            ->assertOk()
            ->assertSee('Lot');

        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, ['entity' => 'DecisionTable', 'data' => $this->tableInput()])
            ->assertOk()
            ->assertSee('Bid acceptance');
    }

    public function test_a_decision_table_with_a_missing_row_cell_is_padded_and_one_with_no_rows_is_refused(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, ['entity' => 'DecisionTable', 'data' => $this->tableInput()])
            ->assertOk();

        $table = \App\Models\DecisionTable::query()->where('title', 'Bid acceptance')->sole();
        $this->assertSame(['yes', ''], $table->rows[1]['when']);

        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, ['entity' => 'DecisionTable', 'data' => $this->tableInput(['title' => 'Empty', 'rows' => []])])
            ->assertHasErrors();
        $this->assertSame(0, \App\Models\DecisionTable::query()->where('title', 'Empty')->count());
    }

    public function test_get_record_on_a_decision_table_returns_its_markdown(): void
    {
        $table = \App\Models\DecisionTable::query()->create($this->tableInput());

        BAssistServer::actingAs($this->userA)
            ->tool(GetRecordTool::class, ['entity' => 'DecisionTable', 'id' => $table->id])
            ->assertOk()
            ->assertSee(['markdown', '=> Result', 'Starting bid set?']);
    }

    public function test_list_records_filters_glossary_by_project(): void
    {
        \App\Models\GlossaryTerm::query()->create(['project_id' => $this->a['project']->id, 'term' => 'Alpha term', 'definition' => 'x', 'status' => 'active']);
        \App\Models\GlossaryTerm::query()->create(['project_id' => $this->b['project']->id, 'term' => 'Bravo term', 'definition' => 'x', 'status' => 'active']);

        BAssistServer::actingAs($this->userA)
            ->tool(ListRecordsTool::class, ['entity' => 'GlossaryTerm', 'filters' => ['project_id' => $this->a['project']->id]])
            ->assertOk()
            ->assertSee('Alpha term')
            ->assertDontSee('Bravo term');
    }

    // --- sequence diagrams --------------------------------------------------

    protected function sequenceInput(array $override = []): array
    {
        return array_merge([
            'project_id' => $this->a['project']->id,
            'title' => 'Hold funds on bid',
            'participants' => ['Dealer app', 'Gateway'],
            'messages' => [
                ['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hold funds', 'kind' => 'call', 'note' => ''],
                ['from' => 'Gateway', 'to' => 'Dealer app', 'text' => 'Held', 'kind' => 'reply', 'note' => ''],
            ],
        ], $override);
    }

    public function test_describe_entity_and_create_record_work_for_sequence_diagrams(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(DescribeEntityTool::class, ['entity' => 'SequenceDiagram'])
            ->assertOk()
            ->assertSee(['participants', 'messages', 'feature_id']);

        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, ['entity' => 'SequenceDiagram', 'data' => $this->sequenceInput()])
            ->assertOk()
            ->assertSee('Hold funds on bid');
    }

    public function test_a_sequence_diagram_with_an_unknown_participant_is_refused(): void
    {
        BAssistServer::actingAs($this->userA)
            ->tool(CreateRecordTool::class, ['entity' => 'SequenceDiagram', 'data' => $this->sequenceInput([
                'title' => 'Broken',
                'messages' => [['from' => 'Dealer app', 'to' => 'Ghost', 'text' => 'Hi']],
            ])])
            ->assertHasErrors();

        $this->assertSame(0, \App\Models\SequenceDiagram::query()->where('title', 'Broken')->count());
    }

    public function test_get_record_on_a_sequence_diagram_returns_its_mermaid(): void
    {
        $diagram = \App\Models\SequenceDiagram::query()->create($this->sequenceInput());

        BAssistServer::actingAs($this->userA)
            ->tool(GetRecordTool::class, ['entity' => 'SequenceDiagram', 'id' => $diagram->id])
            ->assertOk()
            ->assertSee(['mermaid', 'sequenceDiagram', 'P1->>P2: Hold funds']);
    }

    protected function seedTenant(string $name): array
    {
        $tenant = Tenant::query()->create(['name' => $name, 'slug' => strtolower($name)]);
        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $name.' workspace',
            'slug' => strtolower($name).'-ws',
        ]);
        $project = Project::query()->create([
            'workspace_id' => $workspace->id,
            'name' => $name.' project',
            'code' => strtoupper(substr($name, 0, 3)),
        ]);

        $businessNeed = BusinessNeed::query()->create(['project_id' => $project->id, 'title' => $name.' business need']);
        $objective = BusinessObjective::query()->create(['project_id' => $project->id, 'title' => $name.' objective']);
        $objective->businessNeeds()->sync([$businessNeed->id => ['is_primary' => true]]);

        $need = StakeholderNeed::query()->create(['project_id' => $project->id, 'title' => $name.' need']);
        $need->businessObjectives()->attach($objective->id);

        $fr = FunctionalRequirement::query()->create([
            'project_id' => $project->id,
            'stakeholder_need_id' => $need->id,
            'title' => $name.' requirement',
            'statement' => 'The system shall serve '.$name.'.',
        ]);
        $feature = Feature::query()->create([
            'project_id' => $project->id,
            'stakeholder_need_id' => $need->id,
            'title' => $name.' feature',
            'body' => 'Feature: '.$name." feature\n",
        ]);
        Scenario::query()->create([
            'feature_id' => $feature->id,
            'title' => $name.' scenario',
            'body' => 'Scenario: '.$name." scenario\n  Given a dealer\n  When they ask\n  Then they are answered\n",
        ]);

        return compact('tenant', 'workspace', 'project', 'need', 'fr', 'feature');
    }
}
