<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production-safe seed: roles and the platform superadmin (from environment).
     * Sample institutions are only created in the local environment.
     */
    public function run(): void
    {
        $this->call([RolesSeeder::class, SubscriptionPlanSeeder::class, SuperadminSeeder::class]);

        if (app()->environment('local')) {
            $this->call(LocalSampleSeeder::class);
        }
    }
}
