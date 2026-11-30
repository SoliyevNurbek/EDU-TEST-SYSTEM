<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['superadmin', 'admin', 'teacher', 'student'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
