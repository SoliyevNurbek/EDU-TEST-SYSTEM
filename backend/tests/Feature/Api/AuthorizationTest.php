<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function forbiddenAreas(): array
    {
        return [
            'student to admin' => ['student', '/api/v1/admin/dashboard'],
            'student to teacher' => ['student', '/api/v1/teacher/dashboard'],
            'student to superadmin' => ['student', '/api/v1/superadmin/dashboard'],
            'teacher to admin' => ['teacher', '/api/v1/admin/students'],
            'teacher to student' => ['teacher', '/api/v1/student/tests'],
            'admin to superadmin' => ['admin', '/api/v1/superadmin/institutions'],
            'admin to teacher' => ['admin', '/api/v1/teacher/questions'],
            'superadmin to admin' => ['superadmin', '/api/v1/admin/students'],
        ];
    }

    #[DataProvider('forbiddenAreas')]
    public function test_roles_cannot_enter_other_areas(string $role, string $uri): void
    {
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->getJson($uri)->assertForbidden();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function ownAreas(): array
    {
        return [
            'superadmin' => ['superadmin', '/api/v1/superadmin/dashboard'],
            'admin' => ['admin', '/api/v1/admin/dashboard'],
            'teacher' => ['teacher', '/api/v1/teacher/dashboard'],
            'student' => ['student', '/api/v1/student/dashboard'],
        ];
    }

    #[DataProvider('ownAreas')]
    public function test_each_role_reaches_its_dashboard(string $role, string $uri): void
    {
        $user = User::factory()->{$role}()->create();

        $this->actingAs($user)->getJson($uri)->assertOk()->assertJsonStructure(['data']);
    }

    public function test_disabled_user_with_session_is_blocked(): void
    {
        $user = User::factory()->admin()->create(['status' => 'disabled']);

        $this->actingAs($user)->getJson('/api/v1/admin/dashboard')->assertForbidden();
    }
}
