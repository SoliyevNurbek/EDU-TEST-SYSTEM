<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\User;
use App\Support\SecurityPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
    }

    public function test_superadmin_password_policy_is_enforced(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $admin = User::factory()->admin(Institution::factory()->create())->create();
        $student = fn (string $password, string $suffix) => ['name' => 'S', 'email' => "s$suffix@example.com", 'student_number' => "PW-$suffix", 'password' => $password];

        $this->actingAs($admin)->postJson('/api/v1/admin/students', $student('alllowercase1', '1'))->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/admin/students', $student('Mixed1234', '2'))->assertCreated();

        $this->actingAs($superadmin)->putJson('/api/v1/superadmin/settings/security', [
            'password_min_length' => 12, 'session_lifetime_minutes' => 60, 'max_login_attempts' => 3, 'require_strong_passwords' => false,
        ])->assertOk();

        $this->actingAs($admin)->postJson('/api/v1/admin/students', $student('Short1Pass', '3'))->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/admin/students', $student('lowercaseonlyok', '4'))->assertCreated();
        $this->assertSame(60, SecurityPolicy::settings()['session_lifetime_minutes']);
    }

    public function test_login_attempt_limit_follows_settings_and_failures_are_audited_without_passwords(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $this->actingAs($superadmin)->putJson('/api/v1/superadmin/settings/security', [
            'password_min_length' => 8, 'session_lifetime_minutes' => 120, 'max_login_attempts' => 3, 'require_strong_passwords' => true,
        ])->assertOk();
        $this->app['auth']->forgetGuards();

        $user = User::factory()->admin()->create();
        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'Wrong-pass-123'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'Wrong-pass-123'])->assertTooManyRequests();

        $logs = AuditLog::query()->withoutGlobalScopes()->where('action', 'auth.login_failed')->get();
        $this->assertCount(3, $logs);
        $this->assertSame($user->email, $logs->first()->metadata['login']);
        $this->assertStringNotContainsString('Wrong-pass-123', $logs->toJson());
    }

    public function test_mass_assignment_cannot_change_role_tenant_or_status_through_profile(): void
    {
        $institution = Institution::factory()->create();
        $student = User::factory()->student($institution)->create();

        $this->actingAs($student)->putJson('/api/v1/auth/profile', [
            'name' => 'New Name', 'institution_id' => Institution::factory()->create()->id, 'status' => 'disabled', 'role' => 'superadmin', 'email' => 'hijack@example.com',
        ])->assertOk();

        $student->refresh();
        $this->assertSame('New Name', $student->name);
        $this->assertSame($institution->id, $student->institution_id);
        $this->assertSame('active', $student->status);
        $this->assertNotSame('hijack@example.com', $student->email);
        $this->assertFalse($student->hasRole('superadmin'));
    }

    public function test_sorting_and_filtering_cannot_inject_sql(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson('/api/v1/admin/students?sort=name;DROP TABLE users&search=%27%20OR%201=1--&filter[status]=active%27--')->assertOk();
        $this->getJson('/api/v1/admin/students?sort=-password')->assertOk();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
