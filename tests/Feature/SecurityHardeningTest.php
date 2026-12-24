<?php

namespace Tests\Feature;

use App\Helpers\ListUi;
use App\Models\Brief;
use App\Models\Role;
use App\Models\RoleEntityPermission;
use App\Models\User;
use App\Services\BriefProjectService;
use App\Services\DataDictionaryStubExporter;
use App\Services\PdfAttachmentReader;
use App\Support\CsvDownload;
use App\Support\EntityAccess;
use App\Support\ProjectAccessLevel;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Concerns\SeedsProjectAccess;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;
    use SeedsProjectAccess;

    public function test_a_project_grant_opens_only_the_briefs_linked_to_that_project(): void
    {
        [$a, $linked, $other] = $this->seedBriefs();

        $guest = User::factory()->guest()->create();
        $this->grant($guest, $a['project'], ProjectAccessLevel::Edit);
        $this->actingAs($guest);

        $this->assertSame([$linked->id], Brief::query()->pluck('id')->all());
        $this->assertNull(Brief::query()->find($other->id));
    }

    public function test_the_workspace_tenant_still_sees_every_brief(): void
    {
        [$a, $linked, $other] = $this->seedBriefs();

        $this->actingAs($this->analystIn($a['tenant'], $a['workspace']));

        $this->assertEqualsCanonicalizing([$linked->id, $other->id], Brief::query()->pluck('id')->all());
    }

    public function test_an_invited_person_cannot_change_which_projects_a_brief_covers(): void
    {
        [$a, $linked] = $this->seedBriefs();
        $b = $this->seedTenant('Bravo');

        $outsider = $this->analystIn($b['tenant'], $b['workspace']);
        RoleEntityPermission::query()->create([
            'role_id' => $outsider->role_id, 'entity' => 'Brief',
            'can_view' => true, 'can_create' => true, 'can_update' => true, 'can_delete' => true,
        ]);
        $this->grant($outsider, $a['project'], ProjectAccessLevel::Edit);
        $this->actingAs($outsider);

        $brief = Brief::query()->findOrFail($linked->id);
        $this->assertFalse($brief->canManageLinks());

        $this->expectException(AuthorizationException::class);
        app(BriefProjectService::class)->unlink($brief, $a['project']);
    }

    public function test_reseeding_keeps_a_changed_super_admin_password(): void
    {
        $this->seed(SuperAdminSeeder::class);
        $admin = User::query()->where('email', config('auth.super_admin.email'))->firstOrFail();
        $admin->update(['password' => 'a-much-better-secret']);

        $this->seed(SuperAdminSeeder::class);

        $this->assertTrue(Hash::check('a-much-better-secret', $admin->fresh()->password));
    }

    public function test_production_refuses_the_default_super_admin_password(): void
    {
        config(['auth.super_admin.password' => 'password']);
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        (new SuperAdminSeeder)->run();
    }

    public function test_two_factor_secrets_are_not_serialised(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => 'secret', 'two_factor_recovery_codes' => 'codes'])->save();

        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->fresh()->toArray());
    }

    public function test_a_guest_cannot_be_made_super_admin(): void
    {
        $superRole = Role::query()->create(['name' => 'Super Admin', 'slug' => EntityAccess::SUPER_ADMIN_SLUG]);
        $admin = User::factory()->create(['role_id' => $superRole->id]);
        $guest = User::factory()->guest()->create();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $guest), ['name' => $guest->name, 'role_id' => $superRole->id])
            ->assertSessionHasErrors('role_id');

        $this->assertNull($guest->fresh()->role_id);
    }

    public function test_csv_cells_that_look_like_formulas_are_neutralised(): void
    {
        $this->assertSame("'=1+1", CsvDownload::cell('=1+1'));
        $this->assertSame("'@SUM(A1)", CsvDownload::cell('@SUM(A1)'));
        $this->assertSame('-12', CsvDownload::cell(-12));
        $this->assertSame('Order parts', CsvDownload::cell('Order parts'));
        $this->assertSame('', CsvDownload::cell(null));
    }

    public function test_php_stub_field_names_cannot_leave_their_string(): void
    {
        $code = app(DataDictionaryStubExporter::class)->toPhp([
            ['name' => 'Order', 'fields' => [['name' => "x'];system('id');//", 'type' => 'int']]],
        ]);

        $this->assertStringContainsString("'x\\'];system(\\'id\\');//'", $code);
        $this->assertStringNotContainsString("'x'];system", $code);
    }

    public function test_only_real_pdf_bytes_reach_the_renderers(): void
    {
        $result = app(PdfAttachmentReader::class)->read("%!PS\n(%pipe%id) (w) file");

        $this->assertSame(['images' => [], 'text' => null, 'pages' => null], $result);
    }

    public function test_record_data_in_nested_cell_keys_stays_escaped(): void
    {
        $rows = [['primary_business_need_cell' => '<a>', 'project.name_cell' => '<script>']];

        $this->assertSame(['primary_business_need_cell'], ListUi::rawHtmlColumns($rows));
    }

    public function test_responses_carry_browser_hardening_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_a_writing_request_never_passes_with_view_permission_alone(): void
    {
        $this->assertSame(EntityAccess::UPDATE, EntityAccess::requireUpdateForWrites(EntityAccess::VIEW, ['POST']));
        $this->assertSame(EntityAccess::VIEW, EntityAccess::requireUpdateForWrites(EntityAccess::VIEW, ['GET', 'HEAD']));
        $this->assertSame(EntityAccess::DELETE, EntityAccess::requireUpdateForWrites(EntityAccess::DELETE, ['DELETE']));
    }

    /**
     * Alpha workspace with two briefs, only the first linked to the seeded project.
     *
     * @return array{array<string, mixed>, Brief, Brief}
     */
    private function seedBriefs(): array
    {
        $a = $this->seedTenant('Alpha');
        $linked = Brief::query()->create(['workspace_id' => $a['workspace']->id, 'title' => 'Linked ask']);
        $other = Brief::query()->create(['workspace_id' => $a['workspace']->id, 'title' => 'Unrelated ask']);
        $linked->projects()->attach($a['project']->id);

        return [$a, $linked, $other];
    }
}
