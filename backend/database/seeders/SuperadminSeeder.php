<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the platform superadmin from SUPERADMIN_EMAIL / SUPERADMIN_PASSWORD.
 * Nothing is created when they are not set, so no default credentials exist.
 */
class SuperadminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('app.superadmin.email');
        $password = config('app.superadmin.password');

        if (! $email || ! $password) {
            $this->command?->warn('SUPERADMIN_EMAIL / SUPERADMIN_PASSWORD not set; superadmin not created.');

            return;
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => config('app.superadmin.name'), 'password' => $password, 'status' => 'active', 'institution_id' => null],
        );

        $user->syncRoles([UserRole::Superadmin->value]);
    }
}
