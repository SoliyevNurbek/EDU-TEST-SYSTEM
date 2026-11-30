<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The four platform roles are part of the schema contract: role middleware and
 * role-scoped queries fail without them, so they are created with the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('roles')->insertOrIgnore(array_map(fn (string $role) => [
            'name' => $role,
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ], ['superadmin', 'admin', 'teacher', 'student']));

        app()['cache']->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        // Roles may be referenced by users; they are intentionally left in place.
    }
};
