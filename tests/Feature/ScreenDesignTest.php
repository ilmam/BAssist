<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\Screen;
use App\Models\ScreenElement;
use App\Models\User;
use App\Services\TenancyProvisioner;
use App\Support\EntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Editing a screen through its element rows (docs/design-layer.md).
 */
class ScreenDesignTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Project $project;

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
        $this->project = Project::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Design',
            'code' => 'DSG',
        ]);
    }

    public function test_the_export_pack_has_a_design_section_with_each_screen_mockup(): void
    {
        $this->withoutVite();
        $screen = Screen::query()->create(['title' => 'Dealer inquiry form', 'project_id' => $this->project->id, 'description' => 'Where a dealer asks about a part']);

        $this->actingAs($this->user)
            ->get(route('projects.export', $this->project))
            ->assertOk()
            ->assertSee('id="section-design"', false)
            ->assertSee('href="#section-design"', false)
            ->assertSee('Dealer inquiry form')
            // A screen's description is not printed; the mockup is the design.
            ->assertDontSee('Where a dealer asks about a part')
            ->assertSee('data-salt-draw', false)
            ->assertSee('data-salt-source', false)
            ->assertSee('js/salt-wireframe.js', false);
    }

    public function test_the_export_pack_design_section_includes_data_dictionaries(): void
    {
        $this->withoutVite();
        \App\Models\DataDictionary::query()->create([
            'title' => 'Vehicle data',
            'project_id' => $this->project->id,
            'entities' => [
                ['name' => 'Vehicle', 'meaning' => 'One vehicle grade', 'fields' => [
                    ['name' => 'code', 'meaning' => 'Unique grade code', 'type' => 'string', 'is_pk' => true],
                    ['name' => 'segment_id', 'meaning' => 'Its segment', 'type' => 'int', 'references' => 'Segment'],
                ]],
                ['name' => 'Segment', 'meaning' => 'A vehicle segment', 'fields' => [
                    ['name' => 'segment_id', 'meaning' => 'Segment key', 'type' => 'int', 'is_pk' => true],
                ]],
            ],
        ]);

        $this->actingAs($this->user)
            ->get(route('projects.export', $this->project))
            ->assertOk()
            ->assertSee('id="section-design"', false)
            ->assertSee('Vehicle data')
            ->assertSee('Unique grade code')
            ->assertSee('data-export-diagram', false);
    }

    public function test_a_single_entity_dictionary_has_no_diagram_in_the_export_pack(): void
    {
        $this->withoutVite();
        \App\Models\DataDictionary::query()->create([
            'title' => 'Lonely data',
            'project_id' => $this->project->id,
            'entities' => [['name' => 'Vehicle', 'meaning' => 'One grade', 'fields' => [
                ['name' => 'code', 'meaning' => 'Grade code', 'type' => 'string', 'is_pk' => true],
            ]]],
        ]);

        $this->actingAs($this->user)
            ->get(route('projects.export', $this->project))
            ->assertOk()
            ->assertSee('Grade code')
            ->assertDontSee('data-export-diagram', false);
    }

    public function test_a_designs_comments_print_below_it_inside_its_article(): void
    {
        $this->withoutVite();
        $screen = Screen::query()->create(['title' => 'Dealer inquiry form', 'project_id' => $this->project->id]);
        $this->actingAs($this->user);
        app(\App\Services\CommentService::class)->add($screen, 'Widen the part number field');

        $html = $this->get(route('projects.export', $this->project))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-salt-draw.*print-comments.*Widen the part number field/s', $html);
        $this->assertStringContainsString('.has-comment-margin .artifact--screen .ui-screen__draw { margin-right: -290px; }', $html);
    }

    public function test_the_export_pack_without_screens_has_no_design_section(): void
    {
        $this->withoutVite();

        $this->actingAs($this->user)
            ->get(route('projects.export', $this->project))
            ->assertOk()
            ->assertDontSee('id="section-design"', false);
    }

    public function test_updating_a_screen_from_the_form_payload_saves(): void
    {
        $screen = Screen::query()->create(['title' => 'Old', 'project_id' => $this->project->id]);

        $this->actingAs($this->user)
            ->putJson(route('screens.update', $screen->id), [
                'id' => $screen->id,
                'title' => 'New title',
                'project_id' => $this->project->id,
                'description' => 'About it',
            ])
            ->assertOk();

        $this->assertSame('New title', $screen->fresh()->title);
    }

    public function test_a_reference_screenshot_can_be_attached_and_removed_through_the_edit_form(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $screen = Screen::query()->create(['title' => 'S', 'project_id' => $this->project->id]);

        $this->actingAs($this->user)
            ->get(route('screens.edit', $screen->id))
            ->assertOk()
            ->assertSee('name="attachments[]"', false);

        $this->actingAs($this->user)
            ->put(route('screens.update', $screen->id), [
                'id' => $screen->id,
                'title' => 'S',
                'project_id' => $this->project->id,
                'attachments' => [\Illuminate\Http\UploadedFile::fake()->image('wireframe.png')],
            ])
            ->assertRedirect();

        $attachment = $screen->attachments()->first();
        $this->assertNotNull($attachment);
        $this->assertSame('wireframe.png', $attachment->original_name);

        $this->actingAs($this->user)
            ->get(route('screens.show', $screen->id))
            ->assertOk()
            ->assertSee('wireframe.png');

        $this->actingAs($this->user)
            ->put(route('screens.update', $screen->id), [
                'id' => $screen->id,
                'title' => 'S',
                'project_id' => $this->project->id,
                'remove_attachments' => [$attachment->id],
            ])
            ->assertRedirect();

        $this->assertSame(0, $screen->attachments()->count());
    }

    public function test_saving_the_form_replaces_the_element_rows_in_order(): void
    {
        $screen = Screen::query()->create(['title' => 'S', 'project_id' => $this->project->id]);
        $keep = ScreenElement::query()->create([
            'screen_id' => $screen->id, 'project_id' => $this->project->id,
            'position' => 0, 'kind' => 'label', 'label' => 'Keep me',
        ]);
        $drop = ScreenElement::query()->create([
            'screen_id' => $screen->id, 'project_id' => $this->project->id,
            'position' => 1, 'kind' => 'label', 'label' => 'Drop me',
        ]);

        $this->actingAs($this->user)
            ->putJson(route('screens.update', $screen->id), [
                'id' => $screen->id,
                'title' => 'S',
                'project_id' => $this->project->id,
                'elements' => [
                    '_present' => '1',
                    ['kind' => 'button', 'label' => 'New first', 'row' => '1'],
                    ['id' => $keep->id, 'kind' => 'label', 'label' => 'Kept and renamed', 'row' => '1'],
                    ['kind' => 'label', 'label' => '   '], // blank row: ignored
                ],
            ])
            ->assertOk();

        $rows = $screen->fresh()->screenElements;

        $this->assertSame(['New first', 'Kept and renamed'], $rows->pluck('label')->all());
        $this->assertSame([0, 1], $rows->pluck('position')->all());
        $this->assertSame($keep->id, $rows->last()->id, 'an existing row keeps its id');
        $this->assertNull(ScreenElement::query()->find($drop->id));
    }

    public function test_a_payload_without_rows_leaves_them_alone_and_an_empty_submit_removes_them(): void
    {
        $screen = Screen::query()->create(['title' => 'S', 'project_id' => $this->project->id]);
        ScreenElement::query()->create([
            'screen_id' => $screen->id, 'project_id' => $this->project->id,
            'position' => 0, 'kind' => 'label', 'label' => 'Stays',
        ]);
        $base = ['id' => $screen->id, 'title' => 'S', 'project_id' => $this->project->id];

        $this->actingAs($this->user)->putJson(route('screens.update', $screen->id), $base)->assertOk();
        $this->assertCount(1, $screen->fresh()->screenElements);

        $this->actingAs($this->user)
            ->putJson(route('screens.update', $screen->id), $base + ['elements' => ['_present' => '1']])
            ->assertOk();
        $this->assertCount(0, $screen->fresh()->screenElements);
    }

    public function test_preview_assembles_unsaved_rows_without_writing(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson(route('screens.preview'), [
                'title' => 'Draft screen',
                'elements' => [
                    ['kind' => 'input', 'label' => 'Name'],
                    ['kind' => 'button', 'label' => 'Save', 'row' => '1'],
                    ['kind' => 'button', 'label' => 'Cancel', 'row' => '1'],
                ],
            ])
            ->assertOk();

        $salt = $response->json('salt');
        $this->assertStringContainsString('<b>Draft screen', $salt);
        $this->assertStringContainsString('[Save] | [Cancel]', $salt);
        $this->assertSame(0, Screen::query()->count());
        $this->assertSame(0, ScreenElement::query()->count());
    }

    public function test_the_edit_page_shows_the_row_editor_and_the_details_page_is_read_only(): void
    {
        $screen = Screen::query()->create(['title' => 'S', 'project_id' => $this->project->id]);
        ScreenElement::query()->create([
            'screen_id' => $screen->id, 'project_id' => $this->project->id,
            'position' => 0, 'kind' => 'label', 'label' => 'Hello there',
        ]);

        $this->actingAs($this->user)
            ->get(route('screens.edit', $screen->id))
            ->assertOk()
            ->assertSee('data-screen-builder', false)
            ->assertSee('Hello there')
            ->assertSee('elements[_present]', false);

        $this->actingAs($this->user)
            ->get(route('screens.show', $screen->id))
            ->assertOk()
            ->assertSee('Hello there')
            ->assertSee('data-element-list', false)
            ->assertDontSee('data-screen-builder', false);
    }

    public function test_nested_rows_are_saved_with_their_container_and_reload_with_keys(): void
    {
        $screen = Screen::query()->create(['title' => 'S', 'project_id' => $this->project->id]);

        $this->actingAs($this->user)
            ->putJson(route('screens.update', $screen->id), [
                'id' => $screen->id,
                'title' => 'S',
                'project_id' => $this->project->id,
                'elements' => [
                    '_present' => '1',
                    ['key' => 'n1', 'kind' => 'panel', 'label' => 'Box'],
                    ['key' => 'n2', 'parent_key' => 'n1', 'kind' => 'label', 'label' => 'Inside the box'],
                    ['key' => 'n3', 'kind' => 'button', 'label' => 'Outside'],
                ],
            ])
            ->assertOk();

        $rows = $screen->fresh()->screenElements->keyBy('label');
        $this->assertNull($rows['Box']->parent_id);
        $this->assertSame($rows['Box']->id, $rows['Inside the box']->parent_id);
        $this->assertNull($rows['Outside']->parent_id);

        // Reloaded for the form: keys are the stored ids, so a second save keeps the nesting.
        $edit = app(\App\Repositories\ScreenRepository::class)->editById($screen->id)->elements;
        $this->assertSame((string) $rows['Box']->id, $edit[1]['parent_key']);

        $this->actingAs($this->user)
            ->putJson(route('screens.update', $screen->id), [
                'id' => $screen->id,
                'title' => 'S',
                'project_id' => $this->project->id,
                'elements' => ['_present' => '1', ...$edit],
            ])
            ->assertOk();

        $again = $screen->fresh()->screenElements->keyBy('label');
        $this->assertSame($again['Box']->id, $again['Inside the box']->parent_id);
        $this->assertSame($rows['Box']->id, $again['Box']->id, 'ids are kept across saves');
    }

    public function test_deleting_a_container_removes_what_it_holds(): void
    {
        $screen = Screen::query()->create(['title' => 'S', 'project_id' => $this->project->id]);
        $box = ScreenElement::query()->create([
            'screen_id' => $screen->id, 'project_id' => $this->project->id,
            'position' => 0, 'kind' => 'panel', 'label' => 'Box',
        ]);
        ScreenElement::query()->create([
            'screen_id' => $screen->id, 'project_id' => $this->project->id, 'parent_id' => $box->id,
            'position' => 1, 'kind' => 'label', 'label' => 'Held',
        ]);

        $box->delete();

        $this->assertSame(0, ScreenElement::query()->where('screen_id', $screen->id)->count());
    }
}
