<?php

namespace Tests\Feature;

use App\Models\Architecture;
use App\Models\Assumption;
use App\Models\BusinessNeed;
use App\Models\DataDictionary;
use App\Models\StateFlow;
use App\Models\BusinessRule;
use App\Models\Constraint;
use App\Models\Feature;
use App\Models\FunctionalRequirement;
use App\Models\NonFunctionalRequirement;
use App\Models\Project;
use App\Models\Risk;
use App\Models\Scenario;
use App\Models\ScopeItem;
use App\Models\Screen;
use App\Models\Stakeholder;
use App\Models\StakeholderNeed;
use App\Models\SwimlaneFlow;
use App\Models\SwimlaneFlowStep;
use App\Services\CommentService;
use App\Services\ProjectExportService;
use App\Support\EntityStatus;
use App\Services\SpineCheckout\SpineCheckoutService;
use App\Services\SpineCheckout\SpineFileRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

/**
 * The spine checkout: a project's requirements rendered as AI-readable Markdown files
 * (docs/superpowers/specs/2026-12-06-spine-checkout-design.md).
 */
class SpineCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSpineProject;

    /** @var array<string, mixed> */
    protected array $a;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->seedSpineProject('Alpha');
        $this->actAsTenantAdmin($this->a['tenant'], $this->a['workspace']);
    }

    /** A service that renders only the given files, so the base behaviour is tested alone. */
    protected function serviceWith(array $files): SpineCheckoutService
    {
        $renderer = new class($files) implements SpineFileRenderer
        {
            public function __construct(private array $files)
            {
            }

            public function render(array $pack, Project $project): array
            {
                return $this->files;
            }
        };

        return new SpineCheckoutService(app(ProjectExportService::class), [$renderer]);
    }

    public function test_files_are_identical_on_repeat(): void
    {
        $service = $this->serviceWith(['b.md' => "two\n", 'a.md' => "one\n"]);

        $first = $service->files($this->a['project']);
        $second = $service->files($this->a['project']);

        $this->assertSame($first, $second);
        $this->assertSame(['a.md', 'b.md'], array_keys($first), 'files are sorted by path');
    }

    public function test_hash_is_sixteen_hex_characters(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', SpineCheckoutService::hash('anything'));
        $this->assertSame(SpineCheckoutService::hash('x'), SpineCheckoutService::hash('x'));
        $this->assertNotSame(SpineCheckoutService::hash('x'), SpineCheckoutService::hash('y'));
    }

    public function test_hash_matches_the_plugin_helper_on_a_known_vector(): void
    {
        // The same vector is asserted in plugin/need-spine/scripts/spine-hash.test.cjs
        $this->assertSame('ba7816bf8f01cfea', SpineCheckoutService::hash('abc'));
    }

    public function test_files_use_lf_line_endings_so_hashes_match_after_a_windows_checkout(): void
    {
        $service = $this->serviceWith(['a.md' => "one\r\ntwo\r\n"]);

        $this->assertSame("one\ntwo\n", $service->files($this->a['project'])['a.md']);
        $this->assertSame(SpineCheckoutService::hash("one\ntwo\n"), $service->manifest($this->a['project'])['files'][0]['hash']);
    }

    public function test_manifest_lists_every_file_with_its_hash_and_has_no_time(): void
    {
        $service = $this->serviceWith(['a.md' => "one\n", 'features/FE-1.md' => "two\n"]);

        $manifest = $service->manifest($this->a['project']);

        $this->assertSame([
            ['path' => 'a.md', 'hash' => SpineCheckoutService::hash("one\n")],
            ['path' => 'features/FE-1.md', 'hash' => SpineCheckoutService::hash("two\n")],
        ], $manifest['files']);
        $this->assertSame(
            ['id' => $this->a['project']->id, 'name' => 'Alpha project'],
            $manifest['project']
        );
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $manifest['source_hash']);
        $this->assertArrayNotHasKey('server_time', $manifest);
    }

    public function test_source_hash_changes_when_a_file_changes(): void
    {
        $one = $this->serviceWith(['a.md' => "one\n"])->manifest($this->a['project']);
        $two = $this->serviceWith(['a.md' => "changed\n"])->manifest($this->a['project']);

        $this->assertNotSame($one['source_hash'], $two['source_hash']);
    }

    public function test_file_returns_the_content_or_null(): void
    {
        $service = $this->serviceWith(['a.md' => "one\n"]);

        $this->assertSame("one\n", $service->file($this->a['project'], 'a.md'));
        $this->assertNull($service->file($this->a['project'], 'nope.md'));
    }

    // --- need-chain.md and guardrails.md ------------------------------------

    /** @return array<string, string> */
    protected function checkout(?Project $project = null): array
    {
        // A fresh model, as each real request has: relations loaded by an earlier call must not leak in.
        return app(SpineCheckoutService::class)->files(($project ?? $this->a['project'])->fresh());
    }

    /** The text of one `## ` record section, from its heading to the next heading. */
    protected function section(string $file, string $heading): string
    {
        $start = strpos($file, "\n## ".$heading."\n");
        $this->assertNotFalse($start, 'heading not found: '.$heading);
        $rest = substr($file, $start + 1);
        $end = strpos($rest, "\n#", 3);

        return $end === false ? $rest : substr($rest, 0, $end);
    }

    public function test_need_chain_links_objectives_to_needs_by_code(): void
    {
        $file = $this->checkout()['need-chain.md'];

        $this->assertStringContainsString('Covers: ', $file);
        $this->assertStringContainsString('needs: BN-1', $this->section($file, 'BO-1 Alpha objective'));
        $this->assertStringContainsString('BN-1', explode("\n", $file)[1]);
    }

    public function test_stakeholder_need_lists_its_objectives_and_stakeholders(): void
    {
        $dealer = Stakeholder::query()->create(['project_id' => $this->a['project']->id, 'name' => 'Dealer', 'type' => 'external']);
        $this->a['need']->stakeholders()->attach($dealer->id);

        $section = $this->section($this->checkout()['need-chain.md'], 'SN-1 Alpha need');

        $this->assertStringContainsString('objectives: BO-1', $section);
        $this->assertStringContainsString('stakeholders: Dealer', $section);
        $this->assertStringContainsString('features: FE-1', $section);
        $this->assertStringContainsString('requirements: FR-1', $section);
    }

    public function test_guardrails_hold_rules_constraints_assumptions_risks_and_scope(): void
    {
        $projectId = $this->a['project']->id;
        BusinessRule::query()->create(['project_id' => $projectId, 'title' => 'Pricing rule', 'description' => 'Prices include tax.']);
        Constraint::query()->create(['project_id' => $projectId, 'title' => 'Hosted in Iraq']);
        $assumption = Assumption::query()->create(['project_id' => $projectId, 'title' => 'Dealers have internet']);
        $risk = Risk::query()->create(['project_id' => $projectId, 'title' => 'Low adoption', 'related_to' => 'training']);
        ScopeItem::query()->create(['project_id' => $projectId, 'title' => 'Used car sales', 'business_need_id' => $this->a['businessNeed']->id]);

        $file = $this->checkout()['guardrails.md'];

        foreach (['# Scope', '# Business rules', '# Constraints', '# Assumptions', '# Risks', 'Pricing rule', 'Hosted in Iraq', 'Dealers have internet', 'Low adoption', 'Used car sales'] as $needle) {
            $this->assertStringContainsString($needle, $file);
        }
        $this->assertStringContainsString('direction: in', $file);
        $this->assertStringContainsString('business need: BN-1', $file);
        $this->assertStringContainsString('related to: training', $file);
        $this->assertStringContainsString('## '.$risk->code.' Low adoption', $file);
        $this->assertStringContainsString('status: '.$assumption->status, $this->section($file, '#'.$assumption->id.' Dealers have internet'));
    }

    public function test_records_without_a_code_are_referenced_by_id_and_title(): void
    {
        $rule = BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Pricing rule']);

        $this->assertStringContainsString("\n## #{$rule->id} Pricing rule\n", $this->checkout()['guardrails.md']);
    }

    public function test_a_title_with_pipes_and_a_fence_does_not_break_the_file(): void
    {
        BusinessNeed::query()->create(['project_id' => $this->a['project']->id, 'title' => "Dealers | buyers ```x```\nsecond line"]);

        $file = $this->checkout()['need-chain.md'];

        $this->assertStringContainsString("## BN-2 Dealers | buyers ```x``` second line\n", $file);
        $this->assertStringNotContainsString("\nsecond line", $file);
    }

    public function test_an_empty_project_produces_no_need_chain_or_guardrails_file(): void
    {
        $empty = Project::query()->create(['workspace_id' => $this->a['workspace']->id, 'name' => 'Empty', 'code' => 'EMP']);

        $files = $this->checkout($empty);

        $this->assertArrayNotHasKey('guardrails.md', $files);
        $this->assertArrayNotHasKey('need-chain.md', $files);
    }

    // --- features/FE-<n>.md and requirements.md ------------------------------

    public function test_each_live_feature_gets_one_self_contained_file(): void
    {
        $screen = Screen::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Login']);
        $screen->functionalRequirements()->attach($this->a['fr']->id);

        $flow = SwimlaneFlow::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Place bid']);
        $step = SwimlaneFlowStep::query()->create([
            'swimlane_flow_id' => $flow->id, 'project_id' => $this->a['project']->id, 'position' => 0,
            'lane' => 'Bidder', 'type' => 'process', 'label' => 'Enter bid',
        ]);
        $this->a['fr']->update(['swimlane_flow_step_id' => $step->id]);

        $file = $this->checkout()['features/FE-1.md'];

        foreach ([
            '## FE-1 Alpha feature',
            'Alpha scenario',
            'Served within two seconds.',
            "\nSN-1 Alpha need\n",
            "\nBO-1 Alpha objective\n",
            "\nBN-1 Alpha business need\n",
            '## FR-1 Alpha requirement',
            'S1 Login (design/screens.md)',
            $step->code.' Place bid (design/flows.md)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $file);
        }
        $this->assertStringContainsString("```gherkin\nFeature: Alpha feature", $file);
        $this->assertStringEndsWith("Project-wide rules and constraints: guardrails.md\n", $file);
    }

    public function test_acceptance_criteria_keep_their_line_breaks(): void
    {
        $this->a['fr']->update(['acceptance_criteria' => "Served within two seconds.\nLogged."]);

        $this->assertStringContainsString(
            "acceptance criteria:\n  Served within two seconds.\n  Logged.",
            $this->checkout()['features/FE-1.md']
        );
    }

    public function test_a_project_without_features_puts_every_requirement_in_requirements_md(): void
    {
        $this->a['feature']->delete();

        $files = $this->checkout();

        $this->assertArrayNotHasKey('features/FE-1.md', $files);
        $this->assertStringContainsString('## FR-1 Alpha requirement', $files['requirements.md']);
        $this->assertStringContainsString('Served within two seconds.', $files['requirements.md']);
    }

    public function test_requirements_md_lists_only_requirements_no_feature_file_carries(): void
    {
        $loose = StakeholderNeed::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Loose need']);
        FunctionalRequirement::query()->create([
            'project_id' => $this->a['project']->id, 'stakeholder_need_id' => $loose->id, 'title' => 'Loose requirement',
            'statement' => 'The system shall be loose.',
        ]);
        FunctionalRequirement::query()->create([
            'project_id' => $this->a['project']->id, 'title' => 'Unattached requirement', 'statement' => 'The system shall float.',
        ]);

        $requirements = $this->checkout()['requirements.md'];

        $this->assertStringContainsString('## FR-2 Loose requirement', $requirements);
        $this->assertStringContainsString('Unattached requirement', $requirements);
        $this->assertStringNotContainsString('Alpha requirement', $requirements);
    }

    public function test_non_functional_requirements_render_in_feature_files_and_requirements_md(): void
    {
        $loose = StakeholderNeed::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Loose need']);
        NonFunctionalRequirement::query()->create([
            'project_id' => $this->a['project']->id, 'stakeholder_need_id' => $this->a['need']->id,
            'title' => 'Alpha speed', 'category' => 'Performance', 'description' => 'Pages load in two seconds.',
            'acceptance_criteria' => 'p95 under 2s',
        ]);
        NonFunctionalRequirement::query()->create([
            'project_id' => $this->a['project']->id, 'stakeholder_need_id' => $loose->id,
            'title' => 'Loose uptime', 'category' => 'Availability', 'description' => 'Available 99.9%.',
        ]);

        $files = $this->checkout();

        $this->assertStringContainsString('Alpha speed', $files['features/FE-1.md']);
        $this->assertStringContainsString('category: Performance', $files['features/FE-1.md']);
        $this->assertStringContainsString('Loose uptime', $files['requirements.md']);
    }

    public function test_feature_file_changes_only_when_its_own_data_changes(): void
    {
        $other = StakeholderNeed::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Other need']);
        $second = Feature::query()->create([
            'project_id' => $this->a['project']->id, 'stakeholder_need_id' => $other->id,
            'title' => 'Second feature', 'body' => "Feature: Second feature\n",
        ]);
        $scenario = Scenario::query()->create([
            'feature_id' => $second->id, 'title' => 'Second scenario', 'body' => "Scenario: Second scenario\n  Given a thing\n",
        ]);
        $before = $this->checkout();

        $scenario->update(['body' => "Scenario: Second scenario\n  Given another thing\n"]);
        $after = $this->checkout();

        $this->assertSame($before['features/FE-1.md'], $after['features/FE-1.md']);
        $this->assertNotSame($before['features/FE-2.md'], $after['features/FE-2.md']);
    }

    // --- design/ -------------------------------------------------------------

    public function test_screens_file_holds_salt_and_linked_requirement_codes(): void
    {
        $screen = Screen::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Login', 'description' => 'Where dealers sign in']);
        $screen->functionalRequirements()->attach($this->a['fr']->id);

        $file = $this->checkout()['design/screens.md'];

        $this->assertStringContainsString('## S1 Login', $file);
        $this->assertStringContainsString('requirements: FR-1', $file);
        $this->assertStringContainsString('Where dealers sign in', $file);
        $this->assertStringContainsString("```salt\n@startsalt", $file);
    }

    public function test_flows_file_holds_mermaid_with_step_codes_and_the_trace(): void
    {
        $flow = SwimlaneFlow::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Place bid']);
        $steps = [];
        foreach ([
            ['lane' => 'Bidder', 'type' => 'start', 'label' => 'Open auction', 'from_label' => null, 'line_title' => null],
            ['lane' => 'Bidder', 'type' => 'process', 'label' => 'Enter bid', 'from_label' => 'Open auction', 'line_title' => null],
        ] as $position => $row) {
            $steps[] = SwimlaneFlowStep::query()->create($row + [
                'swimlane_flow_id' => $flow->id, 'project_id' => $this->a['project']->id, 'position' => $position,
                'stakeholder_need_id' => $row['type'] === 'process' ? $this->a['need']->id : null,
            ]);
        }
        $this->a['fr']->update(['swimlane_flow_step_id' => $steps[1]->id]);
        StateFlow::query()->create([
            'project_id' => $this->a['project']->id, 'title' => 'Auction states',
            'transitions' => [['from' => 'Open', 'to' => 'Closed', 'trigger' => 'timeout']],
        ]);

        $file = $this->checkout()['design/flows.md'];

        $this->assertStringContainsString('## Place bid', $file);
        $this->assertStringContainsString('swimlane-beta', $file);
        $this->assertStringContainsString('PS_2', $file);
        $this->assertStringContainsString($steps[1]->code.' '.$this->a['need']->code.', '.$this->a['fr']->code, $file);
        $this->assertStringContainsString('## Auction states', $file);
        $this->assertStringContainsString('Closed', $file);
    }

    public function test_data_dictionary_file_lists_entities_and_fields(): void
    {
        DataDictionary::query()->create([
            'project_id' => $this->a['project']->id, 'title' => 'Auction data',
            'entities' => [['name' => 'Dealer', 'meaning' => 'A buyer', 'fields' => [
                ['name' => 'id', 'type' => 'int', 'is_pk' => true, 'meaning' => 'Key'],
                ['name' => 'region_id', 'type' => 'int', 'references' => 'Region.id', 'meaning' => 'Where'],
            ]]],
        ]);

        $file = $this->checkout()['design/data-dictionary.md'];

        $this->assertStringContainsString('## Auction data', $file);
        $this->assertStringContainsString('### Dealer: A buyer', $file);
        $this->assertStringContainsString('- id (int, PK): Key', $file);
        $this->assertStringContainsString('- region_id (int, ref Region.id): Where', $file);
    }

    public function test_architecture_file_holds_the_c4_views(): void
    {
        Architecture::query()->create([
            'project_id' => $this->a['project']->id, 'title' => 'Banking C4',
            'elements' => [
                ['key' => 'customer', 'kind' => 'person', 'name' => 'Customer'],
                ['key' => 'banking', 'kind' => 'system', 'name' => 'Internet Banking'],
            ],
            'relationships' => [['from_key' => 'customer', 'to_key' => 'banking', 'label' => 'Uses']],
            'layout' => [],
        ]);

        $file = $this->checkout()['design/architecture.md'];

        $this->assertStringContainsString('## Banking C4', $file);
        $this->assertStringContainsString("```mermaid\nC4Context", $file);
        $this->assertStringContainsString('Internet Banking', $file);
    }

    // --- open-items.md and retired.md ----------------------------------------

    public function test_open_items_lists_open_and_answered_threads_and_open_assumptions(): void
    {
        Assumption::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Dealers have internet', 'description' => 'Assumed everywhere.']);
        $comments = app(CommentService::class);
        $thread = $comments->add($this->a['feature'], 'Is the price in USD or IQD?');
        $comments->add($this->a['fr'], 'Who approves a refund?');
        $comments->add($this->a['fr'], 'Iraqi dinar only.', $comments->add($this->a['fr'], 'Which currency?')->id);

        $file = $this->checkout()['open-items.md'];

        $this->assertStringContainsString("# Open threads\n", $file);
        $this->assertStringContainsString("## FE-1 Alpha feature\nthread: {$thread->id}\nstatus: open", $file);
        $this->assertStringContainsString('Is the price in USD or IQD?', $file);
        $this->assertStringContainsString('Who approves a refund?', $file);
        $this->assertStringContainsString('status: answered', $file);
        $this->assertStringContainsString('latest reply: Iraqi dinar only.', $file);
        $this->assertStringContainsString("# Open assumptions\n", $file);
        $this->assertStringContainsString('Dealers have internet', $file);
    }

    public function test_a_new_comment_changes_only_open_items_md(): void
    {
        $before = $this->checkout();
        $this->assertArrayNotHasKey('open-items.md', $before);

        app(CommentService::class)->add($this->a['feature'], 'Is the price in USD or IQD?');
        $after = $this->checkout();

        $this->assertArrayHasKey('open-items.md', $after);
        unset($after['open-items.md']);
        $this->assertSame($before, $after);
    }

    public function test_deprecated_records_appear_only_in_retired_md(): void
    {
        (new \Database\Seeders\StatusPrioritySeeder)->run();
        $deprecated = EntityStatus::id(EntityStatus::DEPRECATED);
        $this->a['feature']->update(['status_id' => $deprecated]);
        $retiredFr = FunctionalRequirement::query()->create([
            'project_id' => $this->a['project']->id, 'stakeholder_need_id' => $this->a['need']->id,
            'title' => 'Old requirement', 'statement' => 'The system shall be old.', 'status_id' => $deprecated,
        ]);

        $files = $this->checkout();

        $this->assertArrayNotHasKey('features/FE-1.md', $files);
        $retired = $files['retired.md'];
        $this->assertStringContainsString('Retired: do not build, test or document from these', $retired);
        $this->assertStringContainsString('- FE-1 Alpha feature', $retired);
        $this->assertStringContainsString('- '.$retiredFr->code.' Old requirement', $retired);
        foreach ($files as $path => $content) {
            if ($path !== 'retired.md') {
                $this->assertStringNotContainsString('Old requirement', $content, $path);
                $this->assertStringNotContainsString('Alpha feature', $content, $path);
            }
        }
    }

    public function test_a_link_to_a_retired_record_says_retired(): void
    {
        (new \Database\Seeders\StatusPrioritySeeder)->run();
        $this->a['need']->update(['status_id' => EntityStatus::id(EntityStatus::DEPRECATED)]);

        $files = $this->checkout();

        $this->assertStringContainsString("\nSN-1 Alpha need (retired)\n", $files['features/FE-1.md']);
        $this->assertStringContainsString('- SN-1 Alpha need', $files['retired.md']);
    }

    public function test_no_retired_file_when_nothing_is_deprecated(): void
    {
        $this->assertArrayNotHasKey('retired.md', $this->checkout());
    }

    // --- freshness: the change token ------------------------------------------

    public function test_change_token_moves_for_each_kind_of_change_and_not_without_one(): void
    {
        (new \Database\Seeders\StatusPrioritySeeder)->run();
        $service = app(SpineCheckoutService::class);
        $token = fn (): string => $service->changeState($this->a['project']->fresh())['token'];
        $seen = [$token()];
        $tick = 0;
        $changed = function (string $what) use (&$seen, &$tick, $token): void {
            $new = $token();
            $this->assertNotContains($new, $seen, 'the token did not move after: '.$what);
            $seen[] = $new;
        };
        $at = function () use (&$tick): void {
            \Illuminate\Support\Carbon::setTestNow(now()->startOfSecond()->addSeconds(++$tick * 10));
        };

        $at();
        $this->a['fr']->update(['title' => 'Renamed requirement']);
        $changed('an edit');

        $at();
        $this->a['feature']->delete();
        $changed('a feature is soft-deleted');

        $at();
        $this->a['objective']->businessNeeds()->detach();
        $changed('a link is removed');

        $at();
        $this->a['objective']->businessNeeds()->attach($this->a['businessNeed']->id);
        $changed('a link is added');

        $at();
        $this->a['scenario']->update(['status_id' => EntityStatus::id(EntityStatus::DEPRECATED)]);
        $changed('a scenario is deprecated');

        $at();
        app(CommentService::class)->add($this->a['fr'], 'A question?');
        $changed('a comment is added');

        $at();
        app(\App\Services\ActivityRecorder::class)->pause(fn () => FunctionalRequirement::query()->create([
            'project_id' => $this->a['project']->id, 'title' => 'Imported', 'statement' => 'The system shall be imported.',
        ]));
        $changed('a record is imported with the history recorder paused');

        $this->assertSame(end($seen), $token(), 'nothing changed, so the token must not move');
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_change_state_reports_the_latest_change_time(): void
    {
        $when = now()->startOfSecond()->addDay();
        \Illuminate\Support\Carbon::setTestNow($when);
        $this->a['fr']->update(['title' => 'Edited later']);

        $state = app(SpineCheckoutService::class)->changeState($this->a['project']->fresh());

        $this->assertTrue(\Illuminate\Support\Carbon::parse($state['latest_change_at'])->equalTo($when));
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_change_state_of_another_project_is_independent(): void
    {
        $other = Project::query()->create(['workspace_id' => $this->a['workspace']->id, 'name' => 'Bravo', 'code' => 'BRA']);
        $requirement = FunctionalRequirement::query()->create(['project_id' => $other->id, 'title' => 'Bravo requirement', 'statement' => 'The system shall serve Bravo.']);
        $before = app(SpineCheckoutService::class)->changeState($this->a['project']->fresh())['token'];

        \Illuminate\Support\Carbon::setTestNow(now()->addMinute());
        $requirement->update(['title' => 'Changed in Bravo']);
        \Illuminate\Support\Carbon::setTestNow();

        $this->assertSame($before, app(SpineCheckoutService::class)->changeState($this->a['project']->fresh())['token']);
    }

    public function test_sections_the_user_may_not_view_are_left_out(): void
    {
        BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Pricing rule']);
        Risk::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Low adoption']);
        app(CommentService::class)->add($this->a['feature'], 'A question about the feature?');
        (new \Database\Seeders\StatusPrioritySeeder)->run();
        $this->a['feature']->update(['status_id' => EntityStatus::id(EntityStatus::DEPRECATED)]);

        $role = \App\Models\Role::query()->create(['name' => 'Rules reader', 'slug' => 'rules-reader']);
        \App\Models\RoleEntityPermission::query()->create([
            'role_id' => $role->id, 'entity' => 'BusinessRule',
            'can_view' => true, 'can_create' => false, 'can_update' => false, 'can_delete' => false,
        ]);
        $this->actingAs(\App\Models\User::factory()->create([
            'role_id' => $role->id, 'tenant_id' => $this->a['tenant']->id, 'workspace_id' => $this->a['workspace']->id,
        ]));

        $files = $this->checkout();

        $this->assertStringContainsString('Pricing rule', $files['guardrails.md']);
        $this->assertStringNotContainsString('Low adoption', $files['guardrails.md']);
        $this->assertArrayNotHasKey('need-chain.md', $files);
        $this->assertSame([], array_values(array_filter(array_keys($files), fn ($p) => str_starts_with($p, 'features/'))));
        $this->assertStringNotContainsString('Alpha', $files['index.md']);
        $this->assertArrayNotHasKey('retired.md', $files, 'a deprecated feature the user may not view is not listed');
        $this->assertArrayNotHasKey('open-items.md', $files, 'a thread on a record the user may not view is not listed');
    }

    // --- index.md ------------------------------------------------------------

    public function test_index_routes_the_reader_and_lists_every_record_with_its_file(): void
    {
        BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Pricing | rule']);
        $risk = Risk::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Low adoption']);

        $index = $this->checkout()['index.md'];

        $this->assertStringContainsString('# How to read this checkout', $index);
        $this->assertStringContainsString('features/FE-<n>.md', $index);
        $this->assertStringContainsString('guardrails.md', $index);
        $this->assertStringContainsString('# Readiness', $index);
        foreach ([
            '/^- BN-1 \| Alpha business need \| [^|]* \| need-chain\.md$/m',
            '/^- BO-1 \| Alpha objective \| [^|]* \| need-chain\.md$/m',
            '/^- SN-1 \| Alpha need \| [^|]* \| need-chain\.md$/m',
            '/^- FE-1 \| Alpha feature \| [^|]* \| features\/FE-1\.md$/m',
            '/^- FR-1 \| Alpha requirement \| [^|]* \| features\/FE-1\.md$/m',
            '/^- #\d+ \| Pricing \/ rule \| [^|]* \| guardrails\.md$/m',
            '/^- '.preg_quote($risk->code, '/').' \| Low adoption \| [^|]* \| guardrails\.md$/m',
        ] as $pattern) {
            $this->assertMatchesRegularExpression($pattern, $index);
        }
    }

    public function test_index_contains_no_date_or_time_and_ignores_comments(): void
    {
        $this->assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}|\d{2}:\d{2}/', $this->checkout()['index.md']);
    }

    public function test_index_lists_a_project_without_features_under_requirements_md(): void
    {
        $this->a['feature']->delete();

        $index = $this->checkout()['index.md'];

        $this->assertMatchesRegularExpression('/^- FR-1 \| Alpha requirement \| [^|]* \| requirements\.md$/m', $index);
        $this->assertStringNotContainsString('features/FE-', $index);
    }

    public function test_index_mentions_retired_md_only_when_it_exists(): void
    {
        $this->assertStringNotContainsString('retired.md', $this->checkout()['index.md']);

        (new \Database\Seeders\StatusPrioritySeeder)->run();
        $this->a['feature']->update(['status_id' => EntityStatus::id(EntityStatus::DEPRECATED)]);

        $this->assertStringContainsString('retired.md', $this->checkout()['index.md']);
    }

    public function test_the_index_is_the_only_file_that_lists_the_others(): void
    {
        $files = $this->checkout();

        $this->assertArrayHasKey('index.md', $files);
        $this->assertArrayNotHasKey('MANIFEST.json', $files);
    }

    public function test_empty_design_sections_produce_no_files(): void
    {
        $empty = Project::query()->create(['workspace_id' => $this->a['workspace']->id, 'name' => 'Empty', 'code' => 'EMP']);

        $this->assertSame([], array_values(array_filter(
            array_keys($this->checkout($empty)),
            fn (string $path) => str_starts_with($path, 'design/')
        )));
    }

    // --- glossary and decision tables ---------------------------------------

    protected function term(string $term, array $more = []): \App\Models\GlossaryTerm
    {
        return \App\Models\GlossaryTerm::query()->create(array_merge([
            'project_id' => $this->a['project']->id, 'term' => $term, 'definition' => 'Meaning of '.$term, 'status' => 'active',
        ], $more));
    }

    protected function decisionTable(string $title, array $more = []): \App\Models\DecisionTable
    {
        return \App\Models\DecisionTable::query()->create(array_merge([
            'project_id' => $this->a['project']->id, 'title' => $title, 'status' => 'active', 'hit_policy' => 'unique',
            'conditions' => ['Starting bid set?', 'Bid above current?'], 'outcomes' => ['Result'],
            'rows' => [
                ['when' => ['yes', 'yes'], 'then' => ['accept'], 'note' => ''],
                ['when' => ['yes', 'no'], 'then' => ['reject: below starting bid'], 'note' => 'Show the minimum'],
            ],
        ], $more));
    }

    public function test_no_glossary_or_decision_table_files_when_there_are_none(): void
    {
        $files = $this->checkout();

        $this->assertArrayNotHasKey('glossary.md', $files);
        $this->assertArrayNotHasKey('decision-tables.md', $files);
    }

    public function test_glossary_md_lists_terms_with_aliases_and_avoid(): void
    {
        $this->term('Lot', ['aliases' => 'vehicle, unit', 'avoid' => 'Item (too vague)']);
        $this->term('bid');

        $file = $this->checkout()['glossary.md'];

        $lot = $this->section($file, '#'.\App\Models\GlossaryTerm::query()->where('term', 'Lot')->value('id').' Lot');
        $this->assertStringContainsString('status: active', $lot);
        $this->assertStringContainsString('definition: Meaning of Lot', $lot);
        $this->assertStringContainsString('also called: vehicle, unit', $lot);
        $this->assertStringContainsString('avoid: Item (too vague)', $lot);
        $this->assertLessThan(strpos($file, ' Lot'), strpos($file, ' bid'), 'terms are sorted, ignoring case');
    }

    public function test_decision_tables_md_renders_the_table_and_its_rule(): void
    {
        $rule = BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Bid acceptance']);
        $table = $this->decisionTable('Bid acceptance table', ['business_rule_id' => $rule->id, 'description' => 'When a bid is taken']);

        $file = $this->checkout()['decision-tables.md'];
        $section = $this->section($file, '#'.$table->id.' Bid acceptance table');

        $this->assertStringContainsString('hit policy: unique', $section);
        $this->assertStringContainsString('rule: #'.$rule->id.' Bid acceptance', $section);
        $this->assertStringContainsString('description: When a bid is taken', $section);
        $this->assertStringContainsString($table->markdown(), $section);
        $this->assertStringContainsString('Row 2: Show the minimum', $section);
    }

    public function test_retired_terms_and_tables_are_left_out_of_the_checkout_and_retiring_moves_the_token(): void
    {
        $service = app(SpineCheckoutService::class);
        $term = $this->term('Old name');
        $this->term('Kept name');
        $table = $this->decisionTable('Old table');
        $this->decisionTable('Kept table');
        $token = fn (): string => $service->changeState($this->a['project']->fresh())['token'];

        $before = $token();
        \Illuminate\Support\Carbon::setTestNow(now()->startOfSecond()->addSeconds(10));
        $term->update(['status' => 'retired']);
        $table->update(['status' => 'retired']);
        $this->assertNotSame($before, $token());
        \Illuminate\Support\Carbon::setTestNow();

        $files = $this->checkout();
        $this->assertStringNotContainsString('Old name', $files['glossary.md']);
        $this->assertStringContainsString('Kept name', $files['glossary.md']);
        $this->assertStringNotContainsString('Old table', $files['decision-tables.md']);
        $this->assertStringContainsString('Kept table', $files['decision-tables.md']);
        $this->assertStringNotContainsString('Old name', $files['index.md']);
        $this->assertStringNotContainsString('Old table', $files['index.md']);

        $term->delete();
        $this->assertStringNotContainsString('Old name', $this->checkout()['glossary.md']);
    }

    public function test_editing_one_cell_changes_only_decision_tables_md(): void
    {
        $table = $this->decisionTable('Bid table');
        $this->term('Lot');
        $before = array_map(fn ($c) => SpineCheckoutService::hash($c), $this->checkout());

        $rows = $table->rows;
        $rows[0]['then'] = ['accept with warning'];
        $table->update(['rows' => $rows]);
        $after = array_map(fn ($c) => SpineCheckoutService::hash($c), $this->checkout());

        $changed = array_keys(array_filter($after, fn ($hash, $path) => ($before[$path] ?? null) !== $hash, ARRAY_FILTER_USE_BOTH));
        $this->assertSame(['decision-tables.md'], $changed);
    }

    public function test_adding_a_term_moves_the_change_token(): void
    {
        $service = app(SpineCheckoutService::class);
        $before = $service->changeState($this->a['project']->fresh())['token'];

        $this->term('Lot');

        $this->assertNotSame($before, $service->changeState($this->a['project']->fresh())['token']);
    }

    public function test_editing_a_cell_moves_the_change_token(): void
    {
        $service = app(SpineCheckoutService::class);
        $table = $this->decisionTable('Bid table');
        $before = $service->changeState($this->a['project']->fresh())['token'];

        \Illuminate\Support\Carbon::setTestNow(now()->startOfSecond()->addSeconds(10));
        $rows = $table->rows;
        $rows[0]['then'] = ['accept with warning'];
        $table->update(['rows' => $rows]);
        \Illuminate\Support\Carbon::setTestNow();

        $this->assertNotSame($before, $service->changeState($this->a['project']->fresh())['token']);
    }

    public function test_user_without_view_permission_gets_neither_file(): void
    {
        $this->term('Lot');
        $this->decisionTable('Bid table');
        BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Pricing rule']);

        $role = \App\Models\Role::query()->create(['name' => 'Rules reader', 'slug' => 'rules-reader']);
        \App\Models\RoleEntityPermission::query()->create([
            'role_id' => $role->id, 'entity' => 'BusinessRule',
            'can_view' => true, 'can_create' => false, 'can_update' => false, 'can_delete' => false,
        ]);
        $this->actingAs(\App\Models\User::factory()->create([
            'role_id' => $role->id, 'tenant_id' => $this->a['tenant']->id, 'workspace_id' => $this->a['workspace']->id,
        ]));

        $files = $this->checkout();

        $this->assertArrayNotHasKey('glossary.md', $files);
        $this->assertArrayNotHasKey('decision-tables.md', $files);
        $this->assertStringNotContainsString('glossary.md', $files['index.md']);
    }

    public function test_index_lists_glossary_and_decision_tables_when_present_and_is_unchanged_when_absent(): void
    {
        $without = $this->checkout()['index.md'];
        $term = $this->term('Lot');
        $table = $this->decisionTable('Bid table');

        $index = $this->checkout()['index.md'];

        $this->assertMatchesRegularExpression('/^- #'.$term->id.' \| Lot \| active \| glossary\.md$/m', $index);
        $this->assertMatchesRegularExpression('/^- #'.$table->id.' \| Bid table \| active \| decision-tables\.md$/m', $index);
        $this->assertStringContainsString('glossary.md', $index);

        $term->forceDelete();
        $table->forceDelete();
        $this->assertSame($without, $this->checkout()['index.md']);
    }

    // --- sequence diagrams --------------------------------------------------

    protected function sequence(string $title, array $more = []): \App\Models\SequenceDiagram
    {
        return \App\Models\SequenceDiagram::query()->create(array_merge([
            'project_id' => $this->a['project']->id,
            'title' => $title,
            'participants' => ['Dealer app', 'Gateway'],
            'messages' => [
                ['from' => 'Dealer app', 'to' => 'Gateway', 'text' => 'Hold funds', 'kind' => 'call', 'note' => ''],
                ['from' => 'Gateway', 'to' => 'Dealer app', 'text' => 'Held', 'kind' => 'reply', 'note' => ''],
            ],
        ], $more));
    }

    public function test_no_sequences_file_when_there_are_none(): void
    {
        $this->assertArrayNotHasKey('design/sequences.md', $this->checkout());
    }

    public function test_sequences_md_holds_the_mermaid_and_the_feature_code(): void
    {
        $diagram = $this->sequence('Hold funds', ['feature_id' => $this->a['feature']->id, 'description' => 'When a bid is placed']);

        $file = $this->checkout()['design/sequences.md'];
        $section = $this->section($file, '#'.$diagram->id.' Hold funds');

        $this->assertStringContainsString('feature: '.$this->a['feature']->code, $section);
        $this->assertStringContainsString('description: When a bid is placed', $section);
        $this->assertStringContainsString("```mermaid\n".$diagram->mermaid()."\n```", $section);
    }

    public function test_a_deprecated_diagram_is_left_out_and_deprecating_moves_the_token(): void
    {
        (new \Database\Seeders\StatusPrioritySeeder)->run();
        $service = app(SpineCheckoutService::class);
        $old = $this->sequence('Old sequence');
        $this->sequence('Kept sequence');
        $token = fn (): string => $service->changeState($this->a['project']->fresh())['token'];

        $before = $token();
        \Illuminate\Support\Carbon::setTestNow(now()->startOfSecond()->addSeconds(10));
        $old->update(['status_id' => EntityStatus::id(EntityStatus::DEPRECATED)]);
        $this->assertNotSame($before, $token());
        \Illuminate\Support\Carbon::setTestNow();

        $files = $this->checkout();
        $this->assertStringNotContainsString('Old sequence', $files['design/sequences.md']);
        $this->assertStringContainsString('Kept sequence', $files['design/sequences.md']);
        $this->assertStringNotContainsString('Old sequence', $files['index.md']);
    }

    public function test_editing_one_message_changes_only_sequences_md(): void
    {
        $diagram = $this->sequence('Hold funds');
        $before = array_map(fn ($c) => SpineCheckoutService::hash($c), $this->checkout());

        $messages = $diagram->messages;
        $messages[0]['text'] = 'Hold the funds';
        $diagram->update(['messages' => $messages]);
        $after = array_map(fn ($c) => SpineCheckoutService::hash($c), $this->checkout());

        $changed = array_keys(array_filter($after, fn ($hash, $path) => ($before[$path] ?? null) !== $hash, ARRAY_FILTER_USE_BOTH));
        $this->assertSame(['design/sequences.md'], $changed);
    }

    public function test_user_without_view_permission_gets_no_sequences_file(): void
    {
        $this->sequence('Hold funds');
        BusinessRule::query()->create(['project_id' => $this->a['project']->id, 'title' => 'Pricing rule']);

        $role = \App\Models\Role::query()->create(['name' => 'Rules reader', 'slug' => 'rules-reader']);
        \App\Models\RoleEntityPermission::query()->create([
            'role_id' => $role->id, 'entity' => 'BusinessRule',
            'can_view' => true, 'can_create' => false, 'can_update' => false, 'can_delete' => false,
        ]);
        $this->actingAs(\App\Models\User::factory()->create([
            'role_id' => $role->id, 'tenant_id' => $this->a['tenant']->id, 'workspace_id' => $this->a['workspace']->id,
        ]));

        $files = $this->checkout();

        $this->assertArrayNotHasKey('design/sequences.md', $files);
        $this->assertStringNotContainsString('sequences.md', $files['index.md']);
    }

    public function test_index_lists_sequence_diagrams_when_present_and_is_unchanged_when_absent(): void
    {
        $without = $this->checkout()['index.md'];
        $diagram = $this->sequence('Hold funds');

        $index = $this->checkout()['index.md'];

        $this->assertMatchesRegularExpression('/^- #'.$diagram->id.' \| Hold funds \| [^|]* \| design\/sequences\.md$/m', $index);
        $this->assertStringContainsString('design/sequences.md', $index);

        $diagram->forceDelete();
        $this->assertSame($without, $this->checkout()['index.md']);
    }
}
