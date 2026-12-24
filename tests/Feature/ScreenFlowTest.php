<?php

namespace Tests\Feature;

use App\Models\Journey;
use App\Models\JourneyStep;
use App\Models\Project;
use App\Models\Role;
use App\Models\Screen;
use App\Models\ScreenElement;
use App\Models\User;
use App\Repositories\JourneyStepRepository;
use App\Repositories\ScreenRepository;
use App\Services\ScreenFlowService;
use App\Services\TenancyProvisioner;
use App\Support\EntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Screen flow as data (docs/screen-flow.md): the click lives on the element, a journey is
 * ordered steps that point at screens, and the diagrams are derived.
 */
class ScreenFlowTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Project $project;

    protected Screen $brand;

    protected Screen $segment;

    protected Screen $models;

    protected ScreenElement $toSegment;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->create(['name' => 'Super Admin', 'slug' => EntityAccess::SUPER_ADMIN_SLUG]);
        $provisioner = app(TenancyProvisioner::class);
        $tenant = $provisioner->ensureSharedTenant();
        $workspace = $provisioner->ensureSharedWorkspace($tenant);

        $this->user = User::factory()->create([
            'role_id' => $role->id,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
        ]);
        $this->project = Project::query()->create(['workspace_id' => $workspace->id, 'name' => 'Flow', 'code' => 'FLW']);

        $this->brand = $this->screen('1 · Choose the brand');
        $this->segment = $this->screen('2 · Choose a segment');
        $this->models = $this->screen('3 · Choose the Toyota');

        $this->toSegment = $this->element($this->brand, 'Toyota >', $this->segment);
        $this->element($this->segment, 'Sedan >', $this->models, 'user holds both brands');
    }

    public function test_a_journey_is_drawn_from_its_steps_and_the_screens_they_point_at(): void
    {
        $journey = $this->journey('Compare', [$this->brand, $this->segment, $this->models]);

        $mermaid = app(ScreenFlowService::class)->journeyMermaid($journey->refresh());

        $this->assertStringStartsWith("journey\n  title Compare", $mermaid);
        $this->assertStringContainsString('1 · Choose the brand', $mermaid);
        $this->assertStringContainsString('3 · Choose the Toyota', $mermaid);

        // Renaming the screen renames the step: there is no second copy of the text.
        $this->segment->update(['title' => '2 · Pick a segment']);

        $this->assertStringContainsString('2 · Pick a segment', app(ScreenFlowService::class)->journeyMermaid($journey->refresh()));
    }

    public function test_the_screen_flow_is_derived_from_the_clicks_on_the_elements(): void
    {
        $mermaid = app(ScreenFlowService::class)->flowchartMermaid(Screen::query()->orderBy('id')->get());

        $this->assertStringContainsString('flowchart LR', $mermaid);
        $this->assertStringContainsString("S{$this->brand->id} -->|\"Toyota >\"| S{$this->segment->id}", $mermaid);
        $this->assertStringContainsString("S{$this->segment->id} -->|\"Sedan > [user holds both brands]\"| S{$this->models->id}", $mermaid);
    }

    public function test_a_journey_that_the_designs_do_not_support_is_reported(): void
    {
        // 1 -> 3 skips screen 2, and nothing on screen 1 leads to screen 3.
        $journey = $this->journey('Skips a step', [$this->brand, $this->models]);

        $issues = app(ScreenFlowService::class)->journeyIssues($journey->refresh());

        $this->assertCount(1, $issues);
        $this->assertStringContainsString('nothing on “1 · Choose the brand” leads to “3 · Choose the Toyota”', $issues[0]);
    }

    public function test_a_journey_that_follows_the_clicks_has_no_issues(): void
    {
        $journey = $this->journey('Follows the clicks', [$this->brand, $this->segment, $this->models]);

        $this->assertSame([], app(ScreenFlowService::class)->journeyIssues($journey->refresh()));
    }

    public function test_a_step_cannot_record_a_click_that_leads_somewhere_else(): void
    {
        $journey = $this->journey('Wrong click', []);

        $this->expectException(ValidationException::class);

        app(JourneyStepRepository::class)->create([
            'project_id' => $this->project->id,
            'journey_id' => $journey->id,
            'screen_id' => $this->models->id,
            // This click leads to screen 2, not to screen 3.
            'via_element_id' => $this->toSegment->id,
        ]);
    }

    public function test_a_new_step_goes_to_the_end_of_its_journey(): void
    {
        $journey = $this->journey('Appending', [$this->brand]);

        $step = app(JourneyStepRepository::class)->create([
            'project_id' => $this->project->id,
            'journey_id' => $journey->id,
            'screen_id' => $this->segment->id,
            'via_element_id' => $this->toSegment->id,
            'position' => 0,
        ]);

        $this->assertSame(2, (int) $step->position);
    }

    public function test_saving_the_screen_rows_keeps_the_clicks_unless_the_payload_changes_them(): void
    {
        $rows = fn (array $extra) => [[
            'id' => $this->toSegment->id,
            'key' => (string) $this->toSegment->id,
            'kind' => 'button',
            'label' => 'Toyota >',
            ...$extra,
        ]];

        // A client that knows nothing about clicks (an older form, an MCP write of rows) leaves them alone.
        app(ScreenRepository::class)->update($this->brand->id, ['elements' => $rows([])]);
        $this->assertSame($this->segment->id, (int) $this->toSegment->refresh()->target_screen_id);

        // A client that sends the click can change or clear it.
        app(ScreenRepository::class)->update($this->brand->id, ['elements' => $rows(['target_screen_id' => $this->models->id, 'target_condition' => 'always'])]);
        $this->assertSame($this->models->id, (int) $this->toSegment->refresh()->target_screen_id);
        $this->assertSame('always', $this->toSegment->target_condition);

        app(ScreenRepository::class)->update($this->brand->id, ['elements' => $rows(['target_screen_id' => ''])]);
        $this->assertNull($this->toSegment->refresh()->target_screen_id);
    }

    public function test_a_click_to_a_screen_of_another_project_is_dropped(): void
    {
        $other = Project::query()->create(['workspace_id' => $this->project->workspace_id, 'name' => 'Other', 'code' => 'OTH']);
        $foreign = Screen::query()->create(['title' => 'Elsewhere', 'project_id' => $other->id]);

        app(ScreenRepository::class)->update($this->brand->id, ['elements' => [[
            'id' => $this->toSegment->id,
            'key' => (string) $this->toSegment->id,
            'kind' => 'button',
            'label' => 'Toyota >',
            'target_screen_id' => $foreign->id,
        ]]]);

        $this->assertNull($this->toSegment->refresh()->target_screen_id);
    }

    public function test_reached_from_and_journeys_through_are_derived(): void
    {
        $journey = $this->journey('Main', [$this->brand, $this->segment]);
        $flow = app(ScreenFlowService::class);

        $this->assertSame([$this->toSegment->id], $flow->reachedFrom($this->segment)->pluck('id')->all());
        $this->assertCount(1, $flow->leadsTo($this->segment));

        $through = $flow->journeysThrough($this->segment);
        $this->assertCount(1, $through);
        $this->assertSame($journey->id, $through->first()['journey']->id);
        $this->assertSame(2, $through->first()['number']);
    }

    public function test_the_journey_page_shows_the_diagrams_and_what_is_wrong(): void
    {
        $this->withoutVite();
        $journey = $this->journey('Skips a step', [$this->brand, $this->models]);

        $this->actingAs($this->user)
            ->get(route('journeys.show', $journey))
            ->assertOk()
            ->assertSee('data-journey-diagram', false)
            ->assertSee('Does not match the designs')
            ->assertSee('nothing on', false);
    }

    public function test_the_packs_show_the_journey_then_the_screens_in_step_order(): void
    {
        $this->withoutVite();
        // Created in the "wrong" order, and by a title that would sort differently.
        $unused = $this->screen('0 · Not in any journey');
        $this->journey('Main', [$this->models, $this->brand, $this->segment]);

        $pack = app(\App\Services\UiDesignPackService::class)->build($this->project);

        $this->assertSame(
            [$this->models->id, $this->brand->id, $this->segment->id, $unused->id],
            array_map(fn ($item) => $item['model']->id, $pack['screens'])
        );
        $this->assertSame([1, 2, 3, 4], array_column($pack['screens'], 'number'));
        $this->assertSame([1, 2, 3], array_column($pack['journeys'][0]['steps'], 'screen_number'));

        $this->actingAs($this->user)
            ->get(route('projects.export', $this->project))
            ->assertOk()
            ->assertSee('artifact--journey', false)
            ->assertSee('data-export-diagram', false)
            ->assertSeeInOrder(['Main', '3 · Choose the Toyota', '1 · Choose the brand', '0 · Not in any journey']);

        $this->actingAs($this->user)
            ->get(route('projects.ui-designs', $this->project))
            ->assertOk()
            ->assertSee('Main');

        $index = (function () use ($pack) {
            return $this->index($pack);
        })->call(app(\App\Services\UiDesignPackService::class));

        $this->assertStringContainsString('## Journey: Main', $index);
        $this->assertStringContainsString('```mermaid', $index);
        $this->assertLessThan(strpos($index, '## Screens'), strpos($index, '## Journey: Main'));
    }

    public function test_the_short_export_leaves_out_descriptions_and_flow_charts(): void
    {
        $this->withoutVite();
        $this->segment->update(['description' => 'LONG ONLY screen description']);
        $journey = $this->journey('Main', [$this->brand, $this->segment]);

        $flow = app(ScreenFlowService::class);
        $map = base64_encode(trim($flow->journeyMermaid($journey->refresh())));
        $chart = base64_encode(trim($flow->flowchartMermaid(Screen::query()->whereIn('id', [$this->brand->id, $this->segment->id])->orderBy('id')->get())));

        $this->actingAs($this->user)->get(route('projects.export', $this->project))
            ->assertOk()
            ->assertDontSee('LONG ONLY screen description')
            ->assertSee($map, false)
            ->assertSee($chart, false);

        // Short: the journey map and the screens stay; the screen-flow chart goes. Screen descriptions are never printed.
        $this->actingAs($this->user)->get(route('projects.export', [$this->project, 'version' => 'short']))
            ->assertOk()
            ->assertDontSee('LONG ONLY screen description')
            ->assertDontSee($chart, false)
            ->assertSee($map, false)
            ->assertSee('2 · Choose a segment');
    }

    public function test_a_screen_is_shown_in_full_once_and_only_named_where_a_later_step_repeats_it(): void
    {
        $this->withoutVite();
        $this->journey('First', [$this->brand, $this->segment]);
        $this->journey('Second', [$this->brand, $this->segment, $this->brand]);

        $html = $this->actingAs($this->user)->get(route('projects.export', $this->project))->assertOk()->getContent();

        // One full entry per screen (it carries the id and the mockup source), however many steps point at it.
        $this->assertSame(1, substr_count($html, 'id="screen-'.$this->brand->id.'"'));
        $this->assertSame(1, substr_count($html, 'id="screen-'.$this->segment->id.'"'));
        // Brand and segment once each, plus the "3 · Choose the Toyota" screen that no journey visits.
        $this->assertSame(3, substr_count($html, '<pre hidden data-salt-source>'));

        // Brand has three steps: one full entry, and nothing at all for the two repeats (no heading, no link,
        // no note): the journey map already names it.
        $this->assertStringNotContainsString('href="#screen-', $html);
        $this->assertStringNotContainsString('see screen', strtolower($html));

        // The drawn frame does not repeat the screen's title as its own first line.
        $this->assertStringNotContainsString('<b>2 · Choose a segment', $html);
    }

    public function test_phase_and_click_notes_are_long_version_only(): void
    {
        $this->withoutVite();
        $journey = $this->journey('Main', [$this->brand, $this->segment]);
        $journey->steps()->where('screen_id', $this->brand->id)->update(['phase' => 'Opening phase']);
        $journey->steps()->where('screen_id', $this->segment->id)->update(['phase' => 'Choosing phase', 'via_element_id' => $this->toSegment->id]);

        $this->actingAs($this->user)->get(route('projects.export', $this->project))
            ->assertOk()
            ->assertSee('Opening phase')
            ->assertSee('Choosing phase')
            ->assertSee('Click that led here: Toyota &gt;', false);

        $this->actingAs($this->user)->get(route('projects.export', [$this->project, 'version' => 'short']))
            ->assertOk()
            ->assertDontSee('Opening phase')
            ->assertDontSee('Choosing phase')
            ->assertDontSee('Click that led here')
            ->assertSee('2 · Choose a segment');
    }

    private function screen(string $title): Screen
    {
        return Screen::query()->create(['title' => $title, 'project_id' => $this->project->id]);
    }

    private function element(Screen $screen, string $label, ?Screen $target = null, ?string $condition = null): ScreenElement
    {
        $element = new ScreenElement([
            'project_id' => $this->project->id,
            'position' => 0,
            'kind' => 'button',
            'label' => $label,
            'target_screen_id' => $target?->id,
            'target_condition' => $condition,
        ]);
        $element->screen_id = $screen->id;
        $element->save();

        return $element;
    }

    /** @param  list<Screen>  $screens */
    private function journey(string $title, array $screens): Journey
    {
        $journey = Journey::query()->create(['title' => $title, 'project_id' => $this->project->id]);

        foreach ($screens as $i => $screen) {
            $step = new JourneyStep(['project_id' => $this->project->id, 'position' => $i + 1]);
            $step->journey_id = $journey->id;
            $step->screen_id = $screen->id;
            $step->save();
        }

        return $journey;
    }
}
