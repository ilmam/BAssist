<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Support\EntityAccess;
use Illuminate\Database\Seeder;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    /**
     * Seed the default super admin account.
     */
    public function run(): void
    {
        $role = Role::updateOrCreate(
            ['slug' => EntityAccess::SUPER_ADMIN_SLUG],
            ['name' => 'Super Admin'],
        );

        $user = User::query()->firstOrNew(['email' => config('auth.super_admin.email')]);

        $user->fill([
            'name' => config('auth.super_admin.name'),
            'email_verified_at' => now(),
            'role_id' => $role->id,
        ]);

        // Only a new account gets the configured password: re-seeding must not
        // undo a password that was changed afterwards.
        if (! $user->exists) {
            $user->password = $this->initialPassword();
        }

        $user->save();
    }

    private function initialPassword(): string
    {
        $password = (string) config('auth.super_admin.password');

        if (in_array($password, ['', 'password'], true) && ! app()->environment('local', 'testing')) {
            throw new RuntimeException('Set SUPER_ADMIN_PASSWORD to a strong password before seeding this environment.');
        }

        return $password;
    }
}
