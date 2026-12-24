<?php

namespace Tests\Feature;

use App\Models\RaciAssignment;
use App\Models\RaciItem;
use App\Models\Stakeholder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsSpineProject;
use Tests\TestCase;

/**
 * The RACI matrix export pack: a document of its own for people who may not know RACI.
 */
class RaciPackTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSpineProject;

    /** @var array<string, mixed> */
    protected array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->a = $this->seedSpineProject('Alpha');
        $this->actAsTenantAdmin($this->a['tenant'], $this->a['workspace']);
    }

    protected function item(string $title, array $roles = [], ?string $description = null): RaciItem
    {
        $projectId = $this->a['project']->id;
        $item = RaciItem::query()->create(['project_id' => $projectId, 'title' => $title, 'description' => $description]);

        foreach ($roles as $name => $role) {
            $stakeholder = Stakeholder::query()->firstOrCreate(['project_id' => $projectId, 'name' => $name]);
            RaciAssignment::query()->create([
                'project_id' => $projectId, 'raci_item_id' => $item->id,
                'stakeholder_id' => $stakeholder->id, 'role' => $role,
            ]);
        }

        return $item;
    }

    protected function open()
    {
        return $this->get(route('projects.babok.show', [$this->a['project'], 'raci-matrix']))->assertOk();
    }

    public function test_the_pack_is_offered_with_the_other_documents(): void
    {
        $this->get(route('projects.babok.index', $this->a['project']))->assertOk()
            ->assertSee('RACI Matrix')
            ->assertSee(route('projects.babok.show', [$this->a['project'], 'raci-matrix']), false);
    }

    public function test_every_letter_is_explained_before_the_matrix(): void
    {
        $this->item('Wash', ['Washer' => 'R']);

        $this->open()->assertSeeInOrder([
            'Responsible', 'Does the work',
            'Accountable', 'Owns the result',
            'Consulted', 'Asked for input',
            'Informed', 'Told the outcome',
            'Wash',
        ]);
    }

    public function test_activities_are_in_number_order_under_their_process_step(): void
    {
        $this->item('08 Wash', ['Washer' => 'R']);
        $this->item('01.2 Book visit > Reminders', ['Call agent' => 'R']);
        $this->item('01.1 Book visit > Booking', ['Call agent' => 'R']);

        $response = $this->open()->assertSeeInOrder(['Book visit', '01.1 Booking', '01.2 Reminders', '08 Wash']);

        // The step is a heading, not repeated in every row.
        $this->assertSame(1, substr_count($response->getContent(), 'Book visit'));
    }

    public function test_only_activities_of_a_step_are_set_in_under_its_heading(): void
    {
        $this->item('01.1 Book visit > Booking', ['Call agent' => 'R']);
        $this->item('08 Wash', ['Washer' => 'R']);

        $html = $this->open()->getContent();

        $this->assertMatchesRegularExpression('/class="raci-grid__sub">(?:(?!<\/td>).)*01\.1 Booking/s', $html);
        $this->assertMatchesRegularExpression('/class="raci-grid__top">(?:(?!<\/td>).)*08 Wash/s', $html);
    }

    public function test_each_persons_letter_sits_under_their_column(): void
    {
        $this->item('Invoice', ['Cashier' => 'A', 'Advisor' => 'C']);

        // Columns are by name: Advisor, then Cashier.
        $this->open()->assertSeeInOrder([
            '>Advisor</th>', '>Cashier</th>',
            'raci-cell--c">C</td>', 'raci-cell--a">A</td>',
        ], false);
    }

    public function test_activity_notes_are_printed(): void
    {
        $this->item('Invoice', ['Cashier' => 'A'], 'Cashier both does and owns this.');

        $this->open()->assertSeeInOrder(['Activity notes', 'Invoice', 'Cashier both does and owns this.']);
    }

    public function test_an_activity_without_a_responsible_is_explained(): void
    {
        $this->item('Invoice', ['Cashier' => 'A']);

        $this->open()->assertSee(__('ui.pack_raci_no_r'));
    }

    public function test_no_such_note_when_every_activity_has_a_responsible(): void
    {
        $this->item('Wash', ['Washer' => 'R']);

        $this->open()->assertDontSee(__('ui.pack_raci_no_r'));
    }

    public function test_the_page_prints_landscape(): void
    {
        $this->item('Wash', ['Washer' => 'R']);

        $this->open()->assertSee('size: A4 landscape', false);
    }

    public function test_the_matrix_is_kept_together_on_one_printed_page(): void
    {
        $this->item('Wash', ['Washer' => 'R']);

        $this->open()
            ->assertSee('table.matrix.raci-grid { break-inside: avoid', false)
            ->assertSee('class="raci-legend"', false);
    }

    public function test_a_project_with_no_raci_says_so(): void
    {
        $this->open()->assertSee(__('ui.export_none', ['items' => __('ui.pack_raci_activities')]));
    }
}
