<?php

namespace Tests\Feature\Api;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_log_in_with_student_number_and_receives_role(): void
    {
        $student = User::factory()->student()->create(['password' => 'Secret123!']);

        $this->postJson('/api/v1/auth/login', ['login' => $student->student_number, 'password' => 'Secret123!'])
            ->assertOk()
            ->assertJsonPath('data.id', $student->id)
            ->assertJsonPath('data.role', 'student')
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs($student);
        $this->assertNotNull($student->fresh()->last_login_at);
    }

    public function test_login_rehashes_a_password_stored_with_another_bcrypt_cost(): void
    {
        $student = User::factory()->student()->create();
        // Rows saved before the cost changed: written directly, as the "hashed" cast refuses other costs.
        DB::table('users')->where('id', $student->id)->update(['password' => password_hash('Secret123!', PASSWORD_BCRYPT, ['cost' => 12])]);

        $this->postJson('/api/v1/auth/login', ['login' => $student->student_number, 'password' => 'Secret123!'])->assertOk();

        $hash = $student->fresh()->password;
        $this->assertSame((int) config('hashing.bcrypt.rounds'), password_get_info($hash)['options']['cost']);
        $this->assertTrue(password_verify('Secret123!', $hash));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->admin()->create(['password' => 'Secret123!']);

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('login');

        $this->assertGuest();
    }

    public function test_disabled_account_cannot_log_in(): void
    {
        $user = User::factory()->teacher()->create(['password' => 'Secret123!', 'status' => 'disabled']);

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'Secret123!'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('login');
    }

    public function test_user_of_suspended_institution_cannot_log_in_or_use_existing_session(): void
    {
        $institution = Institution::factory()->suspended()->create();
        $user = User::factory()->admin($institution)->create(['password' => 'Secret123!']);

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'Secret123!'])
            ->assertUnprocessable();

        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_guest_receives_401_json_for_protected_endpoints(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->get('/api/v1/admin/dashboard')->assertUnauthorized();
    }

    public function test_authenticated_user_can_read_profile_and_log_out(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.institution.id', $user->institution_id);

        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_user_can_change_password_with_current_password(): void
    {
        $user = User::factory()->teacher()->create(['password' => 'Secret123!']);

        $this->actingAs($user)->putJson('/api/v1/auth/password', [
            'current_password' => 'wrong',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'Secret123!',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertOk();
    }

    public function test_password_reset_link_points_to_frontend_and_reset_works(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://app.edutest.uz']);
        $user = User::factory()->student()->create();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$token) {
            $token = $notification->token;
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, 'https://app.edutest.uz/auth/reset-password?token=');
        });

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'BrandNew123!',
            'password_confirmation' => 'BrandNew123!',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'BrandNew123!'])->assertOk();
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->admin()->create();

        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'bad']);
        }

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'bad'])->assertTooManyRequests();
    }
}
