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
        $email = env('SUPERADMIN_EMAIL');
        $password = env('SUPERADMIN_PASSWORD');

        if (! $email || ! $password) {
            $this->command?->warn('SUPERADMIN_EMAIL / SUPERADMIN_PASSWORD not set; superadmin not created.');

            return;
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => env('SUPERADMIN_NAME', 'Platform Superadmin'), 'password' => $password, 'status' => 'active', 'institution_id' => null],
        );

        $user->syncRoles([UserRole::Superadmin->value]);
    }
}
