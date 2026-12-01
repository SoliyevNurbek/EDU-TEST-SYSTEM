<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SuperadminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperadminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_comes_from_configuration_so_cached_config_still_works(): void
    {
        config(['app.superadmin' => ['name' => 'Bosh Admin', 'email' => 'root@example.test', 'password' => 'Secret123!']]);

        $this->seed([RolesSeeder::class, SuperadminSeeder::class]);
        $this->seed(SuperadminSeeder::class);

        $user = User::query()->where('email', 'root@example.test')->sole();
        $this->assertSame('Bosh Admin', $user->name);
        $this->assertNull($user->institution_id);
        $this->assertTrue(Hash::check('Secret123!', $user->password));
        $this->assertTrue($user->hasRole('superadmin'));
    }

    public function test_nothing_is_created_without_credentials(): void
    {
        config(['app.superadmin' => ['name' => 'X', 'email' => null, 'password' => null]]);

        $this->seed([RolesSeeder::class, SuperadminSeeder::class]);

        $this->assertSame(0, User::query()->count());
    }
}
